<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/**
 * Análisis léxico ligero para español/inglés: normalización, eliminación de
 * palabras vacías y raíz aproximada (truncamiento). Base de la recuperación
 * contextual de la fase 1 y del motor de simulación. Determinista y explicable.
 */
final class TextAnalyzer
{
    private const STOPWORDS = [
        'para', 'como', 'con', 'por', 'los', 'las', 'del', 'una', 'uno', 'unos', 'unas', 'que', 'sus', 'este', 'esta',
        'estos', 'estas', 'ese', 'esa', 'eso', 'son', 'ser', 'sin', 'sobre', 'entre', 'cuando', 'donde', 'desde',
        'hasta', 'tambien', 'pero', 'mas', 'muy', 'cada', 'otro', 'otra', 'otros', 'otras', 'debe', 'deben', 'puede',
        'pueden', 'segun', 'tiene', 'tienen', 'han', 'hay', 'fue', 'sea', 'sean', 'esto', 'todo', 'toda', 'todos',
        'todas', 'les', 'nos', 'ante', 'bajo', 'tras', 'durante', 'mediante', 'cual', 'cuales', 'quien', 'dicho',
        'dicha', 'mismo', 'misma', 'asi', 'aun', 'ademas', 'forma', 'manera', 'parte', 'caso', 'casos', 'tipo',
        'nivel', 'etc', 'the', 'and', 'for', 'with', 'that', 'this', 'from', 'are', 'was', 'not', 'have', 'has',
        'will', 'shall', 'should', 'must', 'can', 'its', 'into', 'than', 'then', 'other', 'any', 'all', 'such',
        'organizacion', 'informacion', 'riesgo', 'riesgos', 'evidencia', 'evidencias', 'control', 'controles',
        'auditoria', 'proceso', 'procesos', 'sistema', 'sistemas', 'gestion',
    ];

    /** @return string[] términos normalizados (con repeticiones) */
    public static function tokenize(string $text, bool $stem = true): array
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = array_flip(self::STOPWORDS);
        $out = [];
        foreach ($words as $w) {
            if (strlen($w) < 3 || isset($stop[$w]) || ctype_digit($w)) {
                continue;
            }
            $out[] = $stem ? self::stem($w) : $w;
        }
        return $out;
    }

    /** Raíz aproximada: elimina plurales y trunca a 8 caracteres. */
    public static function stem(string $word): string
    {
        if (strlen($word) > 5 && str_ends_with($word, 'es')) {
            $word = substr($word, 0, -2);
        } elseif (strlen($word) > 4 && str_ends_with($word, 's')) {
            $word = substr($word, 0, -1);
        }
        return substr($word, 0, 8);
    }

    /** @return string[] términos más frecuentes (sin raíz, legibles) */
    public static function topTerms(string $text, int $limit = 10): array
    {
        $counts = array_count_values(self::tokenize($text, false));
        arsort($counts);
        return array_slice(array_keys($counts), 0, $limit);
    }

    /** @return array<string,int> frecuencia de raíces */
    public static function termFrequencies(string $text): array
    {
        return array_count_values(self::tokenize($text));
    }

    /**
     * Términos compartidos entre dos textos (raíces), para explicar la relevancia.
     * @return string[]
     */
    public static function sharedTerms(string $a, string $b): array
    {
        return array_values(array_intersect(array_unique(self::tokenize($a)), array_unique(self::tokenize($b))));
    }

    /**
     * Divide un texto en oraciones (para resúmenes extractivos).
     * @return string[]
     */
    public static function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?;])\s+|\n+/u', $text) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => mb_strlen($s) >= 25));
    }
}
