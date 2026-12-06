<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="dfs-card">
    <div class="dfs-card-header">
        <h1 class="dfs-card-title">Forensic Scan Ledger (Page <?= (int) $page ?>)</h1>
        <a href="/dashboard" class="dfs-btn-outline">Back to Workbench</a>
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
                    <th>Analyst Flag</th>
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
                        <tr>
                            <td class="dfs-mono"><?= Response::e(substr((string) $job['job_uuid'], 0, 8)) ?>...</td>
                            <td><?= Response::e((string) ($job['owner_name'] ?? '')) ?></td>
                            <td><?= Response::e((string) $job['original_filename_sanitized']) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['media_type'])) ?></td>
                            <td><?= Response::e(strtoupper((string) $job['status'])) ?></td>
                            <td><?= Response::e((string) ($job['verdict'] ?? 'PENDING')) ?></td>
                            <td><?= $job['confidence_score'] !== null ? Response::e(number_format((float) $job['confidence_score'], 2) . '%') : '—' ?></td>
                            <td><?= Response::e(strtoupper((string) ($job['analyst_flag'] ?? 'none'))) ?></td>
                            <td class="dfs-mono"><?= Response::e((string) $job['created_at']) ?></td>
                            <td><a class="dfs-btn-outline" href="/scans/<?= Response::e((string) $job['job_uuid']) ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between mt-3">
        <?php if ($page > 1): ?>
            <a class="dfs-btn-outline" href="/history?page=<?= (int) ($page - 1) ?>">Previous</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <?php if (count($jobs) === 25): ?>
            <a class="dfs-btn-outline" href="/history?page=<?= (int) ($page + 1) ?>">Next</a>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
