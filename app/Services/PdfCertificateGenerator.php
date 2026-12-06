<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Dependency-free PDF 1.4 Forensic Chain-of-Custody Certificate Generator.
 * Produces valid multi-object PDF documents with Helvetica / Courier typography
 * without requiring external Composer packages.
 */
final class PdfCertificateGenerator
{
    /** @var array<int, string> */
    private array $commands = [];

    /**
     * Render a structured forensic certificate PDF for a completed scan job.
     *
     * @param array<string, mixed> $job
     * @param array<int, array<string, mixed>> $frameScores
     */
    public function generate(array $job, array $frameScores = []): string
    {
        $this->commands = [];
        $pages = [];

        $y = 770.0;
        $this->drawHeader($job, $y);
        $y = 650.0;

        $this->drawSectionTitle('1. Chain-of-Custody & Ingestion Telemetry', $y);
        $y -= 18;
        $this->drawKeyValue('Job UUID:', (string) ($job['job_uuid'] ?? ''), $y);
        $y -= 15;
        $this->drawKeyValue('Original Filename:', (string) ($job['original_filename_sanitized'] ?? ''), $y);
        $y -= 15;
        $this->drawKeyValue('Media Type / MIME:', strtoupper((string) ($job['media_type'] ?? '')) . ' (' . (string) ($job['mime_type'] ?? '') . ')', $y);
        $y -= 15;
        $this->drawKeyValue('File Size:', number_format((int) ($job['file_size_bytes'] ?? 0)) . ' bytes', $y);
        $y -= 15;
        $this->drawKeyValue('SHA-256 Digest:', (string) ($job['file_hash_sha256'] ?? ''), $y, true);
        $y -= 15;
        $this->drawKeyValue('Submitted By:', (string) ($job['owner_name'] ?? 'Analyst'), $y);
        $y -= 15;
        $this->drawKeyValue('Ingested (UTC):', (string) ($job['created_at'] ?? ''), $y);
        $y -= 15;
        $this->drawKeyValue('Completed (UTC):', (string) ($job['completed_at'] ?? ''), $y);
        $y -= 28;

        $this->drawSectionTitle('2. Multi-Modal AI Forensic Verdict', $y);
        $y -= 18;
        $verdict = (string) ($job['verdict'] ?? 'UNKNOWN');
        $confidence = $job['confidence_score'] !== null ? number_format((float) $job['confidence_score'], 2) . '%' : 'N/A';
        $this->drawKeyValue('Final Verdict:', $verdict . ' (Synthetic Probability: ' . $confidence . ')', $y);
        $y -= 15;
        $this->drawKeyValue('Spatial ViT Score:', $this->fmtScore($job['spatial_score'] ?? null), $y);
        $y -= 15;
        $this->drawKeyValue('2D FFT Frequency Score:', $this->fmtScore($job['frequency_score'] ?? null), $y);
        $y -= 15;
        $this->drawKeyValue('Temporal / Audio Score:', $this->fmtScore($job['temporal_score'] ?? null), $y);
        $y -= 15;
        $this->drawKeyValue('Inference Engine:', (string) ($job['model_version'] ?? 'N/A'), $y);
        $y -= 15;
        $this->drawKeyValue('Processing Latency:', ((int) ($job['processing_time_ms'] ?? 0)) . ' ms', $y);
        $y -= 15;
        $this->drawKeyValue('Analyst Review Flag:', strtoupper((string) ($job['analyst_flag'] ?? 'none')), $y);
        $y -= 28;

        $meta = json_decode((string) ($job['metadata_analysis'] ?? '{}'), true);
        $anomalies = is_array($meta['anomalies'] ?? null) ? $meta['anomalies'] : [];
        $this->drawSectionTitle('3. Provenance & Metadata Anomalies', $y);
        $y -= 18;
        if (empty($anomalies)) {
            $this->drawTextLine(48, $y, 'F1', 9.5, 'No explicit EXIF/XMP/container manipulation signatures detected.', [0.20, 0.25, 0.33]);
            $y -= 14;
        } else {
            foreach (array_slice($anomalies, 0, 5) as $anomaly) {
                $this->drawTextLine(48, $y, 'F1', 9.0, '- ' . substr((string) $anomaly, 0, 92), [0.45, 0.12, 0.12]);
                $y -= 14;
            }
        }

        if (!empty($frameScores) && $y > 140) {
            $y -= 14;
            $this->drawSectionTitle('4. Video Keyframe Anomaly Sample (First 10 Keyframes)', $y);
            $y -= 16;
            $this->drawTextLine(48, $y, 'F2', 8.5, 'FRAME      TIMESTAMP(s)     FACE_DETECTED     FAKE_PROBABILITY', [0.15, 0.20, 0.28]);
            $y -= 12;
            foreach (array_slice($frameScores, 0, 10) as $frame) {
                if ($y < 75) {
                    break;
                }
                $line = sprintf(
                    '%-10s %-16s %-17s %s%%',
                    '#' . (int) $frame['frame_index'],
                    number_format((float) $frame['timestamp_sec'], 2),
                    ((int) $frame['face_detected'] === 1 ? 'YES' : 'NO'),
                    number_format((float) $frame['fake_probability'], 2)
                );
                $this->drawTextLine(48, $y, 'F2', 8.5, $line, [0.18, 0.22, 0.30]);
                $y -= 12;
            }
        }

        $this->drawFooter((string) ($job['job_uuid'] ?? ''), (string) ($job['file_hash_sha256'] ?? ''));
        $pages[] = implode("\n", $this->commands);

        return $this->assemblePdfDocument($pages);
    }

