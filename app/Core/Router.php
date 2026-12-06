<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight regex front-controller router supporting route middleware pipelines.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    /**
     * @param array<int, callable> $middleware
     */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @param array<int, callable> $middleware
     */
    public function get(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /**
     * @param array<int, callable> $middleware
     */
    public function post(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /**
     * @param array<int, callable> $middleware
     */
    public function put(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    /**
     * @param array<int, callable> $middleware
     */
    public function delete(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }

            $params = array_filter($matches, static fn ($k): bool => is_string($k), ARRAY_FILTER_USE_KEY);

            foreach ($route['middleware'] as $mw) {
                $mw($request, $params);
            }

            ($route['handler'])($request, $params);
            return;
        }

        $status = $pathMatched ? 405 : 404;
        $message = $pathMatched ? 'Method Not Allowed' : 'Resource Not Found';

        if ($request->expectsJson()) {
            Response::json(['error' => $message], $status);
        }

        Response::html('<h1>' . $status . ' - ' . Response::e($message) . '</h1>', $status);
    }
}
