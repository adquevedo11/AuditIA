<?php

declare(strict_types=1);

namespace App\Validators;

use App\Exceptions\ValidationException;

/**
 * Validador centralizado del lado servidor. Reglas en formato "required|string|max:200".
 * Devuelve únicamente los campos declarados (lista blanca) ya normalizados.
 *
 * Reglas: required, nullable, string, integer, numeric, email, url, date,
 * min:n, max:n (longitud en texto, valor en números), between:a,b, in:a,b,c,
 * after_or_equal:campo, regex:/patrón/, array, boolean.
 */
final class Validator
{
    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     * @param array<string,string> $labels nombres legibles de los campos
     * @return array<string,mixed>
     */
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $errors = [];
        $clean = [];
        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
                // Elimina caracteres de control (excepto saltos de línea y tabulaciones)
                $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
            }
            $label = $labels[$field] ?? $field;
            $ruleList = self::parse($ruleString);
            $isEmpty = $value === null || $value === '' || $value === [];

            if ($isEmpty) {
                if (isset($ruleList['required'])) {
                    $errors[$field] = "El campo «{$label}» es obligatorio.";
                }
                $clean[$field] = isset($ruleList['array']) ? [] : null;
                continue;
            }

            $error = self::check($value, $ruleList, $label, $data);
            if ($error !== null) {
                $errors[$field] = $error;
                continue;
            }
            $clean[$field] = self::cast($value, $ruleList);
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /** @return array<string,?string> */
    private static function parse(string $rules): array
    {
        $out = [];
        // regex puede contener "|": se extrae primero
        if (preg_match('/regex:(\/.*\/[a-z]*)/', $rules, $m)) {
            $out['regex'] = $m[1];
            $rules = str_replace('regex:' . $m[1], '', $rules);
        }
        foreach (array_filter(explode('|', $rules)) as $rule) {
            [$name, $param] = array_pad(explode(':', $rule, 2), 2, '');
            // Las reglas sin parámetro se guardan como '' para que isset() las detecte
            $out[$name] = (string) $param;
        }
        return $out;
    }

    private static function check(mixed $value, array $rules, string $label, array $data): ?string
    {
        $isNumericRule = isset($rules['integer']) || isset($rules['numeric']);

        if (isset($rules['array'])) {
            if (!is_array($value)) {
                return "El campo «{$label}» no es válido.";
            }
            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    return "El campo «{$label}» contiene valores no válidos.";
                }
            }
            if (isset($rules['max']) && count($value) > (int) $rules['max']) {
                return "«{$label}» admite como máximo {$rules['max']} elementos.";
            }
            return null;
        }
        if (is_array($value)) {
            return "El campo «{$label}» no es válido.";
        }
        $value = (string) $value;

        if (isset($rules['integer']) && !preg_match('/^-?\d+$/', $value)) {
            return "El campo «{$label}» debe ser un número entero.";
        }
        if (isset($rules['numeric']) && !is_numeric($value)) {
            return "El campo «{$label}» debe ser numérico.";
        }
        if (isset($rules['boolean']) && !in_array($value, ['0', '1', 'true', 'false', 'on'], true)) {
            return "El campo «{$label}» no es válido.";
        }
        if (isset($rules['email']) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return "El campo «{$label}» debe ser un correo electrónico válido.";
        }
        if (isset($rules['url'])) {
            $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
            if (!filter_var($value, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                return "El campo «{$label}» debe ser una URL http(s) válida.";
            }
        }
        if (isset($rules['date'])) {
            $d = \DateTime::createFromFormat('Y-m-d', $value);
            if (!$d || $d->format('Y-m-d') !== $value) {
                return "El campo «{$label}» debe ser una fecha válida (AAAA-MM-DD).";
            }
        }
        if (isset($rules['in'])) {
            $allowed = explode(',', (string) $rules['in']);
            if (!in_array($value, $allowed, true)) {
                return "El valor seleccionado en «{$label}» no es válido.";
            }
        }
        if (isset($rules['min'])) {
            $min = (int) $rules['min'];
            if ($isNumericRule ? (float) $value < $min : mb_strlen($value) < $min) {
                return $isNumericRule ? "«{$label}» debe ser como mínimo {$min}." : "«{$label}» debe tener al menos {$min} caracteres.";
            }
        }
        if (isset($rules['max'])) {
            $max = (int) $rules['max'];
            if ($isNumericRule ? (float) $value > $max : mb_strlen($value) > $max) {
                return $isNumericRule ? "«{$label}» debe ser como máximo {$max}." : "«{$label}» no puede superar {$max} caracteres.";
            }
        }
        if (isset($rules['between'])) {
            [$a, $b] = array_map('floatval', explode(',', (string) $rules['between']));
            if ((float) $value < $a || (float) $value > $b) {
                return "«{$label}» debe estar entre {$a} y {$b}.";
            }
        }
        if (isset($rules['after_or_equal'])) {
            $other = (string) ($data[$rules['after_or_equal']] ?? '');
            if ($other !== '' && $value < $other) {
                return "«{$label}» debe ser igual o posterior a la fecha de inicio.";
            }
        }
        if (isset($rules['regex']) && !preg_match((string) $rules['regex'], $value)) {
            return "El formato de «{$label}» no es válido.";
        }
        return null;
    }

    private static function cast(mixed $value, array $rules): mixed
    {
        if (isset($rules['array'])) {
            return array_values(array_map(static fn ($v) => is_string($v) ? trim($v) : $v, $value));
        }
        if (isset($rules['integer'])) {
            return (int) $value;
        }
        if (isset($rules['numeric'])) {
            return (float) $value;
        }
        if (isset($rules['boolean'])) {
            return in_array((string) $value, ['1', 'true', 'on'], true);
        }
        return $value;
    }
}
