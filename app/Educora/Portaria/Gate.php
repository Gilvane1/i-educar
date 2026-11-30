<?php

namespace App\Educora\Portaria;

use App\Educora\Import\Context;
use App\Educora\Photos;
use App\Educora\Secretaria\Sources;
use App\Educora\WhatsApp\Config;
use App\Educora\WhatsApp\Gateway;
use App\Educora\WhatsApp\Phone;
use App\Educora\WhatsApp\WApiClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Portaria: identifica o aluno, registra entrada/saída e prepara os avisos.
 * - O modo (entrada/saída) é escolhido pelo agente; ler o mesmo QR de novo nunca inverte o modo.
 * - Leituras repetidas e dois operadores simultâneos: trava por aluno + janela de repetição.
 * - Saída só com liberação confirmada; tentativa de retirada não é saída.
 * - Avisos usam SEMPRE a hora da passagem (occurred_at), mesmo se enviados depois.
 */
class Gate
{
    public const DUPLICATE_WINDOW_SECONDS = 180;

    /** Somente para testes: cliente W-API substituto. */
    public static ?WApiClient $client = null;

    public const DEFAULT_ENTRY = "Educora | {escola}\nEntrada registrada: {nome_preferido_do_aluno} passou pela portaria em {data}, às {hora_do_evento}.";

    public const DEFAULT_EXIT = "Educora | {escola}\nSaída registrada: {nome_preferido_do_aluno} saiu da escola em {data}, às {hora_do_evento}.";

    public function __construct(private Context $ctx, private int $operatorId) {}

    public function assertSchool(int $schoolId): void
    {
        if (!in_array($schoolId, $this->ctx->allowedSchoolIds, true)) {
            throw new RuntimeException('Escola fora do seu acesso.');
        }
    }

    public static function settings(int $schoolId): object
    {
        $row = DB::table('educora_gate_settings')->where('school_id', $schoolId)->first();

        return (object) [
            'notify_entry' => (bool) ($row->notify_entry ?? false), 'notify_exit' => (bool) ($row->notify_exit ?? false),
            'entry_template' => $row?->entry_template ?: self::DEFAULT_ENTRY, 'exit_template' => $row?->exit_template ?: self::DEFAULT_EXIT,
            'time_zone' => $row?->time_zone ?: 'America/Sao_Paulo',
        ];
    }

    // ------------------------------------------------------------------ identificação

    /** Matrícula ativa do aluno nesta escola (ou null). */
    public function enrollment(int $studentPersonId, int $schoolId): ?object
    {
        return DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->where('a.ref_idpes', $studentPersonId)->where('m.ref_ref_cod_escola', $schoolId)->where('m.ativo', 1)
            ->orderByDesc('m.ano')->first(['m.cod_matricula']);
    }

    /** QR ou leitor USB: só o token aleatório. Revogado/desconhecido não revela nada. */
    public function identifyToken(string $raw, int $schoolId): array
    {
        $this->assertSchool($schoolId);
        $token = strtoupper(trim(preg_replace('/\s+/', '', $raw)));
        $card = DB::table('educora_student_cards')->where('token', $token)->where('institution_id', $this->ctx->institutionId)->first();
        if (!$card) {
            throw new RuntimeException('Carteirinha não reconhecida. Use a busca manual.');
        }
        if ($card->status !== 'active') {
            throw new RuntimeException('Carteirinha REVOGADA. Use a busca manual e encaminhe para emissão de nova via.');
        }

        return $this->studentInfo((int) $card->student_person_id, $schoolId, 'qr');
    }

    /** O aluno tem matrícula ativa em alguma escola do usuário? */
    public function ownsStudent(int $studentPersonId): bool
    {
        return DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->where('a.ref_idpes', $studentPersonId)->where('m.ativo', 1)->whereIn('m.ref_ref_cod_escola', $this->ctx->allowedSchoolIds ?: [0])->exists();
    }

    public function studentInfo(int $studentPersonId, int $schoolId, string $method): array
    {
        $this->assertSchool($schoolId);
        $enr = $this->enrollment($studentPersonId, $schoolId);
        if (!$enr) {
            throw new RuntimeException('Aluno sem matrícula ativa nesta escola.');
        }
        $s = Sources::student((int) $enr->cod_matricula);

        return ['person_id' => $studentPersonId, 'registration_id' => (int) $enr->cod_matricula, 'nome' => $s['nome_aluno'], 'turma' => $s['turma'],
            'escola' => $this->ctx->schoolName($schoolId), 'method' => $method, 'last' => $this->lastEvent($studentPersonId, $schoolId),
            'foto' => Photos::exists($studentPersonId) ? route('educora.photo', $studentPersonId) : null,
            'iniciais' => Photos::initials((string) $s['nome_aluno'])];
    }

