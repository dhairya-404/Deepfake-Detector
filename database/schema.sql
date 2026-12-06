-- ==============================================================================
-- Deepfake Shield — Authoritative MySQL 8.0 Database Schema
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Security: Internal BIGINT PKs paired with UUIDv4 public identifiers (no IDOR)
-- Queue: Transactional claiming via SELECT ... FOR UPDATE SKIP LOCKED
-- ==============================================================================

CREATE DATABASE IF NOT EXISTS `deepfake_shield`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `deepfake_shield`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ------------------------------------------------------------------------------
-- 1. Users & Identity (NIST SP 800-63B + Argon2id + Encrypted TOTP MFA)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_uuid` CHAR(36) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `email_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 lowercase email for indexed lookup & privacy-safe throttling',
  `password_hash` VARCHAR(255) NOT NULL COMMENT 'PHP PASSWORD_ARGON2ID hash',
  `role` ENUM('user', 'analyst', 'admin') NOT NULL DEFAULT 'user',
  `totp_secret_enc` VARBINARY(512) NULL COMMENT 'AES-256-GCM encrypted RFC 6238 Base32 secret',
  `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `failed_login_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_uuid` (`user_uuid`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_email_hash` (`email_hash`),
  KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 2. Single-Use Hashed MFA Recovery Codes (Argon2id / SHA-256)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_recovery_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `code_hash` VARCHAR(255) NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_recovery_user_unused` (`user_id`, `used_at`),
  CONSTRAINT `fk_recovery_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 3. External REST API Keys (SHA-256 Hashed Bearer Tokens)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `key_prefix` VARCHAR(16) NOT NULL COMMENT 'Non-secret display prefix e.g. dfs_live_a1b2',
  `key_hash_sha256` CHAR(64) NOT NULL,
  `label` VARCHAR(100) NOT NULL,
  `rate_limit_per_min` INT UNSIGNED NOT NULL DEFAULT 60,
  `last_used_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_keys_hash` (`key_hash_sha256`),
  KEY `idx_api_keys_user_active` (`user_id`, `revoked_at`),
  CONSTRAINT `fk_api_keys_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 4. Sliding-Window Rate Limit Events (Web & External API)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bucket_key` VARCHAR(128) NOT NULL COMMENT 'e.g. api:<key_id> or web_login:<ip>',
  `requested_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  KEY `idx_rate_bucket_time` (`bucket_key`, `requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 5. Forensic Scan Jobs (Transactional Queue + Chain-of-Custody + Results)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `scan_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_uuid` CHAR(36) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `media_type` ENUM('image', 'video', 'audio') NOT NULL,
  `original_filename_sanitized` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(128) NOT NULL COMMENT '<uuidv4>.<verified_ext>',
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size_bytes` BIGINT UNSIGNED NOT NULL,
  `file_hash_sha256` CHAR(64) NOT NULL COMMENT 'Chain-of-custody SHA-256 digest at ingestion',
  `status` ENUM('queued', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'queued',
  `verdict` ENUM('REAL', 'SUSPICIOUS', 'FAKE') NULL,
  `confidence_score` DECIMAL(5,2) NULL COMMENT '0.00 to 100.00 synthetic probability',
  `spatial_score` DECIMAL(5,2) NULL COMMENT 'Image/Video spatial ViT anomaly score (0-100)',
  `frequency_score` DECIMAL(5,2) NULL COMMENT '2D FFT high-frequency artifact score (0-100)',
  `temporal_score` DECIMAL(5,2) NULL COMMENT 'Video inter-frame flicker / audio temporal score (0-100)',
  `heatmap_file` VARCHAR(255) NULL COMMENT 'Grad-CAM++ overlay PNG filename in storage/heatmaps/',
  `fft_file` VARCHAR(255) NULL COMMENT '2D FFT log-magnitude PNG filename in storage/heatmaps/',
  `spectrogram_file` VARCHAR(255) NULL COMMENT 'Audio Mel-Spectrogram PNG filename in storage/heatmaps/',
  `metadata_analysis` JSON NULL COMMENT 'EXIF, XMP, C2PA, and ffprobe container anomaly signals',
  `model_version` VARCHAR(160) NULL,
  `error_message` TEXT NULL,
  `processing_time_ms` INT UNSIGNED NULL,
  `worker_id` VARCHAR(64) NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `analyst_flag` ENUM('none', 'confirmed', 'false_positive', 'needs_review') NOT NULL DEFAULT 'none',
  `analyst_notes` TEXT NULL,
  `reviewed_by` BIGINT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `started_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scan_jobs_uuid` (`job_uuid`),
  UNIQUE KEY `uq_scan_jobs_stored_file` (`stored_filename`),
  KEY `idx_scan_queue_claim` (`status`, `created_at`),
  KEY `idx_scan_user_history` (`user_id`, `created_at`),
  KEY `idx_scan_hash` (`file_hash_sha256`),
  KEY `idx_scan_verdict` (`verdict`, `created_at`),
  CONSTRAINT `fk_scan_jobs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_scan_jobs_reviewer`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 6. Video Per-Frame Forensic Timeline Scores
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `video_frame_scores` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` BIGINT UNSIGNED NOT NULL,
  `frame_index` INT UNSIGNED NOT NULL,
  `timestamp_sec` DECIMAL(8,3) NOT NULL,
  `face_detected` TINYINT(1) NOT NULL DEFAULT 0,
  `fake_probability` DECIMAL(5,2) NOT NULL,
  `annotated_frame_file` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_job_frame` (`job_id`, `frame_index`),
  KEY `idx_video_job_time` (`job_id`, `timestamp_sec`),
  CONSTRAINT `fk_video_frames_job`
    FOREIGN KEY (`job_id`) REFERENCES `scan_jobs` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 7. Immutable Security & Forensic Audit Logs
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `event_type` VARCHAR(80) NOT NULL,
  `severity` ENUM('INFO', 'WARN', 'CRITICAL') NOT NULL DEFAULT 'INFO',
  `target_uuid` CHAR(36) NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent_hash` CHAR(64) NOT NULL,
  `details` JSON NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user_time` (`user_id`, `created_at`),
  KEY `idx_audit_event_time` (`event_type`, `created_at`),
  KEY `idx_audit_severity_time` (`severity`, `created_at`),
  KEY `idx_audit_target` (`target_uuid`),
  CONSTRAINT `fk_audit_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 8. Brute-Force & Credential-Stuffing Login Attempt Ledger
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email_hash` CHAR(64) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_login_email_time` (`email_hash`, `attempted_at`),
  KEY `idx_login_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 9. Schema Migration Registry
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(64) NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('20261206_0001_initial_schema');
