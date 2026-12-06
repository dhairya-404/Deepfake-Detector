<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<section class="dfs-panel">
    <div class="dfs-panel-header">
        <h2 class="dfs-panel-title">Forensic Scan Ledger (Page <?= (int) $page ?>)</h2>
        <a href="/dashboard" class="dfs-btn dfs-btn-outline dfs-btn-sm">Back to Workbench</a>
    </div>

    <div class="table-responsive">
        <table class="dfs-table">
            <thead>
                <tr>
                    <th>Job UUID</th>
                    <th>Owner</th>
                    <th>Filename</th>
                    <th>Modality</th>
                    <th>Status</th>
                    <th>Verdict</th>
                    <th>Score</th>
                    <th>Review Flag</th>
                    <th>Ingested (UTC)</th>
                    <th>Report</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($jobs)): ?>
                    <tr>
                        <td colspan="10" class="text-center dfs-muted py-4">No scan records found on this page.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($jobs as $job): ?>
                        <?php
                        $verdict = (string) ($job['verdict'] ?? 'PENDING');
                        $vClass = match ($verdict) {
                            'REAL' => 'dfs-badge dfs-badge-real',
                            'SUSPICIOUS' => 'dfs-badge dfs-badge-suspicious',
                            'FAKE' => 'dfs-badge dfs-badge-fake',
                            default => 'dfs-badge dfs-badge-neutral',
                        };
                        ?>
                        <tr>
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['job_uuid'], 0, 8)) ?>...</td>
                            <td><?= Response::e((string) ($job['owner_name'] ?? '')) ?></td>
                            <td><?= Response::e((string) $job['original_filename_sanitized']) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['media_type'])) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['status'])) ?></td>
                            <td><span class="<?= $vClass ?>"><?= Response::e($verdict) ?></span></td>
                            <td class="dfs-tabular"><?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?></td>
                            <td><?= Response::e(strtoupper((string) ($job['analyst_flag'] ?? 'none'))) ?></td>
                            <td class="dfs-mono"><?= Response::e((string) $job['created_at']) ?></td>
                            <td><a class="dfs-btn dfs-btn-outline dfs-btn-sm" href="/scans/<?= Response::e((string) $job['job_uuid']) ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between mt-3">
        <?php if ($page > 1): ?>
            <a class="dfs-btn dfs-btn-outline dfs-btn-sm" href="/history?page=<?= (int) ($page - 1) ?>">Previous Page</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <?php if (count($jobs) === 25): ?>
            <a class="dfs-btn dfs-btn-outline dfs-btn-sm" href="/history?page=<?= (int) ($page + 1) ?>">Next Page</a>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
