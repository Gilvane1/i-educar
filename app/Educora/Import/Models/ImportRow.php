<?php

namespace App\Educora\Import\Models;

use App\Educora\Import\Fields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRow extends Model
{
    protected $table = 'educora_import_rows';

    protected $guarded = ['id'];

    protected $casts = [
        'data' => 'array',
        'messages' => 'array',
        'changes' => 'array',
        'candidates' => 'array',
        'processed_at' => 'datetime',
    ];

    public const ACTION_LABELS = [
        'create' => 'Novo',
        'update' => 'Atualização',
        'unchanged' => 'Sem alteração',
        'review' => 'Revisar correspondência',
        'invalid' => 'Linha com pendência',
        'unsupported' => 'Não gravado nesta versão',
        'example' => 'Linha de exemplo (ignorada)',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'batch_id');
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    /** "Aba Vínculos, linha 18: ..." */
    public function messageTexts(): array
    {
        $sheet = Fields::CATEGORIES[$this->category]['sheet'] ?? $this->sheet;

        return array_map(
            fn ($m) => "Aba {$sheet}, linha {$this->row_number}" . (!empty($m['field']) ? " ({$m['field']})" : '') . ': ' . $m['text'],
            $this->messages ?? []
        );
    }

    public function hasErrors(): bool
    {
        foreach ($this->messages ?? [] as $m) {
            if (($m['level'] ?? '') === 'erro') {
                return true;
            }
        }

        return false;
    }
}
