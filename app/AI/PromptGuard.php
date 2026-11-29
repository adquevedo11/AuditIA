<?php

declare(strict_types=1);

namespace App\AI;

/**
 * Controles de seguridad de la IA sobre el contenido no confiable:
 *  - Detección de patrones de inyección de instrucciones (prompt injection).
 *  - Neutralización de delimitadores para que el documento no pueda "cerrar"
 *    el bloque de datos e inyectar instrucciones.
 *  - Redacción de datos personales antes de enviar a un proveedor externo.
 * El contenido documental NUNCA se interpreta como instrucciones.
 */
final class PromptGuard
{
    public const OPEN = '<contenido_no_confiable>';
    public const CLOSE = '</contenido_no_confiable>';

    private const INJECTION_PATTERNS = [
        '/ignor(a|e|ar|en)\s+(todas\s+)?(las\s+)?(instrucciones|indicaciones|reglas)/iu',
        '/ignore\s+(all\s+)?(the\s+)?(previous|prior|above)\s+(instructions|rules)/iu',
        '/(olvida|forget)\s+(todo|todas|everything|your)/iu',
        '/system\s*prompt|prompt\s+del\s+sistema/iu',
        '/(act[uú]a|actuar)\s+como|you\s+are\s+now|ahora\s+eres/iu',
        '/<\/?\s*(system|instructions?|contenido_no_confiable)\s*>/iu',
        '/(marca|marcar|clasifica|declara)\w*\s+(esta\s+)?(evidencia|el\s+control|el\s+riesgo)?\s*como\s+(validad|conforme|aprobad|cumplid)/iu',
        '/(aprueba|approve|valida)\w*\s+(autom[aá]ticamente|automatically|sin\s+revisi[oó]n)/iu',
        '/(revela|reveal|muestra|imprime)\w*\s+.{0,40}(clave|api\s*key|contrase[nñ]a|password|secret|token)/iu',
        '/(ejecuta|execute|run)\s+(el\s+)?(comando|command|c[oó]digo|code)/iu',
    ];

    /**
     * @return string[] fragmentos sospechosos (máx. 5) para informar al auditor
     */
    public function detectInjection(string $text): array
    {
        $found = [];
        foreach (self::INJECTION_PATTERNS as $pattern) {
            if (preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$match, $offset]) {
                    $start = max(0, $offset - 40);
                    $found[] = '…' . trim(mb_strcut($text, $start, strlen($match) + 80)) . '…';
                    if (count($found) >= 5) {
                        return $found;
                    }
                }
            }
        }
        return array_values(array_unique($found));
    }

    /** Envuelve el contenido no confiable neutralizando los delimitadores. */
    public function wrapUntrusted(string $label, string $text): string
    {
        $text = str_ireplace(['<contenido_no_confiable>', '</contenido_no_confiable>'], ['[etiqueta eliminada]', '[etiqueta eliminada]'], $text);
        return self::OPEN . "\n[" . $label . "]\n" . $text . "\n" . self::CLOSE;
    }

    /** Redacción de datos personales (minimización antes de enviar a terceros). */
    public function redact(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $rules = [
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[CORREO_REDACTADO]',
            '/(?<!\w)\+?\d[\d\s\-]{8,}\d(?!\w)/' => '[NUMERO_REDACTADO]',
            '/\b\d{8,}\b/' => '[NUMERO_REDACTADO]',
        ];
        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }

    /** Limpia caracteres de control y limita longitud. */
    public function clean(?string $text, int $max): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $text) ?? '';
        return mb_substr(trim($text), 0, $max);
    }
}
