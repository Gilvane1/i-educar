<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_IMPORT], [
            'parent_id' => Menu::query()->where('old', Process::CONFIGURATIONS_TOOLS)->firstOrFail()->getKey(),
            'process' => Process::EDUCORA_IMPORT,
            'title' => 'Importação de dados',
            'description' => 'Educora: importar escolas, profissionais, vínculos, alunos e responsáveis de planilhas Excel ou CSV',
            'order' => 0,
            'parent_old' => Process::CONFIGURATIONS_TOOLS,
            'link' => '/educora/importacao',
        ]);
    }

    public function down(): void
    {
        Menu::query()->where('process', Process::EDUCORA_IMPORT)->delete();
    }
};
