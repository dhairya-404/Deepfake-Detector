<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\CsrfGuard;
use App\Models\ScanJob;
use App\Services\AuditLogger;
use App\Services\FileValidator;
use App\Services\MetadataInspector;
use App\Services\PdfCertificateGenerator;
use App\Services\SessionManager;
use InvalidArgumentException;
use Throwable;

/**
 * Orchestrates forensic dashboard views, zero-trust media ingestion, live status polling,
 * analyst annotations, and PDF forensic report downloads.
 */
final class ScanController
{
    private ScanJob $scans;
    private SessionManager $session;
    private AuditLogger $audit;

    public function __construct()
    {
        $this->scans = new ScanJob();
        $this->session = new SessionManager();
        $this->audit = new AuditLogger();
    }

    public function dashboard(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $uid = (int) $auth['user_id'];
        $role = (string) $auth['role'];

        Response::view('dashboard/index', [
            'title' => 'Forensic Workbench — Deepfake Shield',
            'auth' => $auth,
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'metrics' => $this->scans->summaryMetrics($uid, $role),
            'recentJobs' => $this->scans->listForActor($uid, $role, 15, 0),
        ]);
    }

    public function history(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $uid = (int) $auth['user_id'];
        $role = (string) $auth['role'];
        $page = max(1, (int) $request->query('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        Response::view('dashboard/history', [
            'title' => 'Scan Ledger — Deepfake Shield',
            'auth' => $auth,
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'jobs' => $this->scans->listForActor($uid, $role, $limit, $offset),
            'page' => $page,
        ]);
    }

