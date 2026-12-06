<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="row justify-content-center mt-4">
    <div class="col-md-7 col-lg-6">
        <div class="dfs-card">
            <div class="dfs-card-header">
                <h1 class="dfs-card-title">TOTP Two-Factor Authentication Setup</h1>
                <span class="dfs-badge <?= !empty($totpEnabled) ? 'dfs-badge-real' : 'dfs-badge-suspicious' ?>">
                    <?= !empty($totpEnabled) ? 'ENABLED' : 'PENDING' ?>
                </span>
            </div>

            <?php if (!empty($info)): ?>
                <div class="dfs-alert dfs-alert-info"><?= Response::e((string) $info) ?></div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div class="dfs-alert dfs-alert-error"><?= Response::e((string) $error) ?></div>
            <?php endif; ?>

            <?php if (!empty($recoveryCodes) && is_array($recoveryCodes)): ?>
                <div class="dfs-alert dfs-alert-success">
                    <strong>Single-Use Recovery Codes (Save Offline Now):</strong>
                    <div class="row mt-2">
                        <?php foreach ($recoveryCodes as $code): ?>
                            <div class="col-6 dfs-mono py-1"><?= Response::e((string) $code) ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <a href="/dashboard" class="dfs-btn-primary">Continue to Forensic Workbench</a>
            <?php elseif (!empty($secret)): ?>
                <p class="small dfs-muted">
                    Add this account in Google Authenticator, Authy, or 1Password using the Base32 secret or provisioning URI below:
                </p>
                <div class="mb-3">
                    <div class="small dfs-muted">Base32 Secret Key</div>
                    <div class="dfs-input dfs-mono"><?= Response::e((string) $secret) ?></div>
                </div>
                <div class="mb-3">
                    <div class="small dfs-muted">Provisioning URI (otpauth://)</div>
                    <div class="dfs-input dfs-mono"><?= Response::e((string) $otpauthUri) ?></div>
                </div>

                <form method="post" action="/mfa-setup">
                    <?= $csrfField ?>
                    <div class="mb-3">
                        <label for="code" class="form-label small dfs-muted">Enter 6-Digit Code to Activate</label>
                        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="dfs-input dfs-mono" required placeholder="123456">
                    </div>
                    <button type="submit" class="dfs-btn-primary">Verify &amp; Enable 2FA</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
