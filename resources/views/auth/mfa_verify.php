<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="row justify-content-center mt-4">
    <div class="col-md-5 col-lg-4">
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h1 class="dfs-card-title">Two-Factor Verification</h1>
                <span class="dfs-badge dfs-badge-info">RFC 6238 TOTP</span>
            </div>

            <?php if (!empty($error)): ?>
                <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $error) ?></div>
            <?php endif; ?>

            <form method="post" action="/mfa-verify">
                <?= $csrfField ?>
                <div class="mb-3">
                    <label for="code" class="form-label small dfs-muted">6-Digit Authenticator Code</label>
                    <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="dfs-input dfs-mono" placeholder="000000" autocomplete="one-time-code">
                </div>
                <div class="mb-3">
                    <label for="recovery_code" class="form-label small dfs-muted">Or Single-Use Recovery Code</label>
                    <input id="recovery_code" name="recovery_code" type="text" maxlength="16" class="dfs-input dfs-mono" placeholder="XXXXX-XXXXX">
                </div>
                <button type="submit" class="dfs-btn-primary w-100">Verify Session</button>
            </form>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
