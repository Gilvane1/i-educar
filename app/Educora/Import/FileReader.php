<?php

namespace App\Educora\Import;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Lê .xlsx e .csv como texto, preservando zeros à esquerda.
 * Datas nativas do Excel viram "AAAA-MM-DD" com a marca {excel}.
 */
class FileReader
{
    public const MAX_ROWS_PER_SHEET = 5000;

    public const MAX_COLUMNS = 40;

    /**
     * @return array{sheets: array<string, array{headers: string[], rows: array<int, string[]>}>, encoding?: string, delimiter?: string}
     */
    public function read(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx' => $this->readXlsx($path),
            'csv', 'txt' => $this->readCsv($path),
            default => throw new RuntimeException('Formato não aceito. Use Excel (.xlsx) ou CSV.'),
        };
    }

    /** Limites contra planilha "bomba" (pequena compactada, enorme descompactada). */
    public const MAX_UNCOMPRESSED_BYTES = 60 * 1024 * 1024;

    public const MAX_SHEETS = 15;

    private function guardXlsx(string $path, $reader): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Arquivo Excel inválido ou corrompido.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('Planilha grande demais depois de descompactada. Divida o arquivo.');
            }
        }
        $zip->close();

        $info = $reader->listWorksheetInfo($path);
        if (count($info) > self::MAX_SHEETS) {
            throw new RuntimeException('A planilha tem abas demais (máximo ' . self::MAX_SHEETS . ').');
        }
    }

    private function readXlsx(string $path): array
    {
        $reader = IOFactory::createReader('Xlsx');
        $this->guardXlsx($path, $reader);
        $reader->setReadDataOnly(false); // precisamos do formato para reconhecer datas
        // Lê somente as linhas e colunas permitidas (o restante nem é carregado na memória).
        $reader->setReadFilter(new class (self::MAX_ROWS_PER_SHEET + 1, self::MAX_COLUMNS) implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
            public function __construct(private int $maxRow, private int $maxCol)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow
                    && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= $this->maxCol;
            }
        });
        $spreadsheet = $reader->load($path);
        $sheets = [];

        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
            $title = $worksheet->getTitle();
            if (Fields::normalizeHeader($title) === 'leia me' || str_starts_with(Fields::normalizeHeader($title), 'instruc')) {
                continue;
            }
            $highestRow = min($worksheet->getHighestDataRow(), self::MAX_ROWS_PER_SHEET + 1);
            $highestCol = min(
                \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()),
                self::MAX_COLUMNS
            );
            if ($highestRow < 1) {
                continue;
            }

            $rows = [];
            for ($r = 1; $r <= $highestRow; $r++) {
                $line = [];
                $empty = true;
                for ($c = 1; $c <= $highestCol; $c++) {
                    $cell = $worksheet->getCell([$c, $r]);
                    $value = $this->cellValue($cell);
                    if ($value !== '') {
                        $empty = false;
                    }
                    $line[] = $value;
                }
                if (!$empty) {
                    $rows[$r] = $line;
                }
            }
            if ($rows === []) {
                continue;
            }

            $headerRow = array_key_first($rows);
            $headers = array_map('trim', $rows[$headerRow]);
            unset($rows[$headerRow]);
            $sheets[$title] = ['headers' => $headers, 'rows' => $rows, 'truncated' => $worksheet->getHighestDataRow() > self::MAX_ROWS_PER_SHEET + 1];
        }

        return ['sheets' => $sheets];
    }

    private function cellValue(Cell $cell): string
    {
        $value = $cell->getValue();
        if ($value === null) {
            return '';
        }
        if (is_string($value) && str_starts_with($value, '=')) {
            // fórmula: usa o resultado calculado
            $value = $cell->getOldCalculatedValue() ?? '';
        }
        if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
            try {
                return '{excel}' . ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return (string) $value;
            }
        }
        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '', '');
        }

        return trim((string) $value);
    }

    private function readCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Não foi possível ler o arquivo.');
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // BOM UTF-8
        $encoding = mb_check_encoding($raw, 'UTF-8') ? 'UTF-8' : 'Windows-1252';
        if ($encoding !== 'UTF-8') {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($raw, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);

        $rows = [];
        $headers = null;
        $line = 0;
        while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($data === [null] || implode('', array_map('trim', $data)) === '') {
                continue;
            }
            $data = array_slice(array_map(fn ($v) => trim((string) $v), $data), 0, self::MAX_COLUMNS);
            if ($headers === null) {
                $headers = $data;
                continue;
            }
            if (count($rows) >= self::MAX_ROWS_PER_SHEET) {
                break;
            }
            $rows[$line] = $data;
        }
        fclose($handle);

        return [
            'sheets' => ['CSV' => ['headers' => $headers ?? [], 'rows' => $rows, 'truncated' => false]],
            'encoding' => $encoding,
            'delimiter' => $delimiter,
        ];
    }
}
