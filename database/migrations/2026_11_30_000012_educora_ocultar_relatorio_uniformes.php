<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Educora: o módulo de distribuição de uniformes foi retirado do i-Educar (tabela
 * pmieducar.distribuicao_uniforme não existe mais), mas o pacote de relatórios ainda cria o menu.
 * O relatório sempre falharia; o menu é desativado (não apagado) para poder voltar se o módulo voltar.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('public.menus')->where('link', '/module/Reports/DistributionOfUniformPerStudent')->update(['active' => false]);
    }

    public function down(): void
    {
        DB::table('public.menus')->where('link', '/module/Reports/DistributionOfUniformPerStudent')->update(['active' => true]);
    }
};
