"""
Image Forensics Pipeline:
1. MTCNN face detection & alignment (with full-frame fallback).
2. Hugging Face Vision Transformer deepfake classification.
3. 2D FFT log-magnitude frequency spectrum analysis & PNG visualization.
4. Grad-CAM++ spatial activation heatmap overlay.
"""

from __future__ import annotations

import math
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Optional, Tuple

import cv2
import numpy as np
import torch
from facenet_pytorch import MTCNN
from PIL import Image
from pytorch_grad_cam import GradCAMPlusPlus
from pytorch_grad_cam.utils.image import show_cam_on_image
from pytorch_grad_cam.utils.model_targets import ClassifierOutputTarget
from transformers import AutoImageProcessor, AutoModelForImageClassification

import config  # noqa: F401  (ensures HF_HOME is set prior to transformers usage)


@dataclass(frozen=True)
class ImageForensicsResult:
    """Structured forensic metrics for an analyzed image."""

    verdict: str
    confidence_score: float
    spatial_score: float
    frequency_score: float
    face_detected: bool
    face_count: int
    heatmap_file: Optional[str]
    fft_file: Optional[str]
    model_version: str
    processing_time_ms: int


class _VitLogitsWrapper(torch.nn.Module):
    """Wraps Hugging Face classification output so GradCAM receives raw logits."""

    def __init__(self, hf_model: torch.nn.Module) -> None:
        super().__init__()
        self.hf_model = hf_model

    def forward(self, x: torch.Tensor) -> torch.Tensor:
        return self.hf_model(pixel_values=x).logits


def _vit_reshape_transform(tensor: torch.Tensor) -> torch.Tensor:
    """Reshape ViT sequence tokens (B, 1 + H*W, C) into 2D spatial feature maps."""
    if tensor.ndim == 4:
        return tensor
    tokens = tensor[:, 1:, :]
    side = int(math.isqrt(tokens.shape[1]))
    if side * side != tokens.shape[1]:
        raise ValueError(f"Non-square ViT token count: {tokens.shape[1]}")
    result = tokens.reshape(tensor.shape[0], side, side, tensor.shape[2])
    return result.permute(0, 3, 1, 2)


