<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\ApiAuthMiddleware;
use App\Models\ScanJob;
use App\Services\AuditLogger;
use App\Services\FileValidator;
use App\Services\MetadataInspector;
use InvalidArgumentException;
use Throwable;

/**
 * External REST API v1 (/api/v1/*) secured by Bearer SHA-256 keys and rate limits.
 */
final class ApiV1Controller
{
    private ScanJob $scans;
    private AuditLogger $audit;

    public function __construct()
    {
        $this->scans = new ScanJob();
        $this->audit = new AuditLogger();
    }

    public function health(Request $request): never
    {
        $actor = ApiAuthMiddleware::$actor;
        Response::json([
            'status' => 'ok',
            'service' => 'deepfake-shield-api-v1',
            'actor_uuid' => $actor['user_uuid'] ?? null,
            'timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function listScans(Request $request): never
    {
        $actor = ApiAuthMiddleware::$actor;
        $limit = max(1, min(100, (int) $request->query('limit', 25)));
        $offset = max(0, (int) $request->query('offset', 0));

        $jobs = $this->scans->listForActor((int) $actor['user_id'], (string) $actor['role'], $limit, $offset);
        Response::json(['scans' => $jobs, 'count' => count($jobs)]);
    }

    public function submitScan(Request $request): never
    {
        $actor = ApiAuthMiddleware::$actor;
        $uid = (int) $actor['user_id'];
        $file = $request->file('media');

        if ($file === null) {
            Response::json(['error' => 'Multipart field "media" is required.'], 422);
        }

        try {
            $ingested = (new FileValidator())->validateAndStore($file);
            $metadata = (new MetadataInspector())->inspect(
                $ingested['stored_path'],
                $ingested['media_type'],
                $ingested['mime_type'],
                $ingested['probe_info']
            );

            $jobUuid = $this->scans->create([
                'job_uuid' => $ingested['job_uuid'],
                'user_id' => $uid,
                'media_type' => $ingested['media_type'],
                'original_filename_sanitized' => $ingested['original_filename_sanitized'],
                'stored_filename' => $ingested['stored_filename'],
                'mime_type' => $ingested['mime_type'],
                'file_size_bytes' => $ingested['file_size_bytes'],
                'file_hash_sha256' => $ingested['file_hash_sha256'],
                'metadata_analysis' => $metadata,
            ]);

            $this->audit->log('API_SCAN_QUEUED', 'INFO', $uid, $jobUuid, [
                'api_key_prefix' => $actor['key_prefix'],
                'sha256' => $ingested['file_hash_sha256'],
            ]);

            Response::json([
                'job_uuid' => $jobUuid,
                'status' => 'queued',
                'media_type' => $ingested['media_type'],
                'file_hash_sha256' => $ingested['file_hash_sha256'],
                'poll_url' => '/api/v1/scans/' . $jobUuid,
            ], 202);
        } catch (InvalidArgumentException $e) {
            Response::json(['error' => $e->getMessage()], 422);
        } catch (Throwable) {
            Response::json(['error' => 'Internal ingestion error.'], 500);
        }
    }

    /**
     * @param array<string, string> $params
     */
    public function getScan(Request $request, array $params): never
    {
        $actor = ApiAuthMiddleware::$actor;
        $jobUuid = (string) ($params['jobUuid'] ?? '');
        $job = $this->scans->findAccessible($jobUuid, (int) $actor['user_id'], (string) $actor['role']);

        if ($job === null) {
            Response::json(['error' => 'Scan job not found.'], 404);
        }

        $frames = $job['media_type'] === 'video'
            ? $this->scans->getVideoFrameScores((int) $job['id'])
            : [];

        Response::json([
            'job_uuid' => $job['job_uuid'],
            'status' => $job['status'],
            'media_type' => $job['media_type'],
            'original_filename' => $job['original_filename_sanitized'],
            'mime_type' => $job['mime_type'],
            'file_size_bytes' => (int) $job['file_size_bytes'],
            'file_hash_sha256' => $job['file_hash_sha256'],
            'verdict' => $job['verdict'],
            'confidence_score' => $job['confidence_score'] !== null ? (float) $job['confidence_score'] : null,
            'spatial_score' => $job['spatial_score'] !== null ? (float) $job['spatial_score'] : null,
            'frequency_score' => $job['frequency_score'] !== null ? (float) $job['frequency_score'] : null,
            'temporal_score' => $job['temporal_score'] !== null ? (float) $job['temporal_score'] : null,
            'metadata_analysis' => json_decode((string) ($job['metadata_analysis'] ?? '{}'), true),
            'model_version' => $job['model_version'],
            'processing_time_ms' => $job['processing_time_ms'] !== null ? (int) $job['processing_time_ms'] : null,
            'video_frame_scores' => $frames,
            'created_at' => $job['created_at'],
            'completed_at' => $job['completed_at'],
        ]);
    }
}
