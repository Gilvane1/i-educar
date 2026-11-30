<?php

namespace App\Educora\Import;

use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportRow;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Planilhas geradas pela Educora: modelo de importação e relatório de pendências.
 * Todo valor vindo do usuário é gravado como TEXTO explícito (nunca fórmula).
 */
class Spreadsheets
{
    /** Exemplos fictícios, claramente marcados: o validador ignora códigos "EXEMPLO-...". */
    public const EXAMPLES = [
        'escolas' => [['EXEMPLO-ESC-001', 'Escola Municipal Exemplo (fictícia)', 'Município Exemplo', '']],
        'profissionais' => [
            ['EXEMPLO-PROF-001', 'Ana Exemplo Fictícia', 'Ana', '15/03/1985', 'F', '', '(11) 90000-0001', '000123'],
            ['EXEMPLO-PROF-002', 'Carlos Exemplo Fictício', '', '', 'M', '', '', ''],
        ],
        'vinculos' => [
            ['EXEMPLO-PROF-001', 'EXEMPLO-ESC-001', 'Secretário(a) Escolar', 'Efetivo', '2026', '01/02/2026', '', 'ativo', '40', 'matutino'],
            ['EXEMPLO-PROF-002', 'EXEMPLO-ESC-001', 'Porteiro', 'Terceirizado', '2026', '01/02/2026', '', 'ativo', '44', ''],
        ],
        'alunos' => [['EXEMPLO-ALU-001', 'Bruno Exemplo Fictício', '10/08/2016', '', 'M', '']],
        'responsaveis' => [['EXEMPLO-ALU-001', 'EXEMPLO-RESP-001', 'Maria Exemplo Fictícia', 'mãe', '(11) 90000-0002', '', '']],
        'turmas' => [['EXEMPLO-ESC-001', '2026', 'EXEMPLO-TUR-001', '3º ano', '3º ano A', 'matutino']],
        'matriculas' => [['EXEMPLO-ALU-001', 'EXEMPLO-ESC-001', '2026', 'EXEMPLO-TUR-001', '0001234', 'cursando', '05/02/2026']],
    ];

    public static function template(?array $only = null, array $rowsByCategory = [], bool $withExamples = true): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('Educora')->setTitle('Modelo Educora de importação');

        $info = $book->getActiveSheet();
        $info->setTitle('Leia-me');
        $lines = [
            'MODELO EDUCORA DE IMPORTAÇÃO',
            '',
            'Como usar:',
            '1. Preencha somente as abas que for importar. Abas vazias são ignoradas (ex.: só "Profissionais" e "Vínculos").',
            '2. Colunas com * são obrigatórias. Uma célula vazia NÃO apaga o valor que já existe no cadastro.',
            '3. Linhas cujo código começa com EXEMPLO- são exemplos fictícios e são IGNORADAS na importação. Apague ou substitua.',
            '4. Datas: DD/MM/AAAA. Códigos e matrículas: digite como texto (zeros à esquerda são preservados).',
            '5. O "Código ... na origem" é o identificador do sistema antigo: use sempre o mesmo para a mesma pessoa.',
            '6. Uma pessoa pode ter vários vínculos (escolas ou funções): uma linha por vínculo na aba Vínculos.',
            '7. Escola na aba Vínculos: código INEP, código do i-Educar ou o código da aba Escolas.',
            '8. Importar telefone não ativa nenhum envio de WhatsApp.',
            '',
            '9. Turmas: a planilha associa a turmas JÁ cadastradas no i-Educar (mesma escola, ano e nome). Não cria turmas.',
            '10. Matrículas: cria matrícula em curso + enturmação só para quem ainda não tem matrícula em curso no ano.',
            '    Transferência, remanejamento, abandono e outras situações: pela tela de matrícula do i-Educar.',
        ];
        foreach ($lines as $i => $text) {
            $info->setCellValueExplicit([1, $i + 1], $text, DataType::TYPE_STRING);
        }
        $info->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $info->getColumnDimension('A')->setWidth(120);

        foreach (Fields::ORDER as $category) {
            if ($only && !in_array($category, $only, true)) {
                continue;
            }
            $def = Fields::category($category);
            $sheet = $book->createSheet();
            $sheet->setTitle($def['sheet']);
            $col = 1;
            foreach ($def['fields'] as $field => [$label, $required]) {
                $sheet->setCellValueExplicit([$col, 1], $label . ($required ? ' *' : ''), DataType::TYPE_STRING);
                $sheet->getColumnDimensionByColumn($col)->setWidth(max(14, min(40, mb_strlen($label) + 4)));
                // Códigos, CPF, telefone e matrícula como TEXTO: o Excel não remove zeros à esquerda.
                if (preg_match('/codigo|cpf|telefone|matricula|escola|turma/', $field)) {
                    $sheet->getStyle([$col, 2, $col, 1000])->getNumberFormat()->setFormatCode('@');
                }
                $col++;
            }
            $sheet->getStyle([1, 1, $col - 1, 1])->getFont()->setBold(true);
            $sheet->getStyle([1, 1, $col - 1, 1])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CDE8E5');
            $sheet->freezePane('A2');

            $data = $rowsByCategory[$category] ?? ($withExamples ? self::EXAMPLES[$category] : []);
            foreach (array_values($data) as $r => $values) {
                foreach (array_values($values) as $c => $value) {
                    $sheet->setCellValueExplicit([$c + 1, $r + 2], (string) $value, DataType::TYPE_STRING);
                }
                if (str_starts_with((string) ($values[0] ?? ''), 'EXEMPLO')) {
                    $sheet->getStyle([1, $r + 2, $col - 1, $r + 2])->getFont()->setItalic(true)->getColor()->setRGB('7B8B8F');
                }
            }
        }
        $book->setActiveSheetIndex(0);

        return self::save($book);
    }

    public static function pending(ImportBatch $batch): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Pendências');
        $headers = ['Aba', 'Linha', 'Código', 'Situação', 'Campo', 'Motivo e orientação'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValueExplicit([$i + 1, 1], $h, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        $line = 2;
        $rows = ImportRow::query()->where('batch_id', $batch->id)
            ->where(fn ($q) => $q->whereIn('action', ['invalid', 'review', 'unsupported'])->orWhere('result', 'error')
                ->orWhereRaw("jsonb_array_length(coalesce(messages, '[]'::jsonb)) > 0"))
            ->orderBy('category')->orderBy('row_number')->get();
        foreach ($rows as $row) {
            $sheetName = Fields::CATEGORIES[$row->category]['sheet'] ?? $row->sheet;
            $messages = $row->messages ?: [];
            if ($row->result === 'error') {
                $messages[] = ['level' => 'erro', 'field' => null, 'text' => 'não gravado: ' . $row->result_message];
            }
            foreach ($messages as $m) {
                $values = [$sheetName, (string) $row->row_number, (string) $row->external_id, $row->actionLabel(), (string) ($m['field'] ?? ''), (($m['level'] ?? '') === 'erro' ? 'ERRO: ' : 'Aviso: ') . $m['text']];
                foreach ($values as $i => $v) {
                    $sheet->setCellValueExplicit([$i + 1, $line], (string) Values::safeForSpreadsheet($v), DataType::TYPE_STRING);
                }
                $line++;
            }
        }
        foreach (['A' => 14, 'B' => 8, 'C' => 22, 'D' => 26, 'E' => 26, 'F' => 110] as $c => $w) {
            $sheet->getColumnDimension($c)->setWidth($w);
        }

        return self::save($book);
    }

    private static function save(Spreadsheet $book): string
    {
        $path = tempnam(sys_get_temp_dir(), 'educora') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }
}
