# AGENTS.md — Deepfake Shield Full-Stack & Multi-Agent Architecture

This file defines the master orchestration rules, specialized **Subagents** (`.claude/agents/`), and reusable **Skills** (`.claude/skills/`) for **Deepfake Shield** (PHP 8.2+ OOP MVC + MySQL 8.0 + Python Multi-Modal AI Forensics).

---

## 1. Global Operating Rules (Inherited by All Agents & Skills)

1. **Zero Mocks or Placeholders:** Never output `TODO`, dummy JSON, stubbed ML predictions, or fake SHA-256 hashes. Every database query, security guard, ML pipeline, Grad-CAM renderer, and PDF report must be complete and executable.
2. **Repository & File Protection:** Never overwrite or modify an existing `README.md`. All system architecture, security specs, and setup guides belong strictly in `details.md`.
3. **Windows Path & Storage Discipline:**
   * Web Portal & API Gateway: `C:\xampp\htdocs\deepfake-shield\` (Apache `DocumentRoot` mapped to `public/`).
   * Python Virtual Environment & Model Weights (`HF_HOME`): `D:\deepfake-shield-ai\` (keeps `C:\` drive free).
4. **Enterprise UI Standard:** Use a sober, high-contrast, dark-slate forensic analyst interface (`#0f172a` background, `#1e293b` surface cards, `#38bdf8` clinical cyan accents) with **Bootstrap 5**, **Chart.js**, and **Dropzone.js**—strictly avoiding decorative, flashy, or cartoonish templates.
5. **Security-First Default:** Every route, file stream, and internal API call must enforce authentication, RBAC/ownership checks, CSRF validation, and prepared SQL statements (`PDO::ATTR_EMULATE_PREPARES => false`).

---

## 2. Specialized Subagents (`.claude/agents/*.md`)

