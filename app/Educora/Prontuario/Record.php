<?php

namespace App\Educora\Prontuario;

use App\Educora\Import\Context;
use App\Educora\Secretaria\Sources;
use Illuminate\Support\Facades\DB;

/**
 * Prontuário escolar: reúne o que já existe no i-Educar (cadastro, matrículas, enturmações,
 * notas e faltas sincronizadas do diário), o Assistente de Secretaria (documentos, convocações,
 * atendimentos) e a Educora (acompanhamento pedagógico, apuração). Cada aba respeita o perfil:
 *  - secretaria/escola: abas gerais da escola atual do aluno;
 *  - restrito (apuração): também notas reservadas, anexos e ocorrências;
 *  - professor com vínculo ativo na turma: somente orientações pedagógicas.
 */
class Record
{
    public string $role = 'none';

    public function __construct(private Context $ctx, private int $userId, private bool $prontuarioPerm, private bool $restrictedPerm)
    {
    }

    /** Matrícula mais recente (para escola/turma atuais). */
    public static function current(int $studentPersonId): ?object
    {
        return DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->leftJoin('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->where('a.ref_idpes', $studentPersonId)->where('m.ativo', 1)
            ->orderByDesc('m.ano')->orderByDesc('m.cod_matricula')
            ->first(['m.cod_matricula', 'm.ref_ref_cod_escola as school_id', 'm.ano', 'mt.ref_cod_turma as turma_id']);
    }

    /** Define o papel do usuário diante deste aluno. */
    public function resolveRole(int $studentPersonId): string
    {
        $cur = self::current($studentPersonId);
        if ($cur && $this->prontuarioPerm && in_array((int) $cur->school_id, $this->ctx->allowedSchoolIds, true)) {
            return $this->role = $this->restrictedPerm ? 'restricted' : 'school';
        }
        if ($cur && $cur->turma_id && self::teachesClass($this->userId, (int) $cur->turma_id)) {
            return $this->role = 'teacher';
        }

        return $this->role = 'none';
    }

    public static function teachesClass(int $personId, int $turmaId): bool
    {
        return DB::table('modules.professor_turma')->where('servidor_id', $personId)->where('turma_id', $turmaId)
            ->where(fn ($q) => $q->whereNull('data_fim')->orWhere('data_fim', '>=', now()->toDateString()))->exists();
    }

    public function build(int $studentPersonId): array
    {
        $role = $this->resolveRole($studentPersonId);
        if ($role === 'none') {
            abort(403, 'Você não tem acesso ao prontuário deste aluno.');
        }
        $cur = self::current($studentPersonId);
        $student = $cur ? Sources::student((int) $cur->cod_matricula) : null;
        $tabs = ['acompanhamento' => $this->pedagogical($studentPersonId, (int) $cur->school_id)];
        if ($role === 'teacher') {
            return ['role' => $role, 'student' => $student, 'tabs' => $tabs];
        }

        $tabs = [
            'identificacao' => $this->identification($studentPersonId),
            'trajetoria' => $this->trajectory($studentPersonId),
            'academica' => $this->academic($studentPersonId),
            'acompanhamento' => $tabs['acompanhamento'],
            'familia' => $this->family($studentPersonId),
            'documentos' => $this->documents($studentPersonId),
            'ocorrencias' => (new Cases($this->ctx, $this->userId, $this->restrictedPerm))->summaryForStudent($studentPersonId),
            'entrada_saida' => $this->gate($studentPersonId),
        ];
        $tabs['linha_do_tempo'] = $this->timeline($tabs);

        return ['role' => $role, 'student' => $student, 'tabs' => $tabs, 'updated_at' => now()];
    }

    /** Portaria: movimentações nas escolas do usuário (não marca presença/falta em aula). */
    private function gate(int $pid): array
    {
        $from = request()->query('desde') ? date('Y-m-d', strtotime((string) request()->query('desde'))) : now()->subDays(30)->toDateString();

        return DB::table('educora_gate_events')->where('student_person_id', $pid)->where('institution_id', $this->ctx->institutionId)
            ->whereIn('school_id', $this->ctx->allowedSchoolIds ?: [0])->where('occurred_at', '>=', $from)
            ->orderByDesc('occurred_at')->limit(200)->get(['kind', 'occurred_at', 'method', 'status', 'school_id', 'release'])->all();
    }

    private function identification(int $pid): array
    {
        $p = DB::table('cadastro.pessoa as p')->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')->where('p.idpes', $pid)
            ->first(['p.nome', 'f.nome_social', 'f.data_nasc', 'f.sexo', 'f.idpes_mae', 'f.idpes_pai', 'f.idpes_responsavel', 'p.data_rev', 'p.data_cad']);
        $guardians = [];
        foreach (['idpes_mae' => 'Mãe', 'idpes_pai' => 'Pai', 'idpes_responsavel' => 'Responsável'] as $col => $label) {
            if ($p?->{$col}) {
                $g = DB::table('cadastro.pessoa')->where('idpes', $p->{$col})->value('nome');
                $phone = DB::table('cadastro.fone_pessoa')->where('idpes', $p->{$col})->orderBy('tipo')->first(['ddd', 'fone']);
                $guardians[] = ['vinculo' => $label, 'nome' => trim((string) $g), 'contato' => $phone ? "({$phone->ddd}) {$phone->fone}" : null,
                    // O i-Educar não distingue contato de emergência de autorizado a receber documentos:
                    'recebe_documentos' => 'responsável legal cadastrado', 'emergencia' => 'não informado no cadastro'];
            }
        }
        $authorizations = DB::table('educora_documents')->where('template_key', 'autorizacao')->where('status', 'issued')
            ->whereIn('subject_id', $this->registrationIds($pid))->get(['uuid', 'response_status', 'fields', 'issued_at']);

        return ['nome' => trim((string) ($p?->nome_social ?: $p?->nome)), 'nome_civil' => trim((string) $p?->nome), 'nascimento' => $p?->data_nasc,
            'responsaveis' => $guardians, 'autorizacoes' => $authorizations, 'atualizado_em' => $p?->data_rev ?? $p?->data_cad];
    }

    private function registrationIds(int $pid): array
    {
        return DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->where('a.ref_idpes', $pid)->pluck('m.cod_matricula')->map(fn ($v) => (int) $v)->all();
    }

    /** Matrículas por ano, enturmações (inclusive encerradas), transferências e remanejamentos. */
    private function trajectory(int $pid): array
    {
        $regs = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->leftJoin('pmieducar.serie as s', 's.cod_serie', '=', 'm.ref_ref_cod_serie')
            ->where('a.ref_idpes', $pid)->orderByDesc('m.ano')
            ->get(['m.cod_matricula', 'm.ano', 'm.ref_ref_cod_escola', 'm.aprovado', 'm.data_matricula', 'm.data_cancel', 'm.ativo', 's.nm_serie']);
        $out = [];
        foreach ($regs as $r) {
            $moves = DB::table('pmieducar.matricula_turma as mt')->join('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
                ->where('mt.ref_cod_matricula', $r->cod_matricula)->orderBy('mt.sequencial')
                ->get(['t.nm_turma', 'mt.data_enturmacao', 'mt.data_exclusao', 'mt.ativo', 'mt.transferido', 'mt.remanejado', 'mt.abandono']);
            $out[] = ['ano' => $r->ano, 'escola_id' => (int) $r->ref_ref_cod_escola, 'escola' => $this->ctx->schoolName((int) $r->ref_ref_cod_escola),
                'serie' => $r->nm_serie, 'situacao' => Sources::SITUATIONS[(int) $r->aprovado] ?? '—', 'data_matricula' => $r->data_matricula,
                'encerramento' => $r->data_cancel, 'turmas' => $moves->all()];
        }

        return $out;
    }

    /** Notas e faltas do i-Educar. Sem lançamentos: "dados pendentes de atualização" (nunca zero). */
    private function academic(int $pid): array
    {
        $regs = $this->registrationIds($pid);
        $grades = DB::table('modules.nota_aluno as na')->join('modules.nota_componente_curricular as n', 'n.nota_aluno_id', '=', 'na.id')
            ->join('modules.componente_curricular as cc', 'cc.id', '=', 'n.componente_curricular_id')
            ->whereIn('na.matricula_id', $regs ?: [0])->orderBy('cc.nome')->orderBy('n.etapa')
            ->get(['na.matricula_id', 'cc.nome', 'n.etapa', 'n.nota_arredondada', 'n.nota_recuperacao']);
        $absences = DB::table('modules.falta_aluno as fa')->join('modules.falta_geral as fg', 'fg.falta_aluno_id', '=', 'fa.id')
            ->whereIn('fa.matricula_id', $regs ?: [0])->orderBy('fg.etapa')->get(['fa.matricula_id', 'fg.etapa', 'fg.quantidade']);
        return [
            'origem' => 'i-Educar (lançamentos do i-Diário recebidos pela integração)',
            'pendente' => $grades->isEmpty() && $absences->isEmpty(),
            'mensagem' => 'Dados pendentes de atualização: ainda não há notas ou frequência lançadas/recebidas para este aluno. Isso não significa nota zero nem ausência.',
            'notas' => $grades->all(),
            'faltas' => $absences->all(),
        ];
    }

    private function pedagogical(int $pid, int $schoolId): array
    {
        $rows = DB::table('educora_pedagogical_notes')->where('student_person_id', $pid)->where('institution_id', $this->ctx->institutionId)
            // Professor: só a escola atual do aluno. Escola/restrito: só as escolas do próprio usuário.
            ->when($this->role === 'teacher', fn ($q) => $q->where('school_id', $schoolId), fn ($q) => $q->whereIn('school_id', $this->ctx->allowedSchoolIds ?: [0]))
            ->orderByDesc('created_at')->get();

        return $rows->map(function ($r) {
            $item = ['id' => $r->id, 'tipo' => $r->kind, 'titulo' => $r->title, 'orientacao' => $r->guidance, 'responsavel' => $r->responsible,
                'prazo' => $r->due_date, 'situacao' => $r->status, 'concluido_em' => $r->concluded_at, 'criado_em' => $r->created_at];
            if ($this->role === 'restricted') {
                $item['reservado'] = $r->restricted_notes;
                $item['tem_anexo'] = (bool) $r->attachment_path;
            }

            return $item;
        })->all();
    }

    /** Convocação enviada ≠ atendimento realizado. */
    private function family(int $pid): array
    {
        return DB::table('educora_documents')->whereIn('subject_id', $this->registrationIds($pid) ?: [0])
            ->whereIn('template_key', ['convocacao', 'ficha_atendimento', 'autorizacao'])->where('restricted', false)
            ->whereIn('school_id', $this->ctx->allowedSchoolIds ?: [0])
            ->orderByDesc('created_at')->get(['uuid', 'template_key', 'status', 'response_status', 'issued_at', 'created_at'])
            ->map(fn ($d) => (object) ['uuid' => $d->uuid, 'tipo' => match ($d->template_key) {
                'convocacao' => 'Convocação enviada', 'ficha_atendimento' => 'Atendimento realizado', default => 'Autorização',
            }, 'status' => $d->status, 'resposta' => $d->response_status, 'data' => $d->issued_at ?? $d->created_at])->all();
    }

    private function documents(int $pid): array
    {
        return DB::table('educora_documents')->whereIn('subject_id', $this->registrationIds($pid) ?: [0])->where('restricted', false)
            ->whereIn('school_id', $this->ctx->allowedSchoolIds ?: [0])
            ->orderByDesc('created_at')->get(['uuid', 'template_key', 'status', 'number', 'number_year', 'issued_at', 'cancel_reason', 'replaced_by_id'])->all();
    }

    /** Eventos autorizados em ordem cronológica, inclusive conquistas e apoios (sem rótulos de comportamento). */
    private function timeline(array $tabs): array
    {
        $events = [];
        foreach ($tabs['trajetoria'] as $t) {
            $events[] = ['data' => $t['data_matricula'], 'ano' => $t['ano'], 'tipo' => 'trajetoria', 'texto' => "Matrícula {$t['ano']} — {$t['escola']}" . ($t['serie'] ? " ({$t['serie']})" : '')];
            foreach ($t['turmas'] as $m) {
                $events[] = ['data' => $m->data_enturmacao, 'ano' => $t['ano'], 'tipo' => 'trajetoria', 'texto' => 'Enturmação: ' . trim($m->nm_turma) . ($m->transferido ? ' (transferido)' : '') . ($m->remanejado ? ' (remanejado)' : '')];
            }
        }
        foreach ($tabs['acompanhamento'] as $a) {
            $events[] = ['data' => $a['concluido_em'] ?? substr((string) $a['criado_em'], 0, 10), 'ano' => (int) substr((string) ($a['concluido_em'] ?? $a['criado_em']), 0, 4),
                'tipo' => in_array($a['tipo'], ['conquista'], true) ? 'conquista' : 'apoio', 'texto' => ($a['situacao'] === 'concluido' ? 'Acompanhamento concluído: ' : 'Apoio: ') . $a['titulo']];
        }
        foreach ($tabs['documentos'] as $d) {
            if ($d->issued_at) {
                $events[] = ['data' => substr((string) $d->issued_at, 0, 10), 'ano' => (int) substr((string) $d->issued_at, 0, 4), 'tipo' => 'documento', 'texto' => 'Documento emitido: ' . $d->template_key];
            }
        }
        foreach ($tabs['ocorrencias'] as $o) {
            if ($o->status === 'encerrado' || $o->status === 'arquivado') {
                $events[] = ['data' => $o->date, 'ano' => (int) substr($o->date, 0, 4), 'tipo' => 'ocorrencia', 'texto' => 'Registro escolar encerrado' . ($o->outcome ? ': ' . $o->outcome : '')];
            }
        }
        usort($events, fn ($a, $b) => strcmp((string) $b['data'], (string) $a['data']));

        return $events;
    }
}
