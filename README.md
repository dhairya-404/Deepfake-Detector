# Deepfake Shield — Multi-Modal Digital Media Forensics Platform

**Deepfake Shield** is an enterprise-grade, asynchronous multi-modal deepfake detection and digital media forensics platform combining a hardened **PHP 8.2+ OOP MVC** web & REST API gateway with a **Python PyTorch / OpenCV / Librosa** AI inference engine.

---

## Key Capabilities

- **Multi-Modal Deepfake Forensics**
  - **Image Forensics (`ai-engine/pipelines/image_forensics.py`):** `MTCNN` (`facenet-pytorch`) face localization with full-frame fallback, Hugging Face Vision Transformer classification (`dima806/deepfake_vs_real_image_detection`), **2D FFT** log-magnitude frequency spectrum analysis for GAN/diffusion checkerboard artifacts, and **Grad-CAM++** explainability overlays.
  - **Video Forensics (`ai-engine/pipelines/video_forensics.py`):** OpenCV keyframe extraction (1–2 FPS), per-frame spatial scoring, inter-frame temporal flickering variance analysis, and interactive Chart.js timeline visualization.
  - **Audio Voice-Clone Forensics (`ai-engine/pipelines/audio_forensics.py`):** 16 kHz mono waveform extraction via `librosa`, Log-Mel Spectrogram rendering, spectral vocoder artifact scoring, and synthetic speech classification (`MelodyMachine/Deepfake-audio-detection-V2`).
- **Chain-of-Custody & Provenance**
  - SHA-256 digest computed upon ingestion and re-verified by the Python queue worker prior to inference.
  - EXIF, XMP synthetic software marker, and C2PA/JUMBF provenance box inspection (`app/Services/MetadataInspector.php`).
  - Downloadable PDF 1.4 forensic attestation certificates (`app/Services/PdfCertificateGenerator.php`).
- **Authenticated REST API (`/api/v1/*`)**
  - SHA-256 hashed Bearer API keys with MySQL-backed sliding-window rate limiting.

---

## System Architecture

```text
[Browser / External REST API Client]
        │  CSP + X-Frame-Options: DENY + CSRF / Bearer API Key
        ▼
[Tier 1: PHP 8.2+ OOP MVC Gateway]   (public/ DocumentRoot)
  ├── AuthController       (Argon2id, RFC 6238 TOTP 2FA, Lockouts, Session Binding)
  ├── FileValidator        (finfo_file magic bytes, getimagesize / ffprobe, UUIDv4)
  ├── MediaStreamController(Authenticated Range streaming from non-public storage/)
  └── ScanController       (Async job dispatch, 2s AJAX polling, PDF certificates)
        │
        ├──▶ MySQL 8.0 / MariaDB 10.11+ Transactional Queue (FOR UPDATE SKIP LOCKED)
        └──▶ Internal Bridge (127.0.0.1:8000, HMAC-SHA256 X-Timestamp + X-Signature)
        ▼
[Tier 2: Python Multi-Modal AI Engine]
  ├── workers/queue_worker.py   (Atomic SKIP LOCKED consumer + SHA-256 verification)
  ├── api/server.py             (HMAC-secured FastAPI /health & /infer)
  └── pipelines/                (image_forensics.py, video_forensics.py, audio_forensics.py)
```

---

## Security Architecture (OWASP & NIST SP 800-63B)

