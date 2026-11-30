<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Educora — Portaria escolar (entrada e saída). Somente tabelas novas.
 * Movimentação de portaria é separada da frequência por aula.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Carteirinha: identificador aleatório e revogável (o QR não contém dados pessoais).
        Schema::create('educora_student_cards', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('student_person_id');
            $table->string('token', 64)->unique();
            $table->string('status', 10)->default('active');    // active | revoked
            $table->integer('issued_by');
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 200)->nullable();
            $table->index(['student_person_id', 'status']);
        });

        // Avisos por escola (entrada e saída separados) e modelos editáveis.
        Schema::create('educora_gate_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id')->unique();
            $table->boolean('notify_entry')->default(false);
            $table->boolean('notify_exit')->default(false);
            $table->text('entry_template')->nullable();
            $table->text('exit_template')->nullable();
            $table->string('time_zone', 60)->default('America/Sao_Paulo');
            $table->integer('updated_by')->nullable();
            $table->timestamps();
        });

        // Quem recebe avisos / quem pode retirar / saída desacompanhada (cada um é um tipo).
        Schema::create('educora_pickup_people', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('student_person_id');
            $table->string('kind', 20);                         // aviso | retirada | sozinho | emergencia
            $table->string('name', 120)->nullable();
            $table->string('relation', 60)->nullable();
            $table->string('document_hint', 20)->nullable();    // ex.: final do documento, para conferência
            $table->string('phone', 20)->nullable();            // normalizado 55DDDNNNNNNNNN
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('restricted')->default(false);      // restrição vigente: encaminhar à direção
            $table->string('restriction_note', 200)->nullable();
            $table->boolean('active')->default(true);
            $table->integer('created_by');
            $table->timestamps();
            $table->index(['student_person_id', 'kind', 'active']);
        });

        // Movimentação: hora real do evento x hora do registro; correção preserva o original.
        Schema::create('educora_gate_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('institution_id');
            $table->integer('school_id');
            $table->integer('student_person_id');
            $table->integer('registration_id')->nullable();
            $table->string('kind', 10);                         // entrada | saida
            $table->timestamp('occurred_at');                   // hora real da passagem
            $table->timestamp('recorded_at');                   // hora em que o agente registrou
            $table->string('method', 25);                       // qr | leitor_usb | manual | lancamento_posterior
            $table->integer('operator_id');
            $table->jsonb('release')->nullable();               // saída: modalidade, quem retirou, quem conferiu
            $table->string('status', 12)->default('valido');    // valido | corrigido | anulado
            $table->bigInteger('corrected_from_id')->nullable();
            $table->string('correction_reason', 300)->nullable();
            $table->string('client_key', 64)->nullable()->unique(); // repetição da mesma requisição (rede instável)
            $table->timestamps();
            $table->index(['school_id', 'occurred_at']);
            $table->index(['student_person_id', 'occurred_at']);
        });

        // Tentativa de retirada (não é saída): encaminhada à direção.
        Schema::create('educora_gate_attempts', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id');
            $table->integer('student_person_id');
            $table->string('person_name', 120)->nullable();
            $table->string('reason', 200);
            $table->integer('operator_id');
            $table->string('status', 20)->default('encaminhado'); // encaminhado | resolvido
            $table->text('resolution')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['educora_gate_attempts', 'educora_gate_events', 'educora_pickup_people', 'educora_gate_settings', 'educora_student_cards'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
