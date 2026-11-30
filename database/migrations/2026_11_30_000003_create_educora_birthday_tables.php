<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Educora — Aniversariantes e mensagens de WhatsApp (W-API).
 * Somente tabelas novas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Preferências da pessoa (independentes do cadastro e do vínculo).
        Schema::create('educora_person_preferences', function (Blueprint $table) {
            $table->id();
            $table->integer('person_id');                       // cadastro.pessoa.idpes
            $table->integer('institution_id');
            $table->boolean('show_in_birthday_list')->default(true);
            $table->boolean('receive_birthday_whatsapp')->default(false); // importar telefone NÃO ativa
            $table->integer('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['person_id', 'institution_id'], 'educora_person_preferences_unique');
        });

        // Configuração da rede (school_id nulo) e de cada escola (sobrepõe horário/destinatários do resumo).
        Schema::create('educora_birthday_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('institution_id');
            $table->integer('school_id')->nullable();
            $table->boolean('summary_enabled')->default(false);
            $table->string('summary_time', 5)->default('07:00');
            $table->jsonb('summary_recipients')->nullable();    // [{nome, telefone}] autorizados
            $table->boolean('greeting_enabled')->default(false); // só na linha da rede
            $table->string('greeting_time', 5)->default('08:00');
            $table->text('greeting_template')->nullable();
            $table->string('network_name', 191)->nullable();
            $table->string('feb29_rule', 10)->default('feb28');  // feb28 | mar1
            $table->string('time_zone', 60)->default('America/Sao_Paulo');
            $table->integer('production_authorized_by')->nullable(); // administrador que liberou envios reais
            $table->timestamp('production_authorized_at')->nullable();
            $table->integer('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'school_id'], 'educora_birthday_settings_unique');
        });
        // unique com school_id nulo não impede duas linhas de rede no PostgreSQL: índice parcial.
        \Illuminate\Support\Facades\DB::statement(
            'CREATE UNIQUE INDEX educora_birthday_settings_network ON educora_birthday_settings (institution_id) WHERE school_id IS NULL'
        );

        // Mensagens de WhatsApp da Educora no i-Educar (resumo e felicitação), com unicidade.
        Schema::create('educora_whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('unique_key', 191)->unique();
            $table->string('purpose', 40);                      // birthday_summary | birthday_greeting
            $table->string('mode', 15);                         // simulation | test | production
            $table->integer('institution_id');
            $table->integer('school_id')->nullable();
            $table->integer('person_id')->nullable();
            $table->string('recipient_label', 120)->nullable();
            $table->string('masked_destination', 30)->nullable();
            $table->date('reference_date');
            $table->string('status', 20)->default('pending');   // simulated|pending|processing|accepted|failed|uncertain|skipped
            $table->text('message')->nullable();
            $table->string('provider_message_id', 120)->nullable();
            $table->string('error', 500)->nullable();
            $table->smallInteger('attempts')->default(0);
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();     // só com confirmação de entrega (webhook)
            $table->timestamps();
            $table->index(['purpose', 'reference_date', 'status'], 'educora_whatsapp_messages_purpose_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('educora_whatsapp_messages');
        Schema::dropIfExists('educora_birthday_settings');
        Schema::dropIfExists('educora_person_preferences');
    }
};
