<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<?php if (!empty($flashSuccess)): ?>
    <div class="dfs-alert dfs-alert-success"><?= Response::e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if (!empty($flashError)): ?>
    <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $flashError) ?></div>
<?php endif; ?>
<?php if (!empty($issuedApiKey)): ?>
    <div class="dfs-alert dfs-alert-info d-flex justify-content-between align-items-center gap-3 flex-wrap">
        <div>
            <strong>New Bearer API Key (copy once now):</strong>
            <div class="dfs-mono mt-1"><?= Response::e((string) $issuedApiKey) ?></div>
        </div>
        <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-copy-text="<?= Response::e((string) $issuedApiKey) ?>">Copy Key</button>
    </div>
<?php endif; ?>

<div class="dfs-stat-strip">
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">AI FastAPI Bridge</div>
        <div class="dfs-stat-value <?= !empty($aiHealth['reachable']) ? 'dfs-stat-real' : 'dfs-stat-suspicious' ?>">
            <?= !empty($aiHealth['reachable']) ? 'ONLINE' : 'OFFLINE' ?>
        </div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Queued Jobs</div>
        <div class="dfs-stat-value"><?= (int) ($queueStats['queued'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Processing Jobs</div>
        <div class="dfs-stat-value dfs-stat-accent"><?= (int) ($queueStats['processing'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Completed Jobs</div>
        <div class="dfs-stat-value dfs-stat-real"><?= (int) ($queueStats['completed'] ?? 0) ?></div>
    </div>
    <div class="dfs-stat-cell">
        <div class="dfs-stat-label">Failed Jobs</div>
        <div class="dfs-stat-value dfs-stat-fake"><?= (int) ($queueStats['failed'] ?? 0) ?></div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <section class="dfs-panel">
            <div class="dfs-panel-header">
                <h2 class="dfs-panel-title">External REST API Keys</h2>
            </div>
            <form method="post" action="/admin/api-keys" class="row g-2">
                <?= $csrfField ?>
                <div class="col-md-5">
                    <select name="user_uuid" class="dfs-select" required>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= Response::e((string) $u['user_uuid']) ?>">
                                <?= Response::e((string) $u['email']) ?> (<?= Response::e((string) $u['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="text" name="label" class="dfs-input" placeholder="Integration Label" required>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="dfs-btn dfs-btn-primary w-100">Issue Key</button>
                </div>
            </form>

            <div class="table-responsive mt-3">
                <table class="dfs-table">
                    <thead>
                        <tr>
                            <th>Prefix</th>
                            <th>Label</th>
                            <th>Owner</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($apiKeys as $k): ?>
                            <tr>
                                <td class="dfs-mono"><?= Response::e((string) $k['key_prefix']) ?>...</td>
                                <td><?= Response::e((string) $k['label']) ?></td>
                                <td><?= Response::e((string) $k['email']) ?></td>
                                <td>
                                    <span class="dfs-badge <?= empty($k['revoked_at']) ? 'dfs-badge-real' : 'dfs-badge-fake' ?>">
                                        <?= empty($k['revoked_at']) ? 'ACTIVE' : 'REVOKED' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (empty($k['revoked_at'])): ?>
                                        <form method="post" action="/admin/api-keys/revoke" class="m-0">
                                            <?= $csrfField ?>
                                            <input type="hidden" name="key_id" value="<?= (int) $k['id'] ?>">
                                            <button type="submit" class="dfs-btn dfs-btn-outline dfs-btn-sm">Revoke</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="col-lg-6">
        <section class="dfs-panel">
            <div class="dfs-panel-header">
                <h2 class="dfs-panel-title">RBAC User Governance</h2>
            </div>
            <div class="table-responsive">
                <table class="dfs-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>MFA</th>
                            <th>Role &amp; Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <div><?= Response::e((string) $u['full_name']) ?></div>
                                    <div class="small dfs-muted"><?= Response::e((string) $u['email']) ?></div>
                                </td>
                                <td>
                                    <span class="dfs-badge <?= (int) $u['totp_enabled'] === 1 ? 'dfs-badge-real' : 'dfs-badge-neutral' ?>">
                                        <?= (int) $u['totp_enabled'] === 1 ? 'ON' : 'OFF' ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="post" action="/admin/users/update" class="d-flex gap-2">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="user_uuid" value="<?= Response::e((string) $u['user_uuid']) ?>">
                                        <select name="role" class="dfs-select">
                                            <?php foreach (['user', 'analyst', 'admin'] as $r): ?>
                                                <option value="<?= Response::e($r) ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= Response::e($r) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <select name="is_active" class="dfs-select">
                                            <option value="1" <?= (int) $u['is_active'] === 1 ? 'selected' : '' ?>>Active</option>
                                            <option value="0" <?= (int) $u['is_active'] === 0 ? 'selected' : '' ?>>Disabled</option>
                                        </select>
                                        <button type="submit" class="dfs-btn dfs-btn-outline dfs-btn-sm">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<section class="dfs-panel">
    <div class="dfs-panel-header">
        <h2 class="dfs-panel-title">Security &amp; Forensic Audit Ledger (Latest 100 Events)</h2>
    </div>
    <div class="table-responsive">
        <table class="dfs-table">
            <thead>
                <tr>
                    <th>Timestamp (UTC)</th>
                    <th>Severity</th>
                    <th>Event Type</th>
                    <th>Actor</th>
                    <th>Target UUID</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($auditLogs as $log): ?>
                    <?php
                    $sev = (string) $log['severity'];
                    $sevCls = match ($sev) {
                        'CRITICAL' => 'dfs-badge dfs-badge-fake',
                        'WARN' => 'dfs-badge dfs-badge-suspicious',
                        default => 'dfs-badge dfs-badge-neutral',
                    };
                    ?>
                    <tr>
                        <td class="dfs-mono"><?= Response::e((string) $log['created_at']) ?></td>
                        <td><span class="<?= $sevCls ?>"><?= Response::e($sev) ?></span></td>
                        <td class="dfs-mono"><?= Response::e((string) $log['event_type']) ?></td>
                        <td><?= Response::e((string) ($log['actor_email'] ?? 'Worker / Anonymous')) ?></td>
                        <td class="dfs-mono"><?= Response::e((string) ($log['target_uuid'] ?? '—')) ?></td>
                        <td class="dfs-mono"><?= Response::e((string) $log['ip_address']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
