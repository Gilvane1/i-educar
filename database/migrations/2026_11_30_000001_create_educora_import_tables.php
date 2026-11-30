<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Educora — Importação de dados escolares.
 * Somente tabelas novas; nenhuma tabela do i-Educar é alterada.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Lote de importação (um arquivo enviado).
        Schema::create('educora_import_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('institution_id');
            $table->integer('school_id')->nullable();          // escola escolhida (operador de escola)
            $table->integer('year')->nullable();               // ano letivo de referência
            $table->integer('user_id');                        // quem enviou
            $table->string('source_system', 60);               // origem (ex.: "planilha-prefeitura")
            $table->string('kind', 20);                        // modelo | csv
            $table->string('category', 30)->nullable();        // para CSV: um tipo por arquivo
            $table->string('file_name', 191);
            $table->string('file_hash', 64)->index();
            $table->string('file_path', 191);
            $table->string('status', 20)->default('uploaded'); // uploaded|mapped|validated|processing|completed|partial|failed|canceled
            $table->jsonb('sheets')->nullable();               // abas/cabeçalhos encontrados
            $table->jsonb('mapping')->nullable();              // coluna do arquivo -> campo Educora
            $table->jsonb('counts')->nullable();               // novos, atualizações, ...
            $table->boolean('only_valid')->default(false);     // "Importar apenas registros válidos"
            $table->text('error')->nullable();
            $table->string('validation_fingerprint', 64)->nullable();
            $table->integer('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // Linhas do lote (dados temporários da validação).
        Schema::create('educora_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('educora_import_batches')->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('sheet', 60);
            $table->integer('row_number');
            $table->string('external_id', 80)->nullable();
            $table->jsonb('data');                             // valores normalizados
            $table->string('action', 20)->default('pending');  // create|update|unchanged|review|invalid|example
            $table->jsonb('messages')->nullable();             // pendências e avisos
            $table->jsonb('changes')->nullable();              // campo => [atual, proposto]
            $table->jsonb('candidates')->nullable();           // possíveis correspondências (revisão)
            $table->string('decision', 20)->nullable();        // revisão humana: link|create|skip
            $table->bigInteger('target_id')->nullable();
            $table->string('result', 20)->nullable();          // done|error|skipped
            $table->text('result_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'sheet', 'row_number']);
            $table->index(['batch_id', 'category', 'action']);
        });

        // Mapeamento salvo de colunas por rede, origem e tipo.
        Schema::create('educora_import_mappings', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->string('source_system', 60);
            $table->string('category', 30);
            $table->jsonb('mapping');
            $table->integer('user_id');
            $table->timestamps();
            $table->unique(['institution_id', 'source_system', 'category'], 'educora_import_mappings_unique');
        });

        // Identificador estável da origem -> registro do i-Educar.
        // O mesmo código pode existir em redes diferentes: a chave inclui a rede.
        Schema::create('educora_external_ids', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->string('source_system', 60);
            $table->string('record_type', 30);                 // pessoa_profissional|pessoa_aluno|pessoa_responsavel|vinculo|escola
            $table->string('external_id', 80);
            $table->bigInteger('internal_id');
            $table->bigInteger('batch_id')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'source_system', 'record_type', 'external_id'], 'educora_external_ids_unique');
            $table->index(['record_type', 'internal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('educora_external_ids');
        Schema::dropIfExists('educora_import_mappings');
        Schema::dropIfExists('educora_import_rows');
        Schema::dropIfExists('educora_import_batches');
    }
};
