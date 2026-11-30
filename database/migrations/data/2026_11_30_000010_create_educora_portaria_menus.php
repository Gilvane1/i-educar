<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $parent = Menu::query()->where('old', 21124)->firstOrFail(); // Escola > Movimentações

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_PORTARIA], [
            'parent_id' => $parent->getKey(), 'process' => Process::EDUCORA_PORTARIA,
            'title' => 'Portaria: entrada e saída', 'description' => 'Educora: registrar entrada e saída de alunos (QR, leitor ou busca)',
            'order' => 0, 'parent_old' => 21124, 'link' => '/educora/portaria',
        ]);
        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_PORTARIA_GESTAO], [
            'parent_id' => $parent->getKey(), 'process' => Process::EDUCORA_PORTARIA_GESTAO,
            'title' => 'Portaria: gestão (carteirinhas, autorizações, avisos)', 'description' => 'Educora: direção — carteirinhas, autorizações de retirada, avisos e correções',
            'order' => 1, 'parent_old' => 21124, 'link' => '/educora/portaria/gestao',
        ]);
    }

    public function down(): void
    {
        Menu::query()->whereIn('process', [Process::EDUCORA_PORTARIA, Process::EDUCORA_PORTARIA_GESTAO])->delete();
    }
};
