<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Container;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Repositories\ActivityLogRepository;
use App\Security\Auth;
use Throwable;

/**
 * Trazabilidad centralizada. Cada evento se encadena con SHA-256 al anterior,
 * lo que permite detectar alteraciones o eliminaciones del registro.
 * Nunca se registran contraseñas, tokens, secretos ni contenido documental.
 */
final class AuditLogService
{
    private const SENSITIVE_KEYS = '/pass|token|secret|api[_-]?key|authorization|cookie|csrf|^content$|^text_content$|^extracted_text$/i';

    public function __construct(private ActivityLogRepository $logs, private Database $db)
    {
    }

    /** @param array<string,mixed> $metadata */
    public function log(
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?int $auditId = null,
        array $metadata = [],
        string $result = 'success',
        ?int $userId = null
    ): void {
        try {
            $container = Container::getInstance();
            $userId ??= $container->get(Auth::class)->id();
            $ip = null;
            $agent = null;
            if (PHP_SAPI !== 'cli') {
                $request = $container->get(Request::class);
                $ip = $request->ip();
                $agent = $request->userAgent();
            }
            $metaJson = $metadata ? json_encode($this->sanitize($metadata), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
            $createdAt = date('Y-m-d H:i:s');

            $this->db->transaction(function () use ($action, $entityType, $entityId, $auditId, $result, $userId, $ip, $agent, $metaJson, $createdAt): void {
                $prev = $this->logs->lastHashForUpdate();
                $row = [
                    'user_id' => $userId,
                    'action' => mb_substr($action, 0, 80),
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'audit_id' => $auditId,
                    'result' => $result,
                    'ip_address' => $ip,
                    'user_agent' => $agent,
                    'metadata' => $metaJson,
                    'created_at' => $createdAt,
                ];
                $row['prev_hash'] = $prev;
                $row['hash'] = self::computeHash($prev, $row);
                $this->logs->insert($row);
            });
        } catch (Throwable $e) {
            // Un fallo de trazabilidad no debe exponer detalles, pero sí quedar registrado.
            Logger::error('No se pudo registrar el evento de trazabilidad', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string,mixed> $row */
    public static function computeHash(string $prevHash, array $row): string
    {
        $payload = implode('|', [
            $prevHash,
            (string) ($row['user_id'] ?? ''),
            (string) $row['action'],
            (string) ($row['entity_type'] ?? ''),
            (string) ($row['entity_id'] ?? ''),
            (string) ($row['audit_id'] ?? ''),
            (string) $row['result'],
            self::canonicalMetadata($row['metadata'] ?? null),
            (string) $row['created_at'],
        ]);
        return hash('sha256', $payload);
    }

    /** Normaliza el JSON (MariaDB/MySQL pueden reformatearlo al almacenarlo). */
    private static function canonicalMetadata(?string $json): string
    {
        if ($json === null || $json === '') {
            return '';
        }
        $decoded = json_decode($json, true);
        return $decoded === null ? $json : (string) json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Verifica la integridad completa de la cadena.
     * @return array{valid:bool,checked:int,broken_at:?int}
     */
    public function verifyChain(): array
    {
        $prev = str_repeat('0', 64);
        $lastId = 0;
        $checked = 0;
        while ($rows = $this->logs->chunkFrom($lastId, 500)) {
            foreach ($rows as $row) {
                $expected = self::computeHash($prev, $row);
                if (!hash_equals($row['prev_hash'], $prev) || !hash_equals($row['hash'], $expected)) {
                    return ['valid' => false, 'checked' => $checked, 'broken_at' => (int) $row['id']];
                }
                $prev = $row['hash'];
                $lastId = (int) $row['id'];
                $checked++;
            }
        }
        return ['valid' => true, 'checked' => $checked, 'broken_at' => null];
    }

    /** Elimina claves sensibles y limita tamaños de los metadatos. */
    private function sanitize(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEYS, $key)) {
                $out[$key] = '[omitido]';
                continue;
            }
            if (is_array($value)) {
                $out[$key] = $depth < 3 ? $this->sanitize($value, $depth + 1) : '[...]';
            } elseif (is_string($value)) {
                $out[$key] = mb_substr($value, 0, 300);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
