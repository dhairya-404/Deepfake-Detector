<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Database;
use PDO;
use Throwable;

/**
 * Persists immutable security and forensic audit events to MySQL and JSON fallback log.
 */
final class AuditLogger
{
    private PDO $db;
    private JsonLogger $fallbackLogger;

    public function __construct(?PDO $db = null, ?JsonLogger $fallbackLogger = null)
    {
        $this->db = $db ?? Database::connection();
        $this->fallbackLogger = $fallbackLogger ?? new JsonLogger();
    }

    /**
     * Record a security or forensic audit event.
     *
     * @param array<string, mixed> $details
     */
    public function log(
        string $eventType,
        string $severity = 'INFO',
        ?int $userId = null,
        ?string $targetUuid = null,
        array $details = []
    ): void {
        $allowedSeverities = ['INFO', 'WARN', 'CRITICAL'];
        $normSeverity = in_array($severity, $allowedSeverities, true) ? $severity : 'INFO';
        $ip = self::resolveClientIp();
        $uaHash = self::hashUserAgent();
        $detailsJson = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($targetUuid !== null && !Uuid::isValidV4($targetUuid)) {
            $targetUuid = null;
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO security_audit_logs
                    (user_id, event_type, severity, target_uuid, ip_address, user_agent_hash, details)
                 VALUES
                    (:user_id, :event_type, :severity, :target_uuid, :ip_address, :ua_hash, :details)'
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':event_type' => substr($eventType, 0, 80),
                ':severity' => $normSeverity,
                ':target_uuid' => $targetUuid,
                ':ip_address' => $ip,
                ':ua_hash' => $uaHash,
                ':details' => $detailsJson !== false ? $detailsJson : '{}',
            ]);
        } catch (Throwable $e) {
            $this->fallbackLogger->error('Failed to persist audit event to MySQL', [
                'event_type' => $eventType,
                'severity' => $normSeverity,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function resolveClientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
    }

    public static function hashUserAgent(): string
    {
        $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
        return hash('sha256', substr($ua, 0, 512));
    }
}
