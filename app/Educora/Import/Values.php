<?php

namespace App\Educora\Import;

use Illuminate\Support\Str;

/**
 * Interpretação de valores de planilhas brasileiras. Cada método devolve
 * [valor normalizado|null, mensagem de problema|null].
 */
class Values
{
    public const VALID_DDDS = [
        11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38, 41, 42, 43, 44, 45, 46, 47, 48, 49,
        51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69, 71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89,
        91, 92, 93, 94, 95, 96, 97, 98, 99,
    ];

    public static function text(?string $value): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $v === '' ? null : $v;
    }

    /** Códigos são texto: nunca converter para número (preserva zeros à esquerda). */
    public static function code(?string $value): ?string
    {
        $v = self::text($value);

        return $v === null ? null : mb_substr($v, 0, 80);
    }

    public static function date(?string $value): array
    {
        $v = self::text($value);
        if ($v === null) {
            return [null, null];
        }
        if (str_starts_with($v, '{excel}')) {
            return [substr($v, 7), null];
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return self::checked((int) $m[1], (int) $m[2], (int) $m[3], $v);
        }
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $v, $m)) {
            $year = (int) $m[3];
            $warning = null;
            if (strlen($m[3]) === 2) {
                $year += $year > (int) date('y') ? 1900 : 2000;
                $warning = "ano com dois dígitos em \"{$v}\" foi lido como {$year}: confira";
            }
            [$date, $error] = self::checked($year, (int) $m[2], (int) $m[1], $v);

            return [$date, $error ?? $warning];
        }
        if (preg_match('/^\d{5}$/', $v)) {
            return [null, "\"{$v}\" parece um número de data do Excel sem formatação: formate a coluna como data ou use DD/MM/AAAA"];
        }

        return [null, "data \"{$v}\" não reconhecida: use DD/MM/AAAA"];
    }

    private static function checked(int $y, int $m, int $d, string $original): array
    {
        if (!checkdate($m, $d, $y)) {
            return [null, "data \"{$original}\" não existe"];
        }
        if ($y < 1900 || $y > (int) date('Y') + 1) {
            return [null, "ano fora do esperado em \"{$original}\""];
        }

        return [sprintf('%04d-%02d-%02d', $y, $m, $d), null];
    }

    public static function cpf(?string $value): array
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if ($digits === '') {
            return [null, null];
        }
        $digits = str_pad($digits, 11, '0', STR_PAD_LEFT);
        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits)) {
            return [null, 'CPF inválido'];
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $digits[$i] * (($t + 1) - $i);
            }
            $check = ((10 * $sum) % 11) % 10;
            if ((int) $digits[$t] !== $check) {
                return [null, 'CPF inválido (dígito verificador)'];
            }
        }

        return [$digits, null];
    }

    /** Celular brasileiro: devolve ['ddd' => 11, 'numero' => 987654321]. */
    public static function phone(?string $value): array
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if ($digits === '') {
            return [null, null];
        }
        $digits = ltrim($digits, '0');
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (!in_array(strlen($digits), [10, 11], true)) {
            return [null, 'telefone sem DDD ou com tamanho inválido'];
        }
        $ddd = (int) substr($digits, 0, 2);
        if (!in_array($ddd, self::VALID_DDDS, true)) {
            return [null, "DDD {$ddd} inválido"];
        }

        return [['ddd' => $ddd, 'numero' => (int) substr($digits, 2)], null];
    }

    public static function sex(?string $value): array
    {
        $v = Str::lower(Str::ascii((string) self::text($value)));
        if ($v === '') {
            return [null, null];
        }

        return match (true) {
            in_array($v, ['f', 'fem', 'feminino', 'mulher'], true) => ['F', null],
            in_array($v, ['m', 'masc', 'masculino', 'homem'], true) => ['M', null],
            default => [null, "sexo \"{$value}\" não reconhecido (use F ou M)"],
        };
    }

    public static function active(?string $value): array
    {
        $v = Str::lower(Str::ascii((string) self::text($value)));
        if ($v === '') {
            return [null, null];
        }
        if (in_array($v, ['ativo', 'ativa', 'sim', 's', '1', 'vigente', 'em exercicio'], true)) {
            return [true, null];
        }
        if (in_array($v, ['encerrado', 'encerrada', 'inativo', 'inativa', 'nao', 'n', '0', 'desligado', 'desligada'], true)) {
            return [false, null];
        }

        return [null, "situação \"{$value}\" não reconhecida (use ativo ou encerrado)"];
    }

    public static function period(?string $value): array
    {
        $v = Str::lower(Str::ascii((string) self::text($value)));
        if ($v === '') {
            return [null, null];
        }

        return match (true) {
            str_starts_with($v, 'mat') || $v === 'manha' => [1, null],
            str_starts_with($v, 'vesp') || $v === 'tarde' => [2, null],
            str_starts_with($v, 'not') || $v === 'noite' => [3, null],
            str_starts_with($v, 'int') => [4, null],
            default => [null, "turno \"{$value}\" não reconhecido"],
        };
    }

    public static function integer(?string $value, int $min, int $max): array
    {
        $v = self::text($value);
        if ($v === null) {
            return [null, null];
        }
        if (!preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            return [null, "valor \"{$v}\" fora do esperado ({$min} a {$max})"];
        }

        return [(int) $v, null];
    }

    public static function key(?string $value): string
    {
        return Fields::normalizeHeader($value);
    }

    /** Evita que valores vindos do usuário virem fórmula ao abrir no Excel. */
    public static function safeForSpreadsheet(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
