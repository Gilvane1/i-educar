<?php

namespace App\Educora\Portaria;

use App\Educora\Birthdays\Settings;
use App\Educora\Import\Context;
use App\Educora\Secretaria\Sources;
use App\Educora\WhatsApp\WApiClient;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cenários de aceitação da Portaria. Dados fictícios, transação desfeita, W-API falsa. */
class Scenarios
{
    private array $results = [];

    public function __construct(private $out) {}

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
            Gate::$client = null;
            config(['educora.whatsapp.mode' => env('EDUCORA_WHATSAPP_MODE', 'simulation')]);
        }
        ($this->out)('');
        ($this->out)('CENÁRIOS — Portaria escolar (dados fictícios, transação desfeita)');
        ($this->out)(str_repeat('-', 72));
        foreach ($this->results as [$n, $ok]) {
            ($this->out)(($ok ? '[OK]    ' : '[FALHA] ') . $n);
        }
        $passed = count(array_filter($this->results, fn ($r) => $r[1]));
        ($this->out)(str_repeat('-', 72));
        ($this->out)("{$passed} de " . count($this->results) . ' cenários aprovados');

        return $passed === count($this->results);
    }

    private function fails(callable $fn, string $contains = ''): bool
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            return $contains === '' || str_contains($e->getMessage(), $contains);
        }

        return false;
    }

    private function scenarios(User $user): void
    {
        $ctx = new Context($user);
        $uid = (int) $user->getKey();
        $gate = new Gate($ctx, $uid);
        $reg = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->where('m.ativo', 1)
            // aluno sem movimentações anteriores, para o teste não depender de dados já gravados
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('educora_gate_events as g')->whereColumn('g.student_person_id', 'a.ref_idpes'))
            ->orderBy('m.cod_matricula')->first(['m.ref_ref_cod_escola as school', 'a.ref_idpes as person']);
        $school = (int) $reg->school;
        $student = (int) $reg->person;
        $tz = 'America/Sao_Paulo';
        // O roteiro vai de 07:12 a 13:30 e a portaria recusa horário futuro: antes das 14h usa o dia anterior.
        $now = CarbonImmutable::now($tz);
        $today = ($now->hour < 14 ? $now->subDay() : $now)->startOfDay();
        $at = fn ($hm) => CarbonImmutable::parse($today->format('Y-m-d') . ' ' . $hm, $tz);

        // Configuração: avisos de entrada e saída; produção autorizada (com W-API falsa).
        DB::table('educora_gate_settings')->updateOrInsert(['school_id' => $school], ['institution_id' => $ctx->institutionId, 'notify_entry' => true, 'notify_exit' => true, 'created_at' => now(), 'updated_at' => now()]);
        config(['educora.whatsapp.mode' => 'production']);
        Settings::saveNetwork($ctx->institutionId, ['production_authorized_by' => $uid, 'production_authorized_at' => now()], $uid);
        $people = fn ($kind, $name, $phone = null, $extra = []) => DB::table('educora_pickup_people')->insertGetId($extra + [
            'institution_id' => $ctx->institutionId, 'student_person_id' => $student, 'kind' => $kind, 'name' => $name, 'phone' => $phone,
            'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        $people('aviso', 'Mãe Fictícia', '5511988887001');
        $people('aviso', 'Pai Fictício', '5511988887002');
        $people('aviso', 'Mãe Fictícia (repetida)', '5511988887001');
        $people('emergencia', 'Vizinha Fictícia', '5511988887003');
        $tia = $people('retirada', 'Tia Fictícia', null, ['relation' => 'tia', 'document_hint' => '1234']);

        $client = new class extends WApiClient
        {
            public array $calls = [];

            public bool $down = false;

            public function configured(): bool
            {
                return true;
            }

            public function sendText(string $phone, string $message): array
            {
                if ($this->down) {
                    return ['status' => 'failed', 'message_id' => null, 'error' => 'Sem conexão com a W-API'];
                }
                $this->calls[] = [$phone, $message];

                return ['status' => 'accepted', 'message_id' => 'fake-' . count($this->calls), 'error' => null];
            }
        };
        Gate::$client = $client;

        $card = Cards::issue($ctx->institutionId, $student, $uid);

        // 07:12 — entrada; QR lido duas vezes
        $e1 = $gate->record($school, $student, 'entrada', 'qr', [], $at('07:12'), 'k1');
        $e2 = $gate->record($school, $student, 'entrada', 'qr', [], $at('07:12')->addSeconds(20), 'k2');
        Gate::deliverPending($e1['event']->uuid);
        $entries = DB::table('educora_gate_events')->where('student_person_id', $student)->where('kind', 'entrada')->count();
        $entryNotices = DB::table('educora_whatsapp_messages')->where('purpose', 'gate_entry')->where('person_id', $student)->count();
        $this->check('07:12 QR lido duas vezes: uma única entrada', $entries === 1 && $e2['duplicate']);
        $this->check('Um único aviso para cada responsável habilitado (telefone repetido conta uma vez)', $entryNotices === 2 && count($client->calls) === 2);
        $this->check('Contato de emergência não recebe aviso automático', !collect($client->calls)->contains(fn ($c) => $c[0] === '5511988887003'));
        $this->check('Ler de novo nunca transforma entrada em saída', DB::table('educora_gate_events')->where('student_person_id', $student)->where('kind', 'saida')->doesntExist());
        $this->check('Aluno aparece como "entrada registrada e sem saída registrada"', collect($gate->openToday($school, $today))->contains('student_person_id', $student));
        $this->check('Mensagem não tem CPF, endereço, foto nem dados de quem retira', !preg_match('/cpf|endere|foto|tia/i', $client->calls[0][1]) && str_contains($client->calls[0][1], '07h12'));

        // 11:50 — pessoa sem autorização
        $denied = $this->fails(fn () => $gate->record($school, $student, 'saida', 'qr', ['modo' => 'pessoa', 'pickup_id' => 999999], $at('11:50'), 'k3'), 'não autorizada');
        $gate->attempt($school, $student, 'Pessoa sem autorização (fictícia)', 'Não consta como autorizada');
        $this->check('11:50 retirada sem autorização: saída NÃO registrada', $denied && DB::table('educora_gate_events')->where('student_person_id', $student)->where('kind', 'saida')->doesntExist());
        $this->check('11:50 tentativa encaminhada à direção', DB::table('educora_gate_attempts')->where('student_person_id', $student)->where('status', 'encaminhado')->exists());
        $this->check('11:50 família não recebe mensagem de saída', DB::table('educora_whatsapp_messages')->where('purpose', 'gate_exit')->where('person_id', $student)->doesntExist());

        // 12:05 — retirada autorizada com W-API fora do ar
        $client->down = true;
        $exit = $gate->record($school, $student, 'saida', 'qr', ['modo' => 'pessoa', 'pickup_id' => $tia], $at('12:05'), 'k4');
        Gate::deliverPending($exit['event']->uuid);
        $exitEvent = DB::table('educora_gate_events')->find($exit['event']->id);
        $pending = DB::table('educora_whatsapp_messages')->where('purpose', 'gate_exit')->where('person_id', $student)->get();
        $this->check('12:05 saída registrada às 12:05', CarbonImmutable::parse($exitEvent->occurred_at)->setTimezone($tz)->format('H:i') === '12:05' && json_decode($exitEvent->release, true)['retirado_por'] === 'Tia Fictícia');
        $this->check('12:05 W-API fora do ar: aviso fica pendente (falhou, preservado)', $pending->count() === 2 && $pending->every(fn ($m) => $m->status === 'failed'));
        $client->down = false;
        Gate::deliverPending(null, true); // reenvio automático (agendador)
        $sent = DB::table('educora_whatsapp_messages')->where('purpose', 'gate_exit')->where('person_id', $student)->get();
        $lastMsg = collect($client->calls)->last()[1] ?? '';
        $this->check('Ao concluir o envio, a mensagem informa 12h05 (hora da saída)', $sent->every(fn ($m) => $m->status === 'accepted') && str_contains($lastMsg, '12h05'));

        // Reentrada no mesmo dia e correção de horário
        $re = $gate->record($school, $student, 'entrada', 'manual', [], $at('13:30'), 'k5');
        $this->check('Reentrada no mesmo dia é registrada', !$re['duplicate']);
        $fixed = $gate->correct($exitEvent, $at('12:07'), 'Horário digitado errado (cenário)');
        $this->check('Correção de horário preserva o original (corrigido) e cria o válido', DB::table('educora_gate_events')->find($exitEvent->id)->status === 'corrigido' && (int) $fixed->corrected_from_id === (int) $exitEvent->id);

        // Carteirinha esquecida, revogada, homônimos
        $name = DB::table('cadastro.pessoa')->where('idpes', $student)->value('nome');
        $found = Sources::searchStudents($name, [$school]);
        $this->check('Carteirinha esquecida: busca manual encontra o aluno com turma e escola', count($found) >= 1 && property_exists($found[0], 'nm_turma'));
        $new = Cards::issue($ctx->institutionId, $student, $uid, 'perda');
        $this->check('QR revogado não identifica o aluno', $this->fails(fn () => $gate->identifyToken($card->token, $school), 'REVOGADA'));
        $this->check('Nova carteirinha identifica', $gate->identifyToken($new->token, $school)['person_id'] === $student);
        $this->check('Token sem dados pessoais (aleatório)', (bool) preg_match('/^EDU-[A-Z2-9]{20}$/', $new->token));
        $this->check('Leitor externo: token desconhecido não revela nada', $this->fails(fn () => $gate->identifyToken('EDU-XXXXXXXXXXXXXXXXXXXX', $school), 'não reconhecida'));

        // Acesso indevido entre escolas
        $other = collect($ctx->allowedSchoolIds)->first(fn ($id) => $id !== $school);
        $ctxOther = new Context($user);
        $ctxOther->canManageNetwork = false;
        $ctxOther->allowedSchoolIds = [$other];
        $gateOther = new Gate($ctxOther, $uid);
        $this->check('Operador de outra escola não registra nem consulta este aluno',
            $this->fails(fn () => $gateOther->record($school, $student, 'entrada', 'manual')) && $this->fails(fn () => $gateOther->identifyToken($new->token, $school)) && !$gateOther->ownsStudent($student));
    }

    private function check(string $name, bool $ok): void
    {
        $this->results[] = [$name, $ok];
    }
}
