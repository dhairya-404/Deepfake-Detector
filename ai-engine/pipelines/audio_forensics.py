"""
Audio Voice-Clone Forensics Pipeline:
1. Waveform extraction at 16 kHz mono using Librosa.
2. High-contrast Mel-Spectrogram PNG generation via thread-safe Matplotlib Agg backend.
3. Pre-trained Hugging Face synthetic speech classifier (MelodyMachine/Deepfake-audio-detection-V2).
4. Spectral flatness & MFCC delta temporal stability scoring.
"""

from __future__ import annotations

import time
from dataclasses import dataclass
from pathlib import Path
from typing import Optional

import librosa
import librosa.display
import numpy as np
import torch
from matplotlib.backends.backend_agg import FigureCanvasAgg
from matplotlib.figure import Figure
from transformers import AutoFeatureExtractor, AutoModelForAudioClassification

import config  # noqa: F401
from pipelines.image_forensics import ImageForensicsPipeline


@dataclass(frozen=True)
class AudioForensicsResult:
    """Structured forensic metrics for an analyzed audio clip."""

    verdict: str
    confidence_score: float
    frequency_score: float
    temporal_score: float
    spectrogram_file: Optional[str]
    model_version: str
    processing_time_ms: int


class AudioForensicsPipeline:
    """Lazy-loading audio anti-spoofing and Mel-Spectrogram pipeline."""

    SAMPLE_RATE = 16000
    MAX_DURATION_SEC = 30.0

    def __init__(self, model_id: str, heatmaps_dir: Path) -> None:
        self.model_id = model_id
        self.heatmaps_dir = heatmaps_dir
        self.heatmaps_dir.mkdir(parents=True, exist_ok=True)
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")

        self._extractor: Optional[AutoFeatureExtractor] = None
        self._model: Optional[AutoModelForAudioClassification] = None
        self._fake_class_idx: int = 1

    def _ensure_loaded(self) -> None:
        if self._model is not None and self._extractor is not None:
            return

        self._extractor = AutoFeatureExtractor.from_pretrained(self.model_id)
        self._model = AutoModelForAudioClassification.from_pretrained(self.model_id)
        self._model.to(self.device)
        self._model.eval()
        self._fake_class_idx = self._resolve_fake_label_index(self._model.config.id2label)

    @staticmethod
    def _resolve_fake_label_index(id2label: dict) -> int:
        for idx, label in id2label.items():
            lower = str(label).lower()
            if any(token in lower for token in ("fake", "spoof", "deepfake", "synthetic", "tts", "ai")):
                return int(idx)
        return 1 if len(id2label) > 1 else 0

    def analyze_file(self, audio_path: Path, job_uuid: str) -> AudioForensicsResult:
        """Extract 16 kHz waveform, render Mel-Spectrogram PNG, and score spoof probability."""
        t0 = time.perf_counter()
        self._ensure_loaded()
        assert self._extractor is not None
        assert self._model is not None

        waveform, sr = librosa.load(
            str(audio_path),
            sr=self.SAMPLE_RATE,
            mono=True,
            duration=self.MAX_DURATION_SEC,
        )
        if waveform.size < 1600:
            raise RuntimeError("Audio stream is too short (<0.1s) for forensic classification.")

        spec_filename = f"{job_uuid}_spectrogram.png"
        self._render_mel_spectrogram(waveform, sr, self.heatmaps_dir / spec_filename)

        inputs = self._extractor(
            waveform,
            sampling_rate=self.SAMPLE_RATE,
            return_tensors="pt",
            padding=True,
        )
        inputs = {k: v.to(self.device) for k, v in inputs.items()}

        with torch.no_grad():
            logits = self._model(**inputs).logits
            probs = torch.softmax(logits, dim=-1)
            model_fake_prob = float(probs[0, self._fake_class_idx].item()) * 100.0

        frequency_score = self._compute_spectral_artifact_score(waveform, sr)
        temporal_score = self._compute_temporal_prosody_score(waveform, sr)

        confidence = round(
            min(100.0, max(0.0, 0.75 * model_fake_prob + 0.15 * frequency_score + 0.10 * temporal_score)),
            2,
        )
        verdict = ImageForensicsPipeline.classify_verdict(confidence)
        elapsed_ms = int((time.perf_counter() - t0) * 1000)

        return AudioForensicsResult(
            verdict=verdict,
            confidence_score=confidence,
            frequency_score=round(frequency_score, 2),
            temporal_score=round(temporal_score, 2),
            spectrogram_file=spec_filename,
            model_version=f"{self.model_id} ({self.device.type})",
            processing_time_ms=elapsed_ms,
        )

    @staticmethod
    def _render_mel_spectrogram(waveform: np.ndarray, sr: int, output_path: Path) -> None:
        mel = librosa.feature.melspectrogram(y=waveform, sr=sr, n_mels=128, fmax=8000)
        mel_db = librosa.power_to_db(mel, ref=np.max)

        fig = Figure(figsize=(9, 3.6), dpi=130, facecolor="#0f172a")
        FigureCanvasAgg(fig)
        ax = fig.add_subplot(111)
        ax.set_facecolor("#0f172a")
        img = librosa.display.specshow(
            mel_db,
            x_axis="time",
            y_axis="mel",
            sr=sr,
            fmax=8000,
            cmap="magma",
            ax=ax,
        )
        ax.set_title("Log-Mel Spectrogram (16 kHz Mono)", color="#e2e8f0", fontsize=10)
        ax.tick_params(colors="#94a3b8", labelsize=8)
        ax.xaxis.label.set_color("#94a3b8")
        ax.yaxis.label.set_color("#94a3b8")
        cbar = fig.colorbar(img, ax=ax, format="%+2.0f dB")
        cbar.ax.tick_params(colors="#94a3b8", labelsize=8)
        fig.tight_layout()
        fig.savefig(str(output_path), facecolor="#0f172a")

    @staticmethod
    def _compute_spectral_artifact_score(waveform: np.ndarray, sr: int) -> float:
        flatness = librosa.feature.spectral_flatness(y=waveform)
        rolloff = librosa.feature.spectral_rolloff(y=waveform, sr=sr, roll_percent=0.95)
        mean_flatness = float(np.mean(flatness))
        # Neural vocoders frequently exhibit unnatural flatness or sharp rolloff cutoffs
        flat_component = np.clip(mean_flatness * 350.0, 0.0, 55.0)
        low_rolloff = float(np.mean(rolloff))
        cutoff_component = np.clip((6800.0 - low_rolloff) / 100.0, 0.0, 45.0)
        return float(np.clip(flat_component + cutoff_component, 0.0, 100.0))

    @staticmethod
    def _compute_temporal_prosody_score(waveform: np.ndarray, sr: int) -> float:
        mfcc = librosa.feature.mfcc(y=waveform, sr=sr, n_mfcc=13)
        delta = librosa.feature.delta(mfcc)
        delta_std = float(np.mean(np.std(delta, axis=1)))
        # Overly uniform micro-prosody (very low delta std) often signals TTS synthesis
        uniformity_score = np.clip((2.2 - delta_std) * 45.0, 0.0, 100.0)
        return float(uniformity_score)