| Control | Implementation |
| :--- | :--- |
| **Password Policy & Hashing** | 12–128 character passphrases, common password blocklist, `PASSWORD_ARGON2ID` (`memory_cost=65536`, `time_cost=4`, `threads=2`) |
| **Two-Factor Authentication** | RFC 6238 TOTP (6-digit, 30s period), AES-256-GCM encrypted secrets, 8 Argon2id single-use recovery codes (enforced for `analyst` & `admin`) |
| **Session Hardening** | `use_strict_mode=1`, `HttpOnly`, `SameSite=Strict`, `session_regenerate_id(true)`, User-Agent SHA-256 binding, 30m idle / 12h absolute timeout |
| **Access Control & IDOR** | Deny-by-default RBAC (`user`, `analyst`, `admin`) + public `CHAR(36)` UUIDv4 identifiers (`job_uuid`, `user_uuid`) |
| **Injection, CSRF & XSS** | 100% native PDO prepared statements (`EMULATE_PREPARES=false`), `hash_equals()` CSRF tokens, strict CSP (`script-src 'self'`), `htmlspecialchars` escaping |
| **Upload & Storage Isolation** | Magic-byte `finfo_file` + `ffprobe` validation; non-public `storage/` blocked via `.htaccess` (`php_flag engine off`, `Require all denied`) |
| **Internal Service Trust** | PHP ↔ FastAPI calls signed with `HMAC-SHA256` (`X-Timestamp` + `X-Signature`, 30-second anti-replay window) |

---

## Repository Structure

```text
├── .github/workflows/ci.yml        # Syntax (php -l, py_compile), ruff, secret & binary checks
├── ai-engine/                      # Tier 2 Python FastAPI service, worker & ML pipelines
│   ├── api/server.py
│   ├── pipelines/                  # image_forensics.py, video_forensics.py, audio_forensics.py
│   ├── workers/queue_worker.py
│   ├── config.py
│   └── requirements.txt
├── app/                            # Tier 1 PHP 8.2+ OOP MVC backend
│   ├── Controllers/                # Auth, Scan, MediaStream, ApiV1, Admin
│   ├── Core/                       # Request, Response, Router
│   ├── Middleware/                 # SecurityHeaders, CsrfGuard, Auth, Role, ApiAuth, RateLimiter
│   ├── Models/                     # Database, User, ScanJob, ApiKey
│   └── Services/                   # FileValidator, MetadataInspector, TotpService, HmacClient, PdfCertificateGenerator
├── config/                         # app.php, database.php, security.php
├── database/
│   ├── schema.sql                  # Full MySQL 8.0 / MariaDB 10.11+ InnoDB schema
│   └── migrations/                 # UP & DOWN SQL migration scripts
├── public/                         # Apache DocumentRoot (index.php, .htaccess, assets/)
├── resources/views/                # Dark-slate Bootstrap 5 CSP-compliant views
├── routes/                         # web.php, api.php
├── scripts/bootstrap-windows.ps1   # Windows XAMPP + Python environment provisioner
├── storage/                        # Non-public uploads/, heatmaps/, reports/, logs/ (.htaccess protected)
├── .env.example                    # Environment configuration template
└── details.md                      # Detailed architecture, ERD, API & threat-model documentation
```

---

## Quick Start (Windows + XAMPP)

1. **Bootstrap Web & AI Directories:**
   ```powershell
   .\scripts\bootstrap-windows.ps1 -InstallVendorAssets -InstallPythonDeps
   ```
   *(Pass `-AiRoot "C:\deepfake-shield-ai"` if your system does not have a `D:\` drive.)*

2. **Initialize Database (MySQL 8.0 or MariaDB 10.11+):**
   ```powershell
   Get-Content .\database\schema.sql | C:\xampp\mysql\bin\mysql.exe -u root -p
   ```

3. **Configure Environment & Apache:**
   - Populate `APP_KEY`, `TOTP_ENC_KEY`, `DB_PASS`, and `INTERNAL_HMAC_SECRET` in `C:\xampp\htdocs\deepfake-shield\.env`.
   - Point Apache `DocumentRoot` to `C:\xampp\htdocs\deepfake-shield\public` with `AllowOverride All`.
   - In `C:\xampp\php\php.ini`, set `upload_max_filesize = 160M` and `post_max_size = 165M`.

4. **Start the AI Queue Worker:**
   ```powershell
   D:\deepfake-shield-ai\.venv\Scripts\Activate.ps1
   $env:DEEPFAKE_ENV_FILE = "C:\xampp\htdocs\deepfake-shield\.env"
   python D:\deepfake-shield-ai\workers\queue_worker.py
   ```

For full database schema details, REST API v1 endpoints, and threat-model documentation, see [details.md](details.md).
