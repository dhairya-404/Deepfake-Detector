"""
Atomic MySQL 8.0 Transactional Queue Worker for Deepfake Shield.

Claims queued jobs with:
  SELECT ... FROM scan_jobs WHERE status = 'queued' ORDER BY created_at ASC LIMIT 1 FOR UPDATE SKIP LOCKED
Re-verifies SHA-256 chain-of-custody digest prior to ML inference, executes the
appropriate multi-modal pipeline, and persists results + video_frame_scores atomically.
"""

from __future__ import annotations

import hashlib
import hmac
import json
import logging
import signal
import sys
import time
from pathlib import Path
from typing import Any, Dict, Optional

# Ensure ai-engine root is importable when invoked as python workers/queue_worker.py
sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

import pymysql
from pymysql.cursors import DictCursor

import config
from pipelines.audio_forensics import AudioForensicsPipeline
from pipelines.image_forensics import ImageForensicsPipeline
from pipelines.video_forensics import VideoForensicsPipeline

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
)
logger = logging.getLogger("deepfake_shield.worker")


class QueueWorker:
    """Multi-modal forensic job consumer using MySQL InnoDB row-level SKIP LOCKED queuing."""

    def __init__(self) -> None:
        self.settings = config.get_settings()
        self.running = True
        self.poll_interval = min(self.settings.worker_poll_seconds, 0.75)

        self.image_pipeline = ImageForensicsPipeline(
            self.settings.image_model_id,
            self.settings.heatmaps_dir,
            genai_model_id=self.settings.image_genai_model_id,
            human_model_id=self.settings.image_human_model_id,
        )
        self.video_pipeline = VideoForensicsPipeline(self.image_pipeline)
        self.audio_pipeline = AudioForensicsPipeline(
            self.settings.audio_model_id, self.settings.heatmaps_dir
        )

    def stop(self, *_args: Any) -> None:
        logger.info("Shutdown signal received; finishing active job before exit.")
        self.running = False

    def _connect(self) -> pymysql.connections.Connection:
        return pymysql.connect(
            host=self.settings.db_host,
            port=self.settings.db_port,
            user=self.settings.db_user,
            password=self.settings.db_pass,
            database=self.settings.db_name,
            charset="utf8mb4",
            cursorclass=DictCursor,
            autocommit=False,
        )

    def _claim_next_job(self, conn: pymysql.connections.Connection) -> Optional[Dict[str, Any]]:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT id, job_uuid, user_id, media_type, stored_filename, file_hash_sha256, attempts
                FROM scan_jobs
                WHERE status = 'queued'
                ORDER BY created_at ASC
                LIMIT 1
                FOR UPDATE SKIP LOCKED
                """
            )
            job = cur.fetchone()
            if not job:
                conn.rollback()
                return None

            cur.execute(
                """
                UPDATE scan_jobs
                SET status = 'processing',
                    started_at = UTC_TIMESTAMP(),
                    worker_id = %s,
                    attempts = attempts + 1
                WHERE id = %s
                """,
                (self.settings.worker_id, job["id"]),
            )
            conn.commit()
            return job

    @staticmethod
    def _compute_sha256(path: Path) -> str:
        digest = hashlib.sha256()
        with path.open("rb") as fh:
            for chunk in iter(lambda: fh.read(65536), b""):
                digest.update(chunk)
        return digest.hexdigest()

    def _log_security_event(
        self,
        conn: pymysql.connections.Connection,
        event_type: str,
        severity: str,
        user_id: int,
        job_uuid: str,
        details: Dict[str, Any],
    ) -> None:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO security_audit_logs
                    (user_id, event_type, severity, target_uuid, ip_address, user_agent_hash, details)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
                """,
                (
                    user_id,
                    event_type,
                    severity,
                    job_uuid,
                    "127.0.0.1",
                    hashlib.sha256(self.settings.worker_id.encode("utf-8")).hexdigest(),
                    json.dumps(details),
                ),
            )
        conn.commit()

    def _process_job(self, conn: pymysql.connections.Connection, job: Dict[str, Any]) -> None:
        job_id = int(job["id"])
        job_uuid = str(job["job_uuid"])
        media_type = str(job["media_type"])
        stored_filename = Path(str(job["stored_filename"])).name
        expected_sha = str(job["file_hash_sha256"]).lower()

        uploads_root = self.settings.uploads_dir.resolve()
        media_path = (uploads_root / stored_filename).resolve()

        if not str(media_path).startswith(str(uploads_root)) or not media_path.is_file():
            raise FileNotFoundError(f"Media artifact missing: {stored_filename}")

        # Mandatory pre-inference chain-of-custody SHA-256 verification
        actual_sha = self._compute_sha256(media_path)
        if not hmac.compare_digest(actual_sha, expected_sha):
            self._log_security_event(
                conn,
                "CHAIN_OF_CUSTODY_TAMPER_DETECTED",
                "CRITICAL",
                int(job["user_id"]),
                job_uuid,
                {"expected_sha256": expected_sha, "actual_sha256": actual_sha},
            )
            raise RuntimeError("Chain-of-custody SHA-256 integrity mismatch detected prior to inference.")

        logger.info("Processing job %s (%s)", job_uuid, media_type)

        if media_type == "image":
            res = self.image_pipeline.analyze_file(media_path, job_uuid)
            self._complete_job(
                conn,
                job_id,
                verdict=res.verdict,
                confidence=res.confidence_score,
                spatial=res.spatial_score,
                frequency=res.frequency_score,
                temporal=None,
                heatmap=res.heatmap_file,
                fft=res.fft_file,
                spectrogram=None,
                model_version=res.model_version,
                elapsed_ms=res.processing_time_ms,
            )
        elif media_type == "video":
            res = self.video_pipeline.analyze_file(media_path, job_uuid)
            with conn.cursor() as cur:
                cur.execute("DELETE FROM video_frame_scores WHERE job_id = %s", (job_id,))
                cur.executemany(
                    """
                    INSERT INTO video_frame_scores
                        (job_id, frame_index, timestamp_sec, face_detected, fake_probability, annotated_frame_file)
                    VALUES (%s, %s, %s, %s, %s, %s)
                    """,
                    [
                        (
                            job_id,
                            f.frame_index,
                            f.timestamp_sec,
                            1 if f.face_detected else 0,
                            f.fake_probability,
                            f.annotated_frame_file,
                        )
                        for f in res.frame_scores
                    ],
                )
            self._complete_job(
                conn,
                job_id,
                verdict=res.verdict,
                confidence=res.confidence_score,
                spatial=res.spatial_score,
                frequency=res.frequency_score,
                temporal=res.temporal_score,
                heatmap=res.heatmap_file,
                fft=res.fft_file,
                spectrogram=None,
                model_version=res.model_version,
                elapsed_ms=res.processing_time_ms,
            )
        elif media_type == "audio":
            res = self.audio_pipeline.analyze_file(media_path, job_uuid)
            self._complete_job(
                conn,
                job_id,
                verdict=res.verdict,
                confidence=res.confidence_score,
                spatial=None,
                frequency=res.frequency_score,
                temporal=res.temporal_score,
                heatmap=None,
                fft=None,
                spectrogram=res.spectrogram_file,
                model_version=res.model_version,
                elapsed_ms=res.processing_time_ms,
            )
        else:
            raise ValueError(f"Unsupported media_type: {media_type}")

        logger.info("Completed job %s", job_uuid)

    def _complete_job(
        self,
        conn: pymysql.connections.Connection,
        job_id: int,
        *,
        verdict: str,
        confidence: float,
        spatial: Optional[float],
        frequency: Optional[float],
        temporal: Optional[float],
        heatmap: Optional[str],
        fft: Optional[str],
        spectrogram: Optional[str],
        model_version: str,
        elapsed_ms: int,
    ) -> None:
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE scan_jobs
                SET status = 'completed',
                    verdict = %s,
                    confidence_score = %s,
                    spatial_score = %s,
                    frequency_score = %s,
                    temporal_score = %s,
                    heatmap_file = %s,
                    fft_file = %s,
                    spectrogram_file = %s,
                    model_version = %s,
                    processing_time_ms = %s,
                    error_message = NULL,
                    completed_at = UTC_TIMESTAMP()
                WHERE id = %s
                """,
                (
                    verdict,
                    confidence,
                    spatial,
                    frequency,
                    temporal,
                    heatmap,
                    fft,
                    spectrogram,
                    model_version[:160],
                    elapsed_ms,
                    job_id,
                ),
            )
        conn.commit()

    def _fail_job(self, conn: pymysql.connections.Connection, job_id: int, error_message: str) -> None:
        conn.rollback()
        with conn.cursor() as cur:
            cur.execute(
                """
                UPDATE scan_jobs
                SET status = 'failed',
                    error_message = %s,
                    completed_at = UTC_TIMESTAMP()
                WHERE id = %s
                """,
                (error_message[:1000], job_id),
            )
        conn.commit()

    def run_forever(self) -> None:
        logger.info("Pre-warming image forensics models into memory...")
        self.image_pipeline.warmup()
        logger.info(
            "Starting worker %s | HF_HOME=%s | Poll=%.1fs",
            self.settings.worker_id,
            self.settings.hf_home,
            self.settings.worker_poll_seconds,
        )

        while self.running:
            conn: Optional[pymysql.connections.Connection] = None
            try:
                conn = self._connect()
                job = self._claim_next_job(conn)
                if job is None:
                    time.sleep(self.poll_interval)
                    continue

                try:
                    self._process_job(conn, job)
                except Exception as exc:
                    logger.exception("Job %s failed: %s", job["job_uuid"], exc)
                    self._fail_job(conn, int(job["id"]), str(exc))
            except Exception as db_exc:
                logger.error("Queue polling error: %s", db_exc)
                time.sleep(max(self.settings.worker_poll_seconds, 3.0))
            finally:
                if conn is not None:
                    try:
                        conn.close()
                    except Exception:
                        pass


def main() -> None:
    worker = QueueWorker()
    signal.signal(signal.SIGINT, worker.stop)
    signal.signal(signal.SIGTERM, worker.stop)
    worker.run_forever()


if __name__ == "__main__":
    main()
