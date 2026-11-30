<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Educora — Prontuário escolar e Apuração de ocorrências. Somente tabelas novas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Acompanhamento pedagógico (atendimentos, estratégias, adaptações, PEI, retornos).
        Schema::create('educora_pedagogical_notes', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id');
            $table->integer('student_person_id');               // aluno (cadastro.pessoa)
            $table->string('kind', 20);                         // atendimento|estrategia|adaptacao|pei|retorno|conquista
            $table->string('title', 191);
            $table->text('guidance')->nullable();               // orientação ao professor (visível à equipe da turma)
            $table->text('restricted_notes')->nullable();       // relatório reservado (restrito)
            $table->string('attachment_path', 191)->nullable(); // anexo sempre restrito
            $table->string('responsible', 120)->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 15)->default('aberto');    // aberto|concluido
            $table->date('concluded_at')->nullable();
            $table->integer('author_id');
            $table->timestamps();
            $table->index(['student_person_id', 'school_id']);
        });

        // Configuração do rito pela rede (nada é inventado: sem configuração, abertura formal fica pendente).
        Schema::create('educora_case_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id')->unique();
            $table->string('procedure_name', 120)->nullable();  // nome oficial do procedimento
            $table->string('regulation', 255)->nullable();     // norma/regimento aplicável
            $table->string('regulation_version', 60)->nullable();
            $table->integer('statement_days')->nullable();      // prazo de manifestação (dias)
            $table->boolean('appeal_allowed')->default(false);
            $table->integer('appeal_days')->nullable();
            $table->string('review_authority', 120)->nullable();
            $table->string('protection_protocol', 255)->nullable(); // protocolo local de proteção imediata
            $table->string('retention', 255)->nullable();      // guarda e destinação dos registros
            $table->integer('updated_by')->nullable();
            $table->timestamps();
        });

        // Fato registrado uma única vez.
        Schema::create('educora_cases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('institution_id');
            $table->integer('school_id');                       // escola de origem (a nova escola não herda acesso)
            $table->string('status', 20)->default('registro'); // registro|triagem|apuracao|decisao|encerrado|arquivado
            $table->date('fact_date');
            $table->string('fact_time', 5)->nullable();
            $table->string('place', 191)->nullable();
            $table->text('description');                       // descrição objetiva
            $table->text('observed_facts')->nullable();        // observado diretamente
            $table->text('third_party_reports')->nullable();   // relatos de terceiros
            $table->text('unconfirmed_info')->nullable();      // informações não confirmadas
            $table->integer('registered_by');
            $table->jsonb('triage')->nullable();               // {decisao, justificativa, por, em}
            $table->jsonb('protection')->nullable();           // encaminhamento de proteção imediata
            $table->integer('protocol_number')->nullable();
            $table->integer('protocol_year')->nullable();
            $table->jsonb('formal')->nullable();               // objeto, norma, versão, autoridade, designados, prazos
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'school_id', 'status']);
        });

        // Participação individual: cada estudante tem manifestação, comunicação e decisão próprias.
        Schema::create('educora_case_participants', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('case_id')->index();
            $table->integer('registration_id');                 // matrícula
            $table->integer('student_person_id');
            $table->string('participation', 30)->default('envolvido'); // envolvido|identificacao_incorreta
            $table->jsonb('decision')->nullable();              // decisão vigente
            $table->jsonb('decision_history')->nullable();      // versões anteriores (restrito)
            $table->jsonb('appeal')->nullable();
            $table->jsonb('followup')->nullable();
            $table->timestamps();
            $table->unique(['case_id', 'registration_id']);
        });

        // Relatos, manifestações, documentos e comunicações (com autoria, data e origem).
        Schema::create('educora_case_records', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('case_id')->index();
            $table->bigInteger('participant_id')->nullable();   // a quem se refere
            $table->string('kind', 30);                         // relato|versao_estudante|manifestacao_familia|documento_apresentado|comunicacao_enviada|comunicacao_entregue|ciencia|correcao|nota_interna|vista
            $table->string('origin', 120)->nullable();          // quem relatou / meio
            $table->text('content')->nullable();
            $table->string('visibility', 15)->default('interno'); // interno | envolvido (pode ir na via do próprio estudante)
            $table->string('attachment_path', 191)->nullable(); // anexo (disco privado; acesso só pelos autos)
            $table->integer('author_id');
            $table->timestamp('created_at')->useCurrent();
        });

        // Trilha de acesso: quem consultou, exportou ou alterou.
        Schema::create('educora_case_access_log', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('case_id')->index();
            $table->integer('user_id');
            $table->string('action', 30);
            $table->string('detail', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['educora_case_access_log', 'educora_case_records', 'educora_case_participants', 'educora_cases', 'educora_case_settings', 'educora_pedagogical_notes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
