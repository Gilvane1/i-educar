<?php

namespace App\Educora\Prontuario;

use App\Educora\Import\Context;
use App\Educora\Secretaria\Sources;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Apuração de ocorrências. Regras: o fato é registrado uma vez; cada estudante tem participação,
 * comunicação, manifestação e decisão próprias; abrir registro não atribui responsabilidade;
 * decisão é sempre humana; ciência não é concordância; mudança de escola não dá acesso aos autos
 * (o acesso segue a escola de origem do caso). A IA não decide nem recomenda nada aqui.
 */
class Cases
{
    public const OUTCOMES = [
        'fato_nao_confirmado' => 'Fato não confirmado',
        'sem_atribuicao' => 'Sem atribuição de responsabilidade',
        'arquivamento' => 'Arquivamento',
        'identificacao_incorreta' => 'Identificação incorreta (estudante não envolvido)',
        'medida_regimento' => 'Medida prevista no regimento (descrita pela autoridade)',
        'acompanhamento_pedagogico' => 'Acompanhamento pedagógico',
    ];

    public const TRIAGE = [
        'solicitar_informacoes' => 'Solicitar informações',
        'corrigir_identificacao' => 'Corrigir erro de identificação',
        'acompanhamento_pedagogico' => 'Realizar acompanhamento pedagógico',
        'arquivar' => 'Arquivar com justificativa',
        'apuracao_formal' => 'Propor apuração formal',
    ];

    public function __construct(private Context $ctx, private int $userId, private bool $allowed)
    {
    }

    // ------------------------------------------------------------------ acesso

    public function canAccess(object $case): bool
    {
        return $this->allowed
            && (int) $case->institution_id === $this->ctx->institutionId
            && in_array((int) $case->school_id, $this->ctx->allowedSchoolIds, true);
    }

    public function find(string $uuid, string $action = 'consultou'): object
    {
        $case = DB::table('educora_cases')->where('uuid', $uuid)->first();
        if (!$case || !$this->canAccess($case)) {
            abort(404);
        }
        $this->log((int) $case->id, $action);

        return $case;
    }

    public function log(int $caseId, string $action, ?string $detail = null): void
    {
        DB::table('educora_case_access_log')->insert(['case_id' => $caseId, 'user_id' => $this->userId, 'action' => $action, 'detail' => $detail ? mb_substr($detail, 0, 255) : null, 'created_at' => now()]);
    }

    public static function settings(int $institutionId): ?object
    {
        return DB::table('educora_case_settings')->where('institution_id', $institutionId)->first();
    }

    // ------------------------------------------------------------------ 1. registro inicial

