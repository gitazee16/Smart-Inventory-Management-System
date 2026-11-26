<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pembungkus request HTTP (superglobal dibaca terpusat & aman).
 */
final class Request
{
    private string $method;

    private string $path;

    /** @var array<string,mixed> */
    private array $query;

    /** @var array<string,mixed>|null */
    private ?array $body = null;

    /** @var array<string,string> */
    private array $routeParams = [];

    public function __construct()
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        // Method spoofing untuk form HTML: _method=PUT/PATCH/DELETE.
        if ($method === 'POST' && isset($_POST['_method'])) {
            $spoof = strtoupper((string) $_POST['_method']);
            if (in_array($spoof, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $spoof;
            }
        }

        $this->method = $method;
        $this->path = $this->resolvePath($_SERVER['REQUEST_URI'] ?? '/');
        $this->query = $_GET;
    }

    /**
     * Ambil path relatif terhadap folder public (mendukung subfolder,
     * mis. http://localhost/SMARTA/public/products).
     */
    private function resolvePath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rawurldecode($path);

        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $base = rtrim(str_replace('/index.php', '', $script), '/');

        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        $path = '/' . ltrim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /**
     * @return array<string,mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->bodyArray());
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $value = $this->bodyArray()[$key] ?? $_POST[$key] ?? $default;

        return is_string($value) ? trim($value) : $value;
    }

    /**
     * @return array<string,mixed>
     */
    private function bodyArray(): array
    {
        if ($this->body === null) {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($contentType, 'application/json')) {
                $raw = file_get_contents('php://input') ?: '';
                $decoded = json_decode($raw, true);
                $this->body = is_array($decoded) ? $decoded : [];
            } else {
                $this->body = $_POST;
            }
        }

        return $this->body;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $value = $this->query[$key] ?? $default;

        return is_string($value) ? trim($value) : $value;
    }

    public function integerQuery(string $key, int $default = 0): int
    {
        $value = $this->query($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    public function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        // Batasi panjang IPv6 (kolom VARCHAR(45)).
        return substr($ip, 0, 45);
    }

    public function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255);
    }

    public function isAjax(): bool
    {
        return strtolower((string) $this->header('X-Requested-With')) === 'xmlhttprequest';
    }

    public function wantsJson(): bool
    {
        $accept = strtolower((string) $this->header('Accept'));

        return $this->isAjax() || str_contains($accept, 'application/json');
    }

    /**
     * @param array<string,string> $params
     */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function routeParam(string $key, ?string $default = null): ?string
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @return array<string,string>
     */
    public function routeParams(): array
    {
        return $this->routeParams;
    }
}
