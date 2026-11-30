<?php

namespace App\Educora\Prontuario;

use App\Educora\Import\Context;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Cenários de aceitação A–F do Prontuário e da Apuração. Transação desfeita no final. */
class Scenarios
{
    private array $results = [];

    public function __construct(private $out)
    {
    }

    public function run(): bool
    {
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')
            ->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        $user = User::query()->findOrFail($adminId);
        DB::beginTransaction();
        try {
            $this->scenarios($user);
        } catch (\Throwable $e) {
            $this->check('Execução sem erro inesperado: ' . class_basename($e) . ': ' . Str::limit($e->getMessage(), 400), false);
        } finally {
            DB::rollBack();
        }
        ($this->out)('');
        ($this->out)('CENÁRIOS — Prontuário e Apuração (dados fictícios, transação desfeita)');
        ($this->out)(str_repeat('-', 72));
        foreach ($this->results as [$n, $ok]) {
            ($this->out)(($ok ? '[OK]    ' : '[FALHA] ') . $n);
        }
        $passed = count(array_filter($this->results, fn ($r) => $r[1]));
        ($this->out)(str_repeat('-', 72));
        ($this->out)("{$passed} de " . count($this->results) . ' cenários aprovados');

        return $passed === count($this->results);
    }

    private function denied(callable $fn): bool
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return in_array($e->getStatusCode(), [403, 404], true);
        }

        return false;
    }

    private function scenarios(User $user): void
    {
        $ctx = new Context($user);
        $uid = (int) $user->getKey();
        $cases = new Cases($ctx, $uid, true);

        // Dois alunos da mesma escola e turma.
        $regs = DB::table('pmieducar.matricula as m')->join('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_idpes')
            ->where('m.ativo', 1)->orderBy('mt.ref_cod_turma')->orderBy('m.cod_matricula')->limit(2)
            ->get(['m.cod_matricula', 'm.ref_ref_cod_escola as school', 'mt.ref_cod_turma as turma', 'a.ref_idpes as person', 'p.nome']);
        [$A, $B] = [$regs[0], $regs[1]];

        // Rito ainda não configurado: abertura formal fica pendente, registro funciona.
        $case = $cases->register((int) $A->school, ['fact_date' => '2026-11-20', 'fact_time' => '10:00', 'place' => 'Pátio',
            'description' => "Desentendimento no intervalo envolvendo {$A->nome} e {$B->nome}.", 'observed_facts' => 'Discussão verbal.',
            'third_party_reports' => 'Colega relatou empurrão (não confirmado).'], [$A->cod_matricula, $B->cod_matricula]);
        $pending = false;
        try {
            $cases->openFormal($case, ['objeto' => 'x', 'autoridade' => 'Direção', 'designados' => 'Coordenação']);
        } catch (\RuntimeException $e) {
            $pending = str_contains($e->getMessage(), 'Rito não configurado');
        }
        $this->check('Rito não configurado: abertura formal pendente, registro disponível', $pending && $case->status === 'registro');

        // E. triagem durante indisponibilidade do diário
        $cases->triage($case, 'apuracao_formal', 'Direção analisou o relato e propôs apuração (cenário).');
        $rec = new Record($ctx, $uid, true, true);
        $dataA = $rec->build((int) $A->person);
        $this->check('E. Triagem funciona sem o i-Diário', DB::table('educora_cases')->where('id', $case->id)->value('status') === 'apuracao');
        $this->check('E. Área acadêmica mostra "pendentes de atualização" (nunca zero)', $dataA['tabs']['academica']['pendente'] && str_contains($dataA['tabs']['academica']['mensagem'], 'pendentes de atualização'));

        DB::table('educora_case_settings')->insert(['institution_id' => $ctx->institutionId, 'procedure_name' => 'Procedimento de apuração (fictício)',
            'regulation' => 'Regimento escolar fictício', 'regulation_version' => 'v1-teste', 'statement_days' => 5, 'appeal_allowed' => true, 'appeal_days' => 5,
            'review_authority' => 'Secretaria (fictícia)', 'created_at' => now(), 'updated_at' => now()]);
        $case = $cases->openFormal(DB::table('educora_cases')->find($case->id), ['objeto' => 'Desentendimento no intervalo', 'autoridade' => 'Direção', 'designados' => 'Coordenação']);
        $this->check('Abertura formal com protocolo após configuração do rito', $case->protocol_number >= 1);

        $pA = (int) DB::table('educora_case_participants')->where('case_id', $case->id)->where('registration_id', $A->cod_matricula)->value('id');
        $pB = (int) DB::table('educora_case_participants')->where('case_id', $case->id)->where('registration_id', $B->cod_matricula)->value('id');

        // C. A apresenta versão; B identificado por engano
        $cases->addRecord($case, $pA, 'versao_estudante', 'estudante A', 'Minha versão: foi um mal-entendido.', 'envolvido');
        $cases->decide($case, $pB, 'identificacao_incorreta', 'Testemunhas confirmam que B não participou (cenário).', 'Relatos de 2 professores', null, null);
        $comB = $cases->communication($case, $pB);
        $copyA = $cases->participantCopy($case, $pA);
        $copyB = $cases->participantCopy($case, $pB);
        $firstA = explode(' ', trim($A->nome))[0];
        $firstB = explode(' ', trim($B->nome))[0];
        $this->check('C. Via da família de A não expõe B', !str_contains(json_encode($copyA, JSON_UNESCAPED_UNICODE), $firstB));
        $this->check('C. Via da família de B não expõe A nem a versão de A', !str_contains(json_encode($copyB, JSON_UNESCAPED_UNICODE), $firstA) && !str_contains(json_encode($copyB, JSON_UNESCAPED_UNICODE), 'mal-entendido'));
        $this->check('C. Família de B recebe a comunicação pertinente', str_contains($comB, 'ciência') && !str_contains($comB, $firstA));
        $sumB = $cases->summaryForStudent((int) $B->person);
        $this->check('C. Prontuário de B não apresenta advertência (identificação incorreta)', $sumB && $sumB[0]->incorrect && !str_contains((string) $sumB[0]->outcome, 'Medida'));

        // D. ciência + discordância
        $cases->addRecord($case, $pA, 'ciencia', 'responsável por A', 'Recebi a comunicação.', 'envolvido');
        $cases->addRecord($case, $pA, 'manifestacao_familia', 'responsável por A', 'Discordamos do relato.', 'envolvido');
        $kinds = DB::table('educora_case_records')->where('case_id', $case->id)->where('participant_id', $pA)->pluck('kind')->all();
        $this->check('D. Ciência e discordância preservadas como registros distintos', in_array('ciencia', $kinds, true) && in_array('manifestacao_familia', $kinds, true));
        $this->check('D. Ciência não vira concordância nem admissão', !DB::table('educora_case_records')->where('case_id', $case->id)->whereIn('kind', ['concordancia', 'admissao'])->exists()
            && DB::table('educora_case_records')->where('case_id', $case->id)->where('kind', 'ciencia')->value('content') === 'Recebi a comunicação.');

        // F. decisão revista
        $cases->decide($case, $pA, 'medida_regimento', 'Advertência verbal conforme regimento (cenário).', 'Relatos', 'Versão do estudante e família', 'Regimento fictício art. X');
        $cases->decide($case, $pA, 'sem_atribuicao', 'Revisão: provas insuficientes (cenário).', 'Relatos', 'Recurso da família', 'Regimento fictício');
        $pRow = DB::table('educora_case_participants')->find($pA);
        $sumA = $cases->summaryForStudent((int) $A->person);
        $this->check('F. Consulta mostra o resultado vigente após revisão', ($sumA[0]->outcome ?? '') === Cases::OUTCOMES['sem_atribuicao']);
        $this->check('F. Versão anterior preservada no histórico', count(json_decode($pRow->decision_history, true)) === 1);
        $noPerm = new Cases($ctx, $uid, false);
        $this->check('F. Sem permissão: histórico e autos não acessíveis', $noPerm->summaryForStudent((int) $A->person) === [] && $this->denied(fn () => $noPerm->find($case->uuid)));

        // A. extrato só com as seções escolhidas
        DB::table('educora_pedagogical_notes')->insert(['institution_id' => $ctx->institutionId, 'school_id' => (int) $A->school, 'student_person_id' => (int) $A->person,
            'kind' => 'estrategia', 'title' => 'Apoio de leitura', 'guidance' => 'Sentar próximo ao quadro; leitura compartilhada.',
            'restricted_notes' => 'RELATORIO RESERVADO DA COORDENACAO', 'attachment_path' => 'prontuario/anexo-ficticio.pdf', 'author_id' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        $full = (new Record($ctx, $uid, true, true))->build((int) $A->person);
        $extract = Extract::text($full, ['trajetoria', 'academica'], null, 'Comprovação escolar');
        $this->check('A. Extrato contém só matrícula/trajetória e vida acadêmica', str_contains($extract, 'TRAJETÓRIA ESCOLAR') && str_contains($extract, 'VIDA ACADÊMICA') && !str_contains($extract, 'IDENTIFICAÇÃO'));
        $this->check('A. Extrato não inclui ocorrências nem anexos pedagógicos restritos', !str_contains($extract, 'RELATORIO RESERVADO') && !str_contains(mb_strtolower($extract), 'ocorr') && !str_contains($extract, 'anexo'));

        // B. professor com vínculo ativo
        $teacher = DB::table('pmieducar.servidor')->where('ref_cod_instituicao', $ctx->institutionId)->value('cod_servidor');
        if (!$teacher) {
            $teacher = DB::table('cadastro.pessoa')->insertGetId(['nome' => 'Professora Fictícia Cenário', 'tipo' => 'F', 'situacao' => 'A', 'origem_gravacao' => 'M', 'operacao' => 'I', 'data_cad' => now()], 'idpes');
            DB::table('pmieducar.servidor')->insert(['cod_servidor' => $teacher, 'ref_cod_instituicao' => $ctx->institutionId, 'carga_horaria' => 0, 'ativo' => 1, 'data_cadastro' => now()]);
        }
        DB::table('modules.professor_turma')->insert(['ano' => 2026, 'instituicao_id' => $ctx->institutionId, 'turma_id' => (int) $A->turma, 'servidor_id' => (int) $teacher, 'funcao_exercida' => 1, 'updated_at' => now()]);
        $teacherRec = new Record($ctx, (int) $teacher, false, false);
        $view = $teacherRec->build((int) $A->person);
        $this->check('B. Professor da turma consulta as orientações pertinentes', $view['role'] === 'teacher' && ($view['tabs']['acompanhamento'][0]['orientacao'] ?? '') !== '');
        $this->check('B. Professor não vê relatório reservado nem outras abas', !isset($view['tabs']['acompanhamento'][0]['reservado']) && !isset($view['tabs']['ocorrencias']) && !isset($view['tabs']['identificacao']));
        $teacherCases = new Cases($ctx, (int) $teacher, false);
        $this->check('B. Abrir diretamente anexo disciplinar: acesso negado', $this->denied(fn () => $teacherCases->find($case->uuid, 'consultou anexo')));
        $this->check('B. Anexo pedagógico exige perfil restrito', $teacherRec->resolveRole((int) $A->person) !== 'restricted');

        // Mudança de escola não concede acesso aos autos anteriores
        $otherSchool = collect($ctx->allowedSchoolIds)->first(fn ($id) => $id !== (int) $A->school);
        $newSchoolCtx = new Context($user);
        $newSchoolCtx->canManageNetwork = false;
        $newSchoolCtx->allowedSchoolIds = [$otherSchool];
        $this->check('Nova escola do aluno não herda acesso aos autos anteriores', !(new Cases($newSchoolCtx, $uid, true))->canAccess(DB::table('educora_cases')->find($case->id)));
        $this->check('Trilha registra consultas, exportações e alterações', DB::table('educora_case_access_log')->where('case_id', $case->id)->whereIn('action', ['exportou', 'alterou', 'decidiu', 'revisou decisão'])->count() >= 3);
    }

    private function check(string $name, bool $ok): void
    {
        $this->results[] = [$name, $ok];
    }
}
