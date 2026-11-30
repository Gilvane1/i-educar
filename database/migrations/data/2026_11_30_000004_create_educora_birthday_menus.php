<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Servidores > Cadastros
        $parent = Menu::query()->where('old', 999911)->firstOrFail();

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_BIRTHDAYS], [
            'parent_id' => $parent->getKey(),
            'process' => Process::EDUCORA_BIRTHDAYS,
            'title' => 'Equipe e aniversariantes',
            'description' => 'Educora: aniversariantes de hoje, da semana e do mês da equipe da escola',
            'order' => 4,
            'parent_old' => 999911,
            'link' => '/educora/aniversariantes',
        ]);

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_BIRTHDAYS_RESTRICTED], [
            'parent_id' => $parent->getKey(),
            'process' => Process::EDUCORA_BIRTHDAYS_RESTRICTED,
            'title' => 'Aniversários: configurações e pendências',
            'description' => 'Educora: pendências cadastrais, preferências, horários e mensagens de aniversário (acesso restrito)',
            'order' => 5,
            'parent_old' => 999911,
            'link' => '/educora/aniversariantes/configuracoes',
        ]);
    }

    public function down(): void
    {
        Menu::query()->whereIn('process', [Process::EDUCORA_BIRTHDAYS, Process::EDUCORA_BIRTHDAYS_RESTRICTED])->delete();
    }
};
