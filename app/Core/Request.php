<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Immutable HTTP request abstraction encapsulating server, header, query, body, and file inputs.
 */
final class Request
{
    private string $method;
    private string $path;

    /** @var array<string, string> */
    private array $headers;

    /** @var array<string, mixed> */
    private array $query;

    /** @var array<string, mixed> */
    private array $body;

    /** @var array<string, mixed> */
    private array $files;

    /** @var array<string, mixed>|null */
    private ?array $jsonBody = null;

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $files
     */
    public function __construct(
        string $method,
        string $path,
        array $headers = [],
        array $query = [],
        array $body = [],
        array $files = [],
        ?string $rawInput = null
    ) {
        $this->method = strtoupper($method);
        $this->path = $this->normalizePath($path);
        $this->headers = $headers;
        $this->query = $query;
        $this->body = $body;
        $this->files = $files;

        if ($rawInput !== null && $rawInput !== '' && str_contains(strtolower($this->header('Content-Type', '')), 'application/json')) {
            $decoded = json_decode($rawInput, true);
            if (is_array($decoded)) {
                $this->jsonBody = $decoded;
            }
        }
    }

    public static function capture(): self
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        // Strip script directory prefix if hosted inside a subdirectory
        $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
        if ($scriptDir !== '/' && $scriptDir !== '.' && str_starts_with($path, $scriptDir)) {
            $path = substr($path, strlen($scriptDir)) ?: '/';
        }

        $headers = self::extractHeaders();
        $rawInput = file_get_contents('php://input');

        return new self(
            $method,
            $path,
            $headers,
            $_GET,
            $_POST,
            $_FILES,
            $rawInput !== false ? $rawInput : null
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isApiRequest(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function expectsJson(): bool
    {
        if ($this->isApiRequest()) {
            return true;
        }
        $accept = strtolower($this->header('Accept', ''));
        $xhr = strtolower($this->header('X-Requested-With', ''));
        return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
    }

    public function header(string $name, string $default = ''): string
    {
        $target = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower($k) === $target) {
                return $v;
            }
        }
        return $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if ($this->jsonBody !== null && array_key_exists($key, $this->jsonBody)) {
            return $this->jsonBody[$key];
        }
        return $this->body[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization', '');
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $matches) === 1) {
            return $matches[1];
        }
        return null;
    }

    public function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return ((int) ($_SERVER['SERVER_PORT'] ?? 80)) === 443;
    }

    private function normalizePath(string $path): string
    {
        $clean = '/' . ltrim($path, '/');
        if ($clean !== '/') {
            $clean = rtrim($clean, '/');
        }
        return $clean;
    }

    /**
     * @return array<string, string>
     */
    private static function extractHeaders(): array
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            $raw = getallheaders();
            if (is_array($raw)) {
                foreach ($raw as $k => $v) {
                    $headers[(string) $k] = (string) $v;
                }
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] ??= (string) $value;
            }
        }

        if (!isset($headers['Authorization']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['Authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        return $headers;
    }
}
