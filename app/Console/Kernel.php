<?php

namespace App\Console;

use App\Jobs\CheckInstitutionConfigurationsJob;
use App\Jobs\TenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->job(new TenantsJob(CheckInstitutionConfigurationsJob::class))->cron('0 8 1 1 *');

        $schedule->command('notifications:delete')->saturdays()->dailyAt('04:00');

        $schedule->command('audit:reconcile')->dailyAt('03:30')->withoutOverlapping();

        // Educora: aniversários (resumo da direção e felicitação) — confere a cada minuto o horário
        // local configurado. Independente da grade das 6h (que roda no i-Diário).
        $schedule->command('educora:aniversarios executar')->everyMinute()->withoutOverlapping(10);

        // Educora: reenvia avisos da portaria que falharam (W-API fora do ar). Incertos nunca são repetidos.
        $schedule->command('educora:portaria reenviar')->everyMinute()->withoutOverlapping(5);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
