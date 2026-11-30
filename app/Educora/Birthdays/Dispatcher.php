<?php

namespace App\Educora\Birthdays;

use App\Educora\WhatsApp\Gateway;
use App\Educora\WhatsApp\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Duas rotinas independentes (e independentes da grade das 6h):
 *  A. Resumo da direção: por escola, aos destinatários administrativos autorizados.
 *     Sem aniversariantes, não envia. Unicidade: escola + destinatário + data.
 *  B. Felicitação individual: UMA por pessoa, por rede e por ano, mesmo com vínculos em
 *     várias escolas (nesse caso o remetente é a rede).
 */
class Dispatcher
{
    public function __construct(private int $institutionId, private Gateway $gateway)
    {
    }

    private function directory(object $settings): Directory
    {
        return new Directory($this->institutionId, $settings->feb29_rule);
    }

    public function schoolName(int $schoolId): string
    {
        return trim((string) DB::selectOne('select relatorio.get_nome_escola(?) as n', [$schoolId])?->n) ?: "Escola {$schoolId}";
    }

    public function summaryText(int $schoolId, array $entries): ?string
    {
        if ($entries === []) {
            return null;
        }
        $lines = ['🎂 Aniversariantes de hoje • ' . $this->schoolName($schoolId)];
        foreach ($entries as $e) {
            $lines[] = $e->person->preferred_name . ($e->roles ? ' — ' . implode(' e ', $e->roles) : '');
        }

        return implode("\n", $lines);
    }

    public function greetingText(object $settings, object $person, array $schoolIds): string
    {
        $sender = count($schoolIds) === 1 ? $this->schoolName($schoolIds[0]) : $settings->network_name;
        $first = explode(' ', $person->preferred_name)[0] ?? $person->preferred_name;

        return strtr($settings->greeting_template, [
            '{nome}' => mb_convert_case(mb_strtolower($first), MB_CASE_TITLE),
            '{nome_completo}' => $person->preferred_name,
            '{escola_ou_rede}' => $sender,
        ]);
    }

    /** A. Resumo de uma escola. Devolve [destinatário => situação]. */
    public function runSummary(CarbonImmutable $date, int $schoolId): array
    {
        $net = Settings::network($this->institutionId);
        $school = Settings::school($this->institutionId, $schoolId);
        $entries = $this->directory($net)->birthdays($date, $date, [$schoolId]);
        $text = $this->summaryText($schoolId, $entries);
        if ($text === null) {
            return ['_' => 'sem aniversariantes: nada enviado'];
        }
        $out = [];
        foreach ($school->summary_recipients as $recipient) {
            $phone = Phone::normalize($recipient['telefone'] ?? null);
            $label = mb_substr((string) ($recipient['nome'] ?? 'destinatário'), 0, 120);
            $key = Gateway::key("inst:{$this->institutionId}", 'summary', $this->gateway->mode(), "school:{$schoolId}", $phone ?? 'sem-telefone:' . md5($label), $date->toDateString());
            $id = $this->gateway->register([
                'unique_key' => $key, 'purpose' => 'birthday_summary', 'institution_id' => $this->institutionId,
                'school_id' => $schoolId, 'person_id' => null, 'recipient_label' => $label,
                'reference_date' => $date->toDateString(), 'message' => $text,
            ], $phone);
            if ($id === null) {
                $out[$label] = 'já registrado';
                continue;
            }
            $out[$label] = $this->gateway->deliver($id, $phone)?->status ?? 'já processado';
        }

        return $out ?: ['_' => 'nenhum destinatário autorizado configurado (o resumo fica só no painel)'];
    }

    /** B. Felicitações do dia na rede. Devolve [pessoa => situação]. */
    public function runGreetings(CarbonImmutable $date, array $allSchoolIds): array
    {
        $net = Settings::network($this->institutionId);
        $dir = $this->directory($net);
        $bonds = $dir->activeBonds($date, $allSchoolIds);
        $schoolsByPerson = [];
        foreach ($bonds as $b) {
            $schoolsByPerson[(int) $b->person_id][(int) $b->school_id] = true;
        }
        $people = $dir->people(array_keys($schoolsByPerson));
        $out = [];
        foreach ($people as $person) {
            if (!$dir->isBirthday($person->birth, $date)) {
                continue;
            }
            if (!$person->receive_whatsapp) {
                $out[$person->preferred_name] = 'preferiu não receber';
                continue;
            }
            if (!$person->phone) {
                $out[$person->preferred_name] = 'sem celular válido';
                continue;
            }
            $schools = array_keys($schoolsByPerson[$person->id]);
            $text = $this->greetingText($net, $person, $schools);
            $key = Gateway::key("inst:{$this->institutionId}", 'greeting', $this->gateway->mode(), "person:{$person->id}", (string) $date->year);
            $id = $this->gateway->register([
                'unique_key' => $key, 'purpose' => 'birthday_greeting', 'institution_id' => $this->institutionId,
                'school_id' => count($schools) === 1 ? $schools[0] : null, 'person_id' => $person->id,
                'recipient_label' => mb_substr($person->preferred_name, 0, 120),
                'reference_date' => $date->toDateString(), 'message' => $text,
            ], $person->phone);
            if ($id === null) {
                $out[$person->preferred_name] = 'já felicitada(o) este ano';
                continue;
            }
            $out[$person->preferred_name] = $this->gateway->deliver($id, $person->phone)?->status ?? 'já processado';
        }

        return $out;
    }
}
