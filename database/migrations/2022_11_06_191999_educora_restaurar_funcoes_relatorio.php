<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Educora: o i-Educar 2.11 removeu 15 funções "relatorio.*" (migração 2026_03_10_181959), mas o pacote
 * oficial de relatórios (portabilis/i-educar-reports-package, branch 2.11) ainda depende delas
 * (histórico escolar, boletim, ficha etc.). Esta migração as recria com o texto original, recuperado
 * do histórico do i-Educar. É idempotente (CREATE OR REPLACE) e roda antes das migrações do pacote.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A view de histórico EJA do pacote usa hstore no esquema relatorio (removida no i-Educar 2.11).
        DB::unprepared('CREATE EXTENSION IF NOT EXISTS hstore WITH SCHEMA relatorio');

        // Algumas funções chamam outras da lista; a validação do corpo fica para a hora da chamada.
        DB::unprepared('SET check_function_bodies = false');
        try {
            foreach (glob(database_path('sqls/educora-relatorio/*.sql')) as $file) {
                DB::unprepared(file_get_contents($file));
            }
        } finally {
            DB::unprepared('SET check_function_bodies = true');
        }
    }

    public function down(): void
    {
        // Mantém as funções: views do pacote de relatórios dependem delas.
    }
};