    public function lastEvent(int $studentPersonId, int $schoolId): ?object
    {
        return DB::table('educora_gate_events')->where('student_person_id', $studentPersonId)->where('school_id', $schoolId)
            ->where('status', 'valido')->orderByDesc('occurred_at')->first();
    }

    // ------------------------------------------------------------------ liberação na saída

    /** Somente o necessário à conferência: modalidade, nomes autorizados e alertas. */
    public function release(int $studentPersonId, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::now();
        $people = DB::table('educora_pickup_people')->where('student_person_id', $studentPersonId)->where('institution_id', $this->ctx->institutionId)
            ->where('active', true)->whereIn('kind', ['retirada', 'sozinho'])->get();
        $valid = fn ($p) => (!$p->valid_from || $p->valid_from <= $on->toDateString()) && (!$p->valid_until || $p->valid_until >= $on->toDateString());
        $alerts = [];
        $authorized = [];
        $alone = false;
        foreach ($people as $p) {
            if ($p->restricted) {
                $alerts[] = 'Restrição vigente' . ($p->name ? " para {$p->name}" : '') . ': encaminhe à direção.';

                continue;
            }
            if (!$valid($p)) {
                $alerts[] = 'Autorização vencida' . ($p->name ? " ({$p->name})" : '') . ': encaminhe à direção.';

                continue;
            }
            if ($p->kind === 'sozinho') {
                $alone = true;
            } else {
                $authorized[] = ['id' => $p->id, 'nome' => $p->name, 'vinculo' => $p->relation, 'documento' => $p->document_hint];
            }
        }
        $judicial = DB::table('cadastro.fisica')->where('idpes', $studentPersonId)
            ->where(fn ($q) => $q->where('mae_restricao_judicial', true)->orWhere('pai_restricao_judicial', true)->orWhere('responsavel_restricao_judicial', true))->exists();
        if ($judicial) {
            $alerts[] = 'Há restrição judicial registrada no cadastro: confira com a direção antes de liberar.';
        }

        return ['autorizados' => $authorized, 'sai_sozinho' => $alone, 'alertas' => $alerts,
            'modalidade' => $alone ? 'Pode sair desacompanhado(a)' : ($authorized ? 'Retirada somente por pessoa autorizada' : 'Sem autorização de saída cadastrada: encaminhe à direção')];
    }

    // ------------------------------------------------------------------ registro

    /**
     * Registra a passagem. $release (saída): ['modo' => 'pessoa'|'sozinho', 'pickup_id' => ?int].
     * Devolve ['event' => objeto, 'duplicate' => bool].
     */
    public function record(int $schoolId, int $studentPersonId, string $kind, string $method, array $release = [], ?CarbonImmutable $occurredAt = null, ?string $clientKey = null): array
    {
        $this->assertSchool($schoolId);
        if (!in_array($kind, ['entrada', 'saida'], true)) {
            throw new RuntimeException('Modo inválido.');
        }
        $enr = $this->enrollment($studentPersonId, $schoolId);
        if (!$enr) {
            throw new RuntimeException('Aluno sem matrícula ativa nesta escola.');
        }
        $now = CarbonImmutable::now();
        $occurredAt ??= $now;
        if ($occurredAt->gt($now->addMinute())) {
            throw new RuntimeException('Horário no futuro não é aceito.');
        }

        $releaseData = null;
        if ($kind === 'saida') {
            $info = $this->release($studentPersonId, $occurredAt);
            if ($info['alertas'] && empty($release['direcao_liberou'])) {
                throw new RuntimeException('Há alerta na liberação: encaminhe à direção. Nada foi registrado.');
            }
            if (($release['modo'] ?? null) === 'sozinho') {
                if (!$info['sai_sozinho'] && empty($release['direcao_liberou'])) {
                    throw new RuntimeException('O aluno não tem autorização para sair desacompanhado.');
                }
                $releaseData = ['modalidade' => 'desacompanhado', 'conferido_por' => $this->operatorId];
            } elseif (($release['modo'] ?? null) === 'pessoa') {
                $person = collect($info['autorizados'])->firstWhere('id', (int) ($release['pickup_id'] ?? 0));
                if (!$person && empty($release['direcao_liberou'])) {
                    throw new RuntimeException('Pessoa não autorizada a retirar. Registre a tentativa e acione a direção.');
                }
                $releaseData = ['modalidade' => 'retirada', 'retirado_por' => $person['nome'] ?? ($release['nome'] ?? null), 'vinculo' => $person['vinculo'] ?? null, 'conferido_por' => $this->operatorId];
            } else {
                throw new RuntimeException('Confirme a modalidade de liberação antes de registrar a saída.');
            }
            if (!empty($release['direcao_liberou'])) {
                $releaseData['liberado_pela_direcao'] = (int) $release['direcao_liberou'];
            }
        }

        return DB::transaction(function () use ($schoolId, $studentPersonId, $kind, $method, $releaseData, $occurredAt, $now, $clientKey, $enr) {
            // Dois operadores ao mesmo tempo: uma trava por aluno serializa as gravações.
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('educora-gate-' . $studentPersonId)]);
            if ($clientKey && ($same = DB::table('educora_gate_events')->where('client_key', $clientKey)->first())) {
                return ['event' => $same, 'duplicate' => true];
            }
            $last = $this->lastEvent($studentPersonId, $schoolId);
            if ($last && $last->kind === $kind && abs(CarbonImmutable::parse($last->occurred_at)->diffInSeconds($occurredAt)) <= self::DUPLICATE_WINDOW_SECONDS) {
                return ['event' => $last, 'duplicate' => true]; // leitura repetida
            }
            $id = DB::table('educora_gate_events')->insertGetId([
                'uuid' => (string) Str::uuid(), 'institution_id' => $this->ctx->institutionId, 'school_id' => $schoolId,
                'student_person_id' => $studentPersonId, 'registration_id' => (int) $enr->cod_matricula, 'kind' => $kind,
                'occurred_at' => $occurredAt, 'recorded_at' => $now, 'method' => $method, 'operator_id' => $this->operatorId,
                'release' => $releaseData ? json_encode($releaseData, JSON_UNESCAPED_UNICODE) : null, 'client_key' => $clientKey,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $event = DB::table('educora_gate_events')->find($id);
            $this->registerNotices($event); // pendência de aviso gravada junto com o evento

            return ['event' => $event, 'duplicate' => false];
        });
    }

