<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="row justify-content-center mt-4">
    <div class="col-md-5 col-lg-4">
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h1 class="dfs-card-title">Forensic Portal Sign In</h1>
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
                    <label for="email" class="form-label small dfs-muted">Analyst Email</label>
                    <input id="email" name="email" type="email" class="dfs-input" required autocomplete="username">
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label small dfs-muted">Passphrase</label>
                    <input id="password" name="password" type="password" class="dfs-input" required autocomplete="current-password">
                </div>
                <button type="submit" class="dfs-btn-primary w-100">Authenticate</button>
            </form>

            <div class="mt-3 text-center small dfs-muted">
                No account yet? <a href="/register" class="dfs-brand-accent">Register Analyst Account</a>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
