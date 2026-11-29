<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ValidationException;
use App\Repositories\SettingRepository;
use App\Security\Auth;

/** Parámetros de la plataforma almacenados en BD (nombre, límites, textos). */
final class SettingsService
{
    private ?array $cache = null;

    public function __construct(private SettingRepository $settings, private AuditLogService $log, private Auth $auth)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->load();
        if (!isset($all[$key])) {
            return $default;
        }
        $row = $all[$key];
        return match ($row['value_type']) {
            'int' => (int) $row['setting_value'],
            'bool' => $row['setting_value'] === '1',
            default => $row['setting_value'],
        };
    }

    public function all(): array
    {
        return array_values($this->load());
    }

    /** @param array<string,mixed> $input */
    public function update(array $input): void
    {
        $changed = [];
        $errors = [];
        foreach ($this->load() as $key => $row) {
            if (!(int) $row['is_editable'] || !array_key_exists($key, $input)) {
                continue;
            }
            $value = $input[$key];
            $value = match ($row['value_type']) {
                'int' => is_numeric($value) ? (string) (int) $value : null,
                'bool' => in_array($value, ['1', 'on', 'true', 1, true], true) ? '1' : '0',
                'text' => mb_substr(trim((string) $value), 0, 2000),
                default => mb_substr(trim((string) $value), 0, 200),
            };
            if ($value === null || ($row['value_type'] === 'string' && $value === '')) {
                $errors[$key] = 'Valor no válido para «' . $row['label'] . '».';
                continue;
            }
            if ($key === 'upload_max_mb' && ((int) $value < 1 || (int) $value > 50)) {
                $errors[$key] = 'El tamaño máximo debe estar entre 1 y 50 MB.';
                continue;
            }
            if ($value !== (string) $row['setting_value']) {
                $this->settings->setValue($key, $value, $this->auth->id());
                $changed[$key] = ['de' => $row['setting_value'], 'a' => $value];
            }
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        if (!$changed) {
            throw new BusinessRuleException('No se detectaron cambios en la configuración.');
        }
        $this->cache = null;
        $this->log->log('settings.updated', 'settings', null, null, ['cambios' => $changed]);
    }

    private function load(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach ($this->settings->all() as $row) {
                $this->cache[$row['setting_key']] = $row;
            }
        }
        return $this->cache;
    }
}