    /** Tentativa de retirada: não registra saída nem avisa a família. */
    public function attempt(int $schoolId, int $studentPersonId, ?string $personName, string $reason): int
    {
        $this->assertSchool($schoolId);

        return DB::table('educora_gate_attempts')->insertGetId([
            'institution_id' => $this->ctx->institutionId, 'school_id' => $schoolId, 'student_person_id' => $studentPersonId,
            'person_name' => $personName ? mb_substr($personName, 0, 120) : null, 'reason' => mb_substr($reason, 0, 200),
            'operator_id' => $this->operatorId, 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Correção com justificativa: preserva o original e, se pedido, gera retificação à família. */
    public function correct(object $event, CarbonImmutable $newTime, string $reason, bool $notifyFamily = false): object
    {
        $this->assertSchool((int) $event->school_id);
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Informe a justificativa da correção.');
        }

        return DB::transaction(function () use ($event, $newTime, $reason, $notifyFamily) {
            DB::table('educora_gate_events')->where('id', $event->id)->where('status', 'valido')->update(['status' => 'corrigido', 'updated_at' => now()]);
            $id = DB::table('educora_gate_events')->insertGetId([
                'uuid' => (string) Str::uuid(), 'institution_id' => $event->institution_id, 'school_id' => $event->school_id,
                'student_person_id' => $event->student_person_id, 'registration_id' => $event->registration_id, 'kind' => $event->kind,
                'occurred_at' => $newTime, 'recorded_at' => now(), 'method' => $event->method, 'operator_id' => $this->operatorId,
                'release' => $event->release, 'corrected_from_id' => $event->id, 'correction_reason' => mb_substr($reason, 0, 300),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $new = DB::table('educora_gate_events')->find($id);
            if ($notifyFamily) {
                $this->registerNotices($new, true);
            }

            return $new;
        });
    }

    /** Lançamento posterior autorizado: hora real informada, hora de digitação registrada. */
    public function lateEntry(int $schoolId, int $studentPersonId, string $kind, CarbonImmutable $realTime, string $justification, array $release = []): array
    {
        if (mb_strlen(trim($justification)) < 5) {
            throw new RuntimeException('Informe a justificativa do lançamento posterior.');
        }
        $release['direcao_liberou'] = $release['direcao_liberou'] ?? $this->operatorId;
        $result = $this->record($schoolId, $studentPersonId, $kind, 'lancamento_posterior', $release + ['modo' => $release['modo'] ?? 'sozinho'], $realTime);
        DB::table('educora_gate_events')->where('id', $result['event']->id)->update(['correction_reason' => 'Lançamento posterior: ' . mb_substr($justification, 0, 270)]);

        return $result;
    }

    // ------------------------------------------------------------------ avisos

    /** Destinatários: contatos "aviso" ativos, com celular, sem restrição; um por telefone. */
    public function recipients(int $studentPersonId): array
    {
        $rows = DB::table('educora_pickup_people')->where('student_person_id', $studentPersonId)->where('institution_id', $this->ctx->institutionId)
            ->where('kind', 'aviso')->where('active', true)->where('restricted', false)->whereNotNull('phone')->orderBy('id')->get();
        $byPhone = [];
        foreach ($rows as $r) {
            $phone = Phone::normalize($r->phone);
            if ($phone && !isset($byPhone[$phone])) {
                $byPhone[$phone] = $r;
            }
        }

        return $byPhone;
    }

    public function message(object $event, bool $rectification = false): string
    {
        $s = self::settings((int) $event->school_id);
        $at = CarbonImmutable::parse($event->occurred_at)->setTimezone($s->time_zone);
        $student = DB::table('cadastro.pessoa as p')->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')->where('p.idpes', $event->student_person_id)->first(['p.nome', 'f.nome_social']);
        $name = trim(explode(' ', (string) ($student->nome_social ?: $student->nome))[0]);
        $text = strtr($event->kind === 'entrada' ? $s->entry_template : $s->exit_template, [
            '{escola}' => $this->ctx->schoolName((int) $event->school_id), '{nome_preferido_do_aluno}' => mb_convert_case(mb_strtolower($name), MB_CASE_TITLE),
            '{data}' => $at->format('d/m/Y'), '{hora_do_evento}' => $at->format('H\hi'),
        ]);

        return $rectification ? "RETIFICAÇÃO do aviso anterior.\n" . $text : $text;
    }

    public function registerNotices(object $event, bool $rectification = false): int
    {
        $s = self::settings((int) $event->school_id);
        if (($event->kind === 'entrada' && !$s->notify_entry) || ($event->kind === 'saida' && !$s->notify_exit)) {
            return 0;
        }
        $gateway = new Gateway(Config::effectiveMode($this->ctx->institutionId));
        $count = 0;
        foreach ($this->recipients((int) $event->student_person_id) as $phone => $person) {
            $id = $gateway->register([
                'unique_key' => Gateway::key('gate', $event->uuid, 'p' . $person->id), 'purpose' => $event->kind === 'entrada' ? 'gate_entry' : 'gate_exit',
                'institution_id' => $event->institution_id, 'school_id' => $event->school_id, 'person_id' => $event->student_person_id,
                'recipient_label' => mb_substr((string) ($person->name ?: 'responsável'), 0, 120),
                'reference_date' => CarbonImmutable::parse($event->occurred_at)->toDateString(), 'message' => $this->message($event, $rectification),
            ], $phone);
            $count += $id ? 1 : 0;
        }

        return $count;
    }

    /** Envia os avisos pendentes de um evento (em segundo plano). Reconfere o contato no envio. */
    public static function deliverPending(?string $eventUuid = null, bool $retryFailed = false): array
    {
        $q = DB::table('educora_whatsapp_messages')->whereIn('purpose', ['gate_entry', 'gate_exit'])
            ->when($eventUuid, fn ($w) => $w->where('unique_key', 'like', 'gate|' . $eventUuid . '|%'))
            ->whereIn('status', $retryFailed ? ['pending', 'failed'] : ['pending'])
            ->where('created_at', '>=', now()->subDay());
        $out = [];
        foreach ($q->get() as $m) {
            $gateway = new Gateway($m->mode, self::$client);
            if ($m->status === 'failed' && !$gateway->requeue((int) $m->id)) {
                continue;
            }
            $pickupId = (int) substr((string) strrchr($m->unique_key, '|'), 2);
            $person = DB::table('educora_pickup_people')->where('id', $pickupId)->where('active', true)->where('restricted', false)->first();
            $result = $gateway->deliver((int) $m->id, $person?->phone);
            $out[$m->id] = $result?->status;
        }

        return $out;
    }

    /** Alunos com entrada registrada e sem saída registrada hoje (uma saída esquecida deixa em aberto). */
    public function openToday(int $schoolId, ?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::now(self::settings($schoolId)->time_zone);
        $events = DB::table('educora_gate_events')->where('school_id', $schoolId)->where('status', 'valido')
            ->whereBetween('occurred_at', [$day->startOfDay(), $day->endOfDay()])->orderBy('occurred_at')->get();
        $last = [];
        foreach ($events as $e) {
            $last[$e->student_person_id] = $e;
        }

        return array_values(array_filter($last, fn ($e) => $e->kind === 'entrada'));
    }
}
