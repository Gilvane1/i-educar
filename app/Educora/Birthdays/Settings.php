<?php

namespace App\Educora\Birthdays;

use Illuminate\Support\Facades\DB;

/** Configuração de aniversários da rede (school_id nulo) e sobreposições por escola. */
class Settings
{
    public const DEFAULT_GREETING = '🎉 Feliz aniversário, {nome}! A equipe da {escola_ou_rede} deseja a você um dia de alegria. Agradecemos por fazer parte da nossa comunidade escolar!';

    public const FEB29_RULES = [
        'feb28' => 'Em anos não bissextos, comemorar em 28 de fevereiro',
        'mar1' => 'Em anos não bissextos, comemorar em 1º de março',
    ];

    public static function network(int $institutionId): object
    {
        $row = DB::table('educora_birthday_settings')->where('institution_id', $institutionId)->whereNull('school_id')->first();
        $name = DB::table('pmieducar.instituicao')->where('cod_instituicao', $institutionId)->value('nm_instituicao');

        return (object) [
            'id' => $row?->id,
            'summary_enabled' => (bool) ($row?->summary_enabled ?? false),
            'summary_time' => $row?->summary_time ?? '07:00',
            'summary_recipients' => json_decode($row?->summary_recipients ?? '[]', true) ?: [],
            'greeting_enabled' => (bool) ($row?->greeting_enabled ?? false),
            'greeting_time' => $row?->greeting_time ?? '08:00',
            'greeting_template' => $row?->greeting_template ?: self::DEFAULT_GREETING,
            'network_name' => $row?->network_name ?: ($name ? trim($name) : 'rede municipal'),
            'feb29_rule' => $row?->feb29_rule ?? 'feb28',
            'time_zone' => $row?->time_zone ?: 'America/Sao_Paulo',
            'production_authorized_by' => $row?->production_authorized_by,
            'production_authorized_at' => $row?->production_authorized_at,
        ];
    }

    /** Configuração do resumo de uma escola (herda da rede o que não tiver). */
    public static function school(int $institutionId, int $schoolId): object
    {
        $net = self::network($institutionId);
        $row = DB::table('educora_birthday_settings')->where('institution_id', $institutionId)->where('school_id', $schoolId)->first();

        return (object) [
            'summary_enabled' => $row ? (bool) $row->summary_enabled : $net->summary_enabled,
            'summary_time' => $row?->summary_time ?? $net->summary_time,
            'summary_recipients' => $row ? (json_decode($row->summary_recipients ?? '[]', true) ?: []) : [],
            'time_zone' => $net->time_zone,
        ];
    }

    public static function saveNetwork(int $institutionId, array $values, int $userId): void
    {
        $values['updated_by'] = $userId;
        $values['updated_at'] = now();
        $exists = DB::table('educora_birthday_settings')->where('institution_id', $institutionId)->whereNull('school_id')->exists();
        if ($exists) {
            DB::table('educora_birthday_settings')->where('institution_id', $institutionId)->whereNull('school_id')->update($values);
        } else {
            DB::table('educora_birthday_settings')->insert($values + ['institution_id' => $institutionId, 'school_id' => null, 'created_at' => now()]);
        }
    }

    public static function saveSchool(int $institutionId, int $schoolId, array $values, int $userId): void
    {
        DB::table('educora_birthday_settings')->updateOrInsert(
            ['institution_id' => $institutionId, 'school_id' => $schoolId],
            $values + ['updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]
        );
    }
}
