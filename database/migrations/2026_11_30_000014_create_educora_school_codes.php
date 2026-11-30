<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Educora: código de acesso de cada escola (1ª tela da entrada única). Gera um código para cada escola ativa,
 * a partir das iniciais do nome + código da escola (ex.: "EEF-02"); a gestão pode trocar depois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('educora_school_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->integer('school_id')->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $schools = DB::table('pmieducar.escola as e')->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')
            ->leftJoin('cadastro.juridica as j', 'j.idpes', '=', 'e.ref_idpes')
            ->where('e.ativo', 1)->get(['e.cod_escola', DB::raw('coalesce(j.fantasia, p.nome) as nome')]);
        foreach ($schools as $s) {
            $words = array_filter(preg_split('/\s+/', (string) Str::ascii($s->nome)) ?: [],
                fn ($w) => mb_strlen($w) > 2);
            $initials = strtoupper(implode('', array_map(fn ($w) => $w[0], array_slice(array_values($words), 0, 4)))) ?: 'ESC';
            DB::table('educora_school_codes')->insert(['code' => $initials . '-' . str_pad((string) $s->cod_escola, 2, '0', STR_PAD_LEFT),
                'school_id' => $s->cod_escola, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('educora_school_codes');
    }
};
