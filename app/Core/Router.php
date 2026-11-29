<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\HttpException;
use App\Exceptions\NotFoundException;
use App\Middleware\MiddlewareInterface;

/**
 * Router con soporte de parámetros ({id} numérico, {slug} alfabético),
 * grupos y cadena de middleware.
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:array,middleware:array}> */
    private array $routes = [];

    /** @var string[] */
    private array $groupMiddleware = [];

    /** @var array<string,string> alias => clase de middleware */
    private array $aliases = [];

    public function __construct(private Container $container)
    {
    }

    public function alias(string $name, string $class): void
    {
        $this->aliases[$name] = $class;
    }

    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function group(array $middleware, callable $callback): void
    {
        $previous = $this->groupMiddleware;
        $this->groupMiddleware = array_merge($this->groupMiddleware, $middleware);
        $callback($this);
        $this->groupMiddleware = $previous;
    }

    private function add(string $method, string $path, array $handler, array $middleware): void
    {
        $regex = preg_replace(
            ['#\{id\}#', '#\{(\w+)Id\}#', '#\{slug\}#'],
            ['(?P<id>\d+)', '(?P<$1Id>\d+)', '(?P<slug>[a-z_]+)'],
            rtrim($path, '/') ?: '/'
        );
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /** @param string[] $globalMiddleware */
    public function dispatch(Request $request, array $globalMiddleware = []): Response
    {
        $path = $request->path();
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            if ($route['method'] !== $request->method()) {
                $methodMismatch = true;
                continue;
            }
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = ctype_digit($value) ? (int) $value : $value;
                }
            }
            $core = function (Request $req) use ($route, $params): Response {
                [$class, $method] = $route['handler'];
                $controller = $this->container->get($class);
                return $controller->$method($req, ...array_values($params));
            };
            return $this->pipeline(array_merge($globalMiddleware, $route['middleware']), $core)($request);
        }
        if ($methodMismatch) {
            throw new HttpException(405, 'Método no permitido.');
        }
        // Las cabeceras de seguridad se aplican también a los 404.
        return $this->pipeline($globalMiddleware, static function (): Response {
            throw new NotFoundException('La página solicitada no existe.');
        })($request);
    }

    /** @param string[] $middleware */
    private function pipeline(array $middleware, callable $core): callable
    {
        $next = $core;
        foreach (array_reverse($middleware) as $definition) {
            [$name, $arg] = array_pad(explode(':', $definition, 2), 2, null);
            $class = $this->aliases[$name] ?? $name;
            /** @var MiddlewareInterface $instance */
            $instance = $this->container->get($class);
            $next = static fn (Request $req): Response => $instance->handle($req, $next, $arg);
        }
        return $next;
    }
}
