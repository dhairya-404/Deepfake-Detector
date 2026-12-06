<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Loads environment variables from a .env file without mutating existing OS variables.
 */
final class EnvLoader
{
    private static bool $loaded = false;

    /**
     * Parse and register key=value pairs from the project's .env file.
     */
    public static function load(string $envPath): void
    {
        if (self::$loaded) {
            return;
        }

        if (!is_file($envPath) || !is_readable($envPath)) {
            self::$loaded = true;
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read environment configuration file.');
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $value = trim(substr($line, $eqPos + 1));

            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/', $key)) {
                continue;
            }

            $value = self::unquoteValue($value);

            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }

        self::$loaded = true;
    }

    /**
     * Retrieve a string environment variable with an optional fallback.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }

        return (string) $val;
    }

    /**
     * Retrieve a required environment variable or throw if unset.
     */
    public static function require(string $key): string
    {
        $val = self::get($key);
        if ($val === null) {
            throw new RuntimeException("Missing required configuration key: {$key}");
        }

        return $val;
    }

    /**
     * Retrieve an integer environment variable.
     */
    public static function getInt(string $key, int $default): int
    {
        $val = self::get($key);
        if ($val === null || !is_numeric($val)) {
            return $default;
        }

        return (int) $val;
    }

    /**
     * Retrieve a boolean environment variable.
     */
    public static function getBool(string $key, bool $default): bool
    {
        $val = self::get($key);
        if ($val === null) {
            return $default;
        }

        return match (strtolower(trim($val))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    private static function unquoteValue(string $value): string
    {
        $len = strlen($value);
        if ($len >= 2) {
            $first = $value[0];
            $last = $value[$len - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $inner = substr($value, 1, -1);
                if ($first === '"') {
                    return str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $inner);
                }
                return $inner;
            }
        }

        $commentPos = strpos($value, ' #');
        if ($commentPos !== false) {
            return trim(substr($value, 0, $commentPos));
        }

        return $value;
    }
}
