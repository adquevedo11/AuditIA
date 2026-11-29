<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use Throwable;

/** Contenedor de arranque de la aplicación (HTTP y consola). */
final class Application
{
    private static ?Application $instance = null;

    private function __construct(private string $basePath, private Container $container)
    {
    }

    public static function boot(string $basePath): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        Config::loadDirectory($basePath . '/config');
        date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));
        mb_internal_encoding('UTF-8');
        ErrorHandler::register();
        View::setBasePath($basePath . '/resources/views');

        $container = Container::getInstance();
        $container->instance(Container::class, $container);
        // Vinculación de contratos a implementaciones (puntos de extensión)
        $container->set(\App\AI\Retrieval\Embeddings\EmbeddingProviderInterface::class, static fn (Container $c) => $c->get(\App\AI\Retrieval\Embeddings\LocalHashEmbedding::class));
        $container->set(\App\AI\Retrieval\RetrieverInterface::class, static fn (Container $c) => $c->get(match ((string) Config::get('ai.rag_strategy', 'hybrid')) {
            'lexical' => \App\AI\Retrieval\KeywordRetriever::class,
            'vector' => \App\AI\Retrieval\VectorRetriever::class,
            default => \App\AI\Retrieval\HybridRetriever::class,
        }));
        $container->set(\App\Services\Ocr\OcrProviderInterface::class, static fn (Container $c) => Config::get('ocr.provider', 'none') === 'tesseract'
            ? $c->get(\App\Services\Ocr\TesseractOcr::class)
            : $c->get(\App\Services\Ocr\NullOcr::class));
        $container->set(\App\AI\Contracts\AIProviderInterface::class, static fn (Container $c) => $c->get(\App\AI\ProviderFactory::class)->make());
        return self::$instance = new self($basePath, $container);
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function handleHttp(): void
    {
        $request = Request::fromGlobals();
        $this->container->instance(Request::class, $request);
        try {
            Session::start($request->isHttps());
            $router = $this->buildRouter();
            $response = $router->dispatch($request, ['security_headers', 'csrf']);
        } catch (Throwable $e) {
            $response = ErrorHandler::toResponse($e, $request);
            (new SecurityHeadersMiddleware())->apply($response);
        }
        $response->send();
    }

    public function buildRouter(): Router
    {
        $router = new Router($this->container);
        $router->alias('security_headers', SecurityHeadersMiddleware::class);
        $router->alias('csrf', CsrfMiddleware::class);
        $router->alias('auth', AuthMiddleware::class);
        $router->alias('guest', GuestMiddleware::class);
        $router->alias('can', PermissionMiddleware::class);
        $routes = require $this->basePath . '/routes/web.php';
        $routes($router);
        return $router;
    }
}