    /**
     * @param array<string, mixed> $job
     */
    private function drawHeader(array $job, float $topY): void
    {
        // Dark-slate header banner
        $this->commands[] = '0.06 0.09 0.16 rg';
        $this->commands[] = '36 690 540 76 re f';
        $this->drawTextLine(50, 742, 'F3', 16, 'DEEPFAKE SHIELD — FORENSIC VERIFICATION CERTIFICATE', [0.22, 0.74, 0.97]);
        $this->drawTextLine(50, 722, 'F1', 9.5, 'Enterprise Multi-Modal Digital Media Forensics & Chain-of-Custody Attestation', [0.85, 0.89, 0.95]);
        $this->drawTextLine(50, 704, 'F2', 8.5, 'Certificate Generated (UTC): ' . gmdate('Y-m-d H:i:s') . ' | Status: ' . strtoupper((string) ($job['status'] ?? '')), [0.65, 0.73, 0.84]);
    }

    private function drawSectionTitle(string $title, float $y): void
    {
        $this->commands[] = '0.92 0.95 0.98 rg';
        $this->commands[] = sprintf('36 %.2F 540 18 re f', $y - 4);
        $this->drawTextLine(44, $y, 'F3', 10.5, $title, [0.06, 0.09, 0.16]);
    }

    private function drawKeyValue(string $label, string $value, float $y, bool $monospace = false): void
    {
        $this->drawTextLine(44, $y, 'F3', 9.5, $label, [0.12, 0.16, 0.23]);
        $font = $monospace ? 'F2' : 'F1';
        $this->drawTextLine(185, $y, $font, $monospace ? 8.2 : 9.5, substr($value, 0, 82), [0.18, 0.22, 0.29]);
    }

    private function drawFooter(string $jobUuid, string $sha256): void
    {
        $this->commands[] = '0.82 0.85 0.90 RG 0.5 w 36 58 m 576 58 l S';
        $sig = hash('sha256', $jobUuid . '|' . $sha256);
        $this->drawTextLine(44, 44, 'F2', 7.5, 'Integrity Seal: ' . $sig, [0.35, 0.40, 0.48]);
        $this->drawTextLine(44, 32, 'F1', 7.5, 'Generated by Deepfake Shield Forensics Tier 1. Verify SHA-256 against original media artifact.', [0.40, 0.45, 0.52]);
    }

    /**
     * @param array<int, float> $rgb
     */
    private function drawTextLine(float $x, float $y, string $fontKey, float $size, string $text, array $rgb): void
    {
        $escaped = $this->escapePdfText($text);
        $this->commands[] = sprintf(
            'BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET',
            $fontKey,
            $size,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $escaped
        );
    }

    private function fmtScore(mixed $score): string
    {
        return $score !== null ? number_format((float) $score, 2) . ' / 100.00' : 'N/A (Not Applicable)';
    }

    private function escapePdfText(string $text): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    /**
     * Assemble a valid PDF 1.4 binary string with cross-reference table.
     *
     * @param array<int, string> $pageStreams
     */
    private function assemblePdfDocument(array $pageStreams): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Courier, 5: Helvetica-Bold
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $kidRefs = [];
        $nextId = 6;
        foreach ($pageStreams as $stream) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kidRefs[] = "{$pageId} 0 R";

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents %d 0 R >>',
                $contentId
            );
            $objects[$contentId] = sprintf(
                "<< /Length %d >>\nstream\n%s\nendstream",
                strlen($stream),
                $stream
            );
        }

        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kidRefs), count($kidRefs));
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
        return $pdf;
    }
}
