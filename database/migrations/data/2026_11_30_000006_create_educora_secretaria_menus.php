<?php

use App\Menu;
use App\Process;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Escola > Documentos
        $parent = Menu::query()->where('old', 21127)->firstOrFail();

        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_SECRETARIA], [
            'parent_id' => $parent->getKey(),
            'process' => Process::EDUCORA_SECRETARIA,
            'title' => 'Assistente de Secretaria',
            'description' => 'Educora: emitir, revisar e localizar declarações, ofícios, atas e demais documentos',
            'order' => 0,
            'parent_old' => 21127,
            'link' => '/educora/secretaria',
        ]);
        Menu::query()->updateOrCreate(['old' => Process::EDUCORA_SECRETARIA_RESTRICTED], [
            'parent_id' => $parent->getKey(),
            'process' => Process::EDUCORA_SECRETARIA_RESTRICTED,
            'title' => 'Assistente de Secretaria: documentos restritos',
            'description' => 'Educora: ocorrências (registro interno), revisão e contracheques (acesso restrito)',
            'order' => 1,
            'parent_old' => 21127,
            'link' => '/educora/secretaria?filtro=restritos',
        ]);
    }

    public function down(): void
    {
        Menu::query()->whereIn('process', [Process::EDUCORA_SECRETARIA, Process::EDUCORA_SECRETARIA_RESTRICTED])->delete();
    }
};
