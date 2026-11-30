<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $parent = Menu::query()->where('old', 999911)->firstOrFail(); // Servidores > Cadastros

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_CRACHAS], [
            'parent_id' => $parent->getKey(), 'process' => Process::EDUCORA_CRACHAS,
            'title' => 'Crachás da equipe (com foto)', 'description' => 'Educora: crachás com foto de professores, gestão e equipe de apoio',
            'order' => 6, 'parent_old' => 999911, 'link' => '/educora/crachas',
        ]);
    }

    public function down(): void
    {
        Menu::query()->where('process', Process::EDUCORA_CRACHAS)->delete();
    }
};
