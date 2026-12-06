<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="dfs-auth-box dfs-auth-box-wide">
    <div class="dfs-panel">
        <div class="dfs-panel-header">
            <h1 class="dfs-panel-title">Create Forensic Analyst Account</h1>
            <span class="dfs-badge dfs-badge-info">Argon2id</span>
        </div>

        <?php if (!empty($error)): ?>
            <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $error) ?></div>
        <?php endif; ?>

        <form method="post" action="/register">
            <?= $csrfField ?>
            <div class="mb-3">
                <label for="full_name" class="dfs-field-label">Full Name</label>
                <input id="full_name" name="full_name" type="text" class="dfs-input" required minlength="2" maxlength="120" placeholder="Dhairya Patel">
            </div>
            <div class="mb-3">
                <label for="email" class="dfs-field-label">Email Address</label>
                <input id="email" name="email" type="email" class="dfs-input" required autocomplete="email" placeholder="analyst@organization.org">
            </div>
            <div class="mb-3">
                <label for="password" class="dfs-field-label">Passphrase (12–128 characters)</label>
                <div class="dfs-input-wrap">
                    <input id="password" name="password" type="password" class="dfs-input" required minlength="12" maxlength="128" autocomplete="new-password">
                    <button type="button" class="dfs-input-toggle" data-toggle-password="password">Show</button>
                </div>
            </div>
            <div class="mb-3">
                <label for="password_confirm" class="dfs-field-label">Confirm Passphrase</label>
                <div class="dfs-input-wrap">
                    <input id="password_confirm" name="password_confirm" type="password" class="dfs-input" required minlength="12" maxlength="128" autocomplete="new-password">
                    <button type="button" class="dfs-input-toggle" data-toggle-password="password_confirm">Show</button>
                </div>
            </div>
            <button type="submit" class="dfs-btn dfs-btn-primary w-100">Create Account</button>
        </form>

        <div class="mt-3 pt-3 border-top border-secondary-subtle text-center small dfs-muted">
            Already registered? <a href="/login">Sign In</a>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
