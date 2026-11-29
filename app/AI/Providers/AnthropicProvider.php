<?php

declare(strict_types=1);

namespace App\AI\Providers;

use App\Agents\AgentInterface;
use App\AI\Context\AnalysisContext;
use App\AI\Contracts\AIProviderInterface;
use App\AI\ProviderResult;
use App\Core\Config;
use App\Core\Logger;
use App\Exceptions\AIException;

/**
 * Proveedor real: Claude Messages API mediante HTTP (cURL).
 * - Salida estructurada forzada con output_config.format (json_schema).
 * - Reintentos con backoff solo ante errores transitorios (429, 529, 5xx, red).
 * - Timeout configurable, límite de tamaño de respuesta.
 * - La API key solo se lee de la configuración (variable de entorno) y nunca se registra.
 * Nota: se usa HTTP directo porque el entorno objetivo (PHP 8.0, sin Composer)
 * no admite el SDK oficial; con Composer disponible puede sustituirse por él
 * sin afectar al resto de la aplicación.
 */
final class AnthropicProvider implements AIProviderInterface
{
    /** Modelos que admiten el fallback de rechazos del lado del servidor. */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5', 'claude-sonnet-5-5'];

    public function name(): string
    {
        return 'anthropic';
    }

    public function mode(): string
    {
        return 'live';
    }

    public function model(): ?string
    {
        return (string) Config::get('ai.model', 'claude-opus-5-5');
    }

    public function generate(AgentInterface $agent, AnalysisContext $context, string $systemPrompt, string $userPrompt): ProviderResult
    {
        $apiKey = (string) Config::get('ai.api_key', '');
        if ($apiKey === '') {
            throw new AIException('El proveedor de IA no está configurado (falta AI_API_KEY).', 'config');
        }
        if (!function_exists('curl_init')) {
            throw new AIException('La extensión cURL de PHP no está disponible.', 'config');
        }

        $model = $this->model();
        $body = [
            'model' => $model,
            'max_tokens' => (int) Config::get('ai.max_output_tokens', 4096),
            'system' => $systemPrompt,
            'messages' => [['role' => 'user', 'content' => $userPrompt]],
            'output_config' => [
                'effort' => (string) Config::get('ai.effort', 'medium'),
                'format' => ['type' => 'json_schema', 'schema' => $agent->outputSchema()],
            ],
        ];
        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $apiKey,
            'anthropic-version: ' . Config::get('ai.api_version', '2026-10-21'),
        ];
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $headers[] = 'anthropic-beta: server-side-fallback-2026-07-01';
            $body['fallbacks'] = 'default';
        }

        $maxRetries = max(0, (int) Config::get('ai.max_retries', 2));
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $response = $this->send($body, $headers);
                return $this->parse($response, $attempt);
            } catch (AIException $e) {
                if (!$e->isRetryable() || $attempt > $maxRetries) {
                    throw $e;
                }
                Logger::warning('Reintento de llamada al proveedor de IA', ['intento' => $attempt, 'codigo' => $e->errorCode()]);
                usleep((int) (min(8, 2 ** ($attempt - 1)) * 1_000_000));
            }
        }
    }

    /** @return array{status:int,body:string,retry_after:?int} */
    private function send(array $body, array $headers): array
    {
        $retryAfter = null;
        $ch = curl_init((string) Config::get('ai.endpoint'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int) Config::get('ai.timeout', 60),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$retryAfter): int {
                if (stripos($line, 'retry-after:') === 0) {
                    $retryAfter = (int) trim(substr($line, 12));
                }
                return strlen($line);
            },
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($errno !== 0 || $raw === false) {
            $timeout = $errno === CURLE_OPERATION_TIMEDOUT;
            throw new AIException($timeout ? 'El proveedor de IA no respondió dentro del tiempo límite.' : 'No fue posible conectar con el proveedor de IA.', $timeout ? 'timeout' : 'provider_unavailable', true);
        }
        if (strlen((string) $raw) > (int) Config::get('ai.max_response_bytes', 200000)) {
            throw new AIException('La respuesta del proveedor supera el tamaño máximo permitido.', 'response_too_large');
        }
        if ($status === 429 || $status === 529 || $status >= 500) {
            if ($retryAfter !== null && $retryAfter > 0 && $retryAfter <= 10) {
                sleep($retryAfter);
            }
            throw new AIException("El proveedor de IA está temporalmente no disponible (HTTP {$status}).", $status === 429 ? 'rate_limited' : 'provider_unavailable', true);
        }
        if ($status >= 400) {
            $error = json_decode((string) $raw, true);
            $type = is_array($error) ? (string) ($error['error']['type'] ?? 'error') : 'error';
            throw new AIException("El proveedor rechazó la solicitud (HTTP {$status}, {$type}).", $status === 401 || $status === 403 ? 'auth' : 'bad_request');
        }
        return ['status' => $status, 'body' => (string) $raw, 'retry_after' => $retryAfter];
    }

    private function parse(array $response, int $attempt): ProviderResult
    {
        $json = json_decode($response['body'], true);
        if (!is_array($json)) {
            throw new AIException('Respuesta del proveedor no interpretable.', 'invalid_response', true);
        }
        $stop = $json['stop_reason'] ?? null;
        if ($stop === 'refusal') {
            throw new AIException('El modelo declinó procesar la solicitud (categoría: ' . ($json['stop_details']['category'] ?? 'no indicada') . ').', 'refusal');
        }
        if ($stop === 'max_tokens') {
            throw new AIException('La respuesta del modelo quedó truncada por el límite de tokens.', 'truncated');
        }
        $text = '';
        foreach ($json['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw new AIException('El modelo no devolvió un JSON válido.', 'invalid_response', true);
        }
        return new ProviderResult(
            $data,
            (string) ($json['model'] ?? $this->model()),
            isset($json['usage']['input_tokens']) ? (int) $json['usage']['input_tokens'] : null,
            isset($json['usage']['output_tokens']) ? (int) $json['usage']['output_tokens'] : null,
            $attempt,
            ['stop_reason' => $stop, 'message_id' => $json['id'] ?? null]
        );
    }
}
