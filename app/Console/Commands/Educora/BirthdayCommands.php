<?php

namespace App\Console\Commands\Educora;

use App\Educora\Birthdays\Directory;
use App\Educora\Birthdays\Dispatcher;
use App\Educora\Birthdays\Scenarios;
use App\Educora\Birthdays\Scheduler;
use App\Educora\Birthdays\Settings;
use App\Educora\WhatsApp\Config;
use App\Educora\WhatsApp\Gateway;
use App\Educora\WhatsApp\Phone;
use App\Educora\WhatsApp\WApiClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BirthdayCommands extends Command
{
    protected $signature = 'educora:aniversarios
                            {acao : simular | executar | status | cenarios}
                            {--data= : data a simular (AAAA-MM-DD ou DD/MM/AAAA); padrão: hoje}
                            {--escola= : código da escola (padrão: todas)}';

    protected $description = 'Educora: aniversariantes (simular qualquer data, rodar o agendador, status e cenários)';

    public function handle(): int
    {
        return match ($this->argument('acao')) {
            'simular' => $this->simulate(),
            'executar' => $this->runScheduler(),
            'status' => $this->status(),
            'cenarios' => (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE,
            default => $this->invalidAction(),
        };
    }

    private function institution(): int
    {
        return (int) DB::table('pmieducar.instituicao')->where('ativo', 1)->orderBy('cod_instituicao')->value('cod_instituicao');
    }

    private function date(): CarbonImmutable
    {
        $value = (string) $this->option('data');
        if ($value === '') {
            return CarbonImmutable::now(Settings::network($this->institution())->time_zone)->startOfDay();
        }

        return str_contains($value, '/') ? CarbonImmutable::createFromFormat('d/m/Y', $value)->startOfDay() : CarbonImmutable::parse($value)->startOfDay();
    }

    /** Mostra o que aconteceria na data, SEM registrar nem enviar nada. */
    private function simulate(): int
    {
        $inst = $this->institution();
        $net = Settings::network($inst);
        $date = $this->date();
        $dir = new Directory($inst, $net->feb29_rule);
        $dispatcher = new Dispatcher($inst, new Gateway('simulation'));
        $schools = $this->option('escola') ? [(int) $this->option('escola')]
            : DB::table('pmieducar.escola')->where('ref_cod_instituicao', $inst)->where('ativo', 1)->pluck('cod_escola')->map(fn ($v) => (int) $v)->all();

        $this->info("Simulação de {$date->format('d/m/Y')} (" . $date->locale('pt_BR')->dayName . ') — nada é gravado nem enviado.');
        $this->line('Regra 29/02: ' . Settings::FEB29_RULES[$net->feb29_rule] . '. Modo efetivo de envio: ' . Config::MODES[Config::effectiveMode($inst)]);

        foreach ($schools as $schoolId) {
            $entries = $dir->birthdays($date, $date, [$schoolId]);
            $this->line('');
            $this->line('— ' . $dispatcher->schoolName($schoolId) . " (código {$schoolId})");
            $text = $dispatcher->summaryText($schoolId, $entries);
            $this->line($text ? "Resumo da direção:\n{$text}" : 'Sem aniversariantes: nenhum resumo seria enviado.');
        }

        $this->line('');
        $this->line('Felicitações individuais (uma por pessoa na rede):');
        $bonds = $dir->activeBonds($date, $schools);
        $byPerson = [];
        foreach ($bonds as $b) {
            $byPerson[(int) $b->person_id][(int) $b->school_id] = true;
        }
        $any = false;
        foreach ($dir->people(array_keys($byPerson)) as $person) {
            if (!$dir->isBirthday($person->birth, $date)) {
                continue;
            }
            $any = true;
            $status = !$person->receive_whatsapp ? 'NÃO envia (preferiu não receber)' : (!$person->phone ? 'NÃO envia (sem celular válido)' : 'enviaria para ' . Phone::mask($person->phone));
            $this->line("• {$person->preferred_name}: {$status}");
            if ($person->receive_whatsapp && $person->phone) {
                $this->line('  ' . str_replace("\n", "\n  ", $dispatcher->greetingText($net, $person, array_keys($byPerson[$person->id]))));
            }
        }
        if (!$any) {
            $this->line('Ninguém faz aniversário nesta data.');
        }

        return self::SUCCESS;
    }

    private function runScheduler(): int
    {
        $report = Scheduler::tick();
        $this->line(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }

    private function status(): int
    {
        $inst = $this->institution();
        $net = Settings::network($inst);
        $this->line('Modo no servidor (EDUCORA_WHATSAPP_MODE): ' . Config::serverMode());
        $this->line('Modo efetivo: ' . Config::MODES[Config::effectiveMode($inst)] . ($net->production_authorized_by ? ' (produção autorizada por usuário ' . $net->production_authorized_by . ')' : ''));
        $this->line('Número de teste: ' . (Phone::mask(Config::testPhone()) ?? 'não configurado'));
        $this->line('Felicitação: ' . ($net->greeting_enabled ? "ativa às {$net->greeting_time}" : 'desativada') . " | Resumo padrão: " . ($net->summary_enabled ? "ativo às {$net->summary_time}" : 'desativado') . " | Fuso: {$net->time_zone}");
        $this->line('W-API: ' . json_encode((new WApiClient())->instanceStatus(), JSON_UNESCAPED_UNICODE));
        $today = $this->date()->toDateString();
        $rows = DB::table('educora_whatsapp_messages')->where('reference_date', $today)->orderBy('id')->get();
        $this->line("Mensagens de {$today}: " . ($rows->isEmpty() ? 'nenhuma' : ''));
        foreach ($rows as $r) {
            $this->line("  #{$r->id} {$r->purpose} | {$r->mode} | {$r->recipient_label} | " . ($r->masked_destination ?? '-') . ' | ' . (Gateway::STATUS_LABELS[$r->status] ?? $r->status) . ($r->error ? " — {$r->error}" : ''));
        }

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->error('Ação desconhecida. Use: simular | executar | status | cenarios');

        return self::INVALID;
    }
}