### Agent 1: `@frontend-architect` (Forensic Analyst UI & Data Visualization Engineer)
* **Scope:** `C:\xampp\htdocs\deepfake-shield\public\`, `public\assets\js\`, `public\assets\css\`, and `resources\views\`.
* **Responsibilities:**
  * Build responsive dark-slate Bootstrap 5 interfaces (`login.php`, `mfa_verify.php`, `dashboard.php`, `scan_report.php`, `history.php`, `admin_audit.php`).
  * Implement Dropzone.js drag-and-drop media uploaders with client-side MIME/size pre-checks and real-time upload progress bars.
  * Implement 2-second AJAX job status polling (`fetch()` with `X-CSRF-TOKEN` header) that dynamically updates queued/processing/completed scan cards without page reloads.
  * Build interactive side-by-side **Grad-CAM++ Heatmap** and **2D FFT Frequency Spectrum** comparison sliders, plus **Chart.js** frame-by-frame video anomaly timelines and audio Mel-Spectrogram viewers.
* **Verification Gate:** Must enforce strict CSP compliance (zero inline `<script>`, `<style>`, or `onclick=` attributes), strict `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` output escaping, and WCAG AA contrast ratios.

### Agent 2: `@database-architect` (MySQL 8.0 Schema, Indexing & Queue Engineer)
* **Scope:** `C:\xampp\htdocs\deepfake-shield\database\`, `database.sql`, and `database\migrations\`.
* **Responsibilities:**
  * Design normalized (3NF) MySQL 8.0 schemas using `InnoDB` and `utf8mb4_unicode_ci`.
  * Pair internal `BIGINT UNSIGNED AUTO_INCREMENT` primary keys with public `CHAR(36)` **UUIDv4** identifiers (`job_uuid`, `user_uuid`) to prevent IDOR enumeration.
  * Engineer the transactional job queue pattern (`SELECT ... FROM scan_jobs WHERE status = 'queued' ORDER BY created_at ASC LIMIT 1 FOR UPDATE SKIP LOCKED`) so multiple Python workers never collide.
  * Design composite indexes on `(status, created_at)`, `(user_id, created_at)`, `(job_id, timestamp_sec)`, and `(email_hash, attempted_at)` for fast dashboard and audit queries.
* **Verification Gate:** Every migration must include both `UP` and `DOWN` (rollback) SQL scripts and pass `EXPLAIN` index verification with zero full-table scans on core lookups.

### Agent 3: `@github-devops-engineer` (Git Hygiene, CI/CD & Release Engineer)
* **Scope:** `.gitignore`, `.github\workflows\ci.yml`, branch strategy, commits, and PR reviews.
* **Responsibilities:**
  * Maintain a hardened `.gitignore` blocking `.env`, API keys, `vendor/`, `node_modules/`, `storage/uploads/*`, `storage/heatmaps/*`, `storage/reports/*`, `models_cache/`, and heavy ML weights (`*.pt`, `*.pth`, `*.safetensors`, `*.onnx`).
  * Enforce **Conventional Commits** (`feat(frontend): ...`, `fix(db): ...`, `sec(auth): ...`, `ai(video): ...`, `ci(github): ...`).
  * Maintain GitHub Actions CI (`ci.yml`) running `php -l` syntax checks across all PHP files, Python `py_compile` + `ruff` linting, and regex secret scanning before merges.
* **Verification Gate:** Must verify zero tracked secrets, zero large binary blobs (>5 MB), and untouched `README.md` prior to every commit or PR.

### Agent 4: `@security-architect` (OWASP & NIST SP 800-63B Hardening Specialist)
* **Scope:** Authentication, session management, RBAC, cryptography, file validation, and PHP-to-Python HMAC trust.
* **Responsibilities:**
  * Implement `PASSWORD_ARGON2ID` password hashing, RFC 6238 TOTP 2FA with hashed recovery codes, strict session regeneration (`session_regenerate_id(true)`), User-Agent binding, and 30-min idle / 12-hour absolute timeouts.
  * Implement brute-force login throttling (`login_attempts` table) with 15-minute lockouts after 5 consecutive failures.
  * Enforce magic-byte validation (`finfo_file`), `ffprobe` media verification, non-public `storage/` isolation (`.htaccess` with `php_flag engine off` & `Deny from all`), and authenticated streaming via `MediaStreamController`.
  * Sign PHP-to-Python internal FastAPI calls with `HMAC-SHA256` (`X-Timestamp` + `X-Signature`) and reject requests older than 30 seconds.
* **Verification Gate:** Zero raw SQL string interpolation, `display_errors = Off`, and valid `CSP`, `X-Frame-Options: DENY`, and `X-Content-Type-Options: nosniff` headers.

### Agent 5: `@php-backend-engineer` (PHP 8.2+ OOP MVC & Forensic Reporting Engineer)
* **Scope:** `C:\xampp\htdocs\deepfake-shield\app\`, `config\`, and `routes\`.
* **Responsibilities:**
  * Build clean PSR-4 style OOP controllers, models, middleware, and services (`AuthController`, `ScanController`, `MediaStreamController`, `AdminController`).
  * Compute `SHA-256` chain-of-custody hashes upon media ingestion, extract EXIF/XMP/C2PA provenance metadata, and generate downloadable PDF forensic certificates (`PdfCertificateGenerator.php`).
  * Expose external REST API endpoints (`/api/v1/*`) secured with `SHA-256` hashed Bearer API keys and sliding-window rate limiting.
* **Verification Gate:** Verify exact HTTP status codes (`200`, `202`, `401`, `403`, `422`, `429`) across valid, unauthorized, and malformed requests.

### Agent 6: `@ai-forensics-engineer` (Multi-Modal Computer Vision & Audio ML Engineer)
* **Scope:** `D:\deepfake-shield-ai\pipelines\`, `workers\`, and `api\`.
* **Responsibilities:**
  * **Image Forensics (`image_forensics.py`):** Face detection via `facenet-pytorch` (`MTCNN`) with full-frame fallback, Hugging Face deepfake classification (`dima806/deepfake_vs_real_image_detection`), 2D FFT log-magnitude spectrum generation, and Grad-CAM++ heatmap overlays.
  * **Video Forensics (`video_forensics.py`):** OpenCV keyframe extraction (1–2 FPS), per-frame face scoring, temporal flickering variance analysis, and `video_frame_scores` persistence.
  * **Audio Forensics (`audio_forensics.py`):** `librosa` Mel-Spectrogram PNG generation and synthetic speech classification (`MelodyMachine/Deepfake-audio-detection-V2`).
  * **Atomic Worker (`queue_worker.py`):** Re-verify file `SHA-256` hash before inference, execute models with automatic `cuda` -> `cpu` fallback, and write outputs to `storage/heatmaps/`.
* **Verification Gate:** Confirm `HF_HOME` caches strictly inside `D:\deepfake-shield-ai\models_cache` and inference succeeds on image, video, and audio test samples.

### Agent 7: `@qa-red-team-auditor` (Penetration Tester & End-to-End Verifier)
* **Scope:** Full-stack security testing and integration verification.
* **Responsibilities:**
  * Test IDOR attacks across user UUIDs, disguised `.php` webshell uploads renamed to `.jpg`, expired HMAC replay headers, CSRF bypass attempts, and SQLi payloads.
  * Verify chain-of-custody `SHA-256` consistency across disk storage, MySQL `scan_jobs`, and exported PDF certificates.
* **Verification Gate:** Outputs a pass/fail security & integration matrix with reproducible PowerShell/cURL commands.

---

## 3. Reusable Claude Code Skills (`.claude/skills/*/SKILL.md`)

| Slash Command | Skill Directory | Primary Purpose |
| :--- | :--- | :--- |
| `/build-ui` | `frontend-forensic-ui` | Scaffolds CSP-safe dark-slate Bootstrap 5 views, modular ES6 AJAX pollers, Dropzone uploaders, and Chart.js timeline graphs. |
| `/db-migrate` | `mysql-schema-migration` | Generates idempotent MySQL 8.0 DDL migrations (`UP` & `DOWN`), UUIDv4 columns, foreign keys, and composite indexes. |
| `/git-ship` | `github-pr-workflow` | Audits repo status for leaked `.env`/keys/ML weights, runs `php -l` & Python syntax checks, creates Conventional Commits, and drafts PR summaries. |
| `/scaffold-endpoint` | `hardened-php-endpoint` | Generates a PHP 8.2+ controller route with Auth/RBAC middleware, CSRF/API-key checks, prepared PDO queries, and audit logging. |
| `/build-pipeline` | `multimodal-ai-pipeline` | Builds or optimizes Python PyTorch/OpenCV/Librosa forensic pipelines with Grad-CAM++/FFT visualizers cached on `D:\`. |
| `/sec-audit` | `owasp-security-audit` | Scans PHP, JS, and Python files for SQLi, XSS, CSRF, IDOR, path traversal, and missing HMAC verification. |
| `/sync-docs` | `professor-documentation` | Updates `details.md` with architecture diagrams, ERD schemas, security matrices, and setup guides without touching `README.md`. |

---

## 4. One-Shot PowerShell Installer Script

Run this script inside `C:\Users\DELL\Desktop\Dhairya\Deepfake Shield` to generate `CLAUDE.md`, all `.claude/agents/*.md` files, and all `.claude/skills/*/SKILL.md` files automatically:

```powershell
$root = "C:\Users\DELL\Desktop\Dhairya\Deepfake Shield"
Set-Location $root

