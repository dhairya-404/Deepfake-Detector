<?php

declare(strict_types=1);

use App\Core\Response;
use App\Middleware\CsrfGuard;

$pageTitle = $title ?? 'Deepfake Shield';
$token = $csrfToken ?? CsrfGuard::token();
$currentAuth = $auth ?? null;
$isAuthenticated = is_array($currentAuth) && ($currentAuth['mfa_verified'] ?? false) === true;
$currentPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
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
<?php if ($isAuthenticated): ?>
<div class="dfs-shell">
    <aside id="dfs-sidebar" class="dfs-sidebar" aria-label="Primary Navigation">
        <div>
            <a class="dfs-brand" href="/dashboard">
                <span class="dfs-brand-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span>Deepfake Shield</span>
            </a>

            <nav class="dfs-nav">
                <a class="dfs-nav-link <?= $currentPath === '/dashboard' ? 'is-active' : '' ?>" href="/dashboard">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                    </svg>
                    <span>Forensic Workbench</span>
                </a>
                <a class="dfs-nav-link <?= str_starts_with($currentPath, '/history') ? 'is-active' : '' ?>" href="/history">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="8" y1="13" x2="16" y2="13"/>
                        <line x1="8" y1="17" x2="16" y2="17"/>
                    </svg>
                    <span>Scan Ledger</span>
                </a>
                <a class="dfs-nav-link <?= str_starts_with($currentPath, '/mfa-setup') ? 'is-active' : '' ?>" href="/mfa-setup">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <span>MFA Security</span>
                </a>
                <?php if (($currentAuth['role'] ?? '') === 'admin'): ?>
                <a class="dfs-nav-link <?= str_starts_with($currentPath, '/admin') ? 'is-active' : '' ?>" href="/admin">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                    </svg>
                    <span>Admin Telemetry</span>
                </a>
                <?php endif; ?>
            </nav>
        </div>

        <div class="dfs-sidebar-footer">
            <div class="dfs-user-card">
                <div class="dfs-user-name"><?= Response::e((string) ($currentAuth['full_name'] ?? '')) ?></div>
                <div class="dfs-user-meta">
                    <span><?= Response::e(strtoupper((string) ($currentAuth['role'] ?? 'user'))) ?></span>
                    <span class="dfs-mono"><?= Response::e(substr((string) ($currentAuth['user_uuid'] ?? ''), 0, 8)) ?></span>
                </div>
            </div>
            <form method="post" action="/logout" class="m-0">
                <?= CsrfGuard::field() ?>
                <button type="submit" class="dfs-btn dfs-btn-outline w-100">Sign Out</button>
            </form>
        </div>
    </aside>

    <div class="dfs-workspace">
        <header class="dfs-topbar">
            <div class="dfs-topbar-left">
                <button id="sidebar-toggle-btn" type="button" class="dfs-menu-toggle" aria-label="Toggle Menu">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                    <span>Menu</span>
                </button>
                <h1 class="dfs-page-title"><?= Response::e(str_replace(' — Deepfake Shield', '', $pageTitle)) ?></h1>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a class="dfs-btn dfs-btn-outline dfs-btn-sm" href="/dashboard">New Scan</a>
            </div>
        </header>
        <main class="dfs-main">
<?php else: ?>
<header class="dfs-auth-header">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <a class="dfs-brand p-0 m-0 border-0" href="/login">
            <span class="dfs-brand-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    <path d="M9 12l2 2 4-4"/>
                </svg>
            </span>
            <span>Deepfake Shield</span>
        </a>
        <span class="dfs-badge dfs-badge-neutral">Forensic Portal</span>
    </div>
</header>
<main class="dfs-auth-shell">
<?php endif; ?>
