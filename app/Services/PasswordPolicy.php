<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * NIST SP 800-63B compliant passphrase validator and Argon2id password hasher.
 */
final class PasswordPolicy
{
    /** @var array<int, string> */
    private const COMMON_PASSWORDS = [
        '123456', 'password', '123456789', '12345678', '12345', 'qwerty', 'abc123',
        'football', '1234567', 'monkey', '111111', 'letmein', 'dragon', 'baseball',
        'iloveyou', 'trustno1', 'sunshine', 'princess', 'admin', 'welcome', 'shadow',
        'superman', 'password123', 'password1234', 'qwerty123456', '123456789012',
        'deepfakeshield', 'admin12345678', 'letmein12345', 'changeme1234',
    ];

    /**
     * Validate a user-supplied passphrase against NIST SP 800-63B guidelines.
     */
    public static function validate(string $password, string $email = '', string $fullName = ''): void
    {
        $length = mb_strlen($password, 'UTF-8');
        if ($length < 12) {
            throw new InvalidArgumentException('Passphrase must be at least 12 characters long.');
        }

        if ($length > 128) {
            throw new InvalidArgumentException('Passphrase must not exceed 128 characters.');
        }

        $normalized = mb_strtolower(trim($password), 'UTF-8');
        if (in_array($normalized, self::COMMON_PASSWORDS, true)) {
            throw new InvalidArgumentException('Passphrase is too common. Choose a less predictable phrase.');
        }

        // Reject trivial single-character repetition (e.g. "aaaaaaaaaaaa")
        if (preg_match('/^(.)\1+$/u', $password) === 1) {
            throw new InvalidArgumentException('Passphrase cannot consist of a single repeated character.');
        }

        $emailLocal = $email !== '' ? mb_strtolower((string) strstr($email, '@', true), 'UTF-8') : '';
        if ($emailLocal !== '' && mb_strlen($emailLocal, 'UTF-8') >= 4 && str_contains($normalized, $emailLocal)) {
            throw new InvalidArgumentException('Passphrase must not contain your email identifier.');
        }

        $cleanName = mb_strtolower(trim($fullName), 'UTF-8');
        if ($cleanName !== '' && mb_strlen($cleanName, 'UTF-8') >= 4 && str_contains($normalized, $cleanName)) {
            throw new InvalidArgumentException('Passphrase must not contain your full name.');
        }
    }

    /**
     * Hash a validated passphrase using PASSWORD_ARGON2ID.
     */
    public static function hash(string $password): string
    {
        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'security.php';
        $auth = $config['auth'];

        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => (int) $auth['argon2_memory_cost'],
            'time_cost' => (int) $auth['argon2_time_cost'],
            'threads' => (int) $auth['argon2_threads'],
        ]);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