    public function upload(Request $request): never
    {
        $auth = $this->session->currentAuth();
        $uid = (int) $auth['user_id'];

        $file = $request->file('media');
        if ($file === null) {
            Response::json(['error' => 'Missing media upload field.'], 422);
        }

        try {
            $validator = new FileValidator();
            $ingested = $validator->validateAndStore($file);

            $inspector = new MetadataInspector();
            $metadata = $inspector->inspect(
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

            $this->audit->log('SCAN_JOB_QUEUED', 'INFO', $uid, $jobUuid, [
                'media_type' => $ingested['media_type'],
                'sha256' => $ingested['file_hash_sha256'],
                'size_bytes' => $ingested['file_size_bytes'],
            ]);

            Response::json([
                'job_uuid' => $jobUuid,
                'status' => 'queued',
                'media_type' => $ingested['media_type'],
                'file_hash_sha256' => $ingested['file_hash_sha256'],
                'report_url' => '/scans/' . $jobUuid,
            ], 202);
        } catch (InvalidArgumentException $e) {
            $this->audit->log('SCAN_UPLOAD_REJECTED', 'WARN', $uid, null, [
                'reason' => $e->getMessage(),
            ]);
            Response::json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->audit->log('SCAN_UPLOAD_ERROR', 'CRITICAL', $uid, null, [
                'error' => $e->getMessage(),
            ]);
            Response::json(['error' => 'Unable to process media upload.'], 500);
        }
    }

    /**
     * AJAX status polling endpoint for active queued/processing jobs.
     *
     * @param array<string, string> $params
     */
    public function status(Request $request, array $params): never
    {
        $auth = $this->session->currentAuth();
        $jobUuid = (string) ($params['jobUuid'] ?? '');
        $job = $this->scans->findAccessible($jobUuid, (int) $auth['user_id'], (string) $auth['role']);

        if ($job === null) {
            Response::json(['error' => 'Scan job not found.'], 404);
        }

        Response::json([
            'job_uuid' => $job['job_uuid'],
            'status' => $job['status'],
            'media_type' => $job['media_type'],
            'verdict' => $job['verdict'],
            'confidence_score' => $job['confidence_score'] !== null ? (float) $job['confidence_score'] : null,
            'spatial_score' => $job['spatial_score'] !== null ? (float) $job['spatial_score'] : null,
            'frequency_score' => $job['frequency_score'] !== null ? (float) $job['frequency_score'] : null,
            'temporal_score' => $job['temporal_score'] !== null ? (float) $job['temporal_score'] : null,
            'processing_time_ms' => $job['processing_time_ms'] !== null ? (int) $job['processing_time_ms'] : null,
            'error_message' => $job['error_message'],
            'created_at' => $job['created_at'],
            'started_at' => $job['started_at'],
            'completed_at' => $job['completed_at'],
            'server_utc_epoch' => time(),
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function report(Request $request, array $params): never
    {
        $auth = $this->session->currentAuth();
        $jobUuid = (string) ($params['jobUuid'] ?? '');
        $job = $this->scans->findAccessible($jobUuid, (int) $auth['user_id'], (string) $auth['role']);

        if ($job === null) {
            Response::html('<h1>404 - Scan Report Not Found</h1>', 404);
        }

        $frameScores = $job['media_type'] === 'video'
            ? $this->scans->getVideoFrameScores((int) $job['id'])
            : [];

        $metadata = json_decode((string) ($job['metadata_analysis'] ?? '{}'), true);

        Response::view('reports/scan_report', [
            'title' => 'Forensic Report ' . substr((string) $job['job_uuid'], 0, 8) . ' — Deepfake Shield',
            'auth' => $auth,
            'csrfField' => CsrfGuard::field(),
            'csrfToken' => CsrfGuard::token(),
            'job' => $job,
            'metadata' => is_array($metadata) ? $metadata : [],
            'frameScores' => $frameScores,
            'flashSuccess' => $this->session->consumeFlash('success'),
            'flashError' => $this->session->consumeFlash('error'),
        ]);
    }

    /**
     * Analyst/Admin endpoint to confirm verdicts or flag false positives.
     *
     * @param array<string, string> $params
     */
    public function annotate(Request $request, array $params): never
    {
        $auth = $this->session->currentAuth();
        $jobUuid = (string) ($params['jobUuid'] ?? '');
        $job = $this->scans->findAccessible($jobUuid, (int) $auth['user_id'], (string) $auth['role']);

        if ($job === null) {
            Response::json(['error' => 'Scan job not found.'], 404);
        }

        $flag = (string) $request->input('analyst_flag', 'none');
        $notes = (string) $request->input('analyst_notes', '');

        if (!$this->scans->updateAnalystReview($jobUuid, (int) $auth['user_id'], $flag, $notes)) {
            $this->session->setFlash('error', 'Invalid annotation payload.');
            Response::redirect('/scans/' . $jobUuid);
        }

        $this->audit->log('SCAN_ANALYST_ANNOTATED', 'INFO', (int) $auth['user_id'], $jobUuid, [
            'flag' => $flag,
        ]);

        $this->session->setFlash('success', 'Forensic analyst annotation saved.');
        Response::redirect('/scans/' . $jobUuid);
    }

    /**
     * Generate and stream a downloadable PDF forensic verification certificate.
     *
     * @param array<string, string> $params
     */
    public function downloadCertificate(Request $request, array $params): never
    {
        $auth = $this->session->currentAuth();
        $jobUuid = (string) ($params['jobUuid'] ?? '');
        $job = $this->scans->findAccessible($jobUuid, (int) $auth['user_id'], (string) $auth['role']);

        if ($job === null) {
            Response::html('<h1>404 - Scan Report Not Found</h1>', 404);
        }

        if ($job['status'] !== 'completed') {
            Response::html('<h1>409 - Forensic analysis has not completed yet</h1>', 409);
        }

        $frameScores = $job['media_type'] === 'video'
            ? $this->scans->getVideoFrameScores((int) $job['id'])
            : [];

        $generator = new PdfCertificateGenerator();
        $pdfBytes = $generator->generate($job, $frameScores);

        $this->audit->log('SCAN_CERTIFICATE_DOWNLOADED', 'INFO', (int) $auth['user_id'], $jobUuid);

        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="deepfake-shield-certificate-' . $jobUuid . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        echo $pdfBytes;
        exit;
    }
}
