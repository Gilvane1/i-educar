<?php

namespace App\Educora\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente da W-API (https://docs.w-api.app/llms.txt):
 *   POST {base}/v1/message/send-text?instanceId=ID  —  Authorization: Bearer TOKEN
 *   {"phone":"55DDDNUMERO","message":"texto"}  ->  {instanceId, messageId, insertedId}
 * Códigos de erro não documentados: qualquer resposta fora de 2xx = falha.
 */
class WApiClient
{
    public function configured(): bool
    {
        return Config::wapiInstanceId() && Config::wapiToken();
    }

    /** @return array{status: string, message_id: ?string, error: ?string} */
    public function sendText(string $phone, string $message): array
    {
        if (!$this->configured()) {
            return ['status' => 'failed', 'message_id' => null, 'error' => 'W-API não configurada (WAPI_INSTANCE_ID/WAPI_TOKEN)'];
        }
        try {
            $response = Http::baseUrl(Config::wapiBaseUrl())
                ->withToken(Config::wapiToken())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(Config::wapiTimeout())
                ->post('/v1/message/send-text?' . http_build_query(['instanceId' => Config::wapiInstanceId()]), [
                    'phone' => $phone,
                    'message' => $message,
                ]);
        } catch (ConnectionException $e) {
            // Tempo esgotado depois de enviar: pode ter chegado. Sem conexão: seguro repetir.
            $timedOut = str_contains(strtolower($e->getMessage()), 'timed out') && !str_contains(strtolower($e->getMessage()), 'connection timed out');

            return $timedOut
                ? ['status' => 'uncertain', 'message_id' => null, 'error' => 'Tempo esgotado aguardando a W-API']
                : ['status' => 'failed', 'message_id' => null, 'error' => 'Sem conexão com a W-API'];
        } catch (Throwable $e) {
            return ['status' => 'uncertain', 'message_id' => null, 'error' => 'Erro inesperado na chamada à W-API'];
        }

        if ($response->successful()) {
            $id = $response->json('messageId') ?? $response->json('insertedId');

            return ['status' => 'accepted', 'message_id' => $id ? (string) $id : null, 'error' => null];
        }
        $detail = $response->json('message') ?? $response->json('error') ?? 'sem detalhe';

        return ['status' => 'failed', 'message_id' => null, 'error' => 'W-API respondeu HTTP ' . $response->status() . ': ' . mb_substr((string) $detail, 0, 200)];
    }

    public function instanceStatus(): array
    {
        if (!$this->configured()) {
            return ['configurada' => false];
        }
        try {
            $r = Http::baseUrl(Config::wapiBaseUrl())->withToken(Config::wapiToken())->acceptJson()->timeout(10)
                ->get('/v1/instance/status-instance', ['instanceId' => Config::wapiInstanceId()]);

            return ['configurada' => true, 'http' => $r->status(), 'conectada' => $r->json('connected')];
        } catch (Throwable $e) {
            return ['configurada' => true, 'erro' => class_basename($e)];
        }
    }
}
