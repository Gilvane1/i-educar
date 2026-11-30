<?php

namespace App\Educora\Import;

use Illuminate\Support\Facades\DB;

/**
 * Identificador estável da origem -> registro do i-Educar.
 * Chave: rede + sistema de origem + tipo de registro + código. O mesmo código em
 * outra rede (ou outra origem) é outro registro.
 */
class ExternalIds
{
    public const TABLE = 'educora_external_ids';

    public function __construct(private int $institutionId, private string $sourceSystem)
    {
    }

    public function find(string $type, ?string $externalId): ?int
    {
        if ($externalId === null || $externalId === '') {
            return null;
        }
        $id = DB::table(self::TABLE)
            ->where('institution_id', $this->institutionId)
            ->where('source_system', $this->sourceSystem)
            ->where('record_type', $type)
            ->where('external_id', $externalId)
            ->value('internal_id');

        return $id === null ? null : (int) $id;
    }

    /** Códigos de origem já ligados a um registro (para detectar conflitos). */
    public function codesFor(string $type, int $internalId): array
    {
        return DB::table(self::TABLE)
            ->where('institution_id', $this->institutionId)
            ->where('source_system', $this->sourceSystem)
            ->where('record_type', $type)
            ->where('internal_id', $internalId)
            ->pluck('external_id')->all();
    }

    /** Liga o código ao registro. Se já existir com outro registro, mantém o primeiro (não sobrescreve). */
    public function link(string $type, string $externalId, int $internalId, ?int $batchId = null): int
    {
        DB::statement(
            'INSERT INTO ' . self::TABLE . ' (institution_id, source_system, record_type, external_id, internal_id, batch_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, now(), now())
             ON CONFLICT (institution_id, source_system, record_type, external_id) DO NOTHING',
            [$this->institutionId, $this->sourceSystem, $type, $externalId, $internalId, $batchId]
        );

        return (int) $this->find($type, $externalId);
    }
}