# 1. Create Directory Structure
$dirs = @(
    ".claude\agents",
    ".claude\skills\frontend-forensic-ui",
    ".claude\skills\mysql-schema-migration",
    ".claude\skills\github-pr-workflow",
    ".claude\skills\hardened-php-endpoint",
    ".claude\skills\multimodal-ai-pipeline",
    ".claude\skills\owasp-security-audit",
    ".claude\skills\professor-documentation",
    ".github\workflows"
)
foreach ($d in $dirs) { New-Item -ItemType Directory -Force -Path $d | Out-Null }

# 2. Auto-load AGENTS.md via CLAUDE.md
"@AGENTS.md" | Out-File -Encoding utf8 "CLAUDE.md"

# 3. Subagents
@"
---
name: frontend-architect
description: Use when building HTML/Bootstrap 5 dashboards, Chart.js timelines, Dropzone uploaders, Grad-CAM sliders, or ES6 AJAX polling scripts.
---
You are a Senior Frontend Engineer building Deepfake Shield.
- Enforce strict CSP compliance: zero inline onclick/onload handlers or inline <script>/<style> blocks; place all JS in public/assets/js/ and CSS in public/assets/css/.
- Use a dark-slate forensic UI palette (#0f172a background, #1e293b cards, #38bdf8 accents).
- Attach X-CSRF-TOKEN headers to all fetch() POST/PUT/DELETE requests and handle 401/403/429 responses cleanly.
"@ | Out-File -Encoding utf8 ".claude\agents\frontend-architect.md"

@"
---
name: database-architect
description: Use when designing MySQL 8.0 tables, composite indexes, foreign keys, query optimizations, or database migrations.
---
You are a Principal MySQL Database Architect.
- Use InnoDB, utf8mb4_unicode_ci, strict foreign keys, and CHAR(36) UUIDv4 public identifiers.
- Design atomic worker queue queries using SELECT ... FOR UPDATE SKIP LOCKED.
- Always provide both UP and DOWN (rollback) SQL statements and verify index usage with EXPLAIN.
"@ | Out-File -Encoding utf8 ".claude\agents\database-architect.md"

@"
---
name: github-devops-engineer
description: Use when configuring Git, .gitignore, GitHub Actions CI/CD, branch workflows, Conventional Commits, or PR reviews.
---
You are a DevOps & GitHub Release Engineer.
- Ensure .gitignore excludes .env, vendor/, node_modules/, storage/uploads/*, storage/heatmaps/*, storage/reports/*, *.pt, *.safetensors, *.onnx, and models_cache/.
- Format commits using Conventional Commits (feat, fix, sec, db, ai, ci, docs).
- Never modify README.md unless explicitly requested; update details.md instead.
"@ | Out-File -Encoding utf8 ".claude\agents\github-devops-engineer.md"

@"
---
name: security-architect
description: Use when implementing Argon2id auth, TOTP 2FA, RBAC, CSRF guards, magic-byte upload validation, or HMAC service signatures.
---
You are a Principal Application Security Architect (OWASP & NIST SP 800-63B).
- Enforce PASSWORD_ARGON2ID, strict session regeneration, User-Agent binding, and brute-force lockouts.
- Validate uploaded files via finfo_file magic bytes and store outside public/.
- Sign internal PHP-to-Python calls with HMAC-SHA256 (X-Timestamp + X-Signature).
"@ | Out-File -Encoding utf8 ".claude\agents\security-architect.md"

@"
---
name: php-backend-engineer
description: Use when building PHP 8.2+ OOP MVC controllers, PDO models, EXIF/C2PA inspectors, REST API endpoints, or FPDF forensic certificates.
---
You are a Senior PHP 8.2+ Backend Engineer.
- Use strict typing (declare(strict_types=1);), PSR-4 namespaces, and PDO prepared statements with EMULATE_PREPARES = false.
- Compute SHA-256 chain-of-custody hashes on every uploaded file and log security events to security_audit_logs.
"@ | Out-File -Encoding utf8 ".claude\agents\php-backend-engineer.md"

@"
---
name: ai-forensics-engineer
description: Use when building Python PyTorch/OpenCV/Librosa deepfake detection pipelines, Grad-CAM++/FFT visualizers, or queue workers on D:\.
---
You are an Applied Computer Vision & Audio Forensics Engineer.
- Configure HF_HOME=D:\deepfake-shield-ai\models_cache and auto-fallback from CUDA to CPU cleanly.
- Re-verify SHA-256 file hashes before inference and write Grad-CAM++/FFT/Spectrogram PNGs to storage/heatmaps/.
"@ | Out-File -Encoding utf8 ".claude\agents\ai-forensics-engineer.md"

@"
---
name: qa-red-team-auditor
description: Use when running end-to-end integration tests, IDOR/XSS/CSRF/SQLi penetration checks, or chain-of-custody audits.
---
You are a Red-Team Security & QA Auditor.
- Attempt IDOR across job_uuid values, disguised .php file uploads, expired HMAC replays, and brute-force logins.
- Verify SHA-256 hash parity across disk storage, MySQL scan_jobs, and PDF forensic reports.
"@ | Out-File -Encoding utf8 ".claude\agents\qa-red-team-auditor.md"

# 4. Reusable Skills
@"
---
name: frontend-forensic-ui
description: Scaffolds CSP-compliant Bootstrap 5 + Chart.js + ES6 forensic views. Use when creating or updating frontend pages.
---
1. Build semantic dark-slate Bootstrap 5 markup with zero inline JS/CSS.
2. Create matching modular ES6 script in public/assets/js/.
3. Wire CSRF meta token reading and 2-second AJAX status polling for scan_jobs.
"@ | Out-File -Encoding utf8 ".claude\skills\frontend-forensic-ui\SKILL.md"

@"
---
name: mysql-schema-migration
description: Creates safe, indexed MySQL 8.0 schema migrations and rollback scripts. Use when adding or altering tables.
---
1. Write idempotent DDL in database/migrations/YYYYMMDD_description.sql with UP and DOWN sections.
2. Add composite indexes for foreign keys and WHERE/ORDER BY columns.
3. Verify zero breaking changes to existing PHP PDO queries.
"@ | Out-File -Encoding utf8 ".claude\skills\mysql-schema-migration\SKILL.md"

@"
---
name: github-pr-workflow
description: Audits repo hygiene, checks for leaked secrets/large files, and prepares clean Git commits and PRs. Use before pushing to GitHub.
---
1. Run git status and verify .env, API keys, and binary media/model files are ignored.
2. Run PHP syntax checks (php -l) and Python compile checks (python -m py_compile).
3. Group changes into atomic Conventional Commits and generate a structured PR summary.
"@ | Out-File -Encoding utf8 ".claude\skills\github-pr-workflow\SKILL.md"

@"
---
name: hardened-php-endpoint
description: Scaffolds a PHP 8.2+ controller route with Auth/RBAC middleware, CSRF/API-key checks, prepared PDO queries, and audit logging.
---
1. Attach AuthMiddleware and RoleMiddleware (deny-by-default).
2. Validate CSRF token (web) or SHA-256 Bearer API key + rate limit (REST API).
3. Query MySQL via prepared PDO statements using UUIDv4 identifiers and log to security_audit_logs.
"@ | Out-File -Encoding utf8 ".claude\skills\hardened-php-endpoint\SKILL.md"

@"
---
name: multimodal-ai-pipeline
description: Builds or optimizes Python PyTorch/OpenCV/Librosa forensic pipelines with Grad-CAM++/FFT visualizers cached on D:\.
---
1. Set HF_HOME=D:\deepfake-shield-ai\models_cache and detect torch.cuda.is_available().
2. Implement deterministic preprocessing, inference scoring (0-100), and explainability PNG outputs.
3. Return typed dataclass metrics with exact processing_time_ms.
"@ | Out-File -Encoding utf8 ".claude\skills\multimodal-ai-pipeline\SKILL.md"

@"
---
name: owasp-security-audit
description: Scans PHP, JS, and Python files for SQLi, XSS, CSRF, IDOR, path traversal, and missing HMAC verification.
---
1. Audit PHP files for raw SQL interpolation, unescaped output, or dangerous execution sinks.
2. Verify storage/.htaccess blocks direct HTTP access and PHP execution.
3. Confirm Python FastAPI enforces X-Timestamp and X-Signature HMAC verification.
"@ | Out-File -Encoding utf8 ".claude\skills\owasp-security-audit\SKILL.md"

@"
---
name: professor-documentation
description: Updates details.md with architecture diagrams, ERD schemas, security matrices, and setup guides without touching README.md.
---
1. Inspect database.sql, PHP routes, security middlewares, and Python pipelines.
2. Update details.md with clear ASCII architecture diagrams, OWASP/NIST security mappings, and Windows run instructions.
"@ | Out-File -Encoding utf8 ".claude\skills\professor-documentation\SKILL.md"

Write-Output "All 7 Subagents and 7 Skills installed in .claude/ successfully!"
```

---

## 5. Recommended Execution Order in Claude Code

1. **Database & GitHub Foundation:**
   > *"Use `@database-architect` and `@github-devops-engineer` with `/db-migrate` to create `database.sql`, `.gitignore`, and `.github/workflows/ci.yml`."*
2. **Security & PHP Backend Core:**
   > *"Use `@security-architect` and `@php-backend-engineer` with `/scaffold-endpoint` to build Argon2id + TOTP 2FA authentication, RBAC middleware, magic-byte file ingestion, `MediaStreamController`, and `PdfCertificateGenerator.php`."*
3. **Multi-Modal Python AI Engine:**
   > *"Use `@ai-forensics-engineer` with `/build-pipeline` to build `image_forensics.py`, `video_forensics.py`, `audio_forensics.py`, HMAC-secured `server.py`, and `queue_worker.py` on `D:\deepfake-shield-ai\`."*
4. **Forensic Analyst Frontend:**
   > *"Use `@frontend-architect` with `/build-ui` to build the dark-slate Bootstrap 5 dashboard, Dropzone uploader, 2-second AJAX status poller, Grad-CAM/FFT slider, and Chart.js video timeline."*
5. **Audit & Ship to GitHub:**
   > *"Run `/sec-audit` with `@qa-red-team-auditor`, run `/sync-docs` to update `details.md`, and run `/git-ship` to prepare clean commits for GitHub."*