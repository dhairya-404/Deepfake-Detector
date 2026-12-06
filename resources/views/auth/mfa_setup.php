<?php

declare(strict_types=1);

use App\Core\Response;

require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="dfs-auth-box dfs-auth-box-wide">
    <div class="dfs-panel">
        <div class="dfs-panel-header">
            <h1 class="dfs-panel-title">TOTP Two-Factor Authentication</h1>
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
            <a href="/dashboard" class="dfs-btn dfs-btn-primary">Continue to Forensic Workbench</a>
        <?php elseif (!empty($secret)): ?>
            <p class="small dfs-muted">
                Add this key in Google Authenticator, Authy, or 1Password, then enter the generated 6-digit code to activate MFA.
            </p>
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="dfs-field-label m-0">Base32 Secret Key</span>
                    <button type="button" class="dfs-btn dfs-btn-outline dfs-btn-sm" data-copy-text="<?= Response::e((string) $secret) ?>">Copy Secret</button>
                </div>
                <div class="dfs-input dfs-mono"><?= Response::e((string) $secret) ?></div>
            </div>
            <div class="mb-3">
                <span class="dfs-field-label">Provisioning URI</span>
                <div class="dfs-input dfs-mono"><?= Response::e((string) $otpauthUri) ?></div>
            </div>

            <form method="post" action="/mfa-setup">
                <?= $csrfField ?>
                <div class="mb-3">
                    <label for="code" class="dfs-field-label">Enter 6-Digit Code to Activate</label>
                    <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="dfs-input dfs-mono" required placeholder="123456">
                </div>
                <button type="submit" class="dfs-btn dfs-btn-primary w-100">Verify &amp; Enable 2FA</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
