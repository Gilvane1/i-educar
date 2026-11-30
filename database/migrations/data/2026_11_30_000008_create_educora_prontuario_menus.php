<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $parent = Menu::query()->where('old', 21127)->firstOrFail(); // Escola > Documentos

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_PRONTUARIO], [
            'parent_id' => $parent->getKey(), 'process' => Process::EDUCORA_PRONTUARIO,
            'title' => 'Prontuário do aluno', 'description' => 'Educora: prontuário escolar com abas e extrato',
            'order' => 2, 'parent_old' => 21127, 'link' => '/educora/prontuario',
        ]);
        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_APURACAO], [
            'parent_id' => $parent->getKey(), 'process' => Process::EDUCORA_APURACAO,
            'title' => 'Apuração de ocorrências', 'description' => 'Educora: registro, triagem, apuração e decisão (acesso restrito)',
            'order' => 3, 'parent_old' => 21127, 'link' => '/educora/apuracao',
        ]);
    }

    public function down(): void
    {
        Menu::query()->whereIn('process', [Process::EDUCORA_PRONTUARIO, Process::EDUCORA_APURACAO])->delete();
    }
};
