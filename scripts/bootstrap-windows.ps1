<#
.SYNOPSIS
    Bootstraps Deepfake Shield directory structure, Apache storage isolation,
    and the D:\deepfake-shield-ai Python AI forensics environment on Windows.

.DESCRIPTION
    Enforces Windows path & storage discipline:
      - Tier 1 (PHP Portal & Non-Public Storage): C:\xampp\htdocs\deepfake-shield\
      - Tier 2 (Python Venv, Pipelines & HF_HOME): D:\deepfake-shield-ai\

.PARAMETER RepoRoot
    Source workspace root (defaults to parent of scripts\).

.PARAMETER WebRoot
    Target XAMPP web portal root (defaults to C:\xampp\htdocs\deepfake-shield).

.PARAMETER AiRoot
    Target Python AI engine root (defaults to D:\deepfake-shield-ai).

.PARAMETER InstallPythonDeps
    Switch to create the Python virtual environment and install ai-engine\requirements.txt.

.PARAMETER InstallVendorAssets
    Switch to download Bootstrap 5, Chart.js, and Dropzone.js locally into public\assets\vendor\ for strict CSP compliance.
#>
[CmdletBinding()]
param(
    [string]$RepoRoot = (Split-Path -Parent $PSScriptRoot),
    [string]$WebRoot = "C:\xampp\htdocs\deepfake-shield",
    [string]$AiRoot = "D:\deepfake-shield-ai",
    [switch]$InstallPythonDeps,
    [switch]$InstallVendorAssets
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

Write-Host "=== Deepfake Shield Windows Bootstrap ===" -ForegroundColor Cyan
Write-Host "RepoRoot : $RepoRoot"
Write-Host "WebRoot  : $WebRoot"
Write-Host "AiRoot   : $AiRoot"

# 1. Validate D:\ drive (or explicit target drive) before creating AI directories
$aiDrive = Split-Path -Qualifier $AiRoot
if (-not (Test-Path "$aiDrive\")) {
    throw "Target drive '$aiDrive\' does not exist on this machine. Mount D:\ or pass -AiRoot explicitly."
}

# 2. Provision Tier 1 (PHP Web Portal & Isolated Storage)
$webDirs = @(
    $WebRoot,
    "$WebRoot\public",
    "$WebRoot\public\assets\css",
    "$WebRoot\public\assets\js",
    "$WebRoot\public\assets\vendor",
    "$WebRoot\app\Controllers",
    "$WebRoot\app\Middleware",
    "$WebRoot\app\Models",
    "$WebRoot\app\Services",
    "$WebRoot\config",
    "$WebRoot\database\migrations",
    "$WebRoot\resources\views",
    "$WebRoot\routes",
    "$WebRoot\storage\uploads",
    "$WebRoot\storage\heatmaps",
    "$WebRoot\storage\reports",
    "$WebRoot\storage\logs"
)

foreach ($dir in $webDirs) {
    New-Item -ItemType Directory -Force -Path $dir | Out-Null
}

# Copy Phase 1+ Web Portal files if RepoRoot differs from WebRoot
if ((Resolve-Path $RepoRoot).Path -ne (Resolve-Path $WebRoot).Path) {
    $syncItems = @(".htaccess", ".env.example", "app", "config", "database", "public", "resources", "routes", "storage")
    foreach ($item in $syncItems) {
        $src = Join-Path $RepoRoot $item
        if (Test-Path $src) {
            Copy-Item -Path $src -Destination $WebRoot -Recurse -Force
        }
    }
}

# Create .env from .env.example if missing
$envFile = Join-Path $WebRoot ".env"
$envExample = Join-Path $WebRoot ".env.example"
if (-not (Test-Path $envFile) -and (Test-Path $envExample)) {
    Copy-Item -Path $envExample -Destination $envFile
    Write-Host "[WARN] Created $envFile from .env.example. Populate secrets before starting services!" -ForegroundColor Yellow
}

# 3. Provision Tier 2 (Python AI Engine & HF_HOME on D:\)
$aiDirs = @(
    $AiRoot,
    "$AiRoot\api",
    "$AiRoot\pipelines",
    "$AiRoot\workers",
    "$AiRoot\models_cache",
    "$AiRoot\models_cache\torch",
    "$AiRoot\logs"
)

foreach ($dir in $aiDirs) {
    New-Item -ItemType Directory -Force -Path $dir | Out-Null
}

$aiSyncItems = @("requirements.txt", "config.py", "api", "pipelines", "workers")
foreach ($item in $aiSyncItems) {
    $src = Join-Path $RepoRoot "ai-engine\$item"
    if (Test-Path $src) {
        Copy-Item -Path $src -Destination $AiRoot -Recurse -Force
    }
}

# Set user-level environment variables so HF_HOME & TORCH_HOME stay off C:\
[Environment]::SetEnvironmentVariable("HF_HOME", "$AiRoot\models_cache", "User")
[Environment]::SetEnvironmentVariable("TORCH_HOME", "$AiRoot\models_cache\torch", "User")
$env:HF_HOME = "$AiRoot\models_cache"
$env:TORCH_HOME = "$AiRoot\models_cache\torch"

# 4. Optional local vendor asset download (strict CSP script-src 'self')
if ($InstallVendorAssets) {
    $vendorTargets = @(
        @{ Url = "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"; Dest = "$WebRoot\public\assets\vendor\bootstrap\bootstrap.min.css" },
        @{ Url = "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"; Dest = "$WebRoot\public\assets\vendor\bootstrap\bootstrap.bundle.min.js" },
        @{ Url = "https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"; Dest = "$WebRoot\public\assets\vendor\chartjs\chart.umd.min.js" },
        @{ Url = "https://cdn.jsdelivr.net/npm/dropzone@5.9.3/dist/min/dropzone.min.css"; Dest = "$WebRoot\public\assets\vendor\dropzone\dropzone.min.css" },
        @{ Url = "https://cdn.jsdelivr.net/npm/dropzone@5.9.3/dist/min/dropzone.min.js"; Dest = "$WebRoot\public\assets\vendor\dropzone\dropzone.min.js" }
    )
    foreach ($asset in $vendorTargets) {
        $parent = Split-Path -Parent $asset.Dest
        New-Item -ItemType Directory -Force -Path $parent | Out-Null
        Write-Host "Downloading $($asset.Url)..." -ForegroundColor Cyan
        Invoke-WebRequest -Uri $asset.Url -OutFile $asset.Dest -UseBasicParsing
    }
}

# 5. Optional Python venv creation & pip install
if ($InstallPythonDeps) {
    $pythonCmd = Get-Command python -ErrorAction SilentlyContinue
    if (-not $pythonCmd) {
        throw "Python executable not found in PATH."
    }

    $venvPath = Join-Path $AiRoot ".venv"
    if (-not (Test-Path $venvPath)) {
        Write-Host "Creating Python virtual environment at $venvPath..." -ForegroundColor Cyan
        & $pythonCmd.Source -m venv $venvPath
    }

    $pipExe = Join-Path $venvPath "Scripts\pip.exe"
    $reqDest = Join-Path $AiRoot "requirements.txt"
    Write-Host "Installing Python AI dependencies into $venvPath..." -ForegroundColor Cyan
    & $pipExe install --upgrade pip
    & $pipExe install -r $reqDest
}

# 5. Print Apache VirtualHost reminder
Write-Host ""
Write-Host "=== Bootstrap Complete ===" -ForegroundColor Green
Write-Host "Configure Apache DocumentRoot in C:\xampp\apache\conf\extra\httpd-vhosts.conf:"
Write-Host @"
<VirtualHost *:80>
    ServerName deepfake-shield.local
    DocumentRoot "$WebRoot\public"
    <Directory "$WebRoot\public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
"@
