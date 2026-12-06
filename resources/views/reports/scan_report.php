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
$meterTone = match ($verdict) {
    'REAL' => 'is-real',
    'SUSPICIOUS' => 'is-suspicious',
    'FAKE' => 'is-fake',
    default => '',
};
$statusBadge = match ((string) $job['status']) {
    'completed' => 'dfs-badge dfs-badge-real',
    'processing' => 'dfs-badge dfs-badge-info',
    'failed' => 'dfs-badge dfs-badge-fake',
    default => 'dfs-badge dfs-badge-neutral',
};
$isActive = in_array((string) $job['status'], ['queued', 'processing'], true);
$anomalies = is_array($metadata['anomalies'] ?? null) ? $metadata['anomalies'] : [];
$exif = is_array($metadata['exif'] ?? null) ? $metadata['exif'] : [];
?>
<div id="scan-report-root" data-job-uuid="<?= Response::e($jobUuid) ?>" data-job-status="<?= Response::e((string) $job['status']) ?>">
    <?php if (!empty($flashSuccess)): ?>
        <div class="dfs-alert dfs-alert-success"><?= Response::e((string) $flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $flashError) ?></div>
    <?php endif; ?>

    <section class="dfs-panel">
        <div class="dfs-panel-header">
            <div>
                <h2 class="dfs-panel-title"><?= Response::e((string) $job['original_filename_sanitized']) ?></h2>
                <div class="small dfs-mono dfs-muted mt-1">Job UUID: <?= Response::e($jobUuid) ?></div>
            </div>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <span id="report-status-badge" class="<?= $statusBadge ?>">
                    <?php if ($isActive): ?><span class="dfs-pulse-dot"></span><?php endif; ?>
                    <?= Response::e(strtoupper((string) $job['status'])) ?>
                </span>
                <span class="<?= $verdictBadge ?>"><?= Response::e($verdict) ?></span>
                <?php if ($job['status'] === 'completed'): ?>
                    <a href="/scans/<?= Response::e($jobUuid) ?>/certificate" class="dfs-btn dfs-btn-primary dfs-btn-sm">Download PDF Certificate</a>
                <?php endif; ?>
                <a href="/dashboard" class="dfs-btn dfs-btn-outline dfs-btn-sm">Workbench</a>
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap small">
            <div>
                <span class="dfs-muted">SHA-256 Custody:</span>
                <span class="dfs-mono"><?= Response::e((string) $job['file_hash_sha256']) ?></span>
            </div>
            <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-copy-text="<?= Response::e((string) $job['file_hash_sha256']) ?>">Copy Digest</button>
        </div>

        <div class="mt-2 small dfs-muted d-flex gap-4 flex-wrap">
            <span>Modality: <strong class="text-light"><?= Response::e(strtoupper((string) $job['media_type'])) ?></strong></span>
            <span>Engine: <span class="dfs-mono text-light"><?= Response::e((string) ($job['model_version'] ?? 'Queued for worker')) ?></span></span>
            <?php if ($job['processing_time_ms'] !== null): ?>
                <span>Latency: <strong class="text-light dfs-tabular"><?= (int) $job['processing_time_ms'] ?> ms</strong></span>
            <?php endif; ?>
        </div>

        <?php if (!empty($job['error_message'])): ?>
            <div class="dfs-alert dfs-alert-error mt-3 mb-0"><?= Response::e((string) $job['error_message']) ?></div>
        <?php endif; ?>
    </section>

    <div class="dfs-stat-strip">
        <div class="dfs-stat-cell">
            <div class="dfs-stat-label">Overall Confidence</div>
            <div class="dfs-stat-value"><?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?></div>
            <?php if ($job['confidence_score'] !== null): ?>
                <div class="dfs-meter-track">
                    <div class="dfs-meter-fill <?= $meterTone ?>" data-score-width="<?= Response::e((string) $job['confidence_score']) ?>"></div>
                </div>
            <?php endif; ?>
        </div>
        <div class="dfs-stat-cell">
            <div class="dfs-stat-label">Spatial ViT Score</div>
            <div class="dfs-stat-value"><?= $job['spatial_score'] !== null ? Response::e(number_format((float) $job['spatial_score'], 2) . '%') : 'N/A' ?></div>
            <?php if ($job['spatial_score'] !== null): ?>
                <div class="dfs-meter-track">
                    <div class="dfs-meter-fill" data-score-width="<?= Response::e((string) $job['spatial_score']) ?>"></div>
                </div>
            <?php endif; ?>
        </div>
        <div class="dfs-stat-cell">
            <div class="dfs-stat-label">2D FFT Frequency</div>
            <div class="dfs-stat-value"><?= $job['frequency_score'] !== null ? Response::e(number_format((float) $job['frequency_score'], 2) . '%') : 'N/A' ?></div>
            <?php if ($job['frequency_score'] !== null): ?>
                <div class="dfs-meter-track">
                    <div class="dfs-meter-fill" data-score-width="<?= Response::e((string) $job['frequency_score']) ?>"></div>
                </div>
            <?php endif; ?>
        </div>
        <div class="dfs-stat-cell">
            <div class="dfs-stat-label">Temporal / Prosody</div>
            <div class="dfs-stat-value"><?= $job['temporal_score'] !== null ? Response::e(number_format((float) $job['temporal_score'], 2) . '%') : 'N/A' ?></div>
            <?php if ($job['temporal_score'] !== null): ?>
                <div class="dfs-meter-track">
                    <div class="dfs-meter-fill" data-score-width="<?= Response::e((string) $job['temporal_score']) ?>"></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isActive): ?>
        <section class="dfs-panel">
            <div class="dfs-panel-header">
                <h2 class="dfs-panel-title">Analysis in Progress</h2>
                <span class="dfs-badge dfs-badge-info"><span class="dfs-pulse-dot"></span>Auto-refreshing</span>
            </div>
            <p class="small dfs-muted mb-3">
                The AI forensics worker is running inference on this artifact. Explainability maps and PDF certification will appear automatically upon completion.
            </p>
            <div class="dfs-skeleton mb-2"></div>
            <div class="dfs-skeleton w-75"></div>
        </section>
    <?php elseif ($job['media_type'] === 'image' && !empty($job['heatmap_file'])): ?>
        <div class="row g-3 mb-3">
            <div class="col-lg-6 d-flex">
                <section class="dfs-panel w-100 mb-0 d-flex flex-column justify-content-between">
                    <div>
                        <div class="dfs-panel-header">
                            <h2 class="dfs-panel-title">Original vs Grad-CAM++ Activation</h2>
                            <div class="d-flex gap-1">
                                <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-split="0">Original</button>
                                <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-split="50">50 / 50</button>
                                <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-split="100">Heatmap</button>
                            </div>
                        </div>
                        <div class="dfs-media-stage">
                            <div id="heatmap-compare-wrap" class="dfs-compare-wrap">
                                <span class="dfs-compare-tag dfs-compare-tag-left">GRAD-CAM++</span>
                                <span class="dfs-compare-tag dfs-compare-tag-right">ORIGINAL</span>
                                <img id="compare-base-img" class="dfs-compare-base" src="/stream/upload/<?= Response::e($jobUuid) ?>" alt="Original Uploaded Image">
                                <div id="heatmap-compare-overlay" class="dfs-compare-overlay">
                                    <img src="/stream/heatmap/<?= Response::e($jobUuid) ?>" alt="Grad-CAM++ Heatmap">
                                </div>
                            </div>
                        </div>
                    </div>
                    <input id="heatmap-slider-range" type="range" min="0" max="100" value="50" class="form-range mt-3" aria-label="Grad-CAM++ overlay split percentage">
                </section>
            </div>
            <div class="col-lg-6 d-flex">
                <section class="dfs-panel w-100 mb-0 d-flex flex-column">
                    <div class="dfs-panel-header">
                        <h2 class="dfs-panel-title">2D FFT Log-Magnitude Spectrum</h2>
                    </div>
                    <?php if (!empty($job['fft_file'])): ?>
                        <div class="dfs-media-stage flex-grow-1">
                            <img src="/stream/fft/<?= Response::e($jobUuid) ?>" alt="2D FFT Spectrum" class="dfs-fft-img">
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <?php elseif ($job['media_type'] === 'video'): ?>
        <section class="dfs-panel">
            <div class="dfs-panel-header">
                <h2 class="dfs-panel-title">Video Stream &amp; Frame Anomaly Timeline</h2>
            </div>
            <div class="row align-items-start">
                <div class="col-lg-5 mb-3">
                    <video controls preload="metadata" class="w-100 rounded border border-secondary">
                        <source src="/stream/upload/<?= Response::e($jobUuid) ?>" type="<?= Response::e((string) $job['mime_type']) ?>">
                    </video>
                </div>
                <div class="col-lg-7">
                    <canvas id="video-timeline-chart" height="165" data-frames="<?= Response::e(json_encode($frameScores) ?: '[]') ?>"></canvas>
                </div>
            </div>
            <?php if (!empty($job['heatmap_file']) || !empty($job['fft_file'])): ?>
                <div class="row mt-3">
                    <?php if (!empty($job['heatmap_file'])): ?>
                        <div class="col-md-6">
                            <div class="small dfs-muted mb-1">Peak Anomaly Keyframe — Grad-CAM++</div>
                            <img src="/stream/heatmap/<?= Response::e($jobUuid) ?>" alt="Peak Frame Grad-CAM++" class="img-fluid rounded border border-secondary">
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($job['fft_file'])): ?>
                        <div class="col-md-6">
                            <div class="small dfs-muted mb-1">Peak Anomaly Keyframe — 2D FFT</div>
                            <img src="/stream/fft/<?= Response::e($jobUuid) ?>" alt="Peak Frame 2D FFT" class="img-fluid rounded border border-secondary">
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php elseif ($job['media_type'] === 'audio'): ?>
        <section class="dfs-panel">
            <div class="dfs-panel-header">
                <h2 class="dfs-panel-title">Audio Stream &amp; Log-Mel Spectrogram</h2>
            </div>
            <audio controls preload="metadata" class="w-100 mb-3">
                <source src="/stream/upload/<?= Response::e($jobUuid) ?>" type="<?= Response::e((string) $job['mime_type']) ?>">
            </audio>
            <?php if (!empty($job['spectrogram_file'])): ?>
                <img src="/stream/spectrogram/<?= Response::e($jobUuid) ?>" alt="Audio Mel-Spectrogram" class="img-fluid rounded border border-secondary">
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="row">
        <div class="<?= in_array((string) ($auth['role'] ?? ''), ['analyst', 'admin'], true) ? 'col-lg-7' : 'col-12' ?>">
            <section class="dfs-panel">
                <div class="dfs-panel-header">
                    <h2 class="dfs-panel-title">EXIF / XMP / C2PA Provenance Inspection</h2>
                    <span class="dfs-badge <?= !empty($metadata['c2pa_box_detected']) ? 'dfs-badge-real' : 'dfs-badge-neutral' ?>">
                        C2PA: <?= !empty($metadata['c2pa_box_detected']) ? 'DETECTED' : 'ABSENT' ?>
                    </span>
                </div>

                <?php if (!empty($anomalies)): ?>
                    <div class="dfs-alert dfs-alert-error">
                        <strong>Detected Provenance Signals:</strong>
                        <ul class="mb-0 mt-1 ps-3">
                            <?php foreach ($anomalies as $item): ?>
                                <li><?= Response::e((string) $item) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="dfs-alert dfs-alert-success">No explicit synthetic generator tags or container manipulation signatures found in file headers.</div>
                <?php endif; ?>

                <?php if (!empty($exif)): ?>
                    <div class="table-responsive mb-3">
                        <table class="dfs-table">
                            <thead>
                                <tr>
                                    <th>EXIF Tag</th>
                                    <th>Extracted Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($exif as $k => $v): ?>
                                    <tr>
                                        <td class="dfs-mono"><?= Response::e((string) $k) ?></td>
                                        <td><?= Response::e(is_scalar($v) ? (string) $v : (json_encode($v) ?: '')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <details>
                    <summary class="small dfs-muted">Inspect Raw Metadata JSON</summary>
                    <pre class="dfs-mono small p-3 mt-2 rounded bg-dark border border-secondary overflow-auto"><?= Response::e(json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}') ?></pre>
                </details>
            </section>
        </div>

        <?php if (in_array((string) ($auth['role'] ?? ''), ['analyst', 'admin'], true)): ?>
            <div class="col-lg-5">
                <section class="dfs-panel">
                    <div class="dfs-panel-header">
                        <h2 class="dfs-panel-title">Analyst Peer Review</h2>
                        <span class="dfs-badge dfs-badge-info"><?= Response::e(strtoupper((string) ($job['analyst_flag'] ?? 'none'))) ?></span>
                    </div>
                    <form method="post" action="/scans/<?= Response::e($jobUuid) ?>/annotate">
                        <?= $csrfField ?>
                        <div class="mb-3">
                            <label for="analyst_flag" class="dfs-field-label">Classification Flag</label>
                            <select id="analyst_flag" name="analyst_flag" class="dfs-select">
                                <?php foreach (['none', 'confirmed', 'false_positive', 'needs_review'] as $opt): ?>
                                    <option value="<?= Response::e($opt) ?>" <?= ($job['analyst_flag'] ?? 'none') === $opt ? 'selected' : '' ?>>
                                        <?= Response::e(strtoupper($opt)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="analyst_notes" class="dfs-field-label">Forensic Analyst Notes</label>
                            <textarea id="analyst_notes" name="analyst_notes" rows="4" class="dfs-textarea"><?= Response::e((string) ($job['analyst_notes'] ?? '')) ?></textarea>
                        </div>
                        <button type="submit" class="dfs-btn dfs-btn-primary">Save Review</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php
$vendorScripts = ['/assets/vendor/chartjs/chart.umd.min.js'];
$pageScripts = ['/assets/js/report.js'];
require dirname(__DIR__) . '/layouts/footer.php';
?>
