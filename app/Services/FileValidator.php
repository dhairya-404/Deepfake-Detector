<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Zero-trust media ingestion validator enforcing magic-byte MIME detection,
 * image/container header parsing, UUIDv4 renaming, and SHA-256 chain-of-custody hashing.
 */
final class FileValidator
{
    /** @var array<string, array{type: string, ext: string}> */
    private const MIME_ALLOWLIST = [
        'image/jpeg' => ['type' => 'image', 'ext' => 'jpg'],
        'image/png' => ['type' => 'image', 'ext' => 'png'],
        'image/webp' => ['type' => 'image', 'ext' => 'webp'],
        'video/mp4' => ['type' => 'video', 'ext' => 'mp4'],
        'video/webm' => ['type' => 'video', 'ext' => 'webm'],
        'video/quicktime' => ['type' => 'video', 'ext' => 'mov'],
        'audio/wav' => ['type' => 'audio', 'ext' => 'wav'],
        'audio/x-wav' => ['type' => 'audio', 'ext' => 'wav'],
        'audio/wave' => ['type' => 'audio', 'ext' => 'wav'],
        'audio/mpeg' => ['type' => 'audio', 'ext' => 'mp3'],
        'audio/ogg' => ['type' => 'audio', 'ext' => 'ogg'],
    ];

    /** @var array<string, int> */
    private array $limits;
    private string $uploadDir;
    private string $ffprobePath;

    public function __construct(?string $uploadDir = null, ?string $ffprobePath = null)
    {
        $config = require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        $this->limits = $config['limits'];
        $this->uploadDir = $uploadDir ?? ($config['storage_root'] . DIRECTORY_SEPARATOR . 'uploads');
        $this->ffprobePath = $ffprobePath ?? (string) $config['ffprobe_path'];
    }

    /**
     * Validate and securely ingest an uploaded file from $_FILES.
     *
     * @param array<string, mixed> $uploadedFile
     * @return array{
     *   job_uuid: string,
     *   media_type: string,
     *   original_filename_sanitized: string,
     *   stored_filename: string,
     *   stored_path: string,
     *   mime_type: string,
     *   file_size_bytes: int,
     *   file_hash_sha256: string,
     *   probe_info: array<string, mixed>
     * }
     */
    public function validateAndStore(array $uploadedFile): array
    {
        $err = (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->uploadErrorMessage($err));
        }

