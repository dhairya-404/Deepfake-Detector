<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';

$verdictClass = static function (?string $verdict): string {
    return match ($verdict) {
        'REAL' => 'dfs-badge dfs-badge-real',
        'SUSPICIOUS' => 'dfs-badge dfs-badge-suspicious',
        'FAKE' => 'dfs-badge dfs-badge-fake',
        default => 'dfs-badge dfs-badge-neutral',
    };
};

$statusClass = static function (string $status): string {
    return match ($status) {
        'completed' => 'dfs-badge dfs-badge-real',
        'processing' => 'dfs-badge dfs-badge-info',
        'failed' => 'dfs-badge dfs-badge-fake',
        default => 'dfs-badge dfs-badge-neutral',
    };
};
?>
<div class="dfs-grid-kpi">
    <div class="dfs-card">
        <div class="small dfs-muted">Total Forensic Scans</div>
        <div class="dfs-kpi-value"><?= (int) ($metrics['total'] ?? 0) ?></div>
    </div>
    <div class="dfs-card">
        <div class="small dfs-muted">Active Queue</div>
        <div class="dfs-kpi-value dfs-brand-accent"><?= (int) ($metrics['active'] ?? 0) ?></div>
    </div>
    <div class="dfs-card">
        <div class="small dfs-muted">Confirmed Synthetic (FAKE)</div>
        <div class="dfs-kpi-value text-danger"><?= (int) ($metrics['fake'] ?? 0) ?></div>
    </div>
    <div class="dfs-card">
        <div class="small dfs-muted">Suspicious / Review</div>
        <div class="dfs-kpi-value text-warning"><?= (int) ($metrics['suspicious'] ?? 0) ?></div>
    </div>
    <div class="dfs-card">
        <div class="small dfs-muted">Authentic (REAL)</div>
        <div class="dfs-kpi-value text-success"><?= (int) ($metrics['real'] ?? 0) ?></div>
    </div>
</div>

<div class="dfs-card">
    <div class="dfs-card-header">
        <h2 class="dfs-card-title">Zero-Trust Media Evidence Ingestion</h2>
        <span class="dfs-badge dfs-badge-info">SHA-256 Chain-of-Custody</span>
    </div>

    <div id="upload-feedback" class="dfs-alert dfs-alert-info">
        Drop an image (JPEG/PNG/WEBP <= 15 MB), video (MP4/WEBM/MOV <= 150 MB), or audio clip (WAV/MP3/OGG <= 25 MB).
    </div>

    <div id="forensic-dropzone" class="dfs-dropzone">
        <input id="media-file-input" type="file" class="dfs-hidden" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime,audio/wav,audio/mpeg,audio/ogg">
        <div class="fw-semibold mb-1">Drag &amp; drop suspect media here, or click to select</div>
        <div class="small dfs-muted">Files are inspected via magic-byte headers, renamed to UUIDv4, and isolated outside public/.</div>
    </div>

    <div id="upload-progress-wrap" class="dfs-progress-track mt-3 dfs-hidden">
        <div id="upload-progress-bar" class="dfs-progress-bar"></div>
    </div>
</div>

<div class="dfs-card">
    <div class="dfs-card-header">
        <h2 class="dfs-card-title">Recent Forensic Jobs (Live 2s Polling)</h2>
        <a href="/history" class="dfs-btn-outline">Full Ledger</a>
    </div>

    <div class="table-responsive">
        <table class="dfs-table">
            <thead>
                <tr>
                    <th>Job UUID</th>
                    <th>Original Filename</th>
                    <th>Modality</th>
                    <th>Status</th>
                    <th>Verdict</th>
                    <th>Confidence</th>
                    <th>SHA-256 Digest</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="jobs-table-body">
                <?php if (empty($recentJobs)): ?>
                    <tr id="jobs-empty-row">
                        <td colspan="8" class="text-center dfs-muted py-4">No forensic scan jobs submitted yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentJobs as $job): ?>
                        <tr data-job-uuid="<?= Response::e((string) $job['job_uuid']) ?>" data-job-status="<?= Response::e((string) $job['status']) ?>">
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['job_uuid'], 0, 8)) ?>...</td>
                            <td><?= Response::e((string) $job['original_filename_sanitized']) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['media_type'])) ?></td>
                            <td data-col="status">
                                <span class="<?= $statusClass((string) $job['status']) ?>">
                                    <?= Response::e(strtoupper((string) $job['status'])) ?>
                                </span>
                            </td>
                            <td data-col="verdict">
                                <span class="<?= $verdictClass($job['verdict'] !== null ? (string) $job['verdict'] : null) ?>">
                                    <?= Response::e((string) ($job['verdict'] ?? 'PENDING')) ?>
                                </span>
                            </td>
                            <td data-col="confidence">
                                <?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?>
                            </td>
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['file_hash_sha256'], 0, 12)) ?>...</td>
                            <td>
                                <a class="dfs-btn-outline" href="/scans/<?= Response::e((string) $job['job_uuid']) ?>">Inspect</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
$vendorScripts = ['/assets/vendor/dropzone/dropzone.min.js'];
$pageScripts = ['/assets/js/dashboard.js'];
require dirname(__DIR__) . '/layouts/footer.php';
?>
