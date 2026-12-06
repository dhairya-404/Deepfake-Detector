<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\PasswordPolicy;
use App\Services\TotpService;
use App\Services\Uuid;
use PDO;

/**
 * Data access object for users, MFA secrets, recovery codes, and brute-force lockouts.
 */
final class User
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_uuid, full_name, email, email_hash, password_hash, role,
                    totp_secret_enc, totp_enabled, is_active, failed_login_count, locked_until,
                    last_login_at, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUuid(string $uuid): ?array
    {
        if (!Uuid::isValidV4($uuid)) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT id, user_uuid, full_name, email, role, totp_enabled, is_active,
                    failed_login_count, locked_until, last_login_at, created_at
             FROM users
             WHERE user_uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([':uuid' => $uuid]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $emailHash = self::hashEmail($email);
        $stmt = $this->db->prepare(
            'SELECT id, user_uuid, full_name, email, email_hash, password_hash, role,
                    totp_secret_enc, totp_enabled, is_active, failed_login_count, locked_until,
                    last_login_at, created_at
             FROM users
             WHERE email_hash = :email_hash
             LIMIT 1'
        );
        $stmt->execute([':email_hash' => $emailHash]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Create a new active user account with Argon2id password hash.
     */
    public function create(string $fullName, string $email, string $plainPassword, string $role = 'user'): string
    {
        $allowedRoles = ['user', 'analyst', 'admin'];
        $safeRole = in_array($role, $allowedRoles, true) ? $role : 'user';
        $normEmail = mb_strtolower(trim($email), 'UTF-8');
        $uuid = Uuid::v4();

        $stmt = $this->db->prepare(
            'INSERT INTO users (user_uuid, full_name, email, email_hash, password_hash, role)
             VALUES (:uuid, :full_name, :email, :email_hash, :password_hash, :role)'
        );
        $stmt->execute([
            ':uuid' => $uuid,
            ':full_name' => trim($fullName),
            ':email' => $normEmail,
            ':email_hash' => self::hashEmail($normEmail),
            ':password_hash' => PasswordPolicy::hash($plainPassword),
            ':role' => $safeRole,
        ]);

        return $uuid;
    }

    public function recordFailedLogin(int $userId, int $maxAttempts, int $lockoutSeconds): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET failed_login_count = failed_login_count + 1,
                 locked_until = CASE
                     WHEN failed_login_count + 1 >= :max_attempts
                     THEN DATE_ADD(UTC_TIMESTAMP(), INTERVAL :lock_sec SECOND)
                     ELSE locked_until
                 END
             WHERE id = :id'
        );
        $stmt->execute([
            ':max_attempts' => $maxAttempts,
            ':lock_sec' => $lockoutSeconds,
            ':id' => $userId,
        ]);
    }

    public function resetLoginFailures(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET failed_login_count = 0, locked_until = NULL, last_login_at = UTC_TIMESTAMP()
             WHERE id = :id'
        );
        $stmt->execute([':id' => $userId]);
    }

    public function logAttempt(string $email, string $ipAddress, bool $success): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (email_hash, ip_address, attempted_at, success)
             VALUES (:email_hash, :ip, UTC_TIMESTAMP(), :success)'
        );
        $stmt->execute([
            ':email_hash' => self::hashEmail($email),
            ':ip' => $ipAddress,
            ':success' => $success ? 1 : 0,
        ]);
    }

    public function recentIpFailures(string $ipAddress, int $windowSeconds): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND success = 0 AND attempted_at >= :cutoff'
        );
        $stmt->execute([
            ':ip' => $ipAddress,
            ':cutoff' => $cutoff,
        ]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Store encrypted TOTP secret and single-use hashed recovery codes atomically.
     *
     * @param array<int, string> $codeHashes
     */
    public function enableTotp(int $userId, string $plainSecret, array $codeHashes): void
    {
        $totp = new TotpService();
        $encryptedBlob = $totp->encryptSecret($plainSecret);

        $this->db->beginTransaction();
        try {
            $upd = $this->db->prepare(
                'UPDATE users SET totp_secret_enc = :secret, totp_enabled = 1 WHERE id = :id'
            );
            $upd->bindValue(':secret', $encryptedBlob, PDO::PARAM_LOB);
            $upd->bindValue(':id', $userId, PDO::PARAM_INT);
            $upd->execute();

            $del = $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = :id');
            $del->execute([':id' => $userId]);

            $ins = $this->db->prepare(
                'INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (:uid, :hash)'
            );
            foreach ($codeHashes as $hash) {
                $ins->execute([':uid' => $userId, ':hash' => $hash]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Verify and consume a single-use recovery code if valid.
     */
    public function consumeRecoveryCode(int $userId, string $candidateCode): bool
    {
        $normalized = strtoupper(trim($candidateCode));
        $stmt = $this->db->prepare(
            'SELECT id, code_hash FROM user_recovery_codes
             WHERE user_id = :uid AND used_at IS NULL'
        );
        $stmt->execute([':uid' => $userId]);
        $codes = $stmt->fetchAll();

        foreach ($codes as $row) {
            if (PasswordPolicy::verify($normalized, (string) $row['code_hash'])) {
                $upd = $this->db->prepare(
                    'UPDATE user_recovery_codes SET used_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL'
                );
                $upd->execute([':id' => (int) $row['id']]);
                return $upd->rowCount() === 1;
            }
        }

        return false;
    }

    /**
     * List all users (admin telemetry view, excluding secret hashes).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAll(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT user_uuid, full_name, email, role, totp_enabled, is_active,
                    failed_login_count, locked_until, last_login_at, created_at
             FROM users
             ORDER BY created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', max(1, min($limit, 500)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function updateRoleAndStatus(string $userUuid, string $role, bool $isActive): bool
    {
        if (!Uuid::isValidV4($userUuid) || !in_array($role, ['user', 'analyst', 'admin'], true)) {
            return false;
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET role = :role, is_active = :active WHERE user_uuid = :uuid'
        );
        $stmt->execute([
            ':role' => $role,
            ':active' => $isActive ? 1 : 0,
            ':uuid' => $userUuid,
        ]);
        return $stmt->rowCount() > 0;
    }

    public static function hashEmail(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email), 'UTF-8'));
    }
}
