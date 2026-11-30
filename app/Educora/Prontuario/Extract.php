<?php

namespace App\Educora\Prontuario;

use App\Educora\Secretaria\Renderer;
use Illuminate\Support\Str;

/**
 * Extrato do prontuário: somente as seções escolhidas. Ocorrências, anotações reservadas da
 * coordenação e anexos pedagógicos NUNCA entram no extrato (não são seções disponíveis).
 */
class Extract
{
    public const SECTIONS = [
        'identificacao' => 'Identificação e responsáveis',
        'trajetoria' => 'Trajetória escolar',
        'academica' => 'Vida acadêmica (notas e frequência)',
        'documentos' => 'Documentos emitidos',
    ];

    public static function text(array $record, array $sections, ?int $year, string $purpose): string
    {
        $t = $record['tabs'];
        $lines = ['Finalidade: ' . $purpose, 'Aluno(a): ' . ($record['student']['nome_aluno'] ?? '—')];
        if ($year) {
            $lines[] = 'Período: ano letivo de ' . $year;
        }
        foreach (array_intersect(array_keys(self::SECTIONS), $sections) as $s) {
            $lines[] = '';
            $lines[] = mb_strtoupper(self::SECTIONS[$s]);
            if ($s === 'identificacao') {
                $lines[] = 'Nome: ' . $t['identificacao']['nome'] . ($t['identificacao']['nascimento'] ? ' — nascimento: ' . date('d/m/Y', strtotime($t['identificacao']['nascimento'])) : '');
                foreach ($t['identificacao']['responsaveis'] as $g) {
                    $lines[] = "{$g['vinculo']}: {$g['nome']}";
                }
            }
            if ($s === 'trajetoria') {
                foreach ($t['trajetoria'] as $m) {
                    if ($year && (int) $m['ano'] !== $year) {
                        continue;
                    }
                    $lines[] = "{$m['ano']} — {$m['escola']} — " . ($m['serie'] ?? '') . " — situação: {$m['situacao']}";
                }
            }
            if ($s === 'academica') {
                if ($t['academica']['pendente']) {
                    $lines[] = $t['academica']['mensagem'];
                } else {
                    foreach ($t['academica']['notas'] as $n) {
                        $lines[] = "{$n->nome} — etapa {$n->etapa}: " . ($n->nota_arredondada ?? 'sem lançamento');
                    }
                    $lines[] = 'Faltas por etapa: ' . collect($t['academica']['faltas'])->map(fn ($f) => "etapa {$f->etapa}: {$f->quantidade}")->implode('; ');
                }
                $lines[] = 'Origem: ' . $t['academica']['origem'];
            }
            if ($s === 'documentos') {
                foreach ($t['documentos'] as $d) {
                    $lines[] = $d->template_key . ($d->number ? ' nº ' . $d->number . '/' . $d->number_year : '') . ' — ' . $d->status;
                }
            }
        }

        return implode("\n", $lines);
    }

    public static function html(int $institutionId, ?int $schoolId, string $text): string
    {
        $doc = (object) ['institution_id' => $institutionId, 'school_id' => $schoolId, 'status' => 'issued', 'number' => null,
            'number_year' => null, 'issued_at' => now(), 'uuid' => (string) Str::uuid(), 'template_version' => 1];

        return Renderer::html($doc, ['texto' => $text], '{{texto}}', 'Extrato do prontuário escolar', ['Secretaria escolar']);
    }
}
