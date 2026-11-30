<?php

namespace App\Console\Commands\Educora;

use App\Educora\Demo\Populate;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoCommands extends Command
{
    protected $signature = 'educora:demo {acao : popular}';

    protected $description = 'Educora: preenche a plataforma com dados de TESTE (fictícios) sobre a rede importada da planilha de teste';

    public function handle(): int
    {
        if ($this->argument('acao') !== 'popular') {
            $this->error('Ação desconhecida. Use: popular');

            return self::INVALID;
        }
        if (app()->environment('production')) {
            $this->error('Dados de teste não são gerados em produção.');

            return self::FAILURE;
        }
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')
            ->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        foreach ((new Populate(User::query()->findOrFail($adminId)))->run() as $line) {
            $this->line('- ' . $line);
        }

        return self::SUCCESS;
    }
}
