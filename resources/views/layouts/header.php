<?php

declare(strict_types=1);

use App\Core\Response;
use App\Middleware\CsrfGuard;

$pageTitle = $title ?? 'Deepfake Shield';
$token = $csrfToken ?? CsrfGuard::token();
$currentAuth = $auth ?? null;
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= Response::e($token) ?>">
    <title><?= Response::e($pageTitle) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/dropzone/dropzone.min.css">
    <link rel="stylesheet" href="/assets/css/forensic.css">
</head>
<body class="dfs-body">
<nav class="navbar navbar-expand-lg dfs-navbar">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <a class="dfs-brand" href="/">
            <span class="dfs-brand-accent">[DS]</span>
            <span>DEEPFAKE SHIELD</span>
        </a>
        <?php if (is_array($currentAuth) && ($currentAuth['mfa_verified'] ?? false) === true): ?>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <a class="dfs-btn-outline" href="/dashboard">Workbench</a>
                <a class="dfs-btn-outline" href="/history">Scan Ledger</a>
                <a class="dfs-btn-outline" href="/mfa-setup">MFA Security</a>
                <?php if (($currentAuth['role'] ?? '') === 'admin'): ?>
                    <a class="dfs-btn-outline" href="/admin">Admin Telemetry</a>
                <?php endif; ?>
                <span class="dfs-muted small">
                    <?= Response::e((string) ($currentAuth['full_name'] ?? '')) ?>
                    (<?= Response::e(strtoupper((string) ($currentAuth['role'] ?? 'user'))) ?>)
                </span>
                <form method="post" action="/logout" class="m-0">
                    <?= CsrfGuard::field() ?>
                    <button type="submit" class="dfs-btn-outline">Sign Out</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</nav>
<main class="container py-4">
