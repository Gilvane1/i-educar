<?php

namespace App\Educora\Import;

use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lê o arquivo do lote, aplica o mapeamento de colunas e classifica cada linha:
 * create | update | unchanged | review | invalid | unsupported | example.
 * Não altera nenhum cadastro oficial: só grava em educora_import_rows.
 */
class Analyzer
{
    private ExternalIds $ids;

    public const TYPE_BY_CATEGORY = [
        'escolas' => 'escola',
        'profissionais' => 'pessoa_profissional',
        'alunos' => 'pessoa_aluno',
        'vinculos' => 'vinculo',
        'responsaveis' => 'pessoa_responsavel',
    ];

    /** Códigos já vistos neste arquivo (para apontar repetição): tipo => código => nº da linha. */
    private array $seen = [];

    /** Versão final (já classificada) da primeira linha de cada código: para dependências. */
    private array $final = [];

    private array $rowsOut = [];

    public function __construct(private Context $ctx, private ImportBatch $batch)
    {
        $this->ids = new ExternalIds($ctx->institutionId, $batch->source_system);
    }

    /** Lê o arquivo e devolve abas, cabeçalhos e o tipo de dado reconhecido de cada aba. */
    public static function inspect(ImportBatch $batch): array
    {
        $parsed = (new FileReader())->read(Storage::disk('educora_private')->path($batch->file_path), pathinfo($batch->file_path, PATHINFO_EXTENSION));
        $sheets = [];
        foreach ($parsed['sheets'] as $name => $sheet) {
            $category = $batch->kind === 'csv' ? $batch->category : Fields::categoryForSheet($name);
            $sheets[$name] = [
                'category' => $category,
                'headers' => $sheet['headers'],
                'rows' => count($sheet['rows']),
                'truncated' => $sheet['truncated'] ?? false,
                'sample' => array_slice(array_values($sheet['rows']), 0, 3),
            ];
        }

        return ['sheets' => $sheets, 'encoding' => $parsed['encoding'] ?? null, 'delimiter' => $parsed['delimiter'] ?? null];
    }

