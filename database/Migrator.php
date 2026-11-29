<?php

declare(strict_types=1);

namespace Database;

use App\Core\Config;
use PDO;

/**
 * Ejecutor de migraciones SQL versionadas. Registra cada archivo aplicado
 * en la tabla `migrations` para no ejecutarlo dos veces.
 */
final class Migrator
{
    private PDO $pdo;

    public function __construct(private string $path)
    {
        $c = Config::get('database');
        $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], $c['port']), $c['username'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        if (!preg_match('/^[A-Za-z0-9_]+$/', $c['database'])) {
            throw new \RuntimeException('Nombre de base de datos no válido.');
        }
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$c['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['database']), $c['username'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(190) NOT NULL UNIQUE,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function migrate(): void
    {
        $applied = $this->pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob($this->path . '/*.sql') ?: [];
        sort($files);
        $count = 0;
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            foreach ($this->statements((string) file_get_contents($file)) as $sql) {
                $this->pdo->exec($sql);
            }
            $stmt = $this->pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
            $stmt->execute([$name]);
            echo "  ✔ {$name}\n";
            $count++;
        }
        echo $count ? "Migraciones aplicadas: {$count}\n" : "No hay migraciones pendientes.\n";
    }

    public function dropAll(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', $table) . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(190) NOT NULL UNIQUE,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        echo "Tablas eliminadas: " . count($tables) . "\n";
    }

    public function status(): void
    {
        foreach ($this->pdo->query('SELECT migration, applied_at FROM migrations ORDER BY id') as $row) {
            echo "  {$row['applied_at']}  {$row['migration']}\n";
        }
    }

    /** Divide un archivo SQL en sentencias (sin comentarios de línea). */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        $parts = preg_split('/;\s*$/m', $sql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
