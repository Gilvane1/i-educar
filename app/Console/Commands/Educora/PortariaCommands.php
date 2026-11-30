<?php

namespace App\Console\Commands\Educora;

use App\Educora\Portaria\Gate;
use App\Educora\Portaria\Scenarios;
use Illuminate\Console\Command;

class PortariaCommands extends Command
{
    protected $signature = 'educora:portaria {acao : reenviar | cenarios}';

    protected $description = 'Educora: reenvia avisos da portaria que falharam (nunca os incertos) ou roda os cenários';

    public function handle(): int
    {
        return match ($this->argument('acao')) {
            'reenviar' => $this->resend(),
            'cenarios' => (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE,
            default => self::INVALID,
        };
    }

    private function resend(): int
    {
        $out = Gate::deliverPending(null, true);
        if ($out) {
            $this->line(count($out) . ' aviso(s) da portaria processado(s).');
        }

        return self::SUCCESS;
    }
}
