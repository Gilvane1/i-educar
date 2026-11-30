<?php

namespace App\Educora\Import\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $table = 'educora_import_batches';

    protected $guarded = ['id'];

    protected $casts = [
        'sheets' => 'array',
        'mapping' => 'array',
        'counts' => 'array',
        'only_valid' => 'boolean',
        'confirmed_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'uploaded' => 'Arquivo enviado',
        'mapped' => 'Colunas associadas',
        'validated' => 'Prévia pronta',
        'processing' => 'Gravando',
        'completed' => 'Concluído',
        'partial' => 'Concluído com pendências',
        'failed' => 'Falhou',
        'canceled' => 'Cancelado',
    ];

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'batch_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
