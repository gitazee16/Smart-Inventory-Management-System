<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router front controller: method + path pattern + middleware.
 */
final class Router
{
    /** @var array<int,array{method:string,pattern:string,regex:string,params:string[],handler:callable|array{class-string,string},middleware:string[]}> */
    private array $routes = [];

    /**
     * @param callable|array{class-string,string} $handler
     * @param string[] $middleware
     */
    public function add(string $method, string $pattern, $handler, array $middleware = []): void
    {
        $params = [];
        $regex = preg_replace_callback(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];
                return '([^/]+)';
            },
            $pattern
        );

        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => $pattern,
            'regex'      => '#^' . $regex . '$#',
            'params'     => $params,
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @param callable|array{class-string,string} $handler
     * @param string[] $middleware
     */
    public function get(string $pattern, $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /**
     * @param callable|array{class-string,string} $handler
     * @param string[] $middleware
     */
    public function post(string $pattern, $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $pathMatched = true;

            if ($route['method'] !== $method) {
                continue;
            }

            array_shift($matches);
            $params = [];
            foreach ($route['params'] as $index => $name) {
                $params[$name] = $matches[$index] ?? '';
            }
            $request->setRouteParams($params);

            foreach ($route['middleware'] as $middleware) {
                $result = $this->runMiddleware($middleware, $request);
                if (is_string($result)) {
                    echo $result;
                    return;
                }
            }

            $this->runHandler($route['handler'], $request);

            return;
        }

        if ($pathMatched) {
            Response::abort(405, 'Metode HTTP tidak diizinkan untuk halaman ini.');
        }

        Response::abort(404, 'Halaman yang Anda cari tidak ditemukan.');
    }

    /**
     * @param callable|array{class-string,string} $handler
     */
    private function runHandler($handler, Request $request): void
    {
        if (is_array($handler) && is_string($handler[0])) {
            $controller = new $handler[0]();
            $method = $handler[1];
            if (!method_exists($controller, $method)) {
                throw new \RuntimeException('Handler tidak ditemukan: ' . $handler[0] . '::' . $method);
            }
            $result = $controller->{$method}($request);
        } else {
            $result = $handler($request);
        }

        if (is_array($result)) {
            echo Response::json($result);
            return;
        }

        if (is_string($result)) {
            echo $result;
        }
    }

    /**
     * Middleware ditulis sebagai "nama" atau "nama:argumen".
     * Kelas didaftarkan di app/Middleware dan di-resolve di sini.
     */
    private function runMiddleware(string $definition, Request $request): ?string
    {
        $parts = explode(':', $definition, 2);
        $name = trim($parts[0]);
        $argument = $parts[1] ?? null;

        $map = [
            'auth'  => \App\Middleware\AuthMiddleware::class,
            'guest' => \App\Middleware\GuestMiddleware::class,
            'admin' => \App\Middleware\RoleMiddleware::class,
            'csrf'  => \App\Middleware\CsrfMiddleware::class,
        ];

        if (!isset($map[$name])) {
            throw new \RuntimeException('Middleware tidak dikenal: ' . $name);
        }

        $class = $map[$name];
        $instance = $name === 'admin' ? new $class($argument ?? 'admin') : new $class();

        $result = $instance->handle($request);

        return is_string($result) ? $result : null;
    }
}
