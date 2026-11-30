<?php

namespace App\Console\Commands\Educora;

use App\Educora\Import\Context;
use App\Educora\Import\DemoNetwork;
use App\Educora\Import\Scenarios;
use App\Educora\Import\Spreadsheets;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportCommands extends Command
{
    protected $signature = 'educora:importacao
                            {acao : cenarios | modelo-ficticio | modelo-completo}
                            {--destino= : caminho do arquivo gerado}
                            {--ano= : ano letivo das turmas (modelo-completo; padrão: ano atual)}';

    protected $description = 'Educora: roda os cenários da importação ou gera a planilha fictícia preenchida';

    public function handle(): int
    {
        return match ($this->argument('acao')) {
            'cenarios' => (new Scenarios(fn ($t) => $this->line($t)))->run() ? self::SUCCESS : self::FAILURE,
            'modelo-ficticio' => $this->fictitious(),
            'modelo-completo' => $this->completeNetwork(),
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

    /** Rede de teste completa (equipe, turmas, alunos, matrículas e responsáveis), pronta para importar. */
    private function completeNetwork(): int
    {
        $year = (int) ($this->option('ano') ?: date('Y'));
        ['rows' => $rows, 'notes' => $notes] = DemoNetwork::build($year);
        $path = Spreadsheets::template(null, $rows, false);

        $book = IOFactory::load($path);
        $sheet = $book->createSheet(1);
        $sheet->setTitle('Casos de teste');
        $lines = array_merge(['DADOS DE TESTE EDUCORA (todos fictícios)', ''], $notes, ['',
            'Como importar: i-Educar > Configurações > Ferramentas > Importação de dados > enviar este arquivo >',
            'conferir a prévia (cada aba) > Confirmar. Reimportar o mesmo arquivo não duplica nada.',
            'Depois: Equipe e aniversariantes, Portaria (carteirinhas), Prontuário, Secretaria e Relatórios usam estes dados.']);
        foreach ($lines as $i => $text) {
            $sheet->setCellValueExplicit([1, $i + 1], $text, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getColumnDimension('A')->setWidth(120);
        $destino = $this->option('destino') ?: storage_path('app/educora-private/dados-teste-educora-completo.xlsx');
        IOFactory::createWriter($book, 'Xlsx')->save($destino);
        @unlink($path);

        $this->info("Planilha de teste completa gerada: {$destino}");
        foreach ($rows as $cat => $r) {
            $this->line(sprintf('  %-14s %d linha(s)', $cat, count($r)));
        }

        return self::SUCCESS;
    }

    private function invalid(): int
    {
        $this->error('Ação desconhecida. Use: cenarios | modelo-ficticio | modelo-completo');

        return self::INVALID;
    }
}
