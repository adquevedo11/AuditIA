<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Máquina de estados declarativa. Cada subclase define etiquetas, tono visual,
 * icono y las transiciones permitidas. Es la única fuente de verdad del flujo.
 */
abstract class AbstractStatus
{
    /** @var array<string,array{0:string,1:string,2:string}> estado => [etiqueta, tono, icono] */
    protected const STATES = [];

    /** @var array<string,string[]> estado => estados destino permitidos */
    protected const TRANSITIONS = [];

    /** @return array<string,string> estado => etiqueta */
    public static function options(): array
    {
        return array_map(static fn ($s) => $s[0], static::STATES);
    }

    public static function exists(?string $state): bool
    {
        return $state !== null && isset(static::STATES[$state]);
    }

    public static function label(string $state): string
    {
        return static::STATES[$state][0] ?? $state;
    }

    public static function tone(string $state): string
    {
        return static::STATES[$state][1] ?? 'neutral';
    }

    public static function icon(string $state): string
    {
        return static::STATES[$state][2] ?? 'circle';
    }

    /** @return string[] */
    public static function allowedFrom(string $state): array
    {
        return static::TRANSITIONS[$state] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, static::allowedFrom($from), true);
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(static::STATES);
    }
}
