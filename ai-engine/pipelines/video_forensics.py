"""
Video Forensics Pipeline:
1. Keyframe extraction at 1-2 FPS using OpenCV.
2. Per-frame MTCNN face detection and deepfake scoring via ImageForensicsPipeline.
3. Inter-frame temporal flickering / score variance analysis.
4. Persists Grad-CAM++ and 2D FFT artifacts for the highest-anomaly keyframe.
"""

from __future__ import annotations

import time
from dataclasses import dataclass
from pathlib import Path
from typing import List, Optional

import cv2
import numpy as np
from PIL import Image

from pipelines.image_forensics import ImageForensicsPipeline


@dataclass(frozen=True)
class VideoFrameMetric:
    """Single keyframe forensic telemetry record for video_frame_scores."""

    frame_index: int
    timestamp_sec: float
    face_detected: bool
    fake_probability: float
    annotated_frame_file: Optional[str]


@dataclass(frozen=True)
class VideoForensicsResult:
    """Aggregated video deepfake analysis result."""

    verdict: str
    confidence_score: float
    spatial_score: float
    frequency_score: float
    temporal_score: float
    heatmap_file: Optional[str]
    fft_file: Optional[str]
    model_version: str
    processing_time_ms: int
    frame_scores: List[VideoFrameMetric]


class VideoForensicsPipeline:
    """Samples keyframes across video duration and evaluates spatial + temporal consistency."""

    def __init__(self, image_pipeline: ImageForensicsPipeline, target_sample_fps: float = 1.5, max_frames: int = 30) -> None:
        self.image_pipeline = image_pipeline
        self.target_sample_fps = max(1.0, min(target_sample_fps, 2.0))
        self.max_frames = max_frames

    def analyze_file(self, video_path: Path, job_uuid: str) -> VideoForensicsResult:
        """Sample keyframes from video_path, score each frame, and compute temporal variance."""
        t0 = time.perf_counter()
        cap = cv2.VideoCapture(str(video_path))
        if not cap.isOpened():
            raise RuntimeError(f"Unable to open video container: {video_path.name}")

        try:
            native_fps = float(cap.get(cv2.CAP_PROP_FPS) or 0.0)
            if native_fps <= 0.1 or native_fps > 240.0:
                native_fps = 25.0

            total_frames = int(cap.get(cv2.CAP_PROP_FRAME_COUNT) or 0)
            stride = max(1, int(round(native_fps / self.target_sample_fps)))

            if total_frames > 0:
                estimated_samples = total_frames // stride
                if estimated_samples > self.max_frames:
                    stride = max(1, total_frames // self.max_frames)

            frame_metrics: List[VideoFrameMetric] = []
            spatial_scores: List[float] = []
            freq_scores: List[float] = []

            peak_score = -1.0
            peak_crop: Optional[Image.Image] = None
            peak_tensor = None

            frame_idx = 0
            while len(frame_metrics) < self.max_frames:
                ret, bgr_frame = cap.read()
                if not ret:
                    break

                if frame_idx % stride == 0:
                    rgb_frame = cv2.cvtColor(bgr_frame, cv2.COLOR_BGR2RGB)
                    pil_frame = Image.fromarray(rgb_frame)
                    timestamp_sec = round(frame_idx / native_fps, 3)

                    sp_score, fr_score, face_det, crop_img, input_tensor = (
                        self.image_pipeline.score_frame_pil(pil_frame)
                    )

                    frame_metrics.append(
                        VideoFrameMetric(
                            frame_index=frame_idx,
                            timestamp_sec=timestamp_sec,
                            face_detected=face_det,
                            fake_probability=round(sp_score, 2),
                            annotated_frame_file=None,
                        )
                    )
                    spatial_scores.append(sp_score)
                    freq_scores.append(fr_score)

                    if sp_score > peak_score:
                        peak_score = sp_score
                        peak_crop = crop_img
                        peak_tensor = input_tensor

                frame_idx += 1
        finally:
            cap.release()

        if not frame_metrics or peak_crop is None or peak_tensor is None:
            raise RuntimeError("No decodable video keyframes extracted from media.")

        heatmap_file, fft_file, _ = self.image_pipeline.save_explainability_artifacts(
            job_uuid, peak_crop, peak_tensor
        )

        scores_arr = np.asarray(spatial_scores, dtype=np.float32)
        # Top-quartile mean prevents short spliced deepfakes from being diluted by real frames
        top_k = max(1, len(scores_arr) // 3)
        top_spatial = float(np.mean(np.sort(scores_arr)[-top_k:]))
        mean_freq = float(np.mean(freq_scores))
        temporal_score = self._compute_temporal_flicker_score(scores_arr)

        confidence = round(
            min(100.0, max(0.0, 0.65 * top_spatial + 0.15 * mean_freq + 0.20 * temporal_score)),
            2,
        )
        verdict = ImageForensicsPipeline.classify_verdict(confidence)
        elapsed_ms = int((time.perf_counter() - t0) * 1000)

        return VideoForensicsResult(
            verdict=verdict,
            confidence_score=confidence,
            spatial_score=round(top_spatial, 2),
            frequency_score=round(mean_freq, 2),
            temporal_score=round(temporal_score, 2),
            heatmap_file=heatmap_file,
            fft_file=fft_file,
            model_version=f"{self.image_pipeline.model_id} + TemporalFlicker ({self.image_pipeline.device.type})",
            processing_time_ms=elapsed_ms,
            frame_scores=frame_metrics,
        )

    @staticmethod
    def _compute_temporal_flicker_score(scores: np.ndarray) -> float:
        """Quantify inter-frame flickering via standard deviation and max consecutive frame delta."""
        if len(scores) < 2:
            return float(scores[0]) * 0.5 if len(scores) == 1 else 0.0

        std_val = float(np.std(scores))
        max_jump = float(np.max(np.abs(np.diff(scores))))
        # High flickering or sustained high synthetic probability raises temporal score
        flicker_component = np.clip(std_val * 2.2 + max_jump * 0.65, 0.0, 100.0)
        sustained_component = float(np.mean(scores)) * 0.45
        return float(np.clip(max(flicker_component, sustained_component), 0.0, 100.0))
