<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Import\Analyzer;
use App\Educora\Import\Context;
use App\Educora\Import\Fields;
use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportMapping;
use App\Educora\Import\Models\ImportRow;
use App\Educora\Import\Spreadsheets;
use App\Http\Controllers\Controller;
use App\Jobs\Educora\ProcessImportBatch;
use App\Process;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public const MAX_FILE_KB = 10240; // 10 MB

    /** A rede do contexto vem SEMPRE do usuário (nunca do lote), para a comparação abaixo ter sentido. */
    private function context(Request $request, ?ImportBatch $batch = null): Context
    {
        return new Context($request->user(), $batch?->school_id ?? ($request->integer('school_id') ?: null));
    }

    private function page(string $title): void
    {
        $this->menu(Process::EDUCORA_IMPORT);
        $this->breadcrumb($title, [url('/intranet/educar_configuracoes_index.php') => 'Configurações']);
    }

    /** Lote só é visível para a rede (gestão municipal) ou para quem opera a escola do lote. */
    private function authorizeBatch(Request $request, ImportBatch $batch): Context
    {
        $ctx = $this->context($request, $batch);
        abort_unless($batch->institution_id === $ctx->institutionId, 403);
        $allowed = $ctx->canManageNetwork
            || $batch->user_id === $request->user()->getKey()
            || ($batch->school_id && in_array($batch->school_id, $ctx->allowedSchoolIds, true));
        abort_unless($allowed, 403, 'Você não tem acesso a este lote de importação.');

        return $ctx;
    }

    public function index(Request $request)
    {
        $this->page('Importação de dados');
        $ctx = $this->context($request);
        abort_if(!$ctx->canManageNetwork && $ctx->allowedSchoolIds === [], 403, 'Seu usuário não está vinculado a nenhuma escola.');

        $batches = ImportBatch::query()->where('institution_id', $ctx->institutionId)
            ->when(!$ctx->canManageNetwork, fn ($q) => $q->where(fn ($w) => $w->whereIn('school_id', $ctx->allowedSchoolIds)->orWhere('user_id', $request->user()->getKey())))
            ->latest()->limit(30)->get();
        $sources = ImportBatch::query()->where('institution_id', $ctx->institutionId)->distinct()->pluck('source_system');

        return view('educora.import.index', ['ctx' => $ctx, 'batches' => $batches, 'sources' => $sources]);
    }

    public function template(Request $request)
    {
        $only = array_values(array_intersect(explode(',', (string) $request->query('tipos')), Fields::ORDER)) ?: null;
        $path = Spreadsheets::template($only);
        $name = 'modelo-educora' . ($only ? '-' . implode('-', $only) : '') . '.xlsx';

        return response()->download($path, $name)->deleteFileAfterSend();
    }

    public function store(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $ctx = $this->context($request);
        $data = $request->validate([
            'file' => 'required|file|max:' . self::MAX_FILE_KB,
            'kind' => 'required|in:modelo,csv',
            'category' => 'nullable|required_if:kind,csv|in:' . implode(',', Fields::ORDER),
            'source_system' => 'required|string|max:60',
            'year' => 'nullable|integer|min:2000|max:' . (date('Y') + 1),
            'school_id' => 'nullable|integer',
        ], [], ['file' => 'arquivo', 'source_system' => 'origem dos dados', 'category' => 'tipo de dado']);

        if (!$ctx->canManageNetwork && !$ctx->selectedSchoolId) {
            return back()->withInput()->withErrors(['school_id' => 'Selecione a escola desta importação.']);
        }
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = $data['kind'] === 'modelo' ? ['xlsx'] : ['csv', 'txt'];
        if (!in_array($extension, $allowed, true)) {
            return back()->withInput()->withErrors(['file' => $data['kind'] === 'modelo'
                ? 'Envie o arquivo Excel (.xlsx). Para CSV, escolha "Um tipo de dado por arquivo (CSV)".'
                : 'Envie um arquivo .csv (separado por ponto e vírgula ou vírgula).']);
        }

        $hash = hash_file('sha256', $file->getRealPath());
        $uuid = (string) Str::uuid();
        $path = $file->storeAs('imports/' . date('Y/m'), $uuid . '.' . $extension, 'educora_private');

        $batch = ImportBatch::query()->create([
            'uuid' => $uuid, 'institution_id' => $ctx->institutionId, 'school_id' => $ctx->selectedSchoolId,
            'year' => $data['year'] ?? (int) date('Y'), 'user_id' => $request->user()->getKey(),
            'source_system' => Str::slug($data['source_system']) ?: 'planilha', 'kind' => $data['kind'],
            'category' => $data['kind'] === 'csv' ? $data['category'] : null,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 191), 'file_hash' => $hash, 'file_path' => $path,
        ]);

        try {
            $info = Analyzer::inspect($batch);
        } catch (\Throwable $e) {
            report($e);
            $batch->update(['status' => 'failed', 'error' => 'Não foi possível ler o arquivo. Confira se é um Excel (.xlsx) ou CSV válido.']);

            return redirect()->route('educora.import.index')->withErrors(['file' => 'Não foi possível ler o arquivo. Confira se é um Excel (.xlsx) ou CSV válido.']);
        }
        $batch->update(['sheets' => $info['sheets'] + ['_meta' => ['encoding' => $info['encoding'], 'delimiter' => $info['delimiter']]], 'status' => 'uploaded']);

        $previous = ImportBatch::query()->where('institution_id', $ctx->institutionId)->where('file_hash', $hash)
            ->where('id', '!=', $batch->id)->whereIn('status', ['completed', 'partial'])->latest()->first();
        if ($previous) {
            session()->flash('info', "Este mesmo conteúdo já foi importado em {$previous->created_at->format('d/m/Y H:i')} (arquivo \"{$previous->file_name}\"). Reimportar é seguro: nada será duplicado.");
        }

        return redirect()->route('educora.import.mapping', $batch);
    }

    public function mapping(Request $request, ImportBatch $batch)
    {
        $this->page('Importação de dados — associar colunas');
        $ctx = $this->authorizeBatch($request, $batch);
        $sheets = collect($batch->sheets)->except('_meta')->all();
        $saved = [];
        foreach ($sheets as $name => $sheet) {
            if (!$sheet['category']) {
                continue;
            }
            $mapping = ImportMapping::query()->where('institution_id', $ctx->institutionId)
                ->where('source_system', $batch->source_system)->where('category', $sheet['category'])->first();
            $suggested = Fields::suggest($sheet['category'], $sheet['headers']);
            $saved[$name] = $batch->mapping[$name] ?? ($mapping ? $this->applySaved($mapping->mapping, $sheet['headers']) + $suggested : $suggested);
        }

        return view('educora.import.mapping', ['batch' => $batch, 'sheets' => $sheets, 'mapping' => $saved, 'meta' => $batch->sheets['_meta'] ?? []]);
    }

    /** O mapeamento salvo guarda o NOME do cabeçalho; aqui volta a ser a posição da coluna. */
    private function applySaved(array $saved, array $headers): array
    {
        $byName = [];
        foreach ($headers as $i => $h) {
            $byName[Fields::normalizeHeader($h)] = $i;
        }
        $out = [];
        foreach ($saved as $field => $header) {
            if (isset($byName[Fields::normalizeHeader($header)])) {
                $out[$field] = $byName[Fields::normalizeHeader($header)];
            }
        }

        return $out;
    }

    public function saveMapping(Request $request, ImportBatch $batch)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $ctx = $this->authorizeBatch($request, $batch);
        abort_if(in_array($batch->status, ['processing', 'completed'], true), 409, 'Este lote já foi gravado.');

        $sheets = $batch->sheets;
        $mapping = [];
        foreach ((array) $request->input('sheets', []) as $name => $input) {
            if (!isset($sheets[$name])) {
                continue;
            }
            $category = $input['category'] ?? null;
            $sheets[$name]['category'] = isset(Fields::CATEGORIES[$category]) ? $category : null;
            if (!$sheets[$name]['category']) {
                continue;
            }
            $fields = array_filter((array) ($input['fields'] ?? []), fn ($v) => $v !== '' && $v !== null);
            $mapping[$name] = array_map('intval', array_intersect_key($fields, Fields::fields($category)));

            $missing = array_diff(Fields::required($category), array_keys($mapping[$name]));
            if ($missing) {
                $labels = array_map(fn ($f) => Fields::fields($category)[$f][0], $missing);

                return back()->withErrors(['mapping' => "Aba \"{$name}\": associe as colunas obrigatórias: " . implode(', ', $labels) . '.']);
            }
            if ($request->boolean('save_mapping')) {
                $headers = $sheets[$name]['headers'];
                ImportMapping::query()->updateOrCreate(
                    ['institution_id' => $ctx->institutionId, 'source_system' => $batch->source_system, 'category' => $category],
                    ['mapping' => array_map(fn ($i) => $headers[$i] ?? '', $mapping[$name]), 'user_id' => $request->user()->getKey()]
                );
            }
        }
        if ($mapping === []) {
            return back()->withErrors(['mapping' => 'Escolha o tipo de dado de pelo menos uma aba.']);
        }
        $batch->update(['sheets' => $sheets, 'mapping' => $mapping, 'status' => 'mapped']);
        (new Analyzer($ctx, $batch->fresh()))->run();

        return redirect()->route('educora.import.show', $batch);
    }

    public function show(Request $request, ImportBatch $batch)
    {
        $this->page('Importação de dados — prévia e resultado');
        $ctx = $this->authorizeBatch($request, $batch);
        $filter = $request->query('ver', 'resumo');
        $rows = ImportRow::query()->where('batch_id', $batch->id)
            ->when($filter !== 'resumo' && isset(ImportRow::ACTION_LABELS[$filter]), fn ($q) => $q->where('action', $filter))
            ->when($filter === 'erros', fn ($q) => $q->where('result', 'error'))
            ->orderByRaw("array_position(ARRAY['escolas','profissionais','vinculos','alunos','responsaveis','turmas','matriculas']::varchar[], category::varchar)")
            ->orderBy('row_number')->paginate(50)->withQueryString();
        $pendingReview = ImportRow::query()->where('batch_id', $batch->id)->where('action', 'review')->whereNull('decision')->count();

        return view('educora.import.show', compact('batch', 'ctx', 'rows', 'filter', 'pendingReview'));
    }

    public function decisions(Request $request, ImportBatch $batch)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $this->authorizeBatch($request, $batch);
        abort_unless($batch->status === 'validated', 409, 'As decisões só podem ser alteradas antes da confirmação.');

        foreach ((array) $request->input('decision', []) as $rowId => $value) {
            $row = ImportRow::query()->where('batch_id', $batch->id)->where('action', 'review')->find((int) $rowId);
            if (!$row) {
                continue;
            }
            if (str_starts_with((string) $value, 'link:')) {
                $target = (int) substr($value, 5);
                $valid = collect($row->candidates)->pluck('id')->map(fn ($id) => (int) $id)->contains($target);
                if ($valid) {
                    $row->update(['decision' => 'link', 'target_id' => $target]);
                }
            } elseif (in_array($value, ['create', 'skip'], true)) {
                $row->update(['decision' => $value, 'target_id' => null]);
            }
        }

        return redirect()->route('educora.import.show', [$batch, 'ver' => 'review'])->with('success', 'Decisões salvas.');
    }

    public function confirm(Request $request, ImportBatch $batch)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $ctx = $this->authorizeBatch($request, $batch);
        if ($batch->status !== 'validated') {
            return redirect()->route('educora.import.show', $batch)->with('info', 'Este lote já foi confirmado.');
        }

        // Revalida: se os cadastros mudaram desde a prévia, mostra a nova prévia antes de gravar.
        $fingerprint = $batch->validation_fingerprint;
        (new Analyzer($ctx, $batch))->run();
        $batch->refresh();
        if ($fingerprint !== $batch->validation_fingerprint || $request->input('fingerprint') !== $fingerprint) {
            return redirect()->route('educora.import.show', $batch)
                ->withErrors(['confirm' => 'Os dados mudaram desde a prévia (outro usuário pode ter alterado cadastros). Confira a prévia atualizada e confirme novamente.']);
        }

        $onlyValid = $request->boolean('only_valid');
        $blocking = ImportRow::query()->where('batch_id', $batch->id)
            ->where(fn ($q) => $q->where('action', 'invalid')->orWhere(fn ($w) => $w->where('action', 'review')->whereNull('decision')))
            ->count();
        if ($blocking > 0 && !$onlyValid) {
            return redirect()->route('educora.import.show', $batch)
                ->withErrors(['confirm' => "Há {$blocking} linha(s) com pendência ou aguardando revisão. Corrija o arquivo ou marque \"Importar apenas registros válidos\"."]);
        }

        // Duplo clique: só a primeira requisição muda validated -> processing.
        $claimed = ImportBatch::query()->whereKey($batch->id)->where('status', 'validated')->update([
            'status' => 'processing', 'only_valid' => $onlyValid,
            'confirmed_by' => $request->user()->getKey(), 'confirmed_at' => now(),
        ]);
        if ($claimed !== 1) {
            return redirect()->route('educora.import.show', $batch)->with('info', 'Este lote já está sendo gravado.');
        }
        ProcessImportBatch::dispatch($batch->id);

        return redirect()->route('educora.import.show', $batch)->with('success', 'Importação confirmada.');
    }

    public function resume(Request $request, ImportBatch $batch)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $this->authorizeBatch($request, $batch);
        abort_unless(in_array($batch->status, ['failed', 'partial'], true), 409);

        ImportRow::query()->where('batch_id', $batch->id)->where('result', 'error')->update(['result' => null, 'result_message' => null]);
        $claimed = ImportBatch::query()->whereKey($batch->id)->whereIn('status', ['failed', 'partial'])
            ->update(['status' => 'processing', 'confirmed_by' => $batch->confirmed_by ?? $request->user()->getKey()]);
        if ($claimed === 1) {
            ProcessImportBatch::dispatch($batch->id);
        }

        return redirect()->route('educora.import.show', $batch)->with('success', 'Gravação retomada: o que já foi gravado não será repetido.');
    }

    public function pending(Request $request, ImportBatch $batch)
    {
        $this->authorizeBatch($request, $batch);
        $path = Spreadsheets::pending($batch);

        return response()->download($path, 'pendencias-importacao-' . $batch->created_at->format('Ymd-His') . '.xlsx')->deleteFileAfterSend();
    }

    public function cancel(Request $request, ImportBatch $batch)
    {
        $this->authorize('modify', Process::EDUCORA_IMPORT);
        $this->authorizeBatch($request, $batch);
        ImportBatch::query()->whereKey($batch->id)->whereIn('status', ['uploaded', 'mapped', 'validated'])->update(['status' => 'canceled']);
        Storage::disk('educora_private')->delete($batch->file_path);

        return redirect()->route('educora.import.index')->with('success', 'Lote cancelado. Nenhum cadastro foi alterado.');
    }
}
