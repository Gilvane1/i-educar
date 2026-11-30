<?php

namespace App\Educora;

use App\Models\LegacyIndividualPicture;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

/**
 * Foto da pessoa usando o cadastro OFICIAL do i-Educar (cadastro.fisica_foto, a mesma foto da tela de
 * pessoa/aluno). A Educora nunca expõe o caminho do arquivo: a foto é servida por rota autenticada ou
 * embutida (data:) na página de impressão. Só arquivos de imagem dentro de storage/app/public.
 */
class Photos
{
    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public const MAX_BYTES = 3 * 1024 * 1024;

    /** Caminho absoluto do arquivo da foto (ou null se não houver, for remoto ou estiver fora da pasta). */
    public static function path(int $personId): ?string
    {
        $url = LegacyIndividualPicture::query()->whereKey($personId)->value('caminho');
        if (!$url || config('filesystems.default') !== 'local') {
            return null;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (!str_starts_with($path, '/storage/')) {
            return null;
        }
        $root = realpath(storage_path('app/public'));
        $file = realpath($root . '/' . rawurldecode(substr($path, strlen('/storage/'))));
        if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file) || filesize($file) > self::MAX_BYTES) {
            return null;
        }

        return self::mime($file) ? $file : null;
    }

    public static function exists(int $personId): bool
    {
        return self::path($personId) !== null;
    }

    public static function mime(string $file): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);

        return isset(self::MIMES[$mime]) ? $mime : null;
    }

    /** Foto embutida (data:) para páginas de impressão; null se não houver foto. */
    public static function dataUri(int $personId): ?string
    {
        $file = self::path($personId);

        return $file ? 'data:' . self::mime($file) . ';base64,' . base64_encode((string) file_get_contents($file)) : null;
    }

    /** Grava a foto no mesmo lugar e da mesma forma que a tela oficial de pessoa/aluno. */
    public static function save(int $personId, string $tmpFile): void
    {
        if (!self::mime($tmpFile) || filesize($tmpFile) > self::MAX_BYTES) {
            throw new \RuntimeException('Envie uma imagem JPG, PNG, GIF ou WEBP de até 3 MB.');
        }
        $tenant = config('legacy.app.database.dbname');
        $file = new File($tmpFile);
        $stored = Storage::put($tenant, $file);
        if (!$stored) {
            throw new \RuntimeException('Não foi possível salvar a foto. Tente novamente.');
        }
        LegacyIndividualPicture::query()->updateOrCreate(['idpes' => $personId], ['caminho' => Storage::url($stored)]);
    }

    /** Iniciais para o quadro sem foto. */
    public static function initials(string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: [], fn ($p) => mb_strlen($p) > 2 && !str_starts_with(mb_strtolower($p), 'fictíci')));
        $first = mb_substr($parts[0] ?? $name, 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first . $last);
    }
}
