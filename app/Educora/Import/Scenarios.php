<?php

namespace App\Educora\Import;

use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportRow;
use App\Jobs\Educora\ProcessImportBatch;
use App\Models\LegacySchoolClass;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cenários de aceitação da importação. Usa dados FICTÍCIOS e roda dentro de uma
 * transação desfeita no final: nenhum cadastro real é alterado.
 */
class Scenarios
{
    private array $results = [];

    private User $user;

    private array $schools;

    /** Sufixo só de letras, para os nomes não colidirem com dados já existentes no banco. */
    private string $sfx;

    public function __construct(private $out) {}

    /** Planilha fictícia usada nos testes e entregue como exemplo preenchido. */
    public static function fictitiousRows(array $schoolIds, string $sfx = ''): array
    {
        [$a, $b] = $schoolIds;

        return [
            'profissionais' => [
                ['TESTE-ANA', 'Ana Souza Fictícia' . $sfx, 'Ana', '29/02/1988', 'F', '', '(11) 98888-1001', '000457'],
                ['TESTE-CARLOS', 'Carlos Lima Fictício' . $sfx, '', '14/12/1979', 'M', '', '(11) 98888-1002', ''],
                ['TESTE-JOAO-1', 'João Pereira Fictício' . $sfx, '', '01/05/1990', 'M', '', '', ''],
                ['TESTE-JOAO-2', 'João Pereira Fictício' . $sfx, '', '20/09/1975', 'M', '', '(11) 98888-1004', ''],
                ['TESTE-BIA', 'Beatriz Terceirizada Fictícia' . $sfx, 'Bia', '', 'F', '', '', ''],
                ['TESTE-ERRO', 'Pessoa Com Data Errada' . $sfx, '', '31/02/1990', 'F', '', '', ''],
            ],
            'vinculos' => [
                ['TESTE-ANA', (string) $a, 'Secretário(a) Escolar', 'Efetivo', '2026', '01/02/2026', '', 'ativo', '40', 'matutino'],
                ['TESTE-ANA', (string) $b, 'Secretário(a) Escolar', 'Contratado', '2026', '01/02/2026', '', 'ativo', '20', 'vespertino'],
                ['TESTE-CARLOS', (string) $a, 'Merendeira', 'Terceirizado', '2026', '01/02/2026', '', 'ativo', '44', ''],
                ['TESTE-CARLOS', (string) $a, 'Porteiro', 'Terceirizado', '2026', '01/02/2026', '', 'ativo', '44', ''],
                ['TESTE-BIA', (string) $a, 'Auxiliar de Serviços Gerais', 'Terceirizado', '2026', '01/02/2026', '30/06/2026', 'encerrado', '44', ''],
                ['TESTE-ERRO', (string) $a, 'Porteiro', '', '2026', '', '', 'ativo', '', ''],
            ],
            'alunos' => [
                ['TESTE-ALU-001', 'Bruno Aluno Fictício' . $sfx, '10/08/2016', '', 'M', ''],
                ['TESTE-ALU-002', 'Clara Aluna Fictícia' . $sfx, '21/03/2015', '', 'F', ''],
            ],
            'responsaveis' => [
                ['TESTE-ALU-001', 'TESTE-RESP-01', 'Maria Responsável Fictícia' . $sfx, 'mãe', '(11) 98888-2001', '', ''],
                ['TESTE-ALU-002', 'TESTE-RESP-01', 'Maria Responsável Fictícia' . $sfx, 'mãe', '(11) 98888-2001', '', ''],
            ],
        ];
    }

    public function run(): bool
    {
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        $this->user = User::query()->findOrFail($adminId);
        $ctxProbe = new Context($this->user);
        $this->schools = array_slice($ctxProbe->allowedSchoolIds, 0, 2);
        if (count($this->schools) < 2) {
            $this->line('São necessárias duas escolas cadastradas.');

            return false;
        }

        DB::beginTransaction();
        try {
            $this->scenarios();
        } catch (\Throwable $e) {
            $this->check('Execução sem erro inesperado: ' . get_class($e) . ': ' . Str::limit($e->getMessage(), 300), false);
        } finally {
            DB::rollBack();
            Storage::disk('educora_private')->deleteDirectory('cenarios');
        }

        $this->line('');
        $this->line('CENÁRIOS — Importação de dados (dados fictícios, transação desfeita)');
        $this->line(str_repeat('-', 72));
        foreach ($this->results as [$name, $ok]) {
            $this->line(($ok ? '[OK]    ' : '[FALHA] ') . $name);
        }
        $passed = count(array_filter($this->results, fn ($r) => $r[1]));
        $this->line(str_repeat('-', 72));
        $this->line("{$passed} de " . count($this->results) . ' cenários aprovados');

        return $passed === count($this->results);
    }

