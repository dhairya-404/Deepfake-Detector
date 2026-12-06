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
<div class="dfs-stat-strip">
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Total Forensic Scans</div>
        <div class="dfs-stat-value"><?= (int) ($metrics['total'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Active Queue</div>
        <div class="dfs-stat-value dfs-stat-accent"><?= (int) ($metrics['active'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Synthetic (FAKE)</div>
        <div class="dfs-stat-value dfs-stat-fake"><?= (int) ($metrics['fake'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Suspicious / Review</div>
        <div class="dfs-stat-value dfs-stat-suspicious"><?= (int) ($metrics['suspicious'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Authentic (REAL)</div>
        <div class="dfs-stat-value dfs-stat-real"><?= (int) ($metrics['real'] ?? 0) ?></div>
    </div>
</div>

<section class="dfs-panel">
    <div class="dfs-panel-header">
        <h2 class="dfs-panel-title">Evidence Media Ingestion</h2>
        <span class="dfs-badge dfs-badge-info">Magic-Byte Verified</span>
    </div>

    <div id="upload-feedback" class="dfs-alert dfs-alert-info">
        Select or drop media to compute a SHA-256 chain-of-custody digest and enqueue multi-modal analysis.
    </div>

    <div id="forensic-dropzone" class="dfs-dropzone" role="button" tabindex="0" aria-label="Upload media file for deepfake inspection">
        <input id="media-file-input" type="file" class="dfs-hidden" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime,audio/wav,audio/mpeg,audio/ogg">
        <div class="dfs-dropzone-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
        </div>
        <div class="fw-semibold">Drop suspect media here, or click to browse</div>
        <div class="small dfs-muted mt-1">Files are renamed to UUIDv4 and stored outside public web roots.</div>
        <div class="dfs-modality-pills">
            <span class="dfs-badge dfs-badge-neutral">Images: JPG / PNG / WEBP &le; 15 MB</span>
            <span class="dfs-badge dfs-badge-neutral">Video: MP4 / WEBM / MOV &le; 150 MB</span>
            <span class="dfs-badge dfs-badge-neutral">Audio: WAV / MP3 / OGG &le; 25 MB</span>
        </div>
    </div>

    <div id="upload-progress-wrap" class="dfs-progress-track mt-3 dfs-hidden">
        <div id="upload-progress-bar" class="dfs-progress-bar"></div>
    </div>
</section>

<section class="dfs-panel">
    <div class="dfs-panel-header">
        <h2 class="dfs-panel-title">Recent Forensic Jobs</h2>
        <div class="d-flex align-items-center gap-2">
            <span class="dfs-badge dfs-badge-info"><span class="dfs-pulse-dot"></span>2s Live Poll</span>
            <a href="/history" class="dfs-btn dfs-btn-outline dfs-btn-sm">Full Ledger</a>
        </div>
    </div>

    <div id="queue-worker-notice" class="dfs-alert dfs-alert-info dfs-hidden">
        Active job(s) in queue. Ensure <span class="dfs-mono">workers/queue_worker.py</span> is running; first-time execution caches Hugging Face weights locally and subsequent scans finish in seconds.
    </div>

    <div class="dfs-toolbar">
        <div class="dfs-filter-group" role="group" aria-label="Filter jobs by status or verdict">
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm is-selected" data-filter-status="all">All</button>
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-filter-status="active">Active Queue</button>
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-filter-status="FAKE">FAKE</button>
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-filter-status="SUSPICIOUS">SUSPICIOUS</button>
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-filter-status="REAL">REAL</button>
        </div>
        <input id="jobs-search-input" type="search" class="dfs-input dfs-search-input" placeholder="Search filename or UUID...">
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
                    <th>Report</th>
                </tr>
            </thead>
            <tbody id="jobs-table-body">
                <?php if (empty($recentJobs)): ?>
                    <tr id="jobs-empty-row">
                        <td colspan="8" class="text-center dfs-muted py-4">
                            No forensic jobs submitted yet. Drop an image, video, or audio sample above to begin analysis.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentJobs as $job): ?>
                        <?php
                        $jobStatus = (string) $job['status'];
                        $jobVerdict = $job['verdict'] !== null ? (string) $job['verdict'] : 'PENDING';
                        $isActive = $jobStatus === 'queued' || $jobStatus === 'processing';
                        ?>
                        <tr
                            data-job-uuid="<?= Response::e((string) $job['job_uuid']) ?>"
                            data-job-status="<?= Response::e($jobStatus) ?>"
                            data-job-verdict="<?= Response::e($jobVerdict) ?>"
                            data-job-search="<?= Response::e(strtolower((string) $job['job_uuid'] . ' ' . (string) $job['original_filename_sanitized'])) ?>"
                        >
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['job_uuid'], 0, 8)) ?>...</td>
                            <td><?= Response::e((string) $job['original_filename_sanitized']) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['media_type'])) ?></td>
                            <td data-col="status">
                                <span class="<?= $statusClass($jobStatus) ?>">
                                    <?php if ($isActive): ?><span class="dfs-pulse-dot"></span><?php endif; ?>
                                    <?= Response::e(strtoupper($jobStatus)) ?>
                                </span>
                            </td>
                            <td data-col="verdict">
                                <span class="<?= $verdictClass($job['verdict'] !== null ? (string) $job['verdict'] : null) ?>">
                                    <?= Response::e($jobVerdict) ?>
                                </span>
                            </td>
                            <td data-col="confidence" class="dfs-tabular">
                                <?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?>
                            </td>
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['file_hash_sha256'], 0, 12)) ?>...</td>
                            <td>
                                <a class="dfs-btn dfs-btn-outline dfs-btn-sm" href="/scans/<?= Response::e((string) $job['job_uuid']) ?>">Inspect</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
$vendorScripts = ['/assets/vendor/dropzone/dropzone.min.js'];
$pageScripts = ['/assets/js/dashboard.js'];
require dirname(__DIR__) . '/layouts/footer.php';
?>
