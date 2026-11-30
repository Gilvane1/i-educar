<?php

namespace App\Console\Commands\Educora;

use App\Educora\Prontuario\Scenarios;
use Illuminate\Console\Command;

class ProntuarioCommands extends Command
{
    protected $signature = 'educora:prontuario {acao : cenarios}';

    protected $description = 'Educora: cenários de aceitação do Prontuário e da Apuração de ocorrências';

    public function handle(): int
    {
        if ($this->argument('acao') !== 'cenarios') {
            $this->error('Ação desconhecida. Use: cenarios');

            return self::INVALID;
        }

        return (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE;
    }
}
