<?php

namespace App\Console\Commands\Educora;

use App\Educora\Import\Context;
use App\Educora\Import\Scenarios;
use App\Educora\Import\Spreadsheets;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportCommands extends Command
{
    protected $signature = 'educora:importacao
                            {acao : cenarios | modelo-ficticio}
                            {--destino= : caminho do arquivo gerado (modelo-ficticio)}';

    protected $description = 'Educora: roda os cenários da importação ou gera a planilha fictícia preenchida';

    public function handle(): int
    {
        return match ($this->argument('acao')) {
            'cenarios' => (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE,
            'modelo-ficticio' => $this->fictitious(),
            default => $this->invalid(),
        };
    }

    private function fictitious(): int
    {
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')
            ->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        $ctx = new Context(User::query()->findOrFail($adminId));
        $schools = array_slice($ctx->allowedSchoolIds, 0, 2);
        $path = Spreadsheets::template(null, Scenarios::fictitiousRows($schools), true);
        $destino = $this->option('destino') ?: storage_path('app/educora-private/modelo-educora-ficticio.xlsx');
        copy($path, $destino);
        @unlink($path);
        $this->info("Planilha fictícia gerada: {$destino}");
        $this->line('Escolas usadas nos vínculos: ' . implode(' e ', array_map(fn ($id) => "{$id} ({$ctx->schoolName($id)})", $schools)));

        return self::SUCCESS;
    }

    private function invalid(): int
    {
        $this->error('Ação desconhecida. Use: cenarios | modelo-ficticio');

        return self::INVALID;
    }
}
