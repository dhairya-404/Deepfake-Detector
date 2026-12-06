<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Structured JSON line logger writing to storage/logs/app.log.
 */
final class JsonLogger
{
    private string $logFile;

    public function __construct(?string $logFile = null)
    {
        $storageRoot = EnvLoader::get('STORAGE_ROOT', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage');
        $this->logFile = $logFile ?? ($storageRoot . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'app.log');
    }

    /**
     * Write a structured JSON log line with UTC timestamp and context.
     *
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $record = [
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => strtoupper($level),
            'message' => $message,
            'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
            'remote_ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'context' => $context,
        ];

        $encoded = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded !== false) {
            @file_put_contents($this->logFile, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('WARN', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }
}