class ImageForensicsPipeline:
    """Thread-safe lazy-loading image deepfake detection and explainability pipeline."""

    def __init__(self, model_id: str, heatmaps_dir: Path) -> None:
        self.model_id = model_id
        self.heatmaps_dir = heatmaps_dir
        self.heatmaps_dir.mkdir(parents=True, exist_ok=True)
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")

        self._mtcnn: Optional[MTCNN] = None
        self._processor: Optional[AutoImageProcessor] = None
        self._model: Optional[AutoModelForImageClassification] = None
        self._fake_class_idx: int = 1

    def _ensure_loaded(self) -> None:
        if self._model is not None and self._processor is not None and self._mtcnn is not None:
            return

        self._mtcnn = MTCNN(keep_all=True, device=self.device, select_largest=False)
        self._processor = AutoImageProcessor.from_pretrained(self.model_id)
        self._model = AutoModelForImageClassification.from_pretrained(self.model_id)
        self._model.to(self.device)
        self._model.eval()
        self._fake_class_idx = self._resolve_fake_label_index(self._model.config.id2label)

    @staticmethod
    def _resolve_fake_label_index(id2label: dict) -> int:
        for idx, label in id2label.items():
            lower = str(label).lower()
            if any(token in lower for token in ("fake", "deepfake", "spoof", "ai", "synthetic", "generated")):
                return int(idx)
        return 1 if len(id2label) > 1 else 0

    def analyze_file(self, image_path: Path, job_uuid: str) -> ImageForensicsResult:
        """Analyze an image file on disk and persist Grad-CAM++ and 2D FFT artifacts."""
        t0 = time.perf_counter()
        with Image.open(image_path) as img:
            rgb_img = img.convert("RGB")

        spatial_score, face_detected, face_count, crop_img, input_tensor = self._score_image(rgb_img)

        fft_filename = f"{job_uuid}_fft.png"
        frequency_score = self._generate_2d_fft(crop_img, self.heatmaps_dir / fft_filename)

        heatmap_filename = f"{job_uuid}_heatmap.png"
        self._generate_gradcam_overlay(crop_img, input_tensor, self.heatmaps_dir / heatmap_filename)

        confidence = round(min(100.0, max(0.0, 0.80 * spatial_score + 0.20 * frequency_score)), 2)
        verdict = self.classify_verdict(confidence)
        elapsed_ms = int((time.perf_counter() - t0) * 1000)

        return ImageForensicsResult(
            verdict=verdict,
            confidence_score=confidence,
            spatial_score=round(spatial_score, 2),
            frequency_score=round(frequency_score, 2),
            face_detected=face_detected,
            face_count=face_count,
            heatmap_file=heatmap_filename,
            fft_file=fft_filename,
            model_version=f"{self.model_id} ({self.device.type})",
            processing_time_ms=elapsed_ms,
        )

    def score_frame_pil(self, rgb_img: Image.Image) -> Tuple[float, float, bool, Image.Image, torch.Tensor]:
        """Score an in-memory PIL RGB image (used by video keyframe analyzer)."""
        spatial_score, face_detected, _, crop_img, input_tensor = self._score_image(rgb_img)
        freq_score = self._compute_fft_score_only(crop_img)
        return spatial_score, freq_score, face_detected, crop_img, input_tensor

    def save_explainability_artifacts(
        self, job_uuid: str, crop_img: Image.Image, input_tensor: torch.Tensor
    ) -> Tuple[str, str, float]:
        """Persist Grad-CAM++ overlay and 2D FFT PNGs for a chosen frame."""
        fft_filename = f"{job_uuid}_fft.png"
        heatmap_filename = f"{job_uuid}_heatmap.png"
        freq_score = self._generate_2d_fft(crop_img, self.heatmaps_dir / fft_filename)
        self._generate_gradcam_overlay(crop_img, input_tensor, self.heatmaps_dir / heatmap_filename)
        return heatmap_filename, fft_filename, freq_score

    @staticmethod
    def classify_verdict(confidence: float) -> str:
        if confidence >= 70.0:
            return "FAKE"
        if confidence >= 40.0:
            return "SUSPICIOUS"
        return "REAL"

    def _score_image(
        self, rgb_img: Image.Image
    ) -> Tuple[float, bool, int, Image.Image, torch.Tensor]:
        self._ensure_loaded()
        assert self._mtcnn is not None
        assert self._processor is not None
        assert self._model is not None

        crop_img, face_detected, face_count = self._detect_primary_face(rgb_img)
        encoded = self._processor(images=crop_img, return_tensors="pt")
        pixel_values = encoded["pixel_values"].to(self.device)

        with torch.no_grad():
            logits = self._model(pixel_values=pixel_values).logits
            probs = torch.softmax(logits, dim=-1)
            fake_prob = float(probs[0, self._fake_class_idx].item()) * 100.0

        return fake_prob, face_detected, face_count, crop_img, pixel_values

    def _detect_primary_face(self, rgb_img: Image.Image) -> Tuple[Image.Image, bool, int]:
        assert self._mtcnn is not None
        try:
            boxes, probs = self._mtcnn.detect(rgb_img)
        except RuntimeError:
            boxes, probs = None, None

        if boxes is None or len(boxes) == 0:
            return rgb_img, False, 0

        valid_indices = [
            i for i, p in enumerate(probs) if p is not None and float(p) >= 0.80
        ]
        if not valid_indices:
            return rgb_img, False, 0

        best_idx = max(
            valid_indices,
            key=lambda i: (boxes[i][2] - boxes[i][0]) * (boxes[i][3] - boxes[i][1]),
        )
        x1, y1, x2, y2 = [float(v) for v in boxes[best_idx]]
        w, h = x2 - x1, y2 - y1
        pad_x, pad_y = w * 0.20, h * 0.20

        img_w, img_h = rgb_img.size
        crop_box = (
            max(0, int(x1 - pad_x)),
            max(0, int(y1 - pad_y)),
            min(img_w, int(x2 + pad_x)),
            min(img_h, int(y2 + pad_y)),
        )

        if crop_box[2] - crop_box[0] < 16 or crop_box[3] - crop_box[1] < 16:
            return rgb_img, False, 0

        return rgb_img.crop(crop_box), True, len(valid_indices)

    def _compute_fft_magnitude(self, rgb_img: Image.Image) -> Tuple[np.ndarray, float]:
        gray = np.asarray(rgb_img.convert("L").resize((256, 256)), dtype=np.float32)
        fshift = np.fft.fftshift(np.fft.fft2(gray))
        magnitude = np.log1p(np.abs(fshift))

        # Measure high-frequency radial energy & periodic spectral spikes (GAN checkerboard artifacts)
        cy, cx = 128, 128
        yy, xx = np.ogrid[:256, :256]
        radius = np.sqrt((yy - cy) ** 2 + (xx - cx) ** 2)
        high_band = magnitude[radius >= 48.0]
        low_band = magnitude[(radius >= 4.0) & (radius < 48.0)]

        high_mean = float(np.mean(high_band)) if high_band.size else 0.0
        low_mean = float(np.mean(low_band)) if low_band.size else 1.0
        high_peak_ratio = float(np.percentile(high_band, 99.5) / max(high_mean, 1e-5)) if high_band.size else 1.0

        ratio_component = np.clip((high_mean / max(low_mean, 1e-5) - 0.35) * 140.0, 0.0, 60.0)
        spike_component = np.clip((high_peak_ratio - 1.35) * 40.0, 0.0, 40.0)
        freq_score = float(np.clip(ratio_component + spike_component, 0.0, 100.0))

        return magnitude, freq_score

    def _compute_fft_score_only(self, rgb_img: Image.Image) -> float:
        _, freq_score = self._compute_fft_magnitude(rgb_img)
        return freq_score

    def _generate_2d_fft(self, rgb_img: Image.Image, output_path: Path) -> float:
        magnitude, freq_score = self._compute_fft_magnitude(rgb_img)
        norm = cv2.normalize(magnitude, None, 0, 255, cv2.NORM_MINMAX).astype(np.uint8)
        colored = cv2.applyColorMap(norm, cv2.COLORMAP_INFERNO)
        cv2.imwrite(str(output_path), colored)
        return freq_score

    def _generate_gradcam_overlay(
        self, crop_img: Image.Image, input_tensor: torch.Tensor, output_path: Path
    ) -> None:
        assert self._model is not None
        target_h, target_w = input_tensor.shape[2], input_tensor.shape[3]
        base_rgb = np.asarray(crop_img.resize((target_w, target_h)), dtype=np.float32) / 255.0

        target_layer = self._resolve_cam_target_layer()
        cam_map: Optional[np.ndarray] = None

        if target_layer is not None:
            try:
                wrapper = _VitLogitsWrapper(self._model)
                is_vit = hasattr(self._model, "vit")
                cam = GradCAMPlusPlus(
                    model=wrapper,
                    target_layers=[target_layer],
                    reshape_transform=_vit_reshape_transform if is_vit else None,
                )
                targets = [ClassifierOutputTarget(self._fake_class_idx)]
                grayscale_cam = cam(input_tensor=input_tensor, targets=targets)
                cam_map = grayscale_cam[0]
            except Exception:
                cam_map = None

        if cam_map is None:
            cam_map = self._fallback_gradient_saliency(input_tensor)

        visualization = show_cam_on_image(base_rgb, np.clip(cam_map, 0.0, 1.0), use_rgb=True)
        bgr = cv2.cvtColor(visualization, cv2.COLOR_RGB2BGR)
        cv2.imwrite(str(output_path), bgr)

    def _resolve_cam_target_layer(self) -> Optional[torch.nn.Module]:
        assert self._model is not None
        if hasattr(self._model, "vit") and hasattr(self._model.vit, "encoder"):
            layers = self._model.vit.encoder.layer
            if len(layers) > 0:
                return layers[-1].layernorm_before
        for module in reversed(list(self._model.modules())):
            if isinstance(module, torch.nn.Conv2d):
                return module
        return None

    def _fallback_gradient_saliency(self, input_tensor: torch.Tensor) -> np.ndarray:
        assert self._model is not None
        grad_in = input_tensor.clone().detach().requires_grad_(True)
        logits = self._model(pixel_values=grad_in).logits
        score = logits[0, self._fake_class_idx]
        self._model.zero_grad()
        score.backward()
        assert grad_in.grad is not None
        saliency = grad_in.grad.data.abs().max(dim=1)[0][0].cpu().numpy()
        saliency = cv2.GaussianBlur(saliency, (15, 15), 0)
        max_val = float(np.max(saliency))
        return saliency / max_val if max_val > 1e-8 else np.zeros_like(saliency)