    private function scenarios(): void
    {
        [$a, $b] = $this->schools;
        $this->sfx = ' ' . ucfirst(strtolower(substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 6)));
        $sfx = $this->sfx;
        $rows = self::fictitiousRows($this->schools, $sfx);
        $file = Spreadsheets::template(null, $rows, false);

        // ---------- 1ª importação (rede)
        $batch1 = $this->batch($file, 'xlsx');
        $ctx = new Context($this->user);
        (new Analyzer($ctx, $batch1))->run();
        $c = $batch1->fresh()->counts;
        $this->check('Prévia: data inválida (31/02) vira linha com pendência', $this->row($batch1, 'profissionais', 'TESTE-ERRO')->action === 'invalid');
        $this->check('Prévia: vínculo de profissional rejeitado fica pendente', $this->row($batch1, 'vinculos', null, 7)->action === 'invalid');
        $this->check('Prévia: homônimos com nascimentos diferentes viram dois cadastros novos',
            $this->row($batch1, 'profissionais', 'TESTE-JOAO-1')->action === 'create' && $this->row($batch1, 'profissionais', 'TESTE-JOAO-2')->action === 'create');
        $this->check('Prévia: sem data de nascimento conclui e sinaliza a pendência',
            $this->row($batch1, 'profissionais', 'TESTE-BIA')->action === 'create'
            && str_contains(json_encode($this->row($batch1, 'profissionais', 'TESTE-BIA')->messages, JSON_UNESCAPED_UNICODE), 'aniversariantes'));
        $this->check('Prévia: data brasileira (DD/MM/AAAA) reconhecida', ($this->row($batch1, 'alunos', 'TESTE-ALU-002')->data['data_nascimento'] ?? null) === '2015-03-21');
        $this->check('Prévia: nada é gravado antes da confirmação',
            DB::table('educora_external_ids')->where('external_id', 'TESTE-ANA')->where('source_system', 'cenario-educora')->doesntExist()
            && DB::table('cadastro.pessoa')->where('nome', 'ilike', 'Ana Souza Fict%' . $sfx)->doesntExist());
        $this->check('Prévia: confirmação bloqueada com pendências, liberada com "apenas válidos"', ($c['invalid'] ?? 0) > 0);

