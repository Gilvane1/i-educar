<?php

namespace App\Jobs\Educora;

use App\Educora\Import\Context;
use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportRow;
use App\Educora\Import\Writer;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Grava um lote confirmado. Único por lote: duplo clique ou reenvio do job não duplicam.
 * Pode ser reexecutado após falha: o Writer pula as linhas já gravadas.
 */
class ProcessImportBatch implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $batchId)
    {
    }

    public function uniqueId(): string
    {
        return 'educora-import-' . $this->batchId;
    }

    public function handle(): void
    {
        $batch = ImportBatch::query()->findOrFail($this->batchId);
        if ($batch->status !== 'processing') {
            return;
        }
        $user = User::query()->findOrFail($batch->confirmed_by);
        // Rede calculada pelo usuário (não pelo lote) e comparada com a do lote.
        $ctx = new Context($user, $batch->school_id);
        if ($ctx->institutionId !== (int) $batch->institution_id) {
            $batch->update(['status' => 'failed', 'error' => 'O usuário que confirmou não pertence à rede deste lote.']);

            return;
        }

        try {
            $batch->update(['started_at' => $batch->started_at ?? now(), 'error' => null]);
            (new Writer($ctx, $batch))->run();

            $rows = ImportRow::query()->where('batch_id', $batch->id);
            $errors = (clone $rows)->where('result', 'error')->count();
            $pending = (clone $rows)->whereIn('action', ['invalid', 'review', 'unsupported'])->whereNull('result')
                ->where(fn ($q) => $q->where('action', '!=', 'review')->orWhereNull('decision')->orWhere('decision', 'skip'))
                ->count();
            $counts = $batch->counts ?? [];
            $counts['gravados'] = (clone $rows)->where('result', 'done')->count();
            $counts['erros_gravacao'] = $errors;

            $batch->update([
                'status' => ($errors > 0 || $pending > 0) ? 'partial' : 'completed',
                'counts' => $counts,
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
            $batch->update(['status' => 'failed', 'error' => 'A gravação foi interrompida. Use "Retomar" para continuar sem duplicar o que já foi gravado.']);
        }
    }
}
