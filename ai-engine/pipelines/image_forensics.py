"""
Image Forensics Pipeline (3-Model Consensus + Multi-Region):
1. MTCNN face detection (tight face crop + full-frame evaluation).
2. Three-model Vision Transformer / Swin ensemble:
   - Organika/sdxl-detector (diffusion & AI-generated scene detector)
   - Ateeqq/ai-vs-human-image-detector (AI vs authentic human photography)
   - dima806/deepfake_vs_real_image_detection (face-swap specialist)
   Requires multi-model consensus to prevent single-model false positives on real photos,
   while catching AI-generated backgrounds/scenes around real faces.
3. Calibrated 2D FFT log-magnitude frequency spectrum analysis & PNG visualization.
4. Grad-CAM++ spatial activation heatmap overlay at the original aspect ratio.
"""

from __future__ import annotations

import math
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Dict, List, Optional, Tuple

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


class _ClassifierSlot:
    """Lazy-loaded Hugging Face image classification model + processor."""

    def __init__(self, model_id: str, device: torch.device) -> None:
        self.model_id = model_id
        self.device = device
        self.processor: Optional[AutoImageProcessor] = None
        self.model: Optional[AutoModelForImageClassification] = None
        self.fake_idx: int = 1

    def ensure_loaded(self) -> None:
        if self.model is not None and self.processor is not None:
            return
        self.processor = AutoImageProcessor.from_pretrained(self.model_id)
        self.model = AutoModelForImageClassification.from_pretrained(self.model_id)
        self.model.to(self.device)
        self.model.eval()
        self.fake_idx = self._resolve_fake_label_index(self._normalize_labels(self.model.config.id2label))

    @staticmethod
    def _normalize_labels(raw: dict) -> Dict[int, str]:
        return {int(k): str(v) for k, v in raw.items()}

    @staticmethod
    def _resolve_fake_label_index(id2label: Dict[int, str]) -> int:
        for idx, label in id2label.items():
            lower = label.lower()
            if any(token in lower for token in ("fake", "deepfake", "spoof", "artificial", "synthetic", "generated")) or lower == "ai":
                return idx
        return 1 if len(id2label) > 1 else 0

    def score_pil(self, rgb_img: Image.Image) -> Tuple[float, torch.Tensor]:
        self.ensure_loaded()
        assert self.processor is not None and self.model is not None
        encoded = self.processor(images=rgb_img, return_tensors="pt")
        pixel_values = encoded["pixel_values"].to(self.device)
        with torch.no_grad():
            logits = self.model(pixel_values=pixel_values).logits
            probs = torch.softmax(logits, dim=-1)
            fake_prob = float(probs[0, self.fake_idx].item()) * 100.0
        return fake_prob, pixel_values


