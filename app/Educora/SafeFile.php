<?php

namespace App\Educora;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrega de anexos do disco privado com tipo FIXO (lista permitida), sempre como download,
 * sem interpretação pelo navegador (nosniff + CSP restritiva). Evita HTML/SVG executável.
 */
class SafeFile
{
    public const RULE = 'file|max:5120|mimes:pdf,jpg,jpeg,png';

    private const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public static function download(string $path, string $name): Response
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        abort_unless(isset(self::TYPES[$ext]) && Storage::disk('educora_private')->exists($path), 404);

        return response(Storage::disk('educora_private')->get($path))
            ->header('Content-Type', self::TYPES[$ext])
            ->header('Content-Disposition', 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '.' . $ext . '"')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "default-src 'none'; sandbox");
    }
}
