<?php

namespace App\Educora\WhatsApp;

use App\Educora\Import\Values;

/** Celular brasileiro para WhatsApp: "55" + DDD + número com 9 dígitos. */
class Phone
{
    public static function normalize(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = ($raw['ddd'] ?? '') . ($raw['numero'] ?? $raw['fone'] ?? '');
        }
        [$phone] = Values::phone((string) $raw);
        if (!$phone) {
            return null;
        }
        $number = (string) $phone['numero'];
        if (strlen($number) !== 9 || $number[0] !== '9' || count(array_unique(str_split($number))) === 1) {
            return null; // fixo ou inválido: WhatsApp exige celular
        }

        return '55' . $phone['ddd'] . $number;
    }

    /** "55 11 9****-4321" — nunca registrar o número completo. */
    public static function mask(?string $normalized): ?string
    {
        if (!$normalized) {
            return null;
        }
        $d = preg_replace('/\D/', '', $normalized);

        return strlen($d) < 8 ? '***' : substr($d, 0, 2) . ' ' . substr($d, 2, 2) . ' ' . $d[4] . '****-' . substr($d, -4);
    }

    public static function pretty(?string $normalized): ?string
    {
        if (!$normalized) {
            return null;
        }
        $d = substr(preg_replace('/\D/', '', $normalized), 2);

        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7);
    }
}
