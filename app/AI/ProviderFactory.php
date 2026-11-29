<?php

declare(strict_types=1);

namespace App\AI;

use App\AI\Contracts\AIProviderInterface;
use App\AI\Providers\AnthropicProvider;
use App\AI\Providers\DemoProvider;
use App\Core\Config;
use App\Core\Container;

/**
 * Selección del proveedor según configuración (AI_PROVIDER).
 * Para añadir un proveedor: implementar AIProviderInterface y registrarlo aquí.
 */
final class ProviderFactory
{
    private const PROVIDERS = [
        'demo' => DemoProvider::class,
        'anthropic' => AnthropicProvider::class,
    ];

    public function make(): AIProviderInterface
    {
        $name = (string) Config::get('ai.provider', 'demo');
        $class = self::PROVIDERS[$name] ?? DemoProvider::class;
        return Container::getInstance()->get($class);
    }

    public static function isDemo(): bool
    {
        return !isset(self::PROVIDERS[(string) Config::get('ai.provider', 'demo')]) || Config::get('ai.provider', 'demo') === 'demo';
    }
}
