<?php

namespace App\Jobs\Educora;

use App\Educora\Portaria\Gate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envia os avisos de um evento da portaria fora da fila de atendimento. */
class SendGateNotices implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $eventUuid)
    {
    }

    public function handle(): void
    {
        Gate::deliverPending($this->eventUuid);
    }
}
