"""
Configuration loader for Deepfake Shield Tier 2 Python AI Forensics Engine.

CRITICAL: Sets HF_HOME and TORCH_HOME to D:\\deepfake-shield-ai\\models_cache
before torch or transformers are imported so model weights never fill C:\\.
"""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

from dotenv import load_dotenv


def _load_project_env() -> None:
    """Locate and load .env without overriding already-exported OS variables."""
    candidates = [
        Path(os.environ["DEEPFAKE_ENV_FILE"]) if "DEEPFAKE_ENV_FILE" in os.environ else None,
        Path(__file__).resolve().parent / ".env",
        Path(__file__).resolve().parent.parent / ".env",
        Path(r"C:\xampp\htdocs\deepfake-shield\.env"),
    ]
    for path in candidates:
        if path is not None and path.is_file():
            load_dotenv(dotenv_path=path, override=False)
            break


_load_project_env()

# Enforce model cache placement on D:\ prior to any ML library import
_DEFAULT_AI_ROOT = r"D:\deepfake-shield-ai"
AI_ENGINE_ROOT = Path(os.getenv("AI_ENGINE_ROOT", _DEFAULT_AI_ROOT))
HF_HOME_PATH = Path(os.getenv("HF_HOME", str(AI_ENGINE_ROOT / "models_cache")))
TORCH_HOME_PATH = Path(os.getenv("TORCH_HOME", str(HF_HOME_PATH / "torch")))

os.environ["HF_HOME"] = str(HF_HOME_PATH)
os.environ["TORCH_HOME"] = str(TORCH_HOME_PATH)
os.environ["TRANSFORMERS_CACHE"] = str(HF_HOME_PATH)


@dataclass(frozen=True)
class Settings:
    """Immutable runtime settings for FastAPI and the MySQL queue worker."""

    db_host: str
    db_port: int
    db_name: str
    db_user: str
    db_pass: str
    storage_root: Path
    uploads_dir: Path
    heatmaps_dir: Path
    hf_home: Path
    fastapi_host: str
    fastapi_port: int
    hmac_secret: str
    hmac_max_skew_seconds: int
    image_model_id: str
    image_genai_model_id: str
    image_human_model_id: str
    audio_model_id: str
    worker_id: str
    worker_poll_seconds: float


def get_settings() -> Settings:
    """Build validated runtime settings from environment variables."""
    storage_root = Path(
        os.getenv("STORAGE_ROOT", str(Path(__file__).resolve().parent.parent / "storage"))
    )
    return Settings(
        db_host=os.getenv("DB_HOST", "127.0.0.1"),
        db_port=int(os.getenv("DB_PORT", "3306")),
        db_name=os.getenv("DB_NAME", "deepfake_shield"),
        db_user=os.getenv("DB_USER", "deepfake_app"),
        db_pass=os.getenv("DB_PASS", ""),
        storage_root=storage_root,
        uploads_dir=storage_root / "uploads",
        heatmaps_dir=storage_root / "heatmaps",
        hf_home=HF_HOME_PATH,
        fastapi_host=os.getenv("FASTAPI_HOST", "127.0.0.1"),
        fastapi_port=int(os.getenv("FASTAPI_PORT", "8000")),
        hmac_secret=os.getenv("INTERNAL_HMAC_SECRET", ""),
        hmac_max_skew_seconds=int(os.getenv("HMAC_MAX_CLOCK_SKEW_SECONDS", "30")),
        image_model_id=os.getenv("IMAGE_DEEPFAKE_MODEL", "dima806/deepfake_vs_real_image_detection"),
        image_genai_model_id=os.getenv("IMAGE_GENAI_MODEL", "Organika/sdxl-detector"),
        image_human_model_id=os.getenv("IMAGE_HUMAN_MODEL", "Ateeqq/ai-vs-human-image-detector"),
        audio_model_id=os.getenv("AUDIO_DEEPFAKE_MODEL", "MelodyMachine/Deepfake-audio-detection-V2"),
        worker_id=os.getenv("WORKER_ID", "worker-win-01"),
        worker_poll_seconds=float(os.getenv("WORKER_POLL_INTERVAL_SECONDS", "2")),
    )
