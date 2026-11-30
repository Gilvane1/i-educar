<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Import\Context;
use App\Educora\Secretaria\Catalog;
use App\Educora\Secretaria\Documents;
use App\Educora\Secretaria\Renderer;
use App\Educora\Secretaria\Sources;
use App\Http\Controllers\Controller;
use App\Process;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SecretariaController extends Controller
{
    private function service(Request $request): Documents
    {
        $ctx = new Context($request->user());

        return new Documents($ctx, (int) $request->user()->getKey(), $request->user()->can('view', Process::EDUCORA_SECRETARIA_RESTRICTED));
    }

    private function page(string $title): void
    {
        $this->menu(Process::EDUCORA_SECRETARIA);
        $this->breadcrumb($title, [url('/intranet/educar_index.php') => 'Escola']);
    }

    public function index(Request $request)
    {
        $this->page('Assistente de Secretaria');
        $svc = $this->service($request);
        $ctx = new Context($request->user());
        $restricted = $request->user()->can('view', Process::EDUCORA_SECRETARIA_RESTRICTED);
        $filter = $request->query('filtro');

        $q = DB::table('educora_documents')->where('institution_id', $ctx->institutionId)
            ->where(fn ($w) => $w->whereIn('school_id', $ctx->allowedSchoolIds ?: [0])
                ->orWhere(fn ($n) => $n->whereNull('school_id')->when(!$ctx->canManageNetwork, fn ($a) => $a->where('author_id', $request->user()->getKey()))))
            ->when(!$restricted, fn ($w) => $w->where('restricted', false))
            ->when($filter === 'rascunhos', fn ($w) => $w->where('status', 'draft')->where('author_id', $request->user()->getKey()))
            ->when($filter === 'revisao', fn ($w) => $w->where('status', 'review'))
            ->when($filter === 'restritos' && $restricted, fn ($w) => $w->where('restricted', true))
            ->when($request->query('tipo'), fn ($w, $v) => $w->where('template_key', $v))
            ->when($request->query('escola'), fn ($w, $v) => $w->where('school_id', (int) $v))
            ->when($request->query('numero'), fn ($w, $v) => $w->where('number', (int) $v))
            ->when($request->query('pessoa'), fn ($w, $v) => $w->where('subject_label', 'ilike', '%' . $v . '%'))
            ->when($request->query('data'), fn ($w, $v) => $w->whereDate('created_at', $v))
            ->orderByDesc('id');
        $documents = $q->paginate(25)->withQueryString();

        return view('educora.secretaria.index', compact('ctx', 'documents', 'filter', 'restricted'));
    }

    public function create(Request $request)
    {
        $this->page('Assistente de Secretaria — novo documento');
        $ctx = new Context($request->user());
        $key = (string) $request->query('modelo');
        $tpl = $key ? Catalog::get($key) : null;
        $results = $tpl && $tpl['subject'] === 'aluno' ? Sources::searchStudents((string) $request->query('busca'), $ctx->allowedSchoolIds) : [];
        $parents = $tpl && !empty($tpl['parent']) ? DB::table('educora_documents')->where('institution_id', $ctx->institutionId)
            ->where('template_key', $tpl['parent'])->where('status', 'issued')->whereIn('school_id', $ctx->allowedSchoolIds ?: [0])->orderByDesc('id')->limit(30)->get() : collect();

        return view('educora.secretaria.create', compact('ctx', 'key', 'tpl', 'results', 'parents'));
    }

    public function store(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_SECRETARIA);
        try {
            $doc = $this->service($request)->create(
                (string) $request->input('modelo'), $request->input('variante'),
                $request->integer('matricula') ?: null, $request->integer('escola') ?: null, $request->integer('origem') ?: null
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['doc' => $e->getMessage()]);
        }

        return redirect()->route('educora.secretaria.edit', $doc->uuid);
    }

    public function edit(Request $request, string $uuid)
    {
        $this->page('Assistente de Secretaria — documento');
        $svc = $this->service($request);
        $doc = $svc->find($uuid);
        $tpl = in_array($doc->template_key, ['ocorrencia_familia'], true) ? null : Catalog::get($doc->template_key);
        $editable = in_array($doc->status, ['draft', 'review'], true);
        $values = $editable ? $svc->values($doc) : (json_decode($doc->fields, true) ?: []);
        $missing = $editable ? $svc->missing($doc) : [];
        $events = DB::table('educora_doc_events')->where('document_id', $doc->id)->orderBy('id')->get();
        $children = DB::table('educora_documents')->where('parent_id', $doc->id)->get();

        return view('educora.secretaria.edit', compact('doc', 'tpl', 'editable', 'values', 'missing', 'events', 'children'));
    }

    public function update(Request $request, string $uuid)
    {
        $this->authorize('modify', Process::EDUCORA_SECRETARIA);
        $svc = $this->service($request);
        try {
            $svc->update($svc->find($uuid), $request->except(['_token']));
        } catch (RuntimeException $e) {
            return back()->withErrors(['doc' => $e->getMessage()]);
        }

        return back()->with('success', 'Rascunho salvo. Você pode continuar depois.');
    }

    public function preview(Request $request, string $uuid)
    {
        $svc = $this->service($request);
        $doc = $svc->find($uuid);
        $html = $doc->issued_html ?: $svc->previewHtml($doc);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'");
    }

    public function issue(Request $request, string $uuid)
    {
        $this->authorize('modify', Process::EDUCORA_SECRETARIA);
        $svc = $this->service($request);
        try {
            $doc = $svc->issue($svc->find($uuid));
        } catch (RuntimeException $e) {
            return back()->withErrors(['doc' => $e->getMessage()]);
        }

        return redirect()->route('educora.secretaria.edit', $doc->uuid)->with('success', 'Documento emitido' . ($doc->number ? ' com o nº ' . str_pad((string) $doc->number, 3, '0', STR_PAD_LEFT) . '/' . $doc->number_year : '') . '.');
    }

    /** PDF emitido (segunda via = o mesmo arquivo) ou prévia em PDF do rascunho. */
    public function pdf(Request $request, string $uuid)
    {
        $svc = $this->service($request);
        $doc = $svc->find($uuid);
        if ($doc->pdf_path && Storage::disk('educora_private')->exists($doc->pdf_path)) {
            $svc->event((int) $doc->id, 'PDF baixado');

            return response(Storage::disk('educora_private')->get($doc->pdf_path))
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="documento-' . substr($doc->uuid, 0, 8) . '.pdf"');
        }

        return response(Renderer::pdf($svc->previewHtml($doc)))->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="rascunho-' . substr($doc->uuid, 0, 8) . '.pdf"');
    }

    public function action(Request $request, string $uuid)
    {
        $this->authorize('modify', Process::EDUCORA_SECRETARIA);
        $svc = $this->service($request);
        $doc = $svc->find($uuid);
        try {
            switch ($request->input('acao')) {
                case 'cancelar':
                    $svc->cancel($doc, (string) $request->input('motivo'));

                    return back()->with('success', 'Documento cancelado. O número não é reutilizado.');
                case 'substituir':
                    $new = $svc->replace($doc);

                    return redirect()->route('educora.secretaria.edit', $new->uuid)->with('success', 'Rascunho de substituição criado.');
                case 'resposta':
                    $svc->registerResponse($doc, (string) $request->input('resposta'), $request->input('data'), $request->input('observacao'));

                    return back()->with('success', 'Resposta registrada.');
                case 'via_familia':
                    $family = $svc->familyCopy($doc);

                    return redirect()->route('educora.secretaria.edit', $family->uuid)->with('success', 'Via da família gerada. Confira a prévia antes de entregar.');
                case 'familia':
                    $svc->registerFamily($doc, (string) $request->input('evento'), $request->input('data'), $request->input('texto'));

                    return back()->with('success', 'Registro salvo.');
            }
        } catch (RuntimeException $e) {
            return back()->withErrors(['doc' => $e->getMessage()]);
        }

        return back();
    }

    // ------------------------------------------------------------------ contracheque (2ª via da folha oficial)

    /** Uma única regra para listar, importar e baixar contracheques de terceiros. */
    private function canManagePayslips(Request $request, Context $ctx): bool
    {
        return $request->user()->can('modify', Process::EDUCORA_SECRETARIA_RESTRICTED) && $ctx->canManageNetwork;
    }

    public function payslips(Request $request)
    {
        $this->page('Assistente de Secretaria — contracheques');
        $ctx = new Context($request->user());
        $manage = $this->canManagePayslips($request, $ctx);
        $configured = DB::table('educora_payslips')->where('institution_id', $ctx->institutionId)->exists();
        $rows = DB::table('educora_payslips as p')->join('cadastro.pessoa as pe', 'pe.idpes', '=', 'p.person_id')
            ->where('p.institution_id', $ctx->institutionId)
            ->when(!$manage, fn ($q) => $q->where('p.person_id', $request->user()->getKey())) // autoatendimento: só o próprio
            ->orderByDesc('p.competence')->limit(100)->get(['p.id', 'p.competence', 'p.source', 'pe.nome', 'p.created_at']);

        return view('educora.secretaria.payslips', compact('ctx', 'manage', 'configured', 'rows'));
    }

    public function uploadPayslip(Request $request)
    {
        $ctx = new Context($request->user());
        abort_unless($this->canManagePayslips($request, $ctx), 403);
        $data = $request->validate([
            'servidor' => 'required|integer', 'competencia' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fonte' => 'required|string|max:120', 'arquivo' => 'required|file|mimes:pdf|max:5120',
        ]);
        $isEmployee = DB::table('pmieducar.servidor')->where('cod_servidor', $data['servidor'])->where('ref_cod_instituicao', $ctx->institutionId)->exists();
        abort_unless($isEmployee, 422, 'Servidor não encontrado nesta rede.');
        $hash = hash_file('sha256', $request->file('arquivo')->getRealPath());
        $path = $request->file('arquivo')->storeAs('contracheques/' . $data['competencia'], $data['servidor'] . '-' . substr($hash, 0, 16) . '.pdf', 'educora_private');
        DB::table('educora_payslips')->insertOrIgnore([
            'institution_id' => $ctx->institutionId, 'person_id' => $data['servidor'], 'competence' => $data['competencia'],
            'source' => $data['fonte'], 'file_path' => $path, 'file_hash' => $hash, 'uploaded_by' => $request->user()->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Contracheque oficial importado.');
    }

    public function downloadPayslip(Request $request, int $id)
    {
        $ctx = new Context($request->user());
        $row = DB::table('educora_payslips')->where('id', $id)->where('institution_id', $ctx->institutionId)->first();
        $manage = $this->canManagePayslips($request, $ctx);
        abort_unless($row && Documents::payslipVisible($row, (int) $request->user()->getKey(), $manage), 404);

        return response(Storage::disk('educora_private')->get($row->file_path))->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="contracheque-' . $row->competence . '.pdf"');
    }

    // ------------------------------------------------------------------ cabeçalho, rodapé e signatários

    public function settings(Request $request)
    {
        $this->page('Assistente de Secretaria — cabeçalho e signatários');
        $ctx = new Context($request->user());
        $schoolId = $request->integer('escola') ?: null;
        abort_if($schoolId && !in_array($schoolId, $ctx->allowedSchoolIds, true), 403);
        abort_if(!$schoolId && !$ctx->canManageNetwork, 403);
        $row = DB::table('educora_doc_settings')->where('institution_id', $ctx->institutionId)
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId), fn ($q) => $q->whereNull('school_id'))->first();

        return view('educora.secretaria.settings', compact('ctx', 'schoolId', 'row'));
    }

    public function saveSettings(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_SECRETARIA);
        $ctx = new Context($request->user());
        $schoolId = $request->integer('escola') ?: null;
        abort_if($schoolId && !in_array($schoolId, $ctx->allowedSchoolIds, true), 403);
        abort_if(!$schoolId && !$ctx->canManageNetwork, 403);
        $data = $request->validate([
            'city_hall' => 'nullable|string|max:191', 'department' => 'nullable|string|max:191', 'school_name' => 'nullable|string|max:191',
            'address' => 'nullable|string|max:255', 'contacts' => 'nullable|string|max:255', 'footer' => 'nullable|string|max:255',
            'signers' => 'nullable|array|max:4', 'signers.*.nome' => 'nullable|string|max:120', 'signers.*.cargo' => 'nullable|string|max:120',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:1024',
        ]);
        $values = array_intersect_key($data, array_flip(['city_hall', 'department', 'school_name', 'address', 'contacts', 'footer']));
        $values['signers'] = json_encode(array_values(array_filter($data['signers'] ?? [], fn ($s) => !empty($s['nome']) || !empty($s['cargo']))), JSON_UNESCAPED_UNICODE);
        if ($request->hasFile('logo')) {
            $values['logo_path'] = $request->file('logo')->store('logos', 'educora_private');
        }
        DB::table('educora_doc_settings')->updateOrInsert(
            ['institution_id' => $ctx->institutionId, 'school_id' => $schoolId],
            $values + ['updated_by' => $request->user()->getKey(), 'updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('success', 'Cabeçalho e signatários salvos. Documentos já emitidos não mudam.');
    }
}
