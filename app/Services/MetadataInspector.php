<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Extracts EXIF, XMP, C2PA/JUMBF provenance boxes, and container encoder tags
 * to surface non-neural metadata manipulation indicators.
 */
final class MetadataInspector
{
    /** @var array<int, string> */
    private const SYNTHETIC_SIGNATURES = [
        'midjourney', 'dall-e', 'dalle', 'stable diffusion', 'automatic1111',
        'comfyui', 'adobe firefly', 'runway', 'sora', 'elevenlabs', 'heygen',
        'synthesia', 'faceswap', 'deepfacelab', 'roop', 'photoshop', 'gimp', 'lavf',
        'gemini', 'imagen', 'made with google ai',
    ];

    /** @var array<int, string> */
    private const C2PA_AI_ASSERTIONS = [
        'trainedalgorithmicmedia',
        'compositewithtrainedalgorithmicmedia',
        'algorithmicmedia',
    ];

    /**
     * Inspect an ingested media file and return structured forensic provenance metadata.
     *
     * @param array<string, mixed> $probeInfo
     * @return array<string, mixed>
     */
    public function inspect(string $filePath, string $mediaType, string $mimeType, array $probeInfo = []): array
    {
        $anomalies = [];
        $exifSummary = [];
        $c2paPresent = false;
        $xmpIndicators = [];

        if ($mediaType === 'image') {
            $exifSummary = $this->extractExif($filePath, $mimeType);
            if ($mimeType === 'image/jpeg' && empty($exifSummary['camera_make']) && empty($exifSummary['camera_model'])) {
                $anomalies[] = 'Missing camera Make/Model EXIF metadata (common in synthetic or stripped images).';
            }
        }

        // Scan initial 512 KB and trailing 128 KB for XMP & C2PA/JUMBF provenance markers
        $sample = $this->readBoundarySample($filePath);
        $lowerSample = strtolower($sample);

        $c2paAiAttested = false;
        if (str_contains($lowerSample, 'c2pa') || str_contains($lowerSample, 'jumb')) {
            $c2paPresent = true;
            foreach (self::C2PA_AI_ASSERTIONS as $assertion) {
                if (str_contains($lowerSample, $assertion)) {
                    $c2paAiAttested = true;
                    $anomalies[] = "C2PA Content Credentials explicitly attest AI generation ({$assertion}).";
                    break;
                }
            }
        }

        foreach (self::SYNTHETIC_SIGNATURES as $sig) {
            if (str_contains($lowerSample, $sig)) {
                $xmpIndicators[] = $sig;
            }
        }

        $softwareTag = strtolower((string) ($exifSummary['software'] ?? '') . ' ' . json_encode($probeInfo['tags'] ?? []));
        foreach (self::SYNTHETIC_SIGNATURES as $sig) {
            if (str_contains($softwareTag, $sig) && !in_array($sig, $xmpIndicators, true)) {
                $xmpIndicators[] = $sig;
            }
        }

        if (!empty($xmpIndicators)) {
            $anomalies[] = 'Detected editing/synthetic generator signature(s): ' . implode(', ', $xmpIndicators);
        }

        return [
            'c2pa_box_detected' => $c2paPresent,
            'c2pa_ai_attested' => $c2paAiAttested,
            'exif' => $exifSummary,
            'probe' => $probeInfo,
            'software_signatures' => $xmpIndicators,
            'anomalies' => $anomalies,
            'inspected_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractExif(string $filePath, string $mimeType): array
    {
        if ($mimeType !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return [];
        }

        $raw = @exif_read_data($filePath, 'ANY_TAG', true);
        if (!is_array($raw)) {
            return [];
        }

        $ifd0 = is_array($raw['IFD0'] ?? null) ? $raw['IFD0'] : [];
        $exif = is_array($raw['EXIF'] ?? null) ? $raw['EXIF'] : [];

        return array_filter([
            'camera_make' => isset($ifd0['Make']) ? trim((string) $ifd0['Make']) : null,
            'camera_model' => isset($ifd0['Model']) ? trim((string) $ifd0['Model']) : null,
            'software' => isset($ifd0['Software']) ? trim((string) $ifd0['Software']) : null,
            'datetime_original' => isset($exif['DateTimeOriginal']) ? trim((string) $exif['DateTimeOriginal']) : null,
            'iso' => $exif['ISOSpeedRatings'] ?? null,
        ], static fn ($v): bool => $v !== null && $v !== '');
    }

    private function readBoundarySample(string $filePath): string
    {
        $size = filesize($filePath);
        if ($size === false || $size === 0) {
            return '';
        }

        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            return '';
        }

        $head = fread($fh, min($size, 524288)) ?: '';
        $tail = '';
        if ($size > 524288) {
            fseek($fh, max(0, $size - 131072));
            $tail = fread($fh, 131072) ?: '';
        }
        fclose($fh);

        return $head . "\n" . $tail;
    }
}
