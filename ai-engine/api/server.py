"""
Internal FastAPI Inference & Health Service (127.0.0.1:8000).
All endpoints enforce HMAC-SHA256 verification (X-Timestamp + X-Signature)
with a strict 30-second anti-replay window.
"""

from __future__ import annotations

import hashlib
import hmac
import re
import time
from dataclasses import asdict
from pathlib import Path
from typing import Any, Dict

import torch
import uvicorn
from fastapi import Depends, FastAPI, Header, HTTPException, Request, status
from pydantic import BaseModel, Field

import config
from pipelines.audio_forensics import AudioForensicsPipeline
from pipelines.image_forensics import ImageForensicsPipeline
from pipelines.video_forensics import VideoForensicsPipeline

settings = config.get_settings()

app = FastAPI(
    title="Deepfake Shield Internal AI Forensics Service",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
)

image_pipeline = ImageForensicsPipeline(
    settings.image_model_id,
    settings.heatmaps_dir,
    genai_model_id=settings.image_genai_model_id,
    human_model_id=settings.image_human_model_id,
)
video_pipeline = VideoForensicsPipeline(image_pipeline)
audio_pipeline = AudioForensicsPipeline(settings.audio_model_id, settings.heatmaps_dir)

SAFE_FILENAME_RE = re.compile(r"^[A-Za-z0-9._-]+$")
UUID_V4_RE = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$", re.IGNORECASE)


class InferRequest(BaseModel):
    job_uuid: str = Field(..., min_length=36, max_length=36)
    media_type: str = Field(..., pattern="^(image|video|audio)$")
    stored_filename: str = Field(..., min_length=5, max_length=128)
    expected_sha256: str = Field(..., min_length=64, max_length=64)


async def verify_hmac_signature(
    request: Request,
    x_timestamp: str = Header(..., alias="X-Timestamp"),
    x_signature: str = Header(..., alias="X-Signature"),
) -> None:
    """Validate HMAC-SHA256(secret, timestamp + '\\n' + raw_body) and reject stale replays."""
    secret = settings.hmac_secret
    if not secret or secret.startswith("CHANGE_ME_"):
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Internal HMAC secret is not configured.",
        )

    if not x_timestamp.isdigit():
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid X-Timestamp header.")

    now = int(time.time())
    if abs(now - int(x_timestamp)) > settings.hmac_max_skew_seconds:
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Expired HMAC request timestamp.")

    raw_body = (await request.body()).decode("utf-8")
    signed_message = f"{x_timestamp}\n{raw_body}".encode("utf-8")
    expected_sig = hmac.new(secret.encode("utf-8"), signed_message, hashlib.sha256).hexdigest()

    if not hmac.compare_digest(expected_sig, x_signature.strip().lower()):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid HMAC signature.")


def compute_sha256(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as fh:
        for chunk in iter(lambda: fh.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


@app.get("/health", dependencies=[Depends(verify_hmac_signature)])
async def health() -> Dict[str, Any]:
    return {
        "status": "healthy",
        "device": "cuda" if torch.cuda.is_available() else "cpu",
        "cuda_device_name": torch.cuda.get_device_name(0) if torch.cuda.is_available() else None,
        "hf_home": str(settings.hf_home),
        "models": {
            "image_video": settings.image_model_id,
            "audio": settings.audio_model_id,
        },
        "timestamp_utc": int(time.time()),
    }


@app.post("/infer", dependencies=[Depends(verify_hmac_signature)])
async def infer_sync(payload: InferRequest) -> Dict[str, Any]:
    if not UUID_V4_RE.match(payload.job_uuid) or not SAFE_FILENAME_RE.match(payload.stored_filename):
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail="Invalid job identifier or filename.")

    uploads_root = settings.uploads_dir.resolve()
    media_path = (uploads_root / payload.stored_filename).resolve()

    if not str(media_path).startswith(str(uploads_root)) or not media_path.is_file():
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail="Media artifact missing from isolated storage.")

    actual_sha256 = compute_sha256(media_path)
    if not hmac.compare_digest(actual_sha256, payload.expected_sha256.lower()):
        raise HTTPException(status_code=status.HTTP_409_CONFLICT, detail="Chain-of-custody SHA-256 mismatch.")

    if payload.media_type == "image":
        res = image_pipeline.analyze_file(media_path, payload.job_uuid)
        return asdict(res)
    if payload.media_type == "video":
        res = video_pipeline.analyze_file(media_path, payload.job_uuid)
        data = asdict(res)
        data["frame_scores"] = [asdict(f) for f in res.frame_scores]
        return data

    res = audio_pipeline.analyze_file(media_path, payload.job_uuid)
    return asdict(res)


if __name__ == "__main__":
    uvicorn.run(
        "api.server:app",
        host=settings.fastapi_host,
        port=settings.fastapi_port,
        log_level="info",
    )
