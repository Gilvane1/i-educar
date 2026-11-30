<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Educora: compatibilidade do pacote oficial de relatórios (branch 2.11) com o i-Educar atual.
 * Entre março e julho de 2026 o i-Educar removeu visões "tradutoras" antigas (endereço, módulos,
 * auditoria e históricos), mas o pacote de relatórios ainda as consulta. Recria-as com o texto
 * original (recuperado do histórico do i-Educar) sobre as tabelas novas, mais duas visões vazias
 * para tabelas de módulos retirados (complemento da escola e transporte do aluno).
 * Roda depois das remoções do núcleo; é idempotente (CREATE OR REPLACE).
 */
return new class extends Migration
{
    private const ORDEM = [
        'public.pais', 'public.uf', 'public.municipio', 'public.bairro', 'public.logradouro',
        'cadastro.endereco_pessoa', 'cadastro.endereco_externo',
        'pmieducar.escola_complemento', 'modules.transporte_aluno',
        'relatorio.view_modulo', 'relatorio.view_dados_modulo', 'relatorio.view_auditoria',
        'relatorio.view_historico_9_anos', 'relatorio.view_historico_9anos_extra_curricular',
        'relatorio.view_historico_series_anos', 'relatorio.view_historico_series_anos_extra_curricular',
    ];

    public function up(): void
    {
        DB::unprepared('CREATE EXTENSION IF NOT EXISTS hstore WITH SCHEMA relatorio');
        DB::unprepared(file_get_contents(database_path('sqls/educora-relatorio/relatorio.get_valor_campo_auditoria.sql')));
        foreach (self::ORDEM as $nome) {
            DB::unprepared(file_get_contents(database_path("sqls/educora-relatorio/views/{$nome}.sql")));
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::ORDEM) as $nome) {
            [$schema, $view] = explode('.', $nome);
            $view = $view === 'view_historico_9_anos' ? 'view_historico_9anos' : $view;
            DB::unprepared("DROP VIEW IF EXISTS {$schema}.{$view}");
        }
    }
};
