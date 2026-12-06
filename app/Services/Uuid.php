<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Cryptographically random RFC 4122 UUIDv4 generator and validator.
 */
final class Uuid
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    /**
     * Generate a lowercase RFC 4122 version 4 UUID.
     */
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        $hex = bin2hex($bytes);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    /**
     * Validate strict UUIDv4 formatting to prevent injection or path traversal.
     */
    public static function isValidV4(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
