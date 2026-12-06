<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="dfs-auth-box">
    <div class="dfs-panel">
        <div class="dfs-panel-header">
            <h1 class="dfs-panel-title">Sign In to Forensic Portal</h1>
            <span class="dfs-badge dfs-badge-info">NIST 800-63B</span>
        </div>

        <?php if (!empty($error)): ?>
            <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="dfs-alert dfs-alert-success"><?= Response::e((string) $success) ?></div>
        <?php endif; ?>

        <form method="post" action="/login">
            <?= $csrfField ?>
            <div class="mb-3">
                <label for="email" class="dfs-field-label">Analyst Email</label>
                <input id="email" name="email" type="email" class="dfs-input" required autocomplete="username" placeholder="analyst@deepfakeshield.local">
            </div>
            <div class="mb-3">
                <label for="password" class="dfs-field-label">Passphrase</label>
                <div class="dfs-input-wrap">
                    <input id="password" name="password" type="password" class="dfs-input" required autocomplete="current-password" placeholder="Minimum 12 characters">
                    <button type="button" class="dfs-input-toggle" data-toggle-password="password">Show</button>
                </div>
            </div>
            <button type="submit" class="dfs-btn dfs-btn-primary w-100">Authenticate</button>
        </form>

        <div class="mt-3 pt-3 border-top border-secondary-subtle text-center small dfs-muted">
            Need an account? <a href="/register">Register Analyst Account</a>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
