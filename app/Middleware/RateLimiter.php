<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Models\Database;
use PDO;

/**
 * MySQL-backed sliding-window rate limiter for external REST API and auth endpoints.
 */
final class RateLimiter
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * Record a hit for $bucketKey and abort with HTTP 429 if limit is exceeded.
     */
    public function enforce(string $bucketKey, int $maxRequests, int $windowSeconds = 60): void
    {
        $safeKey = substr($bucketKey, 0, 128);
        $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);

        $countStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM api_rate_limits
             WHERE bucket_key = :bucket_key AND requested_at >= :cutoff'
        );
        $countStmt->execute([
            ':bucket_key' => $safeKey,
            ':cutoff' => $cutoff,
        ]);

        $currentCount = (int) $countStmt->fetchColumn();
        if ($currentCount >= $maxRequests) {
            Response::json(
                [
                    'error' => 'Rate limit exceeded. Please retry later.',
                    'limit_per_window' => $maxRequests,
                    'window_seconds' => $windowSeconds,
                ],
                429,
                ['Retry-After' => (string) $windowSeconds]
            );
        }

        $insertStmt = $this->db->prepare(
            'INSERT INTO api_rate_limits (bucket_key, requested_at) VALUES (:bucket_key, UTC_TIMESTAMP(3))'
        );
        $insertStmt->execute([':bucket_key' => $safeKey]);

        // Periodic lightweight cleanup (1% probability per request)
        if (random_int(1, 100) === 1) {
            $pruneCutoff = gmdate('Y-m-d H:i:s', time() - max($windowSeconds * 5, 300));
            $pruneStmt = $this->db->prepare('DELETE FROM api_rate_limits WHERE requested_at < :prune_cutoff');
            $pruneStmt->execute([':prune_cutoff' => $pruneCutoff]);
        }
    }
}
