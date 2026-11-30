<?php

namespace App\Educora\WhatsApp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registro e envio com unicidade:
 *  register(): INSERT ... ON CONFLICT (unique_key) DO NOTHING  -> duas execuções = um registro
 *  deliver():  UPDATE ... WHERE status='pending' RETURNING     -> só uma execução envia
 */
class Gateway
{
    public const TABLE = 'educora_whatsapp_messages';

    public const STATUS_LABELS = [
        'simulated' => 'Simulada (não enviada)', 'pending' => 'Pendente', 'processing' => 'Processando',
        'accepted' => 'Aceita pela W-API', 'failed' => 'Falhou', 'uncertain' => 'Resultado incerto (conferir antes de repetir)',
        'skipped' => 'Não enviada',
    ];

    public function __construct(private string $mode, private ?WApiClient $client = null, private ?string $testPhone = null)
    {
        $this->client ??= new WApiClient();
        $this->testPhone ??= Config::testPhone();
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public static function key(...$parts): string
    {
        return mb_substr(implode('|', $parts), 0, 191);
    }

    /** Devolve o id criado, ou null se a chave já existia. */
    public function register(array $attrs, ?string $phone): ?int
    {
        $destination = $this->mode === 'test' ? $this->testPhone : Phone::normalize($phone);
        $row = $attrs + [
            'mode' => $this->mode, 'status' => 'pending', 'attempts' => 0,
            'masked_destination' => Phone::mask($destination), 'created_at' => now(), 'updated_at' => now(),
        ];
        $columns = array_keys($row);
        $sql = 'INSERT INTO ' . self::TABLE . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
            . ' ON CONFLICT (unique_key) DO NOTHING RETURNING id';
        $result = DB::selectOne($sql, array_values($row));

        return $result ? (int) $result->id : null;
    }

    public function deliver(int $id, ?string $phone): ?object
    {
        $claimed = DB::selectOne(
            'UPDATE ' . self::TABLE . " SET status = 'processing', processing_started_at = now(), attempts = attempts + 1, updated_at = now()
             WHERE id = ? AND status = 'pending' RETURNING *",
            [$id]
        );
        if (!$claimed) {
            return null;
        }
        // Última defesa: envio real só se a produção continuar autorizada agora.
        if ($claimed->mode === 'production' && Config::effectiveMode((int) $claimed->institution_id) !== 'production') {
            return $this->finish($claimed, 'skipped', 'Envios reais não autorizados no momento do envio');
        }
        if ($claimed->mode !== 'test' && !Phone::normalize($phone)) {
            return $this->finish($claimed, 'skipped', 'Telefone ausente ou inválido');
        }
        if ($claimed->mode === 'simulation') {
            return $this->finish($claimed, 'simulated', null);
        }
        $destination = $claimed->mode === 'test' ? $this->testPhone : Phone::normalize($phone);
        if (!$destination) {
            return $this->finish($claimed, 'skipped', 'Número de teste não configurado (EDUCORA_WHATSAPP_TEST_PHONE)');
        }

        $result = $this->client->sendText($destination, (string) $claimed->message);
        // Log sem telefone completo, token ou conteúdo.
        Log::info('[Educora WhatsApp] envio=' . $claimed->id . ' finalidade=' . $claimed->purpose . ' modo=' . $claimed->mode
            . ' destino=' . $claimed->masked_destination . ' resultado=' . $result['status']
            . ($result['error'] ? ' erro=' . mb_substr($result['error'], 0, 120) : ''));

        return $this->finish($claimed, $result['status'], $result['error'], $result['message_id']);
    }

    public function skip(int $id, string $reason): void
    {
        DB::table(self::TABLE)->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'skipped', 'error' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
    }

    /** Falha: pode repetir. Incerto: só com confirmação explícita (a mensagem pode ter chegado). */
    public function requeue(int $id, bool $confirmUncertain = false): bool
    {
        $allowed = $confirmUncertain ? ['failed', 'uncertain'] : ['failed'];

        return DB::table(self::TABLE)->where('id', $id)->whereIn('status', $allowed)
            ->update(['status' => 'pending', 'updated_at' => now()]) === 1;
    }

    private function finish(object $row, string $status, ?string $error, ?string $providerId = null): object
    {
        $update = ['status' => $status, 'error' => $error ? mb_substr($error, 0, 500) : null, 'updated_at' => now()];
        if ($providerId) {
            $update['provider_message_id'] = mb_substr($providerId, 0, 120);
        }
        if ($status === 'accepted') {
            $update['accepted_at'] = now();
        }
        DB::table(self::TABLE)->where('id', $row->id)->update($update);

        return DB::table(self::TABLE)->where('id', $row->id)->first();
    }
}