class ImageForensicsPipeline:
    """Consensus multi-region image deepfake & AI-generated scene detector."""

    def __init__(
        self,
        model_id: str,
        heatmaps_dir: Path,
        genai_model_id: str = "Organika/sdxl-detector",
        human_model_id: str = "Ateeqq/ai-vs-human-image-detector",
    ) -> None:
        self.model_id = model_id
        self.genai_model_id = genai_model_id
        self.human_model_id = human_model_id
        self.heatmaps_dir = heatmaps_dir
        self.heatmaps_dir.mkdir(parents=True, exist_ok=True)
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")

        self._mtcnn: Optional[MTCNN] = None
        self._face_slot = _ClassifierSlot(model_id, self.device)
        self._genai_slot = _ClassifierSlot(genai_model_id, self.device)
        self._human_slot = _ClassifierSlot(human_model_id, self.device)

    def _ensure_mtcnn(self) -> MTCNN:
        if self._mtcnn is None:
            self._mtcnn = MTCNN(keep_all=True, device=self.device, select_largest=False)
        return self._mtcnn

    @staticmethod
    def _fuse_region_scores(org_score: float, ate_score: float, dim_score: float, is_full_frame: bool) -> float:
        """
        Require multi-model agreement for high fake confidence so a single noisy
        classifier cannot falsely flag authentic photos.
        """
        ordered = sorted([org_score, ate_score, dim_score], reverse=True)
        s1, s2, _ = ordered[0], ordered[1], ordered[2]

        if s2 >= 70.0:
            return 0.65 * s1 + 0.35 * s2
        if is_full_frame and org_score >= 90.0:
            return 0.75 * org_score + 0.25 * max(ate_score, dim_score)
        return 0.40 * org_score + 0.30 * ate_score + 0.30 * dim_score

    def analyze_file(self, image_path: Path, job_uuid: str) -> ImageForensicsResult:
        """Score full frame and tight face crop with 3-model consensus fusion."""
        t0 = time.perf_counter()
        with Image.open(image_path) as img:
            rgb_img = img.convert("RGB")

        face_crop, face_detected, face_count = self._detect_primary_face(rgb_img)

        org_full, _ = self._genai_slot.score_pil(rgb_img)
        ate_full, ate_full_tensor = self._human_slot.score_pil(rgb_img)
        dim_full, dim_full_tensor = self._face_slot.score_pil(rgb_img)
        full_score = self._fuse_region_scores(org_full, ate_full, dim_full, is_full_frame=True)

        face_score = full_score
        dim_face = dim_full
        dim_face_tensor = dim_full_tensor
        if face_detected:
            org_face, _ = self._genai_slot.score_pil(face_crop)
            ate_face, _ = self._human_slot.score_pil(face_crop)
            dim_face, dim_face_tensor = self._face_slot.score_pil(face_crop)
            face_score = self._fuse_region_scores(org_face, ate_face, dim_face, is_full_frame=False)

        spatial_score = max(full_score, face_score)

        fft_filename = f"{job_uuid}_fft.png"
        frequency_score = self._generate_2d_fft(rgb_img, self.heatmaps_dir / fft_filename)

        # Render Grad-CAM++ at exact original aspect ratio using ViT spatial activation
        heatmap_filename = f"{job_uuid}_heatmap.png"
        if face_detected and dim_face >= 70.0 and face_score >= full_score:
            self._generate_gradcam_overlay(
                self._face_slot, face_crop, dim_face_tensor, self.heatmaps_dir / heatmap_filename, resize_to=rgb_img.size
            )
        elif ate_full >= dim_full:
            self._generate_gradcam_overlay(
                self._human_slot, rgb_img, ate_full_tensor, self.heatmaps_dir / heatmap_filename
            )
        else:
            self._generate_gradcam_overlay(
                self._face_slot, rgb_img, dim_full_tensor, self.heatmaps_dir / heatmap_filename
            )

        confidence = round(min(100.0, max(0.0, 0.85 * spatial_score + 0.15 * frequency_score)), 2)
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
            model_version=f"{self.genai_model_id} + {self.human_model_id} + {self.model_id} ({self.device.type})",
            processing_time_ms=elapsed_ms,
        )

    def score_frame_pil(self, rgb_img: Image.Image) -> Tuple[float, float, bool, Image.Image, torch.Tensor]:
        """Score an in-memory video keyframe using consensus fusion."""
        face_crop, face_detected, _ = self._detect_primary_face(rgb_img)

        org_full, _ = self._genai_slot.score_pil(rgb_img)
        ate_full, _ = self._human_slot.score_pil(rgb_img)
        dim_full, dim_tensor = self._face_slot.score_pil(rgb_img)
        full_score = self._fuse_region_scores(org_full, ate_full, dim_full, is_full_frame=True)

        face_score = full_score
        if face_detected:
            org_face, _ = self._genai_slot.score_pil(face_crop)
            ate_face, _ = self._human_slot.score_pil(face_crop)
            dim_face, _ = self._face_slot.score_pil(face_crop)
            face_score = self._fuse_region_scores(org_face, ate_face, dim_face, is_full_frame=False)

        spatial_score = max(full_score, face_score)
        freq_score = self._compute_fft_score_only(rgb_img)
        return spatial_score, freq_score, face_detected, rgb_img, dim_tensor

    def save_explainability_artifacts(
        self, job_uuid: str, frame_img: Image.Image, input_tensor: torch.Tensor
    ) -> Tuple[str, str, float]:
        """Persist Grad-CAM++ overlay and 2D FFT PNGs for a chosen video keyframe."""
        fft_filename = f"{job_uuid}_fft.png"
        heatmap_filename = f"{job_uuid}_heatmap.png"
        freq_score = self._generate_2d_fft(frame_img, self.heatmaps_dir / fft_filename)
        self._generate_gradcam_overlay(
            self._face_slot, frame_img, input_tensor, self.heatmaps_dir / heatmap_filename
        )
        return heatmap_filename, fft_filename, freq_score

    @staticmethod
    def classify_verdict(confidence: float) -> str:
        if confidence >= 70.0:
            return "FAKE"
        if confidence >= 40.0:
            return "SUSPICIOUS"
        return "REAL"

    def _detect_primary_face(self, rgb_img: Image.Image) -> Tuple[Image.Image, bool, int]:
        mtcnn = self._ensure_mtcnn()
        try:
            boxes, probs = mtcnn.detect(rgb_img)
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

        img_w, img_h = rgb_img.size
        crop_box = (
            max(0, int(x1)),
            max(0, int(y1)),
            min(img_w, int(x2)),
            min(img_h, int(y2)),
        )

        if crop_box[2] - crop_box[0] < 16 or crop_box[3] - crop_box[1] < 16:
            return rgb_img, False, 0

        return rgb_img.crop(crop_box), True, len(valid_indices)

    def _compute_fft_magnitude(self, rgb_img: Image.Image) -> Tuple[np.ndarray, float]:
        gray = np.asarray(rgb_img.convert("L").resize((256, 256)), dtype=np.float32)
        fshift = np.fft.fftshift(np.fft.fft2(gray))
        magnitude = np.log1p(np.abs(fshift))

        cy, cx = 128, 128
        yy, xx = np.ogrid[:256, :256]
        radius = np.sqrt((yy - cy) ** 2 + (xx - cx) ** 2)
        high_band = magnitude[radius >= 48.0]
        low_band = magnitude[(radius >= 4.0) & (radius < 48.0)]

        high_mean = float(np.mean(high_band)) if high_band.size else 0.0
        low_mean = float(np.mean(low_band)) if low_band.size else 1.0
        high_peak_ratio = float(np.percentile(high_band, 99.5) / max(high_mean, 1e-5)) if high_band.size else 1.0

        # Calibrated against log1p radial ratio baseline (~0.75-0.86 on natural/recompressed photos)
        ratio_component = np.clip((high_mean / max(low_mean, 1e-5) - 0.78) * 280.0, 0.0, 55.0)
        spike_component = np.clip((high_peak_ratio - 1.32) * 180.0, 0.0, 45.0)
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
        self,
        slot: _ClassifierSlot,
        base_img: Image.Image,
        input_tensor: torch.Tensor,
        output_path: Path,
        resize_to: Optional[Tuple[int, int]] = None,
    ) -> None:
        slot.ensure_loaded()
        assert slot.model is not None

        target_w, target_h = resize_to if resize_to is not None else base_img.size
        target_layer = self._resolve_cam_target_layer(slot.model)
        cam_map: Optional[np.ndarray] = None

        if target_layer is not None:
            try:
                wrapper = _VitLogitsWrapper(slot.model)
                is_vit = hasattr(slot.model, "vit")
                cam = GradCAMPlusPlus(
                    model=wrapper,
                    target_layers=[target_layer],
                    reshape_transform=_vit_reshape_transform if is_vit else None,
                )
                targets = [ClassifierOutputTarget(slot.fake_idx)]
                grayscale_cam = cam(input_tensor=input_tensor, targets=targets)
                cam_map = grayscale_cam[0]
            except Exception:
                cam_map = None

        if cam_map is None:
            cam_map = self._fallback_gradient_saliency(slot, input_tensor)

        render_img = base_img.resize((target_w, target_h), Image.Resampling.BICUBIC) if base_img.size != (target_w, target_h) else base_img
        cam_resized = cv2.resize(np.clip(cam_map, 0.0, 1.0), (target_w, target_h), interpolation=cv2.INTER_CUBIC)
        base_rgb = np.asarray(render_img, dtype=np.float32) / 255.0
        visualization = show_cam_on_image(base_rgb, np.clip(cam_resized, 0.0, 1.0), use_rgb=True)
        bgr = cv2.cvtColor(visualization, cv2.COLOR_RGB2BGR)
        cv2.imwrite(str(output_path), bgr)

    @staticmethod
    def _resolve_cam_target_layer(model: torch.nn.Module) -> Optional[torch.nn.Module]:
        if hasattr(model, "vit") and hasattr(model.vit, "encoder"):
            layers = model.vit.encoder.layer
            if len(layers) > 0:
                return layers[-1].layernorm_before
        for module in reversed(list(model.modules())):
            if isinstance(module, torch.nn.Conv2d):
                return module
        return None

    @staticmethod
    def _fallback_gradient_saliency(slot: _ClassifierSlot, input_tensor: torch.Tensor) -> np.ndarray:
        assert slot.model is not None
        grad_in = input_tensor.clone().detach().requires_grad_(True)
        logits = slot.model(pixel_values=grad_in).logits
        score = logits[0, slot.fake_idx]
        slot.model.zero_grad()
        score.backward()
        assert grad_in.grad is not None
        saliency = grad_in.grad.data.abs().max(dim=1)[0][0].cpu().numpy()
        saliency = cv2.GaussianBlur(saliency, (15, 15), 0)
        max_val = float(np.max(saliency))
        return saliency / max_val if max_val > 1e-8 else np.zeros_like(saliency)
