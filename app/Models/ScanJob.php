<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Uuid;
use PDO;

/**
 * Data access object for forensic scan_jobs and video_frame_scores.
 */
final class ScanJob
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * Insert a newly validated upload into the transactional scan queue.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): string
    {
        $jobUuid = (string) ($data['job_uuid'] ?? Uuid::v4());
        $metadataJson = json_encode($data['metadata_analysis'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $stmt = $this->db->prepare(
            'INSERT INTO scan_jobs (
                job_uuid, user_id, media_type, original_filename_sanitized,
                stored_filename, mime_type, file_size_bytes, file_hash_sha256,
                status, metadata_analysis
            ) VALUES (
                :job_uuid, :user_id, :media_type, :orig_name,
                :stored_name, :mime_type, :size_bytes, :sha256,
                :status, :metadata
            )'
        );

        $stmt->execute([
            ':job_uuid' => $jobUuid,
            ':user_id' => (int) $data['user_id'],
            ':media_type' => (string) $data['media_type'],
            ':orig_name' => (string) $data['original_filename_sanitized'],
            ':stored_name' => (string) $data['stored_filename'],
            ':mime_type' => (string) $data['mime_type'],
            ':size_bytes' => (int) $data['file_size_bytes'],
            ':sha256' => (string) $data['file_hash_sha256'],
            ':status' => 'queued',
            ':metadata' => $metadataJson !== false ? $metadataJson : '{}',
        ]);

        return $jobUuid;
    }

    /**
     * Fetch a scan job enforcing UUIDv4 validation and server-side ownership/RBAC checks.
     *
     * @return array<string, mixed>|null
     */
    public function findAccessible(string $jobUuid, int $userId, string $role): ?array
    {
        if (!Uuid::isValidV4($jobUuid)) {
            return null;
        }

        $isPrivileged = in_array($role, ['admin', 'analyst'], true) ? 1 : 0;

        $stmt = $this->db->prepare(
            'SELECT sj.*, u.user_uuid AS owner_uuid, u.full_name AS owner_name, u.email AS owner_email
             FROM scan_jobs sj
             INNER JOIN users u ON u.id = sj.user_id
             WHERE sj.job_uuid = :uuid
               AND (sj.user_id = :uid OR :is_privileged = 1)
             LIMIT 1'
        );
        $stmt->execute([
            ':uuid' => $jobUuid,
            ':uid' => $userId,
            ':is_privileged' => $isPrivileged,
        ]);

        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * List scan jobs visible to the given user (own scans for user, all scans for analyst/admin).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForActor(int $userId, string $role, int $limit = 50, int $offset = 0): array
    {
        $isPrivileged = in_array($role, ['admin', 'analyst'], true);
        $safeLimit = max(1, min($limit, 100));
        $safeOffset = max(0, $offset);

        if ($isPrivileged) {
            $stmt = $this->db->prepare(
                'SELECT sj.job_uuid, sj.media_type, sj.original_filename_sanitized, sj.file_size_bytes,
                        sj.file_hash_sha256, sj.status, sj.verdict, sj.confidence_score,
                        sj.analyst_flag, sj.processing_time_ms, sj.created_at, sj.completed_at,
                        u.full_name AS owner_name
                 FROM scan_jobs sj
                 INNER JOIN users u ON u.id = sj.user_id
                 ORDER BY sj.created_at DESC
                 LIMIT :limit OFFSET :offset'
            );
        } else {
            $stmt = $this->db->prepare(
                'SELECT sj.job_uuid, sj.media_type, sj.original_filename_sanitized, sj.file_size_bytes,
                        sj.file_hash_sha256, sj.status, sj.verdict, sj.confidence_score,
                        sj.analyst_flag, sj.processing_time_ms, sj.created_at, sj.completed_at,
                        u.full_name AS owner_name
                 FROM scan_jobs sj
                 INNER JOIN users u ON u.id = sj.user_id
                 WHERE sj.user_id = :uid
                 ORDER BY sj.created_at DESC
                 LIMIT :limit OFFSET :offset'
            );
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        }

        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $safeOffset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Fetch per-frame forensic scores for a video scan job.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getVideoFrameScores(int $jobId): array
    {
        $stmt = $this->db->prepare(
            'SELECT frame_index, timestamp_sec, face_detected, fake_probability, annotated_frame_file
             FROM video_frame_scores
             WHERE job_id = :job_id
             ORDER BY timestamp_sec ASC, frame_index ASC'
        );
        $stmt->execute([':job_id' => $jobId]);
        return $stmt->fetchAll();
    }

    /**
     * Allow analysts/admins to flag false positives or confirm forensic verdicts.
     */
    public function updateAnalystReview(string $jobUuid, int $reviewerId, string $flag, string $notes): bool
    {
        if (!Uuid::isValidV4($jobUuid)) {
            return false;
        }

        $allowedFlags = ['none', 'confirmed', 'false_positive', 'needs_review'];
        if (!in_array($flag, $allowedFlags, true)) {
            return false;
        }

        $stmt = $this->db->prepare(
            'UPDATE scan_jobs
             SET analyst_flag = :flag,
                 analyst_notes = :notes,
                 reviewed_by = :reviewer_id,
                 reviewed_at = UTC_TIMESTAMP()
             WHERE job_uuid = :uuid'
        );
        $stmt->execute([
            ':flag' => $flag,
            ':notes' => trim($notes),
            ':reviewer_id' => $reviewerId,
            ':uuid' => $jobUuid,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Aggregate dashboard summary counts scoped by actor role.
     *
     * @return array<string, int>
     */
    public function summaryMetrics(int $userId, string $role): array
    {
        $isPrivileged = in_array($role, ['admin', 'analyst'], true);
        $sql = $isPrivileged
            ? 'SELECT COUNT(*) AS total,
                      SUM(status IN ("queued", "processing")) AS active,
                      SUM(verdict = "FAKE") AS fake_count,
                      SUM(verdict = "SUSPICIOUS") AS suspicious_count,
                      SUM(verdict = "REAL") AS real_count
               FROM scan_jobs'
            : 'SELECT COUNT(*) AS total,
                      SUM(status IN ("queued", "processing")) AS active,
                      SUM(verdict = "FAKE") AS fake_count,
                      SUM(verdict = "SUSPICIOUS") AS suspicious_count,
                      SUM(verdict = "REAL") AS real_count
               FROM scan_jobs
               WHERE user_id = :uid';

        $stmt = $this->db->prepare($sql);
        if (!$isPrivileged) {
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch() ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'fake' => (int) ($row['fake_count'] ?? 0),
            'suspicious' => (int) ($row['suspicious_count'] ?? 0),
            'real' => (int) ($row['real_count'] ?? 0),
        ];
    }
}
