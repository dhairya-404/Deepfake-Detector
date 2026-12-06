<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\ScanJob;
use App\Services\AuditLogger;
use App\Services\EnvLoader;
use App\Services\SessionManager;

/**
 * Authenticated, IDOR-hardened media and forensic artifact streaming controller.
 * Serves files exclusively from non-public storage/ with Range support and nosniff.
 */
final class MediaStreamController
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

    /**
     * Stream an original upload, Grad-CAM++ heatmap, 2D FFT spectrum, or Mel-Spectrogram.
     *
     * @param array<string, string> $params
     */
    public function stream(Request $request, array $params): never
    {
        $auth = $this->session->currentAuth();
        $artifactType = (string) ($params['type'] ?? '');
        $jobUuid = (string) ($params['jobUuid'] ?? '');

        $job = $this->scans->findAccessible($jobUuid, (int) $auth['user_id'], (string) $auth['role']);
        if ($job === null) {
            $this->audit->log('MEDIA_STREAM_DENIED', 'WARN', (int) $auth['user_id'], $jobUuid, [
                'type' => $artifactType,
            ]);
            Response::html('<h1>404 - Media Artifact Not Found</h1>', 404);
        }

        $storageRoot = realpath((string) EnvLoader::get('STORAGE_ROOT', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage'));
        if ($storageRoot === false) {
            Response::html('<h1>500 - Storage Unavailable</h1>', 500);
        }

        [$subdir, $filename, $mimeType] = match ($artifactType) {
            'upload' => ['uploads', (string) ($job['stored_filename'] ?? ''), (string) ($job['mime_type'] ?? 'application/octet-stream')],
            'heatmap' => ['heatmaps', (string) ($job['heatmap_file'] ?? ''), 'image/png'],
            'fft' => ['heatmaps', (string) ($job['fft_file'] ?? ''), 'image/png'],
            'spectrogram' => ['heatmaps', (string) ($job['spectrogram_file'] ?? ''), 'image/png'],
            default => ['', '', ''],
        };

        if ($subdir === '' || $filename === '' || preg_match('/^[A-Za-z0-9._-]+$/', $filename) !== 1) {
            Response::html('<h1>404 - Artifact Unavailable</h1>', 404);
        }

        $baseDir = realpath($storageRoot . DIRECTORY_SEPARATOR . $subdir);
        $targetPath = $baseDir !== false ? realpath($baseDir . DIRECTORY_SEPARATOR . basename($filename)) : false;

        if ($baseDir === false || $targetPath === false || !str_starts_with($targetPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($targetPath)) {
            Response::html('<h1>404 - File Not Found</h1>', 404);
        }

        $this->sendFileWithRangeSupport($request, $targetPath, $mimeType, basename($filename));
    }

    private function sendFileWithRangeSupport(Request $request, string $path, string $mimeType, string $downloadName): never
    {
        $size = filesize($path);
        if ($size === false) {
            Response::html('<h1>500 - Unreadable File</h1>', 500);
        }

        $start = 0;
        $end = $size - 1;
        $status = 200;

        $rangeHeader = $request->header('Range', '');
        if ($rangeHeader !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', trim($rangeHeader), $matches) === 1) {
            $reqStart = $matches[1] !== '' ? (int) $matches[1] : 0;
            $reqEnd = $matches[2] !== '' ? (int) $matches[2] : ($size - 1);

            if ($reqStart <= $reqEnd && $reqEnd < $size) {
                $start = $reqStart;
                $end = $reqEnd;
                $status = 206;
            }
        }

        $length = $end - $start + 1;
        http_response_code($status);
        header('Content-Type: ' . $mimeType);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('Content-Disposition: inline; filename="' . $downloadName . '"');
        header('X-Content-Type-Options: nosniff');

        if ($status === 206) {
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            exit;
        }

        fseek($fh, $start);
        $remaining = $length;
        while ($remaining > 0 && !feof($fh)) {
            $chunk = fread($fh, min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }
        fclose($fh);
        exit;
    }
}