        $tmpPath = (string) ($uploadedFile['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new InvalidArgumentException('Uploaded file stream is missing or unreadable.');
        }

        $sizeBytes = filesize($tmpPath);
        if ($sizeBytes === false || $sizeBytes <= 0) {
            throw new InvalidArgumentException('Uploaded file is empty.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new RuntimeException('Unable to initialize magic-byte MIME detector.');
        }
        $detectedMime = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!is_string($detectedMime) || !isset(self::MIME_ALLOWLIST[$detectedMime])) {
            throw new InvalidArgumentException('Unsupported or disguised media format rejected by magic-byte inspection.');
        }

        $spec = self::MIME_ALLOWLIST[$detectedMime];
        $mediaType = $spec['type'];
        $verifiedExt = $spec['ext'];
        $maxAllowed = (int) ($this->limits[$mediaType] ?? 0);

        if ($sizeBytes > $maxAllowed) {
            $maxMb = (int) round($maxAllowed / (1024 * 1024));
            throw new InvalidArgumentException("File exceeds maximum allowed size of {$maxMb} MB for {$mediaType}.");
        }

        $probeInfo = $this->verifyContainerAndContent($tmpPath, $mediaType, $detectedMime);

        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0750, true) && !is_dir($this->uploadDir)) {
            throw new RuntimeException('Failed to initialize isolated upload storage.');
        }

        $jobUuid = Uuid::v4();
        $storedFilename = $jobUuid . '.' . $verifiedExt;
        $destPath = $this->uploadDir . DIRECTORY_SEPARATOR . $storedFilename;

        $sha256 = hash_file('sha256', $tmpPath);
        if ($sha256 === false) {
            throw new RuntimeException('Failed to compute SHA-256 chain-of-custody digest.');
        }

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destPath)
            : rename($tmpPath, $destPath);

        if (!$moved) {
            throw new RuntimeException('Failed to persist validated upload into isolated storage.');
        }

        return [
            'job_uuid' => $jobUuid,
            'media_type' => $mediaType,
            'original_filename_sanitized' => $this->sanitizeOriginalFilename((string) ($uploadedFile['name'] ?? 'upload')),
            'stored_filename' => $storedFilename,
            'stored_path' => $destPath,
            'mime_type' => $detectedMime,
            'file_size_bytes' => $sizeBytes,
            'file_hash_sha256' => $sha256,
            'probe_info' => $probeInfo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyContainerAndContent(string $path, string $mediaType, string $mime): array
    {
        if ($mediaType === 'image') {
            $info = @getimagesize($path);
            if ($info === false || ($info[0] ?? 0) < 16 || ($info[1] ?? 0) < 16) {
                throw new InvalidArgumentException('Image payload failed structural dimension validation.');
            }
            return [
                'width' => (int) $info[0],
                'height' => (int) $info[1],
                'channels' => $info['channels'] ?? null,
            ];
        }

        $this->assertBinaryHeaderSignature($path, $mime);

        if (is_file($this->ffprobePath) && is_executable($this->ffprobePath)) {
            return $this->runFfprobe($path, $mediaType);
        }

        return ['ffprobe_available' => false];
    }

    private function assertBinaryHeaderSignature(string $path, string $mime): void
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new InvalidArgumentException('Unable to read media header bytes.');
        }
        $head = fread($fh, 32) ?: '';
        fclose($fh);

        $valid = match ($mime) {
            'video/mp4', 'video/quicktime' => strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp',
            'video/webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            'audio/wav', 'audio/x-wav', 'audio/wave' => strlen($head) >= 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE',
            'audio/ogg' => str_starts_with($head, 'OggS'),
            'audio/mpeg' => str_starts_with($head, 'ID3') || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0),
            default => false,
        };

        if (!$valid) {
            throw new InvalidArgumentException('Container magic-byte header failed forensic verification.');
        }
    }

    /**
     * Execute ffprobe safely via proc_open (no shell interpolation) to validate streams.
     *
     * @return array<string, mixed>
     */
    private function runFfprobe(string $path, string $expectedType): array
    {
        $cmd = [
            $this->ffprobePath,
            '-v', 'quiet',
            '-print_format', 'json',
            '-show_format',
            '-show_streams',
            $path,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            return ['ffprobe_available' => false];
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        if ($exitCode !== 0 || $stdout === '') {
            throw new InvalidArgumentException('Media container failed ffprobe stream decoding.');
        }

        $decoded = json_decode($stdout, true);
        if (!is_array($decoded) || empty($decoded['streams']) || !is_array($decoded['streams'])) {
            throw new InvalidArgumentException('Media container contains no valid streams.');
        }

        $hasExpectedStream = false;
        foreach ($decoded['streams'] as $stream) {
            if (($stream['codec_type'] ?? '') === $expectedType) {
                $hasExpectedStream = true;
                break;
            }
        }

        if (!$hasExpectedStream) {
            throw new InvalidArgumentException("Container does not expose a valid {$expectedType} stream.");
        }

        return [
            'ffprobe_available' => true,
            'format_name' => $decoded['format']['format_name'] ?? null,
            'duration_sec' => isset($decoded['format']['duration']) ? (float) $decoded['format']['duration'] : null,
            'bit_rate' => isset($decoded['format']['bit_rate']) ? (int) $decoded['format']['bit_rate'] : null,
            'tags' => $decoded['format']['tags'] ?? [],
            'streams_count' => count($decoded['streams']),
        ];
    }

    private function sanitizeOriginalFilename(string $rawName): string
    {
        $base = basename(str_replace('\\', '/', $rawName));
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', $base) ?? 'upload';
        $clean = ltrim($clean, '.');
        return substr($clean !== '' ? $clean : 'upload', 0, 250);
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds server size limits.',
            UPLOAD_ERR_PARTIAL => 'File upload was interrupted before completion.',
            UPLOAD_ERR_NO_FILE => 'No media file was provided.',
            default => 'Upload failed due to a temporary server I/O error.',
        };
    }
}