    public function run(): array
    {
        $parsed = (new FileReader())->read(Storage::disk('educora_private')->path($this->batch->file_path), pathinfo($this->batch->file_path, PATHINFO_EXTENSION));
        $sheetsByCategory = [];
        foreach ($parsed['sheets'] as $name => $sheet) {
            $category = $this->batch->sheets[$name]['category'] ?? null;
            if ($category && isset(Fields::CATEGORIES[$category])) {
                $sheetsByCategory[$category][$name] = $sheet;
            }
        }

        foreach (Fields::ORDER as $category) {
            foreach ($sheetsByCategory[$category] ?? [] as $name => $sheet) {
                $mapping = $this->batch->mapping[$name] ?? Fields::suggest($category, $sheet['headers']);
                foreach ($sheet['rows'] as $rowNumber => $cells) {
                    $raw = [];
                    foreach ($mapping as $field => $index) {
                        if ($index !== null && $index !== '' && isset($cells[(int) $index])) {
                            $raw[$field] = $cells[(int) $index];
                        }
                    }
                    $analyzed = $this->analyzeRow($category, $name, (int) $rowNumber, $raw);
                    $this->rowsOut[] = $analyzed;
                    $type = self::TYPE_BY_CATEGORY[$category] ?? null;
                    if ($type && $analyzed['external_id'] !== null && !isset($this->final[$type][$analyzed['external_id']])) {
                        $this->final[$type][$analyzed['external_id']] = $analyzed;
                    }
                }
            }
        }

        $previousDecisions = ImportRow::query()->where('batch_id', $this->batch->id)
            ->whereNotNull('decision')->get(['sheet', 'row_number', 'decision', 'target_id'])
            ->keyBy(fn ($r) => $r->sheet . '#' . $r->row_number);

        DB::transaction(function () use ($previousDecisions) {
            ImportRow::query()->where('batch_id', $this->batch->id)->delete();
            foreach (array_chunk($this->rowsOut, 300) as $chunk) {
                $now = now();
                ImportRow::query()->insert(array_map(function ($r) use ($now, $previousDecisions) {
                    $prev = $previousDecisions[$r['sheet'] . '#' . $r['row_number']] ?? null;

                    return [
                        'batch_id' => $this->batch->id,
                        'category' => $r['category'],
                        'sheet' => $r['sheet'],
                        'row_number' => $r['row_number'],
                        'external_id' => $r['external_id'],
                        'data' => json_encode($r['data'], JSON_UNESCAPED_UNICODE),
                        'action' => $r['action'],
                        'messages' => json_encode($r['messages'], JSON_UNESCAPED_UNICODE),
                        'changes' => json_encode($r['changes'], JSON_UNESCAPED_UNICODE),
                        'candidates' => json_encode($r['candidates'], JSON_UNESCAPED_UNICODE),
                        'decision' => $r['action'] === 'review' ? $prev?->decision : null,
                        'target_id' => $r['action'] === 'review' ? $prev?->target_id : ($r['target_id'] ?? null),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }, $chunk));
            }
        });

        $counts = array_fill_keys(array_keys(ImportRow::ACTION_LABELS), 0);
        foreach ($this->rowsOut as $r) {
            $counts[$r['action']]++;
        }
        $fingerprint = hash('sha256', json_encode(array_map(
            fn ($r) => [$r['sheet'], $r['row_number'], $r['action'], $r['changes'], $r['target_id'] ?? null],
            $this->rowsOut
        )));

        $this->batch->update(['counts' => $counts, 'status' => 'validated', 'validation_fingerprint' => $fingerprint]);

        return $counts;
    }

    // ------------------------------------------------------------------ linhas

    private function analyzeRow(string $category, string $sheet, int $rowNumber, array $raw): array
    {
        $row = [
            'category' => $category, 'sheet' => $sheet, 'row_number' => $rowNumber, 'external_id' => null,
            'data' => [], 'action' => 'create', 'messages' => [], 'changes' => [], 'candidates' => [], 'target_id' => null,
        ];

        foreach ($raw as $value) {
            if (is_string($value) && Str::startsWith(Str::upper(trim($value)), ['EXEMPLO', '[EXEMPLO'])) {
                $row['action'] = 'example';
                $row['messages'][] = ['level' => 'aviso', 'field' => null, 'text' => 'linha de exemplo do modelo Educora: será ignorada'];

                return $row;
            }
        }

        foreach (Fields::required($category) as $field) {
            if (Values::text($raw[$field] ?? null) === null) {
                $label = Fields::fields($category)[$field][0];
                $row['messages'][] = ['level' => 'erro', 'field' => $label, 'text' => 'campo obrigatório vazio. Preencha a coluna correspondente.'];
            }
        }

        $row = match ($category) {
            'escolas' => $this->school($row, $raw),
            'profissionais' => $this->person($row, $raw, 'pessoa_profissional'),
            'alunos' => $this->person($row, $raw, 'pessoa_aluno'),
            'vinculos' => $this->bond($row, $raw),
            'responsaveis' => $this->guardian($row, $raw),
            default => $this->unsupported($row, $raw, $category),
        };

        if ($this->hasError($row)) {
            $row['action'] = 'invalid';
        }

        return $row;
    }

    private function hasError(array $row): bool
    {
        foreach ($row['messages'] as $m) {
            if ($m['level'] === 'erro') {
                return true;
            }
        }

        return false;
    }

    private function err(array &$row, ?string $field, string $text): void
    {
        $row['messages'][] = ['level' => 'erro', 'field' => $field, 'text' => $text];
    }

    private function warn(array &$row, ?string $field, string $text): void
    {
        $row['messages'][] = ['level' => 'aviso', 'field' => $field, 'text' => $text];
    }

    /** Marca código repetido no mesmo arquivo e registra a linha para dependências. */
    private function remember(array &$row, string $type, ?string $code): void
    {
        // O mesmo responsável aparece em várias linhas (irmãos): não é repetição.
        if ($code === null || $type === 'pessoa_responsavel') {
            return;
        }
        if (isset($this->seen[$type][$code])) {
            $this->err($row, 'código', "código \"{$code}\" repetido (já aparece na linha {$this->seen[$type][$code]}). Mantenha uma linha por código.");

            return;
        }
        $this->seen[$type][$code] = $row['row_number'];
    }

    // ------------------------------------------------------------------ escolas

    private function school(array $row, array $raw): array
    {
        $code = Values::code($raw['codigo_origem'] ?? null);
        $row['external_id'] = $code;
        $row['data'] = ['codigo_origem' => $code, 'nome' => Values::text($raw['nome'] ?? null),
            'municipio' => Values::text($raw['municipio'] ?? null), 'codigo_inep' => Values::code($raw['codigo_inep'] ?? null)];

        $schoolId = $this->ctx->findSchool($row['data']['codigo_inep']) ?? $this->ctx->findSchool($row['data']['nome']);
        if (!$schoolId) {
            $this->err($row, 'Nome da escola', "a escola \"{$row['data']['nome']}\" não foi encontrada no i-Educar (nem pelo INEP). Cadastre a escola no i-Educar ou corrija o nome/INEP.");
        } elseif (!$this->ctx->canUseSchool($schoolId)) {
            $this->err($row, 'Nome da escola', "você não tem permissão para operar a escola \"{$this->ctx->schoolName($schoolId)}\".");
        } else {
            $row['target_id'] = $schoolId;
            $row['data']['school_id'] = $schoolId;
            $current = $this->ids->find('escola', $code);
            if ($current === $schoolId) {
                $row['action'] = 'unchanged';
            } else {
                $row['action'] = 'update';
                $row['changes']['associação'] = [$current ? $this->ctx->schoolName($current) : null, $this->ctx->schoolName($schoolId)];
            }
        }
        $this->remember($row, 'escola', $code);

        return $row;
    }

    // ------------------------------------------------------------------ pessoas

    private function person(array $row, array $raw, string $type): array
    {
        $code = Values::code($raw['codigo_origem'] ?? null);
        $row['external_id'] = $code;
        $data = ['codigo_origem' => $code, 'nome' => Values::text($raw['nome'] ?? null), 'nome_social' => Values::text($raw['nome_social'] ?? null)];

        [$data['data_nascimento'], $msg] = Values::date($raw['data_nascimento'] ?? null);
        if ($msg) {
            str_contains($msg, 'confira') ? $this->warn($row, 'Data de nascimento', $msg) : $this->err($row, 'Data de nascimento', $msg . '.');
        }
        [$data['sexo'], $msg] = Values::sex($raw['sexo'] ?? null);
        if ($msg) {
            $this->warn($row, 'Sexo', $msg . ': o campo ficará sem alteração');
        }
        [$data['cpf'], $msg] = Values::cpf($raw['cpf'] ?? null);
        if ($msg) {
            $this->err($row, 'CPF', $msg . '. Corrija ou deixe em branco.');
        }
        [$data['telefone'], $msg] = Values::phone($raw['telefone'] ?? null);
        if ($msg) {
            $this->warn($row, 'Telefone', $msg . ': o telefone não será gravado');
        }
        if (isset($raw['matricula_funcional'])) {
            $data['matricula_funcional'] = Values::code($raw['matricula_funcional']);
        }
        if ($type === 'pessoa_profissional' && $data['data_nascimento'] === null && !$this->hasError($row)) {
            $this->warn($row, 'Data de nascimento', 'sem data de nascimento: o cadastro será feito e ficará pendente para a lista de aniversariantes');
        }
        if ($type === 'pessoa_profissional' && $data['telefone'] === null && Values::text($raw['telefone'] ?? null) === null) {
            $this->warn($row, 'Telefone', 'sem celular: a pessoa pode constar na lista da direção, mas não receberá mensagens');
        }
        $row['data'] = $data;
        $this->remember($row, $type, $code);
        if ($this->hasError($row)) {
            return $row;
        }

        $personId = $this->ids->find($type, $code);
        if ($personId !== null && !$this->ctx->ownsPerson($personId)) {
            $this->err($row, 'Código', 'este código pertence a uma pessoa vinculada a outra unidade. Peça à secretaria municipal para fazer esta alteração.');

            return $row;
        }
        if ($personId === null && $data['cpf']) {
            $byCpf = DB::table('cadastro.fisica')->where('cpf', (int) $data['cpf'])->value('idpes');
            if ($byCpf) {
                $byCpf = (int) $byCpf;
                if (!$this->ctx->ownsPerson($byCpf)) {
                    if (!$this->ctx->canManageNetwork) {
                        // Sem expor nome ou dados de quem é de outra unidade.
                        $this->err($row, 'CPF', 'já existe um cadastro com este CPF vinculado a outra unidade. Peça à secretaria municipal para incluir o vínculo.');

                        return $row;
                    }
                    $row['action'] = 'review';
                    $row['candidates'] = [$this->candidate($byCpf, 'mesmo CPF (cadastro ainda sem vínculo nesta rede)')];
                    $this->warn($row, 'CPF', 'o CPF já existe no i-Educar, sem vínculo com esta rede. Confirme se é a mesma pessoa.');

                    return $row;
                }
                $other = array_diff($this->ids->codesFor($type, $byCpf), [$code]);
                if ($other) {
                    $row['action'] = 'review';
                    $row['candidates'] = [$this->candidate($byCpf, 'mesmo CPF, mas já ligado ao código ' . implode(', ', $other))];
                    $this->warn($row, 'CPF', 'o CPF já pertence a uma pessoa importada com outro código. Confirme se é a mesma pessoa.');

                    return $row;
                }
                $personId = $byCpf;
                $this->warn($row, 'CPF', 'pessoa já cadastrada: será associada pelo CPF');
            }
        }

        if ($personId === null) {
            $candidates = $this->nameCandidates($data, $type);
            $visible = array_values(array_filter($candidates, fn ($c) => $this->ctx->ownsPerson((int) $c['id'])));
            if ($candidates && !$visible && !$this->ctx->canManageNetwork) {
                $this->err($row, 'Nome completo', 'pode já existir cadastro desta pessoa em outra unidade. Informe o CPF ou peça à secretaria municipal para conferir.');

                return $row;
            }
            $candidates = $this->ctx->canManageNetwork ? $candidates : $visible;
            if ($candidates) {
                $row['action'] = 'review';
                $row['candidates'] = $candidates;
                $this->warn($row, 'Nome completo', 'já existe pessoa com o mesmo nome' . ($data['data_nascimento'] ? ' e a mesma data de nascimento' : '') . '. Escolha se é a mesma pessoa ou um cadastro novo (nunca unimos só pelo nome).');

                return $row;
            }
            $row['action'] = 'create';
            if ($this->sameNameExists($data['nome'])) {
                $this->warn($row, 'Nome completo', 'existe outra pessoa com o mesmo nome e outra data de nascimento: será criado um cadastro separado');
            }

            return $row;
        }

        $row['target_id'] = $personId;
        $row['changes'] = $this->personChanges($personId, $data, $type);
        $row['action'] = $row['changes'] ? 'update' : 'unchanged';

        return $row;
    }

    private function candidate(int $personId, string $reason): array
    {
        $p = DB::table('cadastro.pessoa as p')->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->where('p.idpes', $personId)->first(['p.idpes', 'p.nome', 'f.data_nasc']);

        return ['id' => $personId, 'nome' => $p?->nome, 'nascimento' => $p?->data_nasc ? date('d/m/Y', strtotime($p->data_nasc)) : null, 'motivo' => $reason];
    }

    private function nameCandidates(array $data, string $type): array
    {
        if (!$data['nome']) {
            return [];
        }
        $query = DB::table('cadastro.pessoa as p')->join('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->where('p.slug', Str::lower(Str::slug($data['nome'], ' ')));
        if ($data['data_nascimento']) {
            $query->where('f.data_nasc', $data['data_nascimento']);
        }
        $rows = $query->limit(5)->get(['p.idpes']);
        if ($rows->isEmpty()) {
            return [];
        }
        // Sem data de nascimento no arquivo e com homônimo: revisar. Com data diferente: cadastro novo (só aviso).
        return $rows->map(fn ($r) => $this->candidate((int) $r->idpes, $data['data_nascimento'] ? 'mesmo nome e nascimento' : 'mesmo nome'))->all();
    }

    private function sameNameExists(?string $name): bool
    {
        return $name !== null && DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug($name, ' ')))->exists();
    }

