<?php

namespace App\Console\Commands\Educora;

use App\Educora\Secretaria\Scenarios;
use Illuminate\Console\Command;

class SecretariaCommands extends Command
{
    protected $signature = 'educora:secretaria {acao : cenarios}';

    protected $description = 'Educora: cenários de aceitação do Assistente de Secretaria';

    public function handle(): int
    {
        if ($this->argument('acao') !== 'cenarios') {
            $this->error('Ação desconhecida. Use: cenarios');

            return self::INVALID;
        }

        return (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE;
    }
}
