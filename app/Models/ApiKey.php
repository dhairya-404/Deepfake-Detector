<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Data access object for SHA-256 hashed external REST API keys.
 */
final class ApiKey
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * Issue a new API key, storing only its SHA-256 digest and returning the plaintext once.
     *
     * @return array{id: int, prefix: string, plaintext_key: string}
     */
    public function issue(int $userId, string $label, int $rateLimitPerMin = 60): array
    {
        $rawToken = 'dfs_live_' . bin2hex(random_bytes(24));
        $prefix = substr($rawToken, 0, 16);
        $hash = hash('sha256', $rawToken);

        $stmt = $this->db->prepare(
            'INSERT INTO api_keys (user_id, key_prefix, key_hash_sha256, label, rate_limit_per_min)
             VALUES (:uid, :prefix, :hash, :label, :rate_limit)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':prefix' => $prefix,
            ':hash' => $hash,
            ':label' => substr(trim($label), 0, 100),
            ':rate_limit' => max(1, min($rateLimitPerMin, 600)),
        ]);

        return [
            'id' => (int) $this->db->lastInsertId(),
            'prefix' => $prefix,
            'plaintext_key' => $rawToken,
        ];
    }

    /**
     * Verify a raw Bearer key against SHA-256 stored hashes for active users.
     *
     * @return array<string, mixed>|null
     */
    public function verifyBearer(string $rawToken): ?array
    {
        if (!str_starts_with($rawToken, 'dfs_live_') || strlen($rawToken) < 32) {
            return null;
        }

        $hash = hash('sha256', $rawToken);
        $stmt = $this->db->prepare(
            'SELECT ak.id AS api_key_id, ak.key_prefix, ak.rate_limit_per_min,
                    u.id AS user_id, u.user_uuid, u.full_name, u.role, u.is_active
             FROM api_keys ak
             INNER JOIN users u ON u.id = ak.user_id
             WHERE ak.key_hash_sha256 = :hash
               AND ak.revoked_at IS NULL
               AND u.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        $touch = $this->db->prepare('UPDATE api_keys SET last_used_at = UTC_TIMESTAMP() WHERE id = :id');
        $touch->execute([':id' => (int) $row['api_key_id']]);

        return $row;
    }

    public function revoke(int $keyId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE api_keys SET revoked_at = UTC_TIMESTAMP() WHERE id = :id AND revoked_at IS NULL'
        );
        $stmt->execute([':id' => $keyId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAll(): array
    {
        $stmt = $this->db->query(
            'SELECT ak.id, ak.key_prefix, ak.label, ak.rate_limit_per_min, ak.last_used_at,
                    ak.revoked_at, ak.created_at, u.user_uuid, u.full_name, u.email
             FROM api_keys ak
             INNER JOIN users u ON u.id = ak.user_id
             ORDER BY ak.created_at DESC'
        );
        return $stmt ? $stmt->fetchAll() : [];
    }
}