    private function personChanges(int $personId, array $data, string $type): array
    {
        $current = DB::table('cadastro.pessoa as p')->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->where('p.idpes', $personId)->first(['p.nome', 'f.nome_social', 'f.data_nasc', 'f.sexo', 'f.cpf']);
        $phone = DB::table('cadastro.fone_pessoa')->where('idpes', $personId)->where('tipo', 3)->first(['ddd', 'fone']);
        $changes = [];
        $same = fn ($a, $b) => Str::lower(Str::ascii(trim((string) $a))) === Str::lower(Str::ascii(trim((string) $b)));

        // Célula vazia preserva o valor existente: só comparamos o que veio preenchido.
        if ($data['nome'] && !$same($current?->nome, $data['nome'])) {
            $changes['Nome'] = [$current?->nome, $data['nome']];
        }
        if ($data['nome_social'] && !$same($current?->nome_social, $data['nome_social'])) {
            $changes['Nome social'] = [$current?->nome_social, $data['nome_social']];
        }
        if ($data['data_nascimento'] && $current?->data_nasc !== $data['data_nascimento']) {
            $changes['Nascimento'] = [$current?->data_nasc ? date('d/m/Y', strtotime($current->data_nasc)) : null, date('d/m/Y', strtotime($data['data_nascimento']))];
        }
        if ($data['sexo'] && trim((string) $current?->sexo) !== $data['sexo']) {
            $changes['Sexo'] = [$current?->sexo ? trim($current->sexo) : null, $data['sexo']];
        }
        if ($data['cpf'] && (int) $current?->cpf !== (int) $data['cpf']) {
            $changes['CPF'] = [$current?->cpf ? str_pad((string) $current->cpf, 11, '0', STR_PAD_LEFT) : null, $data['cpf']];
        }
        if ($data['telefone'] && (!$phone || (int) $phone->ddd !== $data['telefone']['ddd'] || (int) $phone->fone !== $data['telefone']['numero'])) {
            $changes['Celular'] = [$phone ? "({$phone->ddd}) {$phone->fone}" : null, "({$data['telefone']['ddd']}) {$data['telefone']['numero']}"];
        }
        if ($type === 'pessoa_profissional' && !DB::table('pmieducar.servidor')->where('cod_servidor', $personId)->where('ref_cod_instituicao', $this->ctx->institutionId)->exists()) {
            $changes['Cadastro de servidor'] = [null, 'criar'];
        }
        if ($type === 'pessoa_aluno' && !DB::table('pmieducar.aluno')->where('ref_idpes', $personId)->exists()) {
            $changes['Cadastro de aluno'] = [null, 'criar'];
        }

        return $changes;
    }

