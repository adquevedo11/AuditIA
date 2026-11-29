<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Config;
use App\Core\Database;

/**
 * Limitación de intentos de autenticación por identificador (hash del correo)
 * y por dirección IP. Mitiga fuerza bruta y credential stuffing.
 */
final class LoginThrottle
{
    public function __construct(private Database $db)
    {
    }

    public static function identifier(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    /** Segundos restantes de bloqueo (0 = no bloqueado). */
    public function lockoutSeconds(string $email, string $ip): int
    {
        $max = (int) Config::get('security.login.max_attempts', 5);
        $minutes = (int) Config::get('security.login.lockout_minutes', 15);
        $since = date('Y-m-d H:i:s', time() - $minutes * 60);

        $byIdentifier = $this->db->first(
            'SELECT COUNT(*) AS n, MAX(attempted_at) AS last_at FROM login_attempts
             WHERE identifier_hash = ? AND success = 0 AND attempted_at >= ?
               AND attempted_at > COALESCE((SELECT MAX(attempted_at) FROM login_attempts WHERE identifier_hash = ? AND success = 1), \'1970-01-01\')',
            [self::identifier($email), $since, self::identifier($email)]
        );
        // Límite por IP más amplio (varios usuarios tras la misma IP)
        $byIp = $this->db->first(
            'SELECT COUNT(*) AS n, MAX(attempted_at) AS last_at FROM login_attempts WHERE ip_address = ? AND success = 0 AND attempted_at >= ?',
            [$ip, $since]
        );
        $remaining = 0;
        foreach ([[$byIdentifier, $max], [$byIp, $max * 4]] as [$row, $limit]) {
            if ((int) $row['n'] >= $limit && $row['last_at']) {
                $remaining = max($remaining, (int) strtotime($row['last_at']) + $minutes * 60 - time());
            }
        }
        return max(0, $remaining);
    }

    public function record(string $email, string $ip, bool $success): void
    {
        $this->db->execute(
            'INSERT INTO login_attempts (identifier_hash, ip_address, success, attempted_at) VALUES (?, ?, ?, ?)',
            [self::identifier($email), $ip, $success ? 1 : 0, date('Y-m-d H:i:s')]
        );
    }
}
