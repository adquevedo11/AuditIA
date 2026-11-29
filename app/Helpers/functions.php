<?php

declare(strict_types=1);

/**
 * Helpers de presentación. Funciones puras y pequeñas usadas por las vistas.
 * La función e() es el mecanismo de escape contextual HTML obligatorio.
 */

use App\Core\Config;
use App\Core\Container;
use App\Core\Request;
use App\Core\Session;
use App\Security\Auth;
use App\Security\Csrf;
use App\Services\SettingsService;

if (!function_exists('e')) {
    /** Escapa cualquier valor para insertarlo en HTML (contenido o atributo entrecomillado). */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** Texto multilínea escapado con saltos de línea preservados. */
    function e_nl(mixed $value): string
    {
        return nl2br(e($value), false);
    }

    function base_url(): string
    {
        $configured = (string) Config::get('app.url', '');
        if ($configured !== '') {
            return $configured;
        }
        return Request::basePath($_SERVER);
    }

    /** Genera una URL interna. Los parámetros de consulta se codifican. */
    function url(string $path = '/', array $query = []): string
    {
        $url = base_url() . '/' . ltrim($path, '/');
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
        return $query ? $url . '?' . http_build_query($query) : $url;
    }

    function asset(string $path): string
    {
        $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
        $version = is_file($file) ? (string) filemtime($file) : '1';
        return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
    }

    function csrf_token(): string
    {
        return Csrf::token();
    }

    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
    }

    /** Valor anterior de un campo tras un error de validación. */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::getFlash('old', []);
        return array_key_exists($key, $old) ? $old[$key] : $default;
    }

    function field_error(string $key): ?string
    {
        $errors = Session::getFlash('errors', []);
        return $errors[$key] ?? null;
    }

    /** Atributos de error accesibles para un campo de formulario. */
    function error_attrs(string $key): string
    {
        return field_error($key) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
    }

    function error_message(string $key): string
    {
        $msg = field_error($key);
        return $msg ? '<p class="field-error" id="err-' . e($key) . '" role="alert"><i data-lucide="alert-circle"></i>' . e($msg) . '</p>' : '';
    }

    function flash(string $key): mixed
    {
        return Session::getFlash($key);
    }

    function auth_user(): ?array
    {
        return Container::getInstance()->get(Auth::class)->user();
    }

    function can(string $permission): bool
    {
        return Container::getInstance()->get(Auth::class)->can($permission);
    }

    function setting(string $key, mixed $default = null): mixed
    {
        try {
            return Container::getInstance()->get(SettingsService::class)->get($key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }

    function app_name(): string
    {
        return (string) setting('app_name', Config::get('app.name', 'AuditIA'));
    }

    function icon(string $name, string $class = ''): string
    {
        return '<i data-lucide="' . e($name) . '"' . ($class ? ' class="' . e($class) . '"' : '') . ' aria-hidden="true"></i>';
    }

    /**
     * Badge de estado. El estado se comunica con texto + icono, no solo con color (accesibilidad).
     * $tone: success | warning | danger | info | neutral | primary | ai
     */
    function badge(string $label, string $tone = 'neutral', ?string $iconName = null): string
    {
        $tone = preg_replace('/[^a-z]/', '', $tone) ?: 'neutral';
        $iconHtml = $iconName ? icon($iconName) : '';
        return '<span class="badge badge-' . $tone . '">' . $iconHtml . e($label) . '</span>';
    }

    /** Badge a partir de una clase de estado (App\Models\*Status). */
    function status_badge(string $statusClass, ?string $status): string
    {
        if ($status === null || $status === '') {
            return '';
        }
        return badge($statusClass::label($status), $statusClass::tone($status), $statusClass::icon($status));
    }

    function risk_level_badge(?string $label, ?string $color, ?int $score = null): string
    {
        if ($label === null) {
            return '';
        }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? $color : '#64748b';
        $text = $label . ($score !== null ? ' · ' . $score : '');
        return '<span class="risk-pill" style="--risk-color:' . e($color) . '"><span class="risk-dot"></span>' . e($text) . '</span>';
    }

    function format_date(?string $date, string $format = 'd/m/Y'): string
    {
        if (!$date) {
            return '—';
        }
        $ts = strtotime($date);
        return $ts ? date($format, $ts) : '—';
    }

    function format_datetime(?string $date): string
    {
        return format_date($date, 'd/m/Y H:i');
    }

    /** "hace 5 min", "hace 2 h"... */
    function time_ago(?string $date): string
    {
        if (!$date) {
            return '—';
        }
        $diff = time() - (int) strtotime($date);
        return match (true) {
            $diff < 60 => 'hace un momento',
            $diff < 3600 => 'hace ' . intdiv($diff, 60) . ' min',
            $diff < 86400 => 'hace ' . intdiv($diff, 3600) . ' h',
            $diff < 604800 => 'hace ' . intdiv($diff, 86400) . ' d',
            default => format_date($date),
        };
    }

    function format_bytes(?int $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return number_format($value, $i === 0 ? 0 : 1, ',', '.') . ' ' . $units[$i];
    }

    function truncate(?string $text, int $length = 120): string
    {
        $text = trim((string) $text);
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }

    function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $out = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $out ?: '?';
    }

    function selected(mixed $a, mixed $b): string
    {
        return (string) $a === (string) $b ? ' selected' : '';
    }

    function checked(bool $condition): string
    {
        return $condition ? ' checked' : '';
    }

    /** Serializa datos para un <script type="application/json"> (no ejecutable, seguro con CSP). */
    function json_script(string $id, mixed $data): string
    {
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        return '<script type="application/json" id="' . e($id) . '">' . $json . '</script>';
    }

    function current_path(): string
    {
        return Container::getInstance()->get(Request::class)->path();
    }

    function nav_active(string $prefix): string
    {
        $path = current_path();
        $active = $prefix === '/' ? $path === '/' : str_starts_with($path, $prefix);
        return $active ? ' is-active" aria-current="page' : '';
    }

    function is_demo_ai(): bool
    {
        return Config::get('ai.provider', 'demo') === 'demo';
    }

    /** Notificaciones de tareas pendientes del usuario actual (calculadas por servicio). */
    function notifications(): array
    {
        try {
            return Container::getInstance()->get(\App\Services\NotificationService::class)->forCurrentUser();
        } catch (\Throwable) {
            return [];
        }
    }

    /** URL de la página actual con parámetros de consulta modificados (paginación, orden). */
    function query_url(array $changes): string
    {
        $request = Container::getInstance()->get(Request::class);
        $query = array_merge($_GET, $changes);
        return url($request->path(), array_filter($query, static fn ($v) => $v !== null && $v !== '' && !is_array($v)));
    }

    /** Enlace de ordenación para cabeceras de tabla. */
    function sort_link(string $key, string $label): string
    {
        $current = (string) ($_GET['sort'] ?? '');
        $dir = $current === $key && ($_GET['dir'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
        $iconName = $current === $key ? (($_GET['dir'] ?? 'desc') === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down';
        return '<a href="' . e(query_url(['sort' => $key, 'dir' => $dir, 'page' => null])) . '">' . e($label) . icon($iconName) . '</a>';
    }
}