    // ------------------------------------------------------------------ vínculos

    private function bond(array $row, array $raw): array
    {
        $profCode = Values::code($raw['codigo_profissional'] ?? null);
        $data = ['codigo_profissional' => $profCode, 'funcao' => Values::text($raw['funcao'] ?? null), 'categoria' => Values::text($raw['categoria'] ?? null)];
        [$data['ano'], $msg] = Values::integer($raw['ano'] ?? null, 2000, (int) date('Y') + 1);
        if ($msg) {
            $this->err($row, 'Ano letivo', $msg . '.');
        }
        [$data['data_inicio'], $msg] = Values::date($raw['data_inicio'] ?? null);
        if ($msg) {
            $this->err($row, 'Início', $msg . '.');
        }
        [$data['data_termino'], $msg] = Values::date($raw['data_termino'] ?? null);
        if ($msg) {
            $this->err($row, 'Término', $msg . '.');
        }
        [$data['ativo'], $msg] = Values::active($raw['situacao'] ?? null);
        if ($msg) {
            $this->err($row, 'Situação', $msg . '.');
        }
        [$data['carga_horaria'], $msg] = Values::integer($raw['carga_horaria'] ?? null, 0, 60);
        if ($msg) {
            $this->warn($row, 'Carga horária', $msg . ': ficará em branco');
        }
        [$data['turno'], $msg] = Values::period($raw['turno'] ?? null);
        if ($msg) {
            $this->warn($row, 'Turno', $msg . ': ficará em branco');
        }
        $data['ano'] ??= (int) ($this->batch->year ?: ($data['data_inicio'] ? substr($data['data_inicio'], 0, 4) : date('Y')));
        if ($data['ativo'] === null) {
            $data['ativo'] = !($data['data_termino'] && $data['data_termino'] < date('Y-m-d'));
        }
        if ($data['ativo'] && $data['data_termino'] && $data['data_termino'] < date('Y-m-d')) {
            $this->warn($row, 'Situação', 'vínculo marcado como ativo, mas o término já passou');
        }

        // Profissional: no próprio arquivo ou já importado antes.
        $personId = $this->ids->find('pessoa_profissional', $profCode);
        $fileRow = $profCode ? ($this->final['pessoa_profissional'][$profCode] ?? null) : null;
        if ($fileRow && in_array($fileRow['action'], ['invalid', 'review', 'example'], true)) {
            $this->err($row, 'Código do profissional', "depende da linha {$fileRow['row_number']} da aba Profissionais, que está pendente. Resolva aquela linha primeiro.");
        } elseif ($fileRow) {
            $personId = $fileRow['target_id'] ?? $personId; // pode ser criado nesta importação
        } elseif ($personId === null && $profCode) {
            $this->err($row, 'Código do profissional', "o profissional \"{$profCode}\" não está na aba Profissionais nem foi importado antes. Importe o profissional primeiro.");
        }

        // Escola: código da aba Escolas, INEP, código do i-Educar ou nome.
        $schoolValue = Values::code($raw['escola'] ?? null);
        $schoolId = null;
        if ($schoolValue) {
            $fileSchool = $this->final['escola'][$schoolValue] ?? null;
            $schoolId = $fileSchool['target_id'] ?? $this->ids->find('escola', $schoolValue) ?? $this->ctx->findSchool($schoolValue);
            if (!$schoolId) {
                $this->err($row, 'Escola', "a escola \"{$schoolValue}\" não foi encontrada. Use o código INEP, o código do i-Educar ou o código da aba Escolas.");
            } elseif (!in_array($schoolId, $this->ctx->allowedSchoolIds, true)) {
                $this->err($row, 'Escola', "você não tem permissão para operar a escola \"{$this->ctx->schoolName($schoolId)}\".");
            } elseif (!$this->ctx->canUseSchool($schoolId)) {
                $this->err($row, 'Escola', "a linha indica outra unidade (\"{$this->ctx->schoolName($schoolId)}\") e esta importação é da escola \"{$this->ctx->schoolName($this->ctx->selectedSchoolId)}\". O registro não será redirecionado.");
            }
        }
        $data['school_id'] = $schoolId;

        $data['role_id'] = $data['funcao'] ? $this->ctx->findRole($data['funcao']) : null;
        if ($data['funcao'] && !$data['role_id']) {
            if ($this->ctx->canManageNetwork) {
                $this->warn($row, 'Função', "a função \"{$data['funcao']}\" ainda não existe na rede e será criada");
            } else {
                $this->err($row, 'Função', "a função \"{$data['funcao']}\" não existe na rede. Peça à secretaria municipal para cadastrá-la.");
            }
        }
        $data['bond_id'] = $data['categoria'] ? $this->ctx->findBond($data['categoria']) : null;
        if ($data['categoria'] && !$data['bond_id']) {
            if ($this->ctx->canManageNetwork) {
                $this->warn($row, 'Categoria do vínculo', "a categoria \"{$data['categoria']}\" ainda não existe e será criada");
            } else {
                $this->err($row, 'Categoria do vínculo', "a categoria \"{$data['categoria']}\" não existe. Peça à secretaria municipal para cadastrá-la.");
            }
        }

        $key = implode('|', [$profCode, $schoolId, Values::key($data['funcao']), $data['ano']]);
        $row['external_id'] = mb_substr($key, 0, 80);
        $row['data'] = $data;
        $this->remember($row, 'vinculo', $key);
        if ($this->hasError($row)) {
            return $row;
        }

        $allocationId = $this->ids->find('vinculo', $row['external_id']);
        if (!$allocationId && $personId && $data['role_id']) {
            $allocationId = DB::table('pmieducar.servidor_alocacao as a')
                ->join('pmieducar.servidor_funcao as sf', 'sf.cod_servidor_funcao', '=', 'a.ref_cod_servidor_funcao')
                ->where('a.ref_cod_servidor', $personId)->where('a.ref_cod_escola', $schoolId)
                ->where('a.ano', $data['ano'])->where('sf.ref_cod_funcao', $data['role_id'])
                ->value('a.cod_servidor_alocacao');
        }
        if (!$allocationId) {
            $row['action'] = 'create';

            return $row;
        }

        $current = DB::table('pmieducar.servidor_alocacao')->where('cod_servidor_alocacao', $allocationId)->first();
        $row['target_id'] = (int) $allocationId;
        $changes = [];
        $fmt = fn ($d) => $d ? date('d/m/Y', strtotime($d)) : null;
        if ($data['data_inicio'] && $current->data_admissao !== $data['data_inicio']) {
            $changes['Início'] = [$fmt($current->data_admissao), $fmt($data['data_inicio'])];
        }
        if ($data['data_termino'] && $current->data_saida !== $data['data_termino']) {
            $changes['Término'] = [$fmt($current->data_saida), $fmt($data['data_termino'])];
        }
        if (Values::text($raw['situacao'] ?? null) !== null && (bool) $current->ativo !== $data['ativo']) {
            $changes['Situação'] = [$current->ativo ? 'ativo' : 'encerrado', $data['ativo'] ? 'ativo' : 'encerrado'];
        }
        if ($data['bond_id'] && (int) $current->ref_cod_funcionario_vinculo !== $data['bond_id']) {
            $changes['Categoria'] = [$current->ref_cod_funcionario_vinculo, $data['categoria']];
        }
        if ($data['carga_horaria'] !== null && $current->carga_horaria === null) {
            $changes['Carga horária'] = [null, $data['carga_horaria']];
        }
        if ($data['turno'] && (int) $current->periodo !== $data['turno']) {
            $changes['Turno'] = [$current->periodo, $data['turno']];
        }
        $row['changes'] = $changes;
        $row['action'] = $changes ? 'update' : 'unchanged';

        return $row;
    }