    public function register(int $schoolId, array $data, array $registrationIds): object
    {
        if (!$this->allowed || !in_array($schoolId, $this->ctx->allowedSchoolIds, true)) {
            throw new RuntimeException('Sem permissão para registrar ocorrência nesta escola.');
        }
        if (empty($data['description']) || empty($data['fact_date'])) {
            throw new RuntimeException('Informe data e descrição objetiva.');
        }
        $id = DB::table('educora_cases')->insertGetId([
            'uuid' => (string) Str::uuid(), 'institution_id' => $this->ctx->institutionId, 'school_id' => $schoolId, 'status' => 'registro',
            'fact_date' => $data['fact_date'], 'fact_time' => $data['fact_time'] ?? null, 'place' => $data['place'] ?? null,
            'description' => $data['description'], 'observed_facts' => $data['observed_facts'] ?? null,
            'third_party_reports' => $data['third_party_reports'] ?? null, 'unconfirmed_info' => $data['unconfirmed_info'] ?? null,
            'registered_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (array_unique($registrationIds) as $regId) {
            $student = Sources::student((int) $regId);
            if (!$student || $student['school_id'] !== $schoolId) {
                throw new RuntimeException('Estudante sem matrícula ativa nesta escola.');
            }
            DB::table('educora_case_participants')->insert(['case_id' => $id, 'registration_id' => (int) $regId, 'student_person_id' => $student['person_id'], 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->log($id, 'registrou');

        return DB::table('educora_cases')->find($id);
    }

    /** Correção com histórico (valor anterior preservado como registro interno). */
    public function correct(object $case, string $field, string $value, string $reason): void
    {
        if (!in_array($field, ['description', 'observed_facts', 'third_party_reports', 'unconfirmed_info', 'place'], true)) {
            throw new RuntimeException('Campo não corrigível.');
        }
        $this->addRecord($case, null, 'correcao', 'correção de ' . $field, "Antes: {$case->{$field}}\nMotivo: {$reason}", 'interno');
        DB::table('educora_cases')->where('id', $case->id)->update([$field => $value, 'updated_at' => now()]);
        $this->log((int) $case->id, 'alterou', $field);
    }

    // ------------------------------------------------------------------ 2. triagem

    public function triage(object $case, string $decision, string $justification, ?int $participantId = null): void
    {
        if (!isset(self::TRIAGE[$decision])) {
            throw new RuntimeException('Decisão de triagem inválida.');
        }
        if (mb_strlen(trim($justification)) < 5) {
            throw new RuntimeException('Registre quem analisou e por quê (justificativa).');
        }
        $status = match ($decision) {
            'arquivar' => 'arquivado', 'apuracao_formal' => 'apuracao', default => 'triagem',
        };
        if ($decision === 'corrigir_identificacao' && $participantId) {
            $this->decide($case, $participantId, 'identificacao_incorreta', $justification, 'Triagem: erro de identificação', null, null);
        }
        DB::table('educora_cases')->where('id', $case->id)->update([
            'triage' => json_encode(['decisao' => $decision, 'justificativa' => $justification, 'por' => $this->userId, 'em' => now()->toDateTimeString()], JSON_UNESCAPED_UNICODE),
            'status' => $status, 'closed_at' => $status === 'arquivado' ? now() : null, 'updated_at' => now(),
        ]);
        $this->log((int) $case->id, 'triagem', $decision);
    }

    /** Proteção imediata conforme protocolo da rede, sem esperar o fim da apuração. */
    public function protection(object $case, string $referral): void
    {
        $protocol = self::settings($this->ctx->institutionId)?->protection_protocol;
        DB::table('educora_cases')->where('id', $case->id)->update([
            'protection' => json_encode(['encaminhamento' => $referral, 'protocolo_rede' => $protocol ?: 'protocolo da rede não configurado', 'por' => $this->userId, 'em' => now()->toDateTimeString()], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $this->log((int) $case->id, 'proteção imediata');
    }

    // ------------------------------------------------------------------ 3. abertura formal

    public function openFormal(object $case, array $data): object
    {
        $s = self::settings($this->ctx->institutionId);
        if (!$s || !$s->procedure_name || !$s->regulation || !$s->statement_days) {
            throw new RuntimeException('Rito não configurado pela rede: informe em "Configuração do rito" o nome oficial do procedimento, a norma/regimento e o prazo de manifestação. O registro e o acompanhamento continuam disponíveis.');
        }
        foreach (['objeto', 'autoridade', 'designados'] as $f) {
            if (empty($data[$f])) {
                throw new RuntimeException("Informe {$f} da apuração.");
            }
        }
        DB::statement('INSERT INTO educora_doc_sequences (institution_id, school_id, template_key, year, last_number) VALUES (?, ?, ?, ?, 0) ON CONFLICT (institution_id, school_id, template_key, year) DO NOTHING',
            [$this->ctx->institutionId, (int) $case->school_id, 'apuracao', (int) date('Y')]);
        $n = DB::selectOne('UPDATE educora_doc_sequences SET last_number = last_number + 1 WHERE institution_id = ? AND school_id = ? AND template_key = ? AND year = ? RETURNING last_number',
            [$this->ctx->institutionId, (int) $case->school_id, 'apuracao', (int) date('Y')])->last_number;
        DB::table('educora_cases')->where('id', $case->id)->update([
            'protocol_number' => $n, 'protocol_year' => (int) date('Y'), 'status' => 'apuracao',
            'formal' => json_encode($data + ['procedimento' => $s->procedure_name, 'norma' => $s->regulation, 'versao_regimento' => $s->regulation_version, 'prazo_manifestacao_dias' => $s->statement_days], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $this->log((int) $case->id, 'abriu apuração formal', "protocolo {$n}");

        return DB::table('educora_cases')->find($case->id);
    }

    // ------------------------------------------------------------------ 4/5. comunicação, instrução e vista

    public function addRecord(object $case, ?int $participantId, string $kind, ?string $origin, ?string $content, string $visibility = 'interno'): void
    {
        DB::table('educora_case_records')->insert([
            'case_id' => $case->id, 'participant_id' => $participantId, 'kind' => $kind, 'origin' => $origin ? mb_substr($origin, 0, 120) : null,
            'content' => $content, 'visibility' => in_array($visibility, ['interno', 'envolvido'], true) ? $visibility : 'interno',
            'author_id' => $this->userId, 'created_at' => now(),
        ]);
        $this->log((int) $case->id, 'alterou', 'registro: ' . $kind);
    }

    /** Comunicação individual (estudante e responsável) em linguagem clara. */
    public function communication(object $case, int $participantId): string
    {
        $p = $this->participant($case, $participantId);
        $student = Sources::student((int) $p->registration_id);
        $s = self::settings($this->ctx->institutionId);
        $days = $s?->statement_days ? "{$s->statement_days} dias" : 'o prazo informado pela escola';
        $text = "Prezado(a) responsável por {$student['nome_aluno']},\n\nA escola está analisando um fato ocorrido em " . date('d/m/Y', strtotime($case->fact_date))
            . " que envolve o(a) estudante. Fato em análise: " . $this->redact($case, $participantId, $case->description)
            . "\n\nVocês podem apresentar a versão do(a) estudante, a manifestação da família e documentos em até {$days}, na secretaria da escola."
            . "\nReceber esta comunicação (ciência) não significa concordar nem admitir o fato.";
        $this->addRecord($case, $participantId, 'comunicacao_enviada', 'escola', $text, 'envolvido');

        return $text;
    }

    /** Vista/cópia para um envolvido: só o que lhe diz respeito, com dados de terceiros ocultos. */
    public function participantCopy(object $case, int $participantId): array
    {
        $p = $this->participant($case, $participantId);
        $records = DB::table('educora_case_records')->where('case_id', $case->id)->where('visibility', 'envolvido')
            ->where(fn ($q) => $q->whereNull('participant_id')->orWhere('participant_id', $participantId))->orderBy('id')->get();
        $this->log((int) $case->id, 'exportou', 'vista do participante ' . $participantId);

        return [
            'descricao' => $this->redact($case, $participantId, $case->description),
            'registros' => $records->map(fn ($r) => ['tipo' => $r->kind, 'data' => $r->created_at, 'texto' => $this->redact($case, $participantId, (string) $r->content)])->all(),
            'decisao' => $p->decision ? json_decode($p->decision, true) : null,
        ];
    }

    /** Oculta nomes dos demais estudantes do caso. */
    public function redact(object $case, int $participantId, string $text): string
    {
        $others = DB::table('educora_case_participants as cp')->join('cadastro.pessoa as p', 'p.idpes', '=', 'cp.student_person_id')
            ->where('cp.case_id', $case->id)->where('cp.id', '!=', $participantId)->pluck('p.nome');
        foreach ($others as $name) {
            $name = trim($name);
            $text = str_ireplace($name, '[outro estudante]', $text);
            $first = explode(' ', $name)[0];
            if (mb_strlen($first) >= 3) {
                $text = preg_replace('/\b' . preg_quote($first, '/') . '\b/iu', '[outro estudante]', $text);
            }
        }

        return $text;
    }

    // ------------------------------------------------------------------ 6/7. decisão humana, revisão, encerramento

    public function decide(object $case, int $participantId, string $outcome, string $justification, ?string $factsConsidered, ?string $statementsAnalyzed, ?string $localBasis): void
    {
        if (!isset(self::OUTCOMES[$outcome])) {
            throw new RuntimeException('Desfecho inválido.');
        }
        if (mb_strlen(trim($justification)) < 5) {
            throw new RuntimeException('A decisão precisa de justificativa registrada pela autoridade.');
        }
        $p = $this->participant($case, $participantId);
        $history = json_decode($p->decision_history ?? '[]', true) ?: [];
        if ($p->decision) {
            $history[] = json_decode($p->decision, true) + ['substituida_em' => now()->toDateTimeString(), 'substituida_por' => $this->userId];
        }
        $decision = ['desfecho' => $outcome, 'rotulo' => self::OUTCOMES[$outcome], 'justificativa' => $justification,
            'fatos_considerados' => $factsConsidered, 'manifestacoes_analisadas' => $statementsAnalyzed, 'fundamento_local' => $localBasis,
            'decidido_por' => $this->userId, 'em' => now()->toDateTimeString()];
        DB::table('educora_case_participants')->where('id', $participantId)->update([
            'decision' => json_encode($decision, JSON_UNESCAPED_UNICODE),
            'decision_history' => json_encode($history, JSON_UNESCAPED_UNICODE),
            'participation' => $outcome === 'identificacao_incorreta' ? 'identificacao_incorreta' : $p->participation,
            'updated_at' => now(),
        ]);
        DB::table('educora_cases')->where('id', $case->id)->whereNotIn('status', ['encerrado', 'arquivado'])->update(['status' => 'decisao', 'updated_at' => now()]);
        $this->log((int) $case->id, $p->decision ? 'revisou decisão' : 'decidiu', 'participante ' . $participantId);
    }

    public function appeal(object $case, int $participantId, string $text, ?string $result = null): void
    {
        $s = self::settings($this->ctx->institutionId);
        if (!$s?->appeal_allowed) {
            throw new RuntimeException('A rede não configurou pedido de reconsideração/recurso.');
        }
        $p = $this->participant($case, $participantId);
        $appeal = json_decode($p->appeal ?? '{}', true) ?: [];
        $appeal[] = ['pedido' => $text, 'prazo_dias' => $s->appeal_days, 'autoridade_revisora' => $s->review_authority, 'resultado' => $result, 'em' => now()->toDateTimeString()];
        DB::table('educora_case_participants')->where('id', $participantId)->update(['appeal' => json_encode($appeal, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->log((int) $case->id, 'alterou', 'recurso');
    }

    public function close(object $case, ?string $followup = null): void
    {
        DB::table('educora_cases')->where('id', $case->id)->update(['status' => 'encerrado', 'closed_at' => now(), 'updated_at' => now()]);
        if ($followup) {
            $this->addRecord($case, null, 'nota_interna', 'acompanhamento pós-decisão', $followup, 'interno');
        }
        $this->log((int) $case->id, 'encerrou');
    }

    private function participant(object $case, int $participantId): object
    {
        $p = DB::table('educora_case_participants')->where('case_id', $case->id)->where('id', $participantId)->first();
        if (!$p) {
            throw new RuntimeException('Estudante não participa deste registro.');
        }

        return $p;
    }

    /** Situação vigente para o prontuário (sem relatos, anexos ou terceiros). */
    public function summaryForStudent(int $studentPersonId): array
    {
        if (!$this->allowed) {
            return [];
        }

        return DB::table('educora_case_participants as cp')->join('educora_cases as c', 'c.id', '=', 'cp.case_id')
            ->where('cp.student_person_id', $studentPersonId)->where('c.institution_id', $this->ctx->institutionId)
            ->whereIn('c.school_id', $this->ctx->allowedSchoolIds ?: [0])
            ->orderByDesc('c.fact_date')->get(['c.uuid', 'c.status', 'c.fact_date', 'c.protocol_number', 'c.protocol_year', 'cp.participation', 'cp.decision'])
            ->map(function ($r) {
                $d = $r->decision ? json_decode($r->decision, true) : null;

                return (object) ['uuid' => $r->uuid, 'status' => $r->status, 'date' => $r->fact_date, 'protocol' => $r->protocol_number ? $r->protocol_number . '/' . $r->protocol_year : null,
                    'outcome' => $d['rotulo'] ?? null, 'incorrect' => $r->participation === 'identificacao_incorreta'];
            })->all();
    }
}