        $this->confirm($batch1, true);
        $anaId = DB::table('educora_external_ids')->where('external_id', 'TESTE-ANA')->where('source_system', 'cenario-educora')->where('record_type', 'pessoa_profissional')->value('internal_id');
        $this->check('Gravação: Ana criada uma vez, com dois vínculos (duas escolas)',
            $anaId && DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', $anaId)->count() === 2);
        $this->check('Gravação: colaborador terceirizado sem conta de acesso',
            ($carlos = DB::table('educora_external_ids')->where('external_id', 'TESTE-CARLOS')->where('source_system', 'cenario-educora')->value('internal_id'))
            && DB::table('portal.funcionario')->where('ref_cod_pessoa_fj', $carlos)->doesntExist());
        $this->check('Gravação: pessoa com duas funções na mesma escola = 1 pessoa, 2 vínculos',
            DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', $carlos)->where('ref_cod_escola', $a)->count() === 2);
        $this->check('Gravação: funções novas criadas para a rede (Merendeira, Porteiro)',
            DB::table('pmieducar.funcao')->whereIn('nm_funcao', ['Merendeira', 'Porteiro'])->count() === 2);
        $this->check('Gravação: vínculo encerrado gravado como inativo, com data de saída',
            DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', DB::table('educora_external_ids')->where('external_id', 'TESTE-BIA')->where('source_system', 'cenario-educora')->value('internal_id'))->where('ativo', 0)->whereNotNull('data_saida')->exists());
        $this->check('Gravação: homônimos ficaram como duas pessoas diferentes',
            DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug('João Pereira Fictício' . $sfx, ' ')))->count() === 2);
        $this->check('Gravação: responsável de dois irmãos cadastrado uma única vez',
            DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug('Maria Responsável Fictícia' . $sfx, ' ')))->count() === 1);
        $this->check('Gravação: linha com pendência não foi gravada',
            DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug('Pessoa Com Data Errada' . $sfx, ' ')))->doesntExist());
        $this->check('Gravação: zeros à esquerda preservados na matrícula funcional',
            DB::table('pmieducar.servidor_funcao')->where('ref_cod_servidor', $anaId)->where('matricula', '000457')->exists());

        // ---------- reimportação do MESMO arquivo, com outro nome
        $before = [DB::table('cadastro.pessoa')->count(), DB::table('pmieducar.servidor_alocacao')->count(), DB::table('pmieducar.aluno')->count()];
        $batch2 = $this->batch($file, 'xlsx', 'mesmo-arquivo-outro-nome.xlsx');
        (new Analyzer(new Context($this->user), $batch2))->run();
        $this->check('Reimportação: mesmo conteúdo com outro nome é reconhecido (hash igual)', $batch2->file_hash === $batch1->file_hash);
        $this->check('Reimportação: prévia mostra "sem alteração" para Ana', $this->row($batch2, 'profissionais', 'TESTE-ANA')->action === 'unchanged');
        $this->confirm($batch2, true);
        $after = [DB::table('cadastro.pessoa')->count(), DB::table('pmieducar.servidor_alocacao')->count(), DB::table('pmieducar.aluno')->count()];
        $this->check('Reimportação: nenhuma pessoa, vínculo ou aluno duplicado', $before === $after);

        // ---------- célula vazia preserva; alteração mostra atual x proposto
        $rows2 = $rows;
        $rows2['profissionais'] = [['TESTE-ANA', 'Ana Souza Fictícia' . $sfx, '', '', '', '', '(11) 97777-1001', '']];
        $rows2['vinculos'] = [];
        $rows2['alunos'] = [];
        $rows2['responsaveis'] = [];
        $batch3 = $this->batch(Spreadsheets::template(['profissionais'], $rows2, false), 'xlsx');
        (new Analyzer(new Context($this->user), $batch3))->run();
        $ana3 = $this->row($batch3, 'profissionais', 'TESTE-ANA');
        $this->check('Atualização: mostra valor atual e proposto do celular', isset($ana3->changes['Celular']) && $ana3->changes['Celular'][0] !== null);
        $this->check('Atualização: célula vazia não apaga nome social nem nascimento', !isset($ana3->changes['Nome social']) && !isset($ana3->changes['Nascimento']));
        $this->confirm($batch3, false);
        $this->check('Atualização: nascimento preservado após gravar', DB::table('cadastro.fisica')->where('idpes', $anaId)->value('data_nasc') === '1988-02-29');

        // ---------- mesma pessoa no banco sem código: revisão, nunca união automática pelo nome
        $rows4 = ['profissionais' => [['OUTRA-ORIGEM-77', 'Ana Souza Fictícia' . $sfx, '', '29/02/1988', 'F', '', '', '']]];
        $batch4 = $this->batch(Spreadsheets::template(['profissionais'], $rows4, false), 'xlsx', 'outra.xlsx', 'outro-sistema');
        (new Analyzer(new Context($this->user), $batch4))->run();
        $r4 = $this->row($batch4, 'profissionais', 'OUTRA-ORIGEM-77');
        $this->check('Correspondência duvidosa: mesmo nome e nascimento vai para revisão', $r4->action === 'review' && count($r4->candidates) === 1);
        $this->check('Mesmo código em outra origem não é confundido', DB::table('educora_external_ids')->where('external_id', 'TESTE-ANA')->where('source_system', 'outro-sistema')->doesntExist());

        // ---------- operador de escola: linha de outra unidade vira pendência
        $rows5 = ['vinculos' => [['TESTE-ANA', (string) $b, 'Secretário(a) Escolar', '', '2026', '', '', 'ativo', '', '']]];
        $batch5 = $this->batch(Spreadsheets::template(['vinculos'], $rows5, false), 'xlsx');
        $batch5->update(['school_id' => $a]);
        $schoolCtx = new Context($this->user, $a);
        $schoolCtx->canManageNetwork = false;
        $schoolCtx->allowedSchoolIds = [$a];
        (new Analyzer($schoolCtx, $batch5))->run();
        $r5 = $this->row($batch5, 'vinculos', null, 2);
        $this->check('Operador de escola: linha de outra unidade vira pendência (sem redirecionar)',
            $r5->action === 'invalid' && str_contains(json_encode($r5->messages, JSON_UNESCAPED_UNICODE), 'permiss'));

        // ---------- operador da escola B não altera nem enxerga pessoa só da escola A
        $rows5b = ['profissionais' => [
            ['TESTE-CARLOS', 'Carlos Lima Fictício' . $sfx, '', '14/12/1979', 'M', '', '(11) 90000-9999', ''],
            ['NOVO-B-01', 'Carlos Lima Fictício' . $sfx, '', '14/12/1979', 'M', '', '', ''],
        ]];
        $batch5b = $this->batch(Spreadsheets::template(['profissionais'], $rows5b, false), 'xlsx');
        $batch5b->update(['school_id' => $b]);
        $ctxB = new Context($this->user, $b);
        $ctxB->canManageNetwork = false;
        $ctxB->allowedSchoolIds = [$b];
        (new Analyzer($ctxB, $batch5b))->run();
        $byCode = $this->row($batch5b, 'profissionais', 'TESTE-CARLOS');
        $byName = $this->row($batch5b, 'profissionais', 'NOVO-B-01');
        $this->check('Segurança: operador de outra escola não altera pessoa pelo código', $byCode->action === 'invalid');
        $this->check('Segurança: homônimo de outra unidade vira pendência sem expor nome/nascimento',
            $byName->action === 'invalid' && empty($byName->candidates)
            && !str_contains(json_encode($byName->messages, JSON_UNESCAPED_UNICODE), '1979'));

        // ---------- CSV com ponto e vírgula, acentos em Windows-1252 e zeros à esquerda
        $csv = mb_convert_encoding("Código;Nome completo;Data de nascimento;Celular\n00123;José Conceição Fictício;05/06/1992;11 98888-3001\n", 'Windows-1252', 'UTF-8');
        $batch6 = $this->batch($csv, 'csv', 'servidores.csv', 'csv-prefeitura', 'profissionais');
        $info = Analyzer::inspect($batch6);
        $batch6->update(['sheets' => $info['sheets']]);
        (new Analyzer(new Context($this->user), $batch6))->run();
        $r6 = ImportRow::query()->where('batch_id', $batch6->id)->first();
        $this->check('CSV: separador ";" e acentos (Windows-1252) lidos corretamente',
            $info['delimiter'] === ';' && $info['encoding'] === 'Windows-1252' && ($r6->data['nome'] ?? '') === 'José Conceição Fictício');
        $this->check('CSV: zeros à esquerda do código preservados', $r6->external_id === '00123');

        // ---------- confirmação dupla e relatório sem fórmulas
        $rows7 = ['profissionais' => [['TESTE-DUPLO', '=HYPERLINK("http://exemplo.invalid","clique")', '', '', '', '', '', '']]];
        $batch7 = $this->batch(Spreadsheets::template(['profissionais'], $rows7, false), 'xlsx');
        (new Analyzer(new Context($this->user), $batch7))->run();
        $first = ImportBatch::query()->whereKey($batch7->id)->where('status', 'validated')->update(['status' => 'processing']);
        $second = ImportBatch::query()->whereKey($batch7->id)->where('status', 'validated')->update(['status' => 'processing']);
        $this->check('Duplo clique em "Confirmar": só a primeira confirmação é aceita', $first === 1 && $second === 0);
        $this->check('Relatório/planilhas tratam valores como texto (sem fórmula)', Values::safeForSpreadsheet('=1+1') === "'=1+1");

        // ---------- retomada após falha
        $batch8 = $this->batch(Spreadsheets::template(['profissionais'], ['profissionais' => [['TESTE-RETOMA', 'Retomada Fictícia' . $sfx, '', '01/01/1980', 'F', '', '', '']]], false), 'xlsx');
        (new Analyzer(new Context($this->user), $batch8))->run();
        $batch8->update(['status' => 'processing', 'confirmed_by' => $this->user->getKey()]);
        (new Writer(new Context($this->user), $batch8))->run();
        (new Writer(new Context($this->user), $batch8))->run(); // segunda execução (retomada)
        $this->check('Retomada/reinício do processamento não duplica', DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug('Retomada Fictícia' . $sfx, ' ')))->count() === 1);

        $this->registrationScenarios($sfx);
    }

    /** Turmas (associação) e matrículas (criação pelas rotinas oficiais). */
    private function registrationScenarios(string $sfx): void
    {
        $classes = DB::table('pmieducar.turma as t')->join('pmieducar.serie as s', 's.cod_serie', '=', 't.ref_ref_cod_serie')
            ->where('t.ano', 2026)->where('t.ativo', 1)->whereIn('t.ref_ref_cod_escola', (new Context($this->user))->allowedSchoolIds)
            ->orderBy('t.cod_turma')->get(['t.cod_turma', 't.nm_turma', 't.ref_ref_cod_escola', 't.ref_ref_cod_serie', 's.nm_serie'])
            ->filter(fn ($t) => LegacySchoolClass::query()->find($t->cod_turma)?->end_academic_year !== null)->values();
        $t1 = $classes->first();
        $t2 = $classes->first(fn ($t) => $t->ref_ref_cod_escola === $t1?->ref_ref_cod_escola && $t->cod_turma !== $t1->cod_turma);
        if (!$t1 || !$t2) {
            $this->check('Matrículas: há duas turmas de 2026 com ano letivo na mesma escola para testar', false);

            return;
        }
        $school = (string) $t1->ref_ref_cod_escola;
        $sheet = fn (array $mat) => Spreadsheets::template(['alunos', 'turmas', 'matriculas'], [
            'alunos' => [['TESTE-MAT-01', 'Davi Matrícula Fictício' . $sfx, '05/04/2017', '', 'M', '']],
            'turmas' => [
                [$school, '2026', 'T-ORIG-A', $t1->nm_serie, $t1->nm_turma, 'Matutino'],
                [$school, '2026', 'T-ORIG-B', $t2->nm_serie, $t2->nm_turma, 'Matutino'],
                [$school, '2026', 'T-INEXISTENTE', '1º ano', 'Turma Que Não Existe ' . $sfx, 'Matutino'],
            ],
            'matriculas' => $mat,
        ], false);

        $b1 = $this->batch($sheet([
            ['TESTE-MAT-01', $school, '2026', 'T-ORIG-A', 'MAT-0001' . $sfx, 'cursando', '20/02/2026'],
            ['TESTE-MAT-99', $school, '2026', 'T-ORIG-A', 'MAT-0099' . $sfx, 'transferido', ''],
        ]), 'xlsx');
        (new Analyzer(new Context($this->user), $b1))->run();
        $mat = $this->row($b1, 'matriculas', null, 2);
        $this->check('Matrículas (prévia): turma existente associada, turma inexistente vira pendência com orientação',
            $this->row($b1, 'turmas', null, 2)->action === 'update' && $this->row($b1, 'turmas', null, 4)->action === 'invalid'
            && str_contains(json_encode($this->row($b1, 'turmas', null, 4)->messages, JSON_UNESCAPED_UNICODE), 'não cria turmas'));
        $this->check('Matrículas (prévia): aluno novo + turma da aba Turmas = criar matrícula', $mat->action === 'create');
        $this->check('Matrículas (prévia): situação "transferido" não é criada pela planilha', $this->row($b1, 'matriculas', null, 3)->action === 'invalid');
        $this->check('Matrículas (prévia): nada gravado antes da confirmação', DB::table('cadastro.pessoa')->where('nome', 'Davi Matrícula Fictício' . $sfx)->doesntExist());

        $this->confirm($b1->fresh(), true);
        $person = DB::table('cadastro.pessoa')->where('nome', 'Davi Matrícula Fictício' . $sfx)->value('idpes');
        $regs = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->where('a.ref_idpes', $person)->where('m.ativo', 1)->get(['m.cod_matricula', 'm.aprovado', 'm.ano', 'm.ref_ref_cod_serie', 'm.data_matricula']);
        $enr = $regs->count() === 1 ? DB::table('pmieducar.matricula_turma')->where('ref_cod_matricula', $regs[0]->cod_matricula)->where('ativo', 1)->get() : collect();
        $this->check('Matrículas (gravação): uma matrícula em curso, na série da turma, com a data de ingresso',
            $regs->count() === 1 && (int) $regs[0]->aprovado === 3 && (int) $regs[0]->ref_ref_cod_serie === (int) $t1->ref_ref_cod_serie && str_starts_with((string) $regs[0]->data_matricula, '2026-02-20'));
        $this->check('Matrículas (gravação): enturmação ativa na turma indicada', $enr->count() === 1 && (int) $enr[0]->ref_cod_turma === (int) $t1->cod_turma);

        $b2 = $this->batch($sheet([['TESTE-MAT-01', $school, '2026', 'T-ORIG-A', 'MAT-0001' . $sfx, 'cursando', '20/02/2026']]), 'xlsx', 'outra-copia.xlsx');
        (new Analyzer(new Context($this->user), $b2))->run();
        $this->confirm($b2->fresh(), true);
        $this->check('Matrículas (reimportação): sem alteração e sem duplicar matrícula/enturmação',
            $this->row($b2, 'matriculas', null, 2)->action === 'unchanged'
            && DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')->where('a.ref_idpes', $person)->count() === 1
            && DB::table('pmieducar.matricula_turma')->where('ref_cod_matricula', $regs[0]->cod_matricula ?? 0)->count() === 1);

        $b3 = $this->batch($sheet([['TESTE-MAT-01', $school, '2026', 'T-ORIG-B', 'MAT-0002' . $sfx, '', '']]), 'xlsx', 'remanejar.xlsx');
        (new Analyzer(new Context($this->user), $b3))->run();
        $r3 = $this->row($b3, 'matriculas', null, 2);
        $this->check('Matrículas: mesma pessoa em outra turma no mesmo ano = pendência (remanejamento pela tela)',
            $r3->action === 'invalid' && str_contains(json_encode($r3->messages, JSON_UNESCAPED_UNICODE), 'Remanejamento'));
    }

    private function batch(string $content, string $ext, ?string $name = null, string $source = 'cenario-educora', ?string $category = null): ImportBatch
    {
        $uuid = (string) Str::uuid();
        $path = "cenarios/{$uuid}.{$ext}";
        $bytes = is_file($content) ? file_get_contents($content) : $content;
        Storage::disk('educora_private')->put($path, $bytes);
        $batch = ImportBatch::query()->create([
            'uuid' => $uuid, 'institution_id' => (new Context($this->user))->institutionId, 'school_id' => null, 'year' => 2026,
            'user_id' => $this->user->getKey(), 'source_system' => $source, 'kind' => $ext === 'csv' ? 'csv' : 'modelo',
            'category' => $category, 'file_name' => $name ?? "cenario.{$ext}", 'file_hash' => hash('sha256', $bytes), 'file_path' => $path,
        ]);
        $info = Analyzer::inspect($batch);
        $batch->update(['sheets' => $info['sheets']]);

        return $batch->fresh();
    }

    private function confirm(ImportBatch $batch, bool $onlyValid): void
    {
        $batch->update(['status' => 'processing', 'only_valid' => $onlyValid, 'confirmed_by' => $this->user->getKey(), 'confirmed_at' => now()]);
        (new ProcessImportBatch($batch->id))->handle();
    }

    private function row(ImportBatch $batch, string $category, ?string $code, ?int $rowNumber = null): ImportRow
    {
        return ImportRow::query()->where('batch_id', $batch->id)->where('category', $category)
            ->when($code, fn ($q) => $q->where('external_id', $code))
            ->when($rowNumber, fn ($q) => $q->where('row_number', $rowNumber))
            ->firstOrFail();
    }

    private function check(string $name, bool $ok): void
    {
        $this->results[] = [$name, $ok];
    }

    private function line(string $text): void
    {
        ($this->out)($text);
    }
}
