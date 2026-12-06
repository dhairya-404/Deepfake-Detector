<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * HMAC-SHA256 signed HTTP bridge between PHP Tier 1 and Python FastAPI Tier 2 (127.0.0.1:8000).
 */
final class HmacClient
{
    private string $baseUrl;
    private string $secret;
    private int $timeout;

    public function __construct(?string $baseUrl = null, ?string $secret = null, ?int $timeout = null)
    {
        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        $bridge = $config['ai_bridge'];

        $this->baseUrl = $baseUrl ?? sprintf('http://%s:%d', $bridge['host'], (int) $bridge['port']);
        $this->secret = $secret ?? (string) $bridge['hmac_secret'];
        $this->timeout = $timeout ?? (int) $bridge['timeout'];
    }

    /**
     * Send an HMAC-SHA256 signed POST or GET request to the internal Python FastAPI service.
     *
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function request(string $method, string $endpoint, ?array $payload = null): array
    {
        if ($this->secret === '' || str_starts_with($this->secret, 'CHANGE_ME_')) {
            throw new RuntimeException('INTERNAL_HMAC_SECRET is not configured.');
        }

        $method = strtoupper($method);
        $bodyJson = $payload !== null
            ? (json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}')
            : '';

        $timestamp = (string) time();
        $signature = self::sign($this->secret, $timestamp, $bodyJson);

        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            "X-Timestamp: {$timestamp}",
            "X-Signature: {$signature}",
        ];

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL client.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if ($method !== 'GET' && $bodyJson !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyJson);
        }

        $rawResponse = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($rawResponse === false) {
            throw new RuntimeException('AI inference bridge unreachable: ' . $curlError);
        }

        $decoded = json_decode((string) $rawResponse, true);
        return [
            'status' => $statusCode,
            'body' => is_array($decoded) ? $decoded : ['raw' => (string) $rawResponse],
        ];
    }

    public static function sign(string $secret, string $timestamp, string $payload): string
    {
        return hash_hmac('sha256', $timestamp . "\n" . $payload, $secret);
    }

    public static function verify(string $secret, string $timestamp, string $payload, string $signature, int $maxSkewSeconds = 30): bool
    {
        if (!ctype_digit($timestamp)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > $maxSkewSeconds) {
            return false;
        }

        $expected = self::sign($secret, $timestamp, $payload);
        return hash_equals($expected, strtolower(trim($signature)));
    }
}
