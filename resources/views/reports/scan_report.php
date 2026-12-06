<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';

$jobUuid = (string) $job['job_uuid'];
$verdict = (string) ($job['verdict'] ?? 'PENDING');
$verdictBadge = match ($verdict) {
    'REAL' => 'dfs-badge dfs-badge-real',
    'SUSPICIOUS' => 'dfs-badge dfs-badge-suspicious',
    'FAKE' => 'dfs-badge dfs-badge-fake',
    default => 'dfs-badge dfs-badge-neutral',
};
$statusBadge = match ((string) $job['status']) {
    'completed' => 'dfs-badge dfs-badge-real',
    'processing' => 'dfs-badge dfs-badge-info',
    'failed' => 'dfs-badge dfs-badge-fake',
    default => 'dfs-badge dfs-badge-neutral',
};
?>
<div id="scan-report-root" data-job-uuid="<?= Response::e($jobUuid) ?>" data-job-status="<?= Response::e((string) $job['status']) ?>">
    <?php if (!empty($flashSuccess)): ?>
        <div class="dfs-alert dfs-alert-success"><?= Response::e((string) $flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $flashError) ?></div>
    <?php endif; ?>

    <div class="dfs-card">
        <div class="dfs-card-header flex-wrap">
            <div>
                <h1 class="dfs-card-title">Forensic Dossier: <?= Response::e((string) $job['original_filename_sanitized']) ?></h1>
                <div class="small dfs-mono dfs-muted mt-1">UUID: <?= Response::e($jobUuid) ?></div>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span id="report-status-badge" class="<?= $statusBadge ?>"><?= Response::e(strtoupper((string) $job['status'])) ?></span>
                <span class="<?= $verdictBadge ?>"><?= Response::e($verdict) ?></span>
                <?php if ($job['status'] === 'completed'): ?>
                    <a href="/scans/<?= Response::e($jobUuid) ?>/certificate" class="dfs-btn-primary">Download PDF Certificate</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="dfs-grid-kpi">
            <div class="dfs-card m-0">
                <div class="small dfs-muted">Confidence Score</div>
                <div class="dfs-kpi-value"><?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?></div>
            </div>
            <div class="dfs-card m-0">
                <div class="small dfs-muted">Spatial ViT Score</div>
                <div class="dfs-kpi-value"><?= $job['spatial_score'] !== null ? Response::e(number_format((float) $job['spatial_score'], 2) . '%') : 'N/A' ?></div>
            </div>
            <div class="dfs-card m-0">
                <div class="small dfs-muted">2D FFT Frequency Score</div>
                <div class="dfs-kpi-value"><?= $job['frequency_score'] !== null ? Response::e(number_format((float) $job['frequency_score'], 2) . '%') : 'N/A' ?></div>
            </div>
            <div class="dfs-card m-0">
                <div class="small dfs-muted">Temporal / Prosody Score</div>
                <div class="dfs-kpi-value"><?= $job['temporal_score'] !== null ? Response::e(number_format((float) $job['temporal_score'], 2) . '%') : 'N/A' ?></div>
            </div>
        </div>

        <div class="mt-3 small">
            <div><span class="dfs-muted">Chain-of-Custody SHA-256:</span> <span class="dfs-mono"><?= Response::e((string) $job['file_hash_sha256']) ?></span></div>
            <div><span class="dfs-muted">Model Engine:</span> <span class="dfs-mono"><?= Response::e((string) ($job['model_version'] ?? 'Queued for worker')) ?></span></div>
            <?php if (!empty($job['error_message'])): ?>
                <div class="dfs-alert dfs-alert-error mt-2"><?= Response::e((string) $job['error_message']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($job['media_type'] === 'image' && !empty($job['heatmap_file'])): ?>
        <div class="row">
            <div class="col-lg-6">
                <div class="dfs-card">
                    <div class="dfs-card-header">
                        <h2 class="dfs-card-title">Original vs Grad-CAM++ Activation Slider</h2>
                        <span class="small dfs-muted">Slide to inspect</span>
                    </div>
                    <div id="heatmap-compare-wrap" class="dfs-compare-wrap mx-auto">
                        <img src="/stream/upload/<?= Response::e($jobUuid) ?>" alt="Original Uploaded Image">
                        <div id="heatmap-compare-overlay" class="dfs-compare-overlay">
                            <img src="/stream/heatmap/<?= Response::e($jobUuid) ?>" alt="Grad-CAM++ Heatmap">
                        </div>
                    </div>
                    <input id="heatmap-slider-range" type="range" min="0" max="100" value="50" class="form-range mt-3">
                </div>
            </div>
            <div class="col-lg-6">
                <div class="dfs-card">
                    <div class="dfs-card-header">
                        <h2 class="dfs-card-title">2D FFT Log-Magnitude Frequency Spectrum</h2>
                        <span class="small dfs-muted">GAN Checkerboard Check</span>
                    </div>
                    <?php if (!empty($job['fft_file'])): ?>
                        <img src="/stream/fft/<?= Response::e($jobUuid) ?>" alt="2D FFT Spectrum" class="img-fluid rounded border border-secondary">
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php elseif ($job['media_type'] === 'video'): ?>
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h2 class="dfs-card-title">Video Stream &amp; Frame-by-Frame Anomaly Timeline</h2>
            </div>
            <div class="row align-items-start">
                <div class="col-lg-5 mb-3">
                    <video controls preload="metadata" class="w-100 rounded border border-secondary">
                        <source src="/stream/upload/<?= Response::e($jobUuid) ?>" type="<?= Response::e((string) $job['mime_type']) ?>">
                    </video>
                </div>
                <div class="col-lg-7">
                    <canvas id="video-timeline-chart" height="160" data-frames="<?= Response::e(json_encode($frameScores) ?: '[]') ?>"></canvas>
                </div>
            </div>
            <?php if (!empty($job['heatmap_file']) || !empty($job['fft_file'])): ?>
                <div class="row mt-3">
                    <?php if (!empty($job['heatmap_file'])): ?>
                        <div class="col-md-6">
                            <div class="small dfs-muted mb-1">Peak Anomaly Frame Grad-CAM++</div>
                            <img src="/stream/heatmap/<?= Response::e($jobUuid) ?>" alt="Peak Frame Grad-CAM++" class="img-fluid rounded border border-secondary">
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($job['fft_file'])): ?>
                        <div class="col-md-6">
                            <div class="small dfs-muted mb-1">Peak Anomaly Frame 2D FFT</div>
                            <img src="/stream/fft/<?= Response::e($jobUuid) ?>" alt="Peak Frame 2D FFT" class="img-fluid rounded border border-secondary">
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($job['media_type'] === 'audio'): ?>
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h2 class="dfs-card-title">Audio Stream &amp; Log-Mel Spectrogram</h2>
            </div>
            <audio controls preload="metadata" class="w-100 mb-3">
                <source src="/stream/upload/<?= Response::e($jobUuid) ?>" type="<?= Response::e((string) $job['mime_type']) ?>">
            </audio>
            <?php if (!empty($job['spectrogram_file'])): ?>
                <img src="/stream/spectrogram/<?= Response::e($jobUuid) ?>" alt="Audio Mel-Spectrogram" class="img-fluid rounded border border-secondary">
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-7">
            <div class="dfs-card">
                <div class="dfs-card-header">
                    <h2 class="dfs-card-title">EXIF / XMP / C2PA Provenance Inspection</h2>
                    <span class="dfs-badge <?= !empty($metadata['c2pa_box_detected']) ? 'dfs-badge-real' : 'dfs-badge-neutral' ?>">
                        C2PA: <?= !empty($metadata['c2pa_box_detected']) ? 'DETECTED' : 'ABSENT' ?>
                    </span>
                </div>
                <pre class="dfs-mono small p-2 rounded bg-dark border border-secondary overflow-auto"><?= Response::e(json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}') ?></pre>
            </div>
        </div>

        <?php if (in_array((string) ($auth['role'] ?? ''), ['analyst', 'admin'], true)): ?>
            <div class="col-lg-5">
                <div class="dfs-card">
                    <div class="dfs-card-header">
                        <h2 class="dfs-card-title">Analyst Peer Review</h2>
                        <span class="dfs-badge dfs-badge-info"><?= Response::e(strtoupper((string) ($job['analyst_flag'] ?? 'none'))) ?></span>
                    </div>
                    <form method="post" action="/scans/<?= Response::e($jobUuid) ?>/annotate">
                        <?= $csrfField ?>
                        <div class="mb-3">
                            <label for="analyst_flag" class="form-label small dfs-muted">Classification Override / Flag</label>
                            <select id="analyst_flag" name="analyst_flag" class="dfs-select">
                                <?php foreach (['none', 'confirmed', 'false_positive', 'needs_review'] as $opt): ?>
                                    <option value="<?= Response::e($opt) ?>" <?= ($job['analyst_flag'] ?? 'none') === $opt ? 'selected' : '' ?>>
                                        <?= Response::e(strtoupper($opt)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="analyst_notes" class="form-label small dfs-muted">Forensic Analyst Notes</label>
                            <textarea id="analyst_notes" name="analyst_notes" rows="4" class="dfs-textarea"><?= Response::e((string) ($job['analyst_notes'] ?? '')) ?></textarea>
                        </div>
                        <button type="submit" class="dfs-btn-primary">Save Review</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php
$vendorScripts = ['/assets/vendor/chartjs/chart.umd.min.js'];
$pageScripts = ['/assets/js/report.js'];
require dirname(__DIR__) . '/layouts/footer.php';
?>
