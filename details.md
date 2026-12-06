# Deepfake Shield — System Architecture, Security & Deployment Reference

> **Repository Discipline:** `Readme.md` and `AGENTS.md` are preserved unmodified as the immutable specification files. This document (`details.md`) provides the complete architectural, security, database, API, and Windows deployment reference.

---

## 1. Two-Tier Decoupled Architecture

```text
[Browser / External REST API Client]
        │  HTTPS / TLS + Strict CSP + X-Frame-Options: DENY + CSRF / Bearer Key
        ▼
[Tier 1: PHP 8.2+ OOP MVC Web & API Gateway]   (C:\xampp\htdocs\deepfake-shield\public\)
  ├── SecurityHeaders + SessionManager (Strict cookies, UA hash binding, 30m idle / 12h abs)
  ├── AuthController (Argon2id + NIST 800-63B passphrases + RFC 6238 TOTP + Recovery Codes)
  ├── FileValidator (finfo_file magic bytes, getimagesize / ffprobe, UUIDv4 rename, SHA-256)
  ├── MetadataInspector (EXIF, XMP synthetic generator markers, C2PA/JUMBF provenance)
  ├── MediaStreamController (Authenticated Range streaming from non-public storage/)
  ├── PdfCertificateGenerator (Pure-PHP PDF 1.4 Chain-of-Custody Attestation)
  └── ApiV1Controller + HmacClient (SHA-256 Bearer keys + MySQL sliding-window rate limits)
        │
        ├──▶ MySQL 8.0 Transactional Queue (InnoDB, utf8mb4_unicode_ci)
        │      SELECT ... FROM scan_jobs WHERE status='queued' ORDER BY created_at ASC LIMIT 1 FOR UPDATE SKIP LOCKED
        └──▶ Internal Bridge (127.0.0.1:8000, X-Timestamp + X-Signature HMAC-SHA256, 30s skew limit)
        ▼
[Tier 2: Python Multi-Modal AI Forensics Engine]  (D:\deepfake-shield-ai\)
  ├── workers/queue_worker.py   (Pre-inference SHA-256 re-verification + atomic DB updates)
  ├── api/server.py             (HMAC-authenticated FastAPI /health & /infer)
  ├── pipelines/image_forensics.py  (MTCNN + ViT + 2D FFT Spectrum + Grad-CAM++ PNG)
  ├── pipelines/video_forensics.py  (OpenCV 1-2 FPS Keyframe Sampler + Temporal Flicker Score)
  └── pipelines/audio_forensics.py  (Librosa 16 kHz Mel-Spectrogram PNG + Wav2Vec2 Spoof Classifier)
```

---

## 2. Security & OWASP / NIST SP 800-63B Threat Matrix