    // ------------------------------------------------------------------ responsáveis

    private function guardian(array $row, array $raw): array
    {
        $studentCode = Values::code($raw['codigo_aluno'] ?? null);
        $parent = Str::lower(Str::ascii((string) Values::text($raw['parentesco'] ?? null)));
        $relation = match (true) {
            in_array($parent, ['mae', 'm', 'genitora'], true) => 'mae',
            in_array($parent, ['pai', 'p', 'genitor'], true) => 'pai',
            $parent === '' => null,
            default => 'responsavel',
        };

        $personRow = $this->person($row, [
            'codigo_origem' => $raw['codigo_responsavel'] ?? null, 'nome' => $raw['nome'] ?? null,
            'telefone' => $raw['telefone'] ?? null, 'cpf' => $raw['cpf'] ?? null, 'data_nascimento' => $raw['data_nascimento'] ?? null,
        ], 'pessoa_responsavel');
        $personRow['data']['codigo_aluno'] = $studentCode;
        $personRow['data']['parentesco'] = $relation;
        $personRow['data']['parentesco_original'] = Values::text($raw['parentesco'] ?? null);

        $studentPerson = $this->ids->find('pessoa_aluno', $studentCode);
        $fileStudent = $studentCode ? ($this->final['pessoa_aluno'][$studentCode] ?? null) : null;
        if ($fileStudent && in_array($fileStudent['action'], ['invalid', 'review', 'example'], true)) {
            $this->err($personRow, 'Código do aluno', "depende da linha {$fileStudent['row_number']} da aba Alunos, que está pendente.");
        } elseif (!$fileStudent && !$studentPerson && $studentCode) {
            $this->err($personRow, 'Código do aluno', "o aluno \"{$studentCode}\" não está na aba Alunos nem foi importado antes. Importe o aluno primeiro.");
        }
        $studentPerson ??= $fileStudent['target_id'] ?? null;
        if ($studentPerson && !$this->ctx->ownsPerson((int) $studentPerson)) {
            $this->err($personRow, 'Código do aluno', 'o aluno não está matriculado em escola que você opera.');
        }

        // Vínculo atual com o aluno (mãe/pai/responsável).
        if ($studentPerson && $relation && !$this->hasError($personRow)) {
            $column = ['mae' => 'idpes_mae', 'pai' => 'idpes_pai', 'responsavel' => 'idpes_responsavel'][$relation];
            $currentLink = DB::table('cadastro.fisica')->where('idpes', $studentPerson)->value($column);
            $target = $personRow['target_id'];
            if ($currentLink && (int) $currentLink !== (int) $target) {
                $currentName = DB::table('cadastro.pessoa')->where('idpes', $currentLink)->value('nome');
                $personRow['changes']["Vínculo ({$relation}) do aluno"] = [$currentName, $personRow['data']['nome']];
                if ($personRow['action'] === 'unchanged') {
                    $personRow['action'] = 'update';
                }
            } elseif (!$currentLink) {
                $personRow['changes']["Vínculo ({$relation}) do aluno"] = [null, $personRow['data']['nome']];
                if ($personRow['action'] === 'unchanged') {
                    $personRow['action'] = 'update';
                }
            }
        }
        $personRow['external_id'] = Values::code($raw['codigo_responsavel'] ?? null);

        return $personRow;
    }

    // ------------------------------------------------------------------ não gravados

    private function unsupported(array $row, array $raw, string $category): array
    {
        $row['data'] = array_map(fn ($v) => Values::text($v), $raw);
        if (!$this->hasError($row)) {
            $row['action'] = 'unsupported';
            $this->warn($row, null, Fields::category($category)['help']);
        }

        return $row;
    }
}
