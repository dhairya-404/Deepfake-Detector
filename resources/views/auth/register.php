<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="row justify-content-center mt-4">
    <div class="col-md-6 col-lg-5">
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h1 class="dfs-card-title">Register Account</h1>
                <span class="dfs-badge dfs-badge-info">Argon2id</span>
            </div>

            <?php if (!empty($error)): ?>
                <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $error) ?></div>
            <?php endif; ?>

            <form method="post" action="/register">
                <?= $csrfField ?>
                <div class="mb-3">
                    <label for="full_name" class="form-label small dfs-muted">Full Name</label>
                    <input id="full_name" name="full_name" type="text" class="dfs-input" required minlength="2" maxlength="120">
                </div>
                <div class="mb-3">
                    <label for="email" class="form-label small dfs-muted">Email Address</label>
                    <input id="email" name="email" type="email" class="dfs-input" required autocomplete="email">
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label small dfs-muted">Passphrase (minimum 12 characters)</label>
                    <input id="password" name="password" type="password" class="dfs-input" required minlength="12" maxlength="128" autocomplete="new-password">
                </div>
                <div class="mb-3">
                    <label for="password_confirm" class="form-label small dfs-muted">Confirm Passphrase</label>
                    <input id="password_confirm" name="password_confirm" type="password" class="dfs-input" required minlength="12" maxlength="128" autocomplete="new-password">
                </div>
                <button type="submit" class="dfs-btn-primary w-100">Create Account</button>
            </form>

            <div class="mt-3 text-center small dfs-muted">
                Already registered? <a href="/login" class="dfs-brand-accent">Sign In</a>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