| Control Area | Implementation | Primary Files |
| :--- | :--- | :--- |
| **Password Policy & Hashing** | 12–128 UTF-8 passphrases, top common password check, `PASSWORD_ARGON2ID` (`memory_cost=65536, time_cost=4, threads=2`) | `app/Services/PasswordPolicy.php` |
| **Multi-Factor Authentication** | RFC 6238 TOTP (6-digit, 30s, +/-1 skew), AES-256-GCM encrypted secret, 8 Argon2id single-use recovery codes (enforced for `analyst` & `admin`) | `app/Services/TotpService.php`, `app/Controllers/AuthController.php` |
| **Session Hardening** | `use_strict_mode=1`, `httponly`, `samesite=Strict`, auto `secure`, `session_regenerate_id(true)`, SHA-256 UA binding, 30m idle / 12h abs | `app/Services/SessionManager.php` |
| **Brute-Force Defense** | `login_attempts` ledger + IP/account exponential backoff + 15-minute lockout after 5 consecutive failures | `app/Models/User.php`, `app/Controllers/AuthController.php` |
| **RBAC & IDOR Prevention** | Deny-by-default `RoleMiddleware`, public `CHAR(36)` UUIDv4 keys (`job_uuid`, `user_uuid`), server-side ownership predicates | `app/Middleware/RoleMiddleware.php`, `app/Models/ScanJob.php` |
| **SQL Injection Prevention** | 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false` | `app/Models/Database.php` |
| **CSRF & XSS Prevention** | `hash_equals()` synchronizer token (`_csrf_token` / `X-CSRF-TOKEN`), `htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`, strict CSP (`script-src 'self'`) | `app/Middleware/CsrfGuard.php`, `app/Middleware/SecurityHeaders.php`, `public/.htaccess` |
| **Zero-Trust Upload & Storage** | Magic-byte `finfo_file`, `getimagesize()`, `ffprobe` via `proc_open`, UUIDv4 rename, non-public `storage/` with `php_flag engine off` & `Require all denied` | `app/Services/FileValidator.php`, `storage/.htaccess`, `app/Controllers/MediaStreamController.php` |
| **Chain-of-Custody Integrity** | `SHA-256` computed on ingestion and re-verified by Python worker prior to inference; tampering logs `CRITICAL` audit event | `app/Services/FileValidator.php`, `ai-engine/workers/queue_worker.py` |
| **Service & API Trust** | External REST API uses `SHA-256` Bearer tokens + MySQL sliding-window rate limits; PHP↔Python FastAPI uses `HMAC-SHA256` + 30s timestamp window | `app/Middleware/ApiAuthMiddleware.php`, `app/Middleware/RateLimiter.php`, `app/Services/HmacClient.php`, `ai-engine/api/server.py` |

---

## 3. MySQL 8.0 Database Schema Summary (`database/schema.sql`)

- `users`: Internal `id`, public `user_uuid`, `email`, `email_hash`, `password_hash`, `role` (`user`/`analyst`/`admin`), `totp_secret_enc`, `totp_enabled`, lockout fields.
- `user_recovery_codes`: Single-use hashed recovery codes (`FK -> users.id`).
- `api_keys`: `key_prefix`, `key_hash_sha256`, `rate_limit_per_min`, `revoked_at` (`FK -> users.id`).
- `api_rate_limits`: Sliding-window event ledger indexed on `(bucket_key, requested_at)`.
- `scan_jobs`: Queue & forensic result ledger with `(status, created_at)` index for `FOR UPDATE SKIP LOCKED`, `(user_id, created_at)` for dashboards, `SHA-256` digest, spatial/frequency/temporal scores, artifact filenames, JSON `metadata_analysis`, and `analyst_flag` / `analyst_notes`.
- `video_frame_scores`: Keyframe timeline metrics indexed on `(job_id, timestamp_sec)`.
- `security_audit_logs`: Immutable security event log (`INFO`/`WARN`/`CRITICAL`) indexed by user, event, severity, and target UUID.
- `login_attempts`: Failed/successful login tracking indexed on `(email_hash, attempted_at)` and `(ip_address, attempted_at)`.

---

## 4. External REST API v1 & Internal Endpoints

- `GET /api/v1/health` — Bearer API key health probe.
- `GET /api/v1/scans?limit=25&offset=0` — List accessible scan jobs for the API key owner (or all if `analyst`/`admin`).
- `POST /api/v1/scans` — Multipart form upload (`media` field); returns `202 Accepted` with `job_uuid`, `file_hash_sha256`, and `poll_url`.
- `GET /api/v1/scans/{jobUuid}` — Full scan status, confidence/sub-scores, metadata anomalies, and `video_frame_scores`.

---

## 5. Windows Setup & Execution Guide

1. **Bootstrap Directories, Vendor Assets & Python Venv on `D:\`:**
   ```powershell
   Set-Location "C:\Users\DELL\Desktop\Dhairya\Deepfake Shield"
   .\scripts\bootstrap-windows.ps1 -InstallVendorAssets -InstallPythonDeps
   ```
2. **Initialize MySQL 8.0 Database:**
   ```powershell
   Get-Content .\database\schema.sql | C:\xampp\mysql\bin\mysql.exe -u root -p
   ```
3. **Configure Secrets in `C:\xampp\htdocs\deepfake-shield\.env`:**
   Generate `APP_KEY`, `TOTP_ENC_KEY`, and `INTERNAL_HMAC_SECRET`:
   ```powershell
   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
   ```
   Confirm `HF_HOME=D:\deepfake-shield-ai\models_cache` and `STORAGE_ROOT=C:\xampp\htdocs\deepfake-shield\storage`.
4. **Configure Apache VirtualHost (`httpd-vhosts.conf`):**
   Point `DocumentRoot` to `C:\xampp\htdocs\deepfake-shield\public` with `AllowOverride All`.
5. **Start Tier 2 AI Services (from `D:\deepfake-shield-ai\`):**
   ```powershell
   D:\deepfake-shield-ai\.venv\Scripts\Activate.ps1
   $env:DEEPFAKE_ENV_FILE = "C:\xampp\htdocs\deepfake-shield\.env"
   python D:\deepfake-shield-ai\workers\queue_worker.py
   # Optional synchronous FastAPI bridge on 127.0.0.1:8000:
   uvicorn api.server:app --host 127.0.0.1 --port 8000
   ```
