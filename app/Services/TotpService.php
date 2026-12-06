<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Pure-PHP RFC 6238 TOTP (HMAC-SHA1, 6-digit, 30s period), AES-256-GCM secret wrapper,
 * and single-use recovery code generator.
 */
final class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD_SECONDS = 30;
    private const DIGITS = 6;

    /**
     * Generate a 160-bit Base32 TOTP secret.
     */
    public function generateSecret(int $byteLength = 20): string
    {
        return $this->base32Encode(random_bytes($byteLength));
    }

    /**
     * Build an otpauth:// provisioning URI compatible with Google Authenticator / Authy.
     */
    public function provisioningUri(string $secret, string $accountEmail, string $issuer = 'Deepfake Shield'): string
    {
        $label = rawurlencode($issuer . ':' . $accountEmail);
        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD_SECONDS
        );
    }

    /**
     * Verify a 6-digit TOTP code with +/- 1 time-step (30s) clock drift tolerance.
     */
    public function verifyCode(string $base32Secret, string $code, int $discrepancy = 1): bool
    {
        $cleanCode = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $cleanCode) !== 1) {
            return false;
        }

        $secretBytes = $this->base32Decode($base32Secret);
        if ($secretBytes === '') {
            return false;
        }

        $currentSlice = (int) floor(time() / self::PERIOD_SECONDS);
        for ($offset = -$discrepancy; $offset <= $discrepancy; $offset++) {
            $expected = $this->computeHotp($secretBytes, $currentSlice + $offset);
            if (hash_equals($expected, $cleanCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Encrypt a Base32 TOTP secret using AES-256-GCM prior to MySQL storage.
     */
    public function encryptSecret(string $plainSecret): string
    {
        $key = $this->deriveEncryptionKey();
        $iv = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt($plainSecret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('Failed to encrypt TOTP secret.');
        }

        return $iv . $tag . $ciphertext;
    }

    /**
     * Decrypt a stored AES-256-GCM TOTP secret blob.
     */
    public function decryptSecret(string $blob): string
    {
        if (strlen($blob) <= 28) {
            throw new RuntimeException('Corrupted encrypted TOTP payload.');
        }

        $key = $this->deriveEncryptionKey();
        $iv = substr($blob, 0, 12);
        $tag = substr($blob, 12, 16);
        $ciphertext = substr($blob, 28);

        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new RuntimeException('Failed to decrypt TOTP secret.');
        }

        return $plain;
    }

    /**
     * Generate 8 human-readable single-use recovery codes (plaintext + Argon2id hashes).
     *
     * @return array{plaintext: array<int, string>, hashes: array<int, string>}
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $plaintext = [];
        $hashes = [];

        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $formatted = substr($raw, 0, 5) . '-' . substr($raw, 5, 5);
            $plaintext[] = $formatted;
            $hashes[] = PasswordPolicy::hash($formatted);
        }

        return ['plaintext' => $plaintext, 'hashes' => $hashes];
    }

    private function computeHotp(string $secretBytes, int $counter): string
    {
        $binaryCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $secretBytes, true);
        $offset = ord($hash[19]) & 0x0F;

        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $truncated % (10 ** self::DIGITS);
        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function deriveEncryptionKey(): string
    {
        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'security.php';
        $rawKey = (string) ($config['totp_enc_key'] ?: $config['app_key']);

        if ($rawKey === '' || str_starts_with($rawKey, 'CHANGE_ME_')) {
            throw new RuntimeException('TOTP_ENC_KEY must be configured with a valid secret in .env.');
        }

        return hash('sha256', $rawKey, true);
    }

    private function base32Encode(string $data): string
    {
        $binary = '';
        foreach (str_split($data) as $char) {
            $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($binary, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $encoded;
    }

    private function base32Decode(string $encoded): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $encoded) ?? '');
        if ($clean === '') {
            return '';
        }

        $binary = '';
        foreach (str_split($clean) as $char) {
            $pos = strpos(self::BASE32_ALPHABET, $char);
            if ($pos === false) {
                return '';
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($binary, 8) as $byteBits) {
            if (strlen($byteBits) === 8) {
                $bytes .= chr((int) bindec($byteBits));
            }
        }

        return $bytes;
    }
}
