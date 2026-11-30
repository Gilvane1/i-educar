<?php

namespace App\Educora\WhatsApp;

use Illuminate\Support\Facades\DB;

/**
 * Configuração vinda das variáveis de ambiente do servidor (config/educora.php).
 * Produção exige DUAS chaves: EDUCORA_WHATSAPP_MODE=production no servidor E autorização
 * registrada por administrador na tela (educora_birthday_settings.production_authorized_by).
 */
class Config
{
    public const MODES = ['simulation' => 'Simulação', 'test' => 'Teste controlado', 'production' => 'Produção'];

    public static function serverMode(): string
    {
        $mode = strtolower(trim((string) config('educora.whatsapp.mode', 'simulation')));

        return array_key_exists($mode, self::MODES) ? $mode : 'simulation';
    }

    public static function effectiveMode(int $institutionId): string
    {
        $mode = self::serverMode();
        if ($mode === 'production' && !self::productionAuthorized($institutionId)) {
            return 'simulation';
        }

        return $mode;
    }

    public static function productionAuthorized(int $institutionId): bool
    {
        return DB::table('educora_birthday_settings')->where('institution_id', $institutionId)->whereNull('school_id')
            ->whereNotNull('production_authorized_by')->exists();
    }

    public static function testPhone(): ?string
    {
        return Phone::normalize((string) config('educora.whatsapp.test_phone'));
    }

    public static function wapiBaseUrl(): string
    {
        return rtrim((string) config('educora.whatsapp.wapi.base_url', 'https://api.w-api.app'), '/');
    }

    public static function wapiInstanceId(): ?string
    {
        return config('educora.whatsapp.wapi.instance_id') ?: null;
    }

    public static function wapiToken(): ?string
    {
        return config('educora.whatsapp.wapi.token') ?: null;
    }

    public static function wapiTimeout(): int
    {
        return max(3, (int) config('educora.whatsapp.wapi.timeout', 15));
    }
}
