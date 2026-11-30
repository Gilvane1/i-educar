<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Educora — Assistente de Secretaria. Somente tabelas novas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Cabeçalho, rodapé e signatários por rede (school_id nulo) e por escola.
        Schema::create('educora_doc_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id')->nullable();
            $table->string('city_hall', 191)->nullable();        // Prefeitura Municipal de ...
            $table->string('department', 191)->nullable();       // Secretaria Municipal de Educação
            $table->string('school_name', 191)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('contacts', 255)->nullable();
            $table->string('footer', 255)->nullable();
            $table->string('logo_path', 191)->nullable();        // logo/brasão autorizado (disco privado)
            $table->jsonb('signers')->nullable();               // [{nome, cargo}]
            $table->integer('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'school_id'], 'educora_doc_settings_unique');
        });
        DB::statement('CREATE UNIQUE INDEX educora_doc_settings_network ON educora_doc_settings (institution_id) WHERE school_id IS NULL');

        // Sequência de numeração por rede/escola, tipo e ano (travada na emissão).
        Schema::create('educora_doc_sequences', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id')->default(0);
            $table->string('template_key', 40);
            $table->integer('year');
            $table->integer('last_number')->default(0);
            $table->unique(['institution_id', 'school_id', 'template_key', 'year'], 'educora_doc_sequences_unique');
        });

        // Documento: rascunho, em revisão, emitido, cancelado, substituído.
        Schema::create('educora_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('institution_id');
            $table->integer('school_id')->nullable();
            $table->string('template_key', 40);
            $table->string('variant', 40)->nullable();
            $table->integer('template_version');
            $table->string('status', 20)->default('draft');
            $table->boolean('restricted')->default(false);       // ocorrência interna, contracheque
            $table->integer('number')->nullable();
            $table->integer('number_year')->nullable();
            $table->string('subject_type', 20)->nullable();     // aluno | servidor | setor
            $table->bigInteger('subject_id')->nullable();       // matrícula ou pessoa
            $table->string('subject_label', 191)->nullable();
            $table->jsonb('fields');                            // dados preenchidos (rascunho e emissão)
            $table->text('issued_html')->nullable();            // cópia fiel da versão emitida
            $table->string('pdf_path', 191)->nullable();
            $table->string('pdf_hash', 64)->nullable();
            $table->bigInteger('parent_id')->nullable();        // via da família -> ocorrência; protocolo -> requerimento
            $table->bigInteger('replaces_id')->nullable();
            $table->bigInteger('replaced_by_id')->nullable();
            $table->string('response_status', 20)->nullable();  // autorização: waiting|authorized|denied
            $table->jsonb('response')->nullable();              // resposta / ciência / manifestação (eventos distintos)
            $table->integer('author_id');
            $table->integer('reviewed_by')->nullable();
            $table->integer('issued_by')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->integer('canceled_by')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'school_id', 'template_key', 'status'], 'educora_documents_search');
            $table->index(['subject_type', 'subject_id']);
        });
        // Nunca dois documentos com o mesmo número no mesmo tipo/ano/unidade.
        DB::statement('CREATE UNIQUE INDEX educora_documents_number_unique ON educora_documents (institution_id, coalesce(school_id, 0), template_key, number_year, number) WHERE number IS NOT NULL');

        // Histórico: quem criou, revisou, emitiu, baixou, cancelou, registrou resposta/ciência.
        Schema::create('educora_doc_events', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('document_id')->index();
            $table->string('event', 40);
            $table->integer('user_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Contracheque: segunda via do documento OFICIAL da folha (importado), nunca calculado.
        Schema::create('educora_payslips', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('person_id');                       // servidor
            $table->string('competence', 7);                    // AAAA-MM
            $table->string('source', 120);                      // origem oficial informada
            $table->string('file_path', 191);
            $table->string('file_hash', 64);
            $table->integer('uploaded_by');
            $table->timestamps();
            $table->unique(['institution_id', 'person_id', 'competence', 'file_hash'], 'educora_payslips_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('educora_payslips');
        Schema::dropIfExists('educora_doc_events');
        Schema::dropIfExists('educora_documents');
        Schema::dropIfExists('educora_doc_sequences');
        Schema::dropIfExists('educora_doc_settings');
    }
};
