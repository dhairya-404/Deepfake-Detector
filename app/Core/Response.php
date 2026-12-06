<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response emitter with strict XSS escaping helpers and clean JSON/HTML rendering.
 */
final class Response
{
    /**
     * Send a JSON response and terminate request handling cleanly.
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $statusCode = 200, array $headers = []): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Send an HTML response with status code.
     */
    public static function html(string $content, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
        exit;
    }

    /**
     * Redirect safely to an internal relative path or validated URL.
     */
    public static function redirect(string $location, int $statusCode = 302): never
    {
        // Prevent open-redirect injection: allow only relative internal paths
        if (!str_starts_with($location, '/') || str_starts_with($location, '//')) {
            $location = '/';
        }

        http_response_code($statusCode);
        header("Location: {$location}");
        exit;
    }

    /**
     * Render a PHP view template from resources/views/ inside a controlled scope.
     *
     * @param array<string, mixed> $data
     */
    public static function view(string $viewName, array $data = [], int $statusCode = 200): never
    {
        $baseDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'views';
        $safeRel = str_replace(['..', '\\'], ['', DIRECTORY_SEPARATOR], ltrim($viewName, '/'));
        $viewPath = $baseDir . DIRECTORY_SEPARATOR . $safeRel . '.php';

        if (!is_file($viewPath)) {
            self::html('<h1>500 - View template not found</h1>', 500);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $viewPath;
        $output = (string) ob_get_clean();

        self::html($output, $statusCode);
    }

    /**
     * Strict context-aware HTML output escaping helper.
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
