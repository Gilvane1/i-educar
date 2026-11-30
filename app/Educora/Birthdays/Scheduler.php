<?php

namespace App\Educora\Birthdays;

use App\Educora\WhatsApp\Config;
use App\Educora\WhatsApp\Gateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Chamado a cada minuto pelo agendador do Laravel (schedule:work / cron).
 * Trava de cache impede execução simultânea; as chaves únicas no banco impedem
 * envio repetido mesmo que a trava falhe.
 */
class Scheduler
{
    public static function tick(?CarbonImmutable $now = null): array
    {
        $lock = Cache::lock('educora:birthdays:tick', 240);
        if (!$lock->get()) {
            return ['_' => 'outra execução em andamento'];
        }
        try {
            $report = [];
            $institutions = DB::table('pmieducar.instituicao')->where('ativo', 1)->pluck('cod_instituicao');
            foreach ($institutions as $institutionId) {
                $report[$institutionId] = self::runInstitution((int) $institutionId, $now);
            }

            return $report;
        } finally {
            $lock->release();
        }
    }

    public static function runInstitution(int $institutionId, ?CarbonImmutable $now = null): array
    {
        $net = Settings::network($institutionId);
        $local = ($now ?? CarbonImmutable::now())->setTimezone($net->time_zone);
        $today = CarbonImmutable::create($local->year, $local->month, $local->day, 0, 0, 0, $net->time_zone);
        $mode = Config::effectiveMode($institutionId);
        $dispatcher = new Dispatcher($institutionId, new Gateway($mode));
        $schools = DB::table('pmieducar.escola')->where('ref_cod_instituicao', $institutionId)->where('ativo', 1)->pluck('cod_escola')->map(fn ($v) => (int) $v)->all();
        $out = [];

        if ($net->greeting_enabled && $local->format('H:i') >= $net->greeting_time) {
            $key = "educora:birthdays:greet:{$institutionId}:{$today->toDateString()}:{$mode}";
            if (Cache::add($key, 1, 60 * 60 * 26)) {
                $out['felicitacoes'] = $dispatcher->runGreetings($today, $schools);
                Log::info("[Educora Aniversários] rede={$institutionId} felicitações {$today->toDateString()} modo={$mode}: " . count($out['felicitacoes']) . ' pessoa(s)');
            }
        }

        foreach ($schools as $schoolId) {
            $school = Settings::school($institutionId, $schoolId);
            if (!$school->summary_enabled || $local->format('H:i') < $school->summary_time) {
                continue;
            }
            $key = "educora:birthdays:summary:{$institutionId}:{$schoolId}:{$today->toDateString()}:{$mode}";
            if (Cache::add($key, 1, 60 * 60 * 26)) {
                $out['resumo'][$schoolId] = $dispatcher->runSummary($today, $schoolId);
            }
        }

        return $out;
    }
}
