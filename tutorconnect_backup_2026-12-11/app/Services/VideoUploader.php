<?php
/**
 * VideoUploader service for course lesson MP4 uploads.
 * Validates upload errors, file size (<= MAX_VIDEO_BYTES), real MIME type via finfo (video/mp4),
 * stores files outside webroot in storage/videos/<courseId>/<random>.mp4, and probes real
 * resolution/duration with ffprobe when available (enforcing 2K orientation-aware max).
 */

namespace App\Services;

class VideoUploader
{
    private const ALLOWED_MIMES = [
        'video/mp4',
    ];

    private string $videoRoot;
    private int $maxBytes;
    private int $maxWidth;
    private int $maxHeight;

    public function __construct(
        ?string $videoRoot = null,
        ?int $maxBytes = null,
        ?int $maxWidth = null,
        ?int $maxHeight = null
    ) {
        $this->videoRoot = $videoRoot ?? (defined('VIDEO_PATH') ? VIDEO_PATH : dirname(__DIR__, 2) . '/storage/videos');
        $this->maxBytes = $maxBytes ?? (defined('MAX_VIDEO_BYTES') ? MAX_VIDEO_BYTES : 300 * 1024 * 1024);
        $this->maxWidth = $maxWidth ?? (defined('MAX_VIDEO_WIDTH') ? MAX_VIDEO_WIDTH : 2560);
        $this->maxHeight = $maxHeight ?? (defined('MAX_VIDEO_HEIGHT') ? MAX_VIDEO_HEIGHT : 1440);
    }

    /**
     * Validate and store an uploaded MP4 video lesson for a course.
     *
     * @param array<string, mixed> $file $_FILES['video'] entry
     * @param array{width?:int, height?:int, duration_seconds?:?int} $clientMeta Fallback metadata when ffprobe is unavailable
     * @return array{
     *   ok: bool,
     *   error_code: ?string,
     *   message: string,
     *   video_path: ?string,
     *   width: int,
     *   height: int,
     *   duration_seconds: ?int,
     *   file_size: int
     * }
     */
    public function upload(int $courseId, array $file, array $clientMeta = [], ?string $oldRelativePath = null): array
    {
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            return $this->fail($this->friendlyUploadError($errorCode), $this->mapPhpUploadErrorCode($errorCode));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return $this->fail('Could not read the uploaded video file. Please try again.', 'no_file');
        }

        $fileSize = (int) ($file['size'] ?? filesize($tmpPath));
        if ($fileSize <= 0) {
            return $this->fail('The uploaded video file is empty.', 'no_file');
        }
        if ($fileSize > $this->maxBytes) {
            $maxMb = (int) round($this->maxBytes / (1024 * 1024));
            return $this->fail("Video file exceeds the maximum allowed size of {$maxMb} MB.", 'too_big');
        }

        // Verify real MIME type from file bytes via finfo (never trust file extension or client MIME)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpPath);
        if (!is_string($detectedMime) || !in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            return $this->fail('Only MP4 video files (video/mp4) are allowed.', 'not_mp4');
        }

        $courseDir = rtrim($this->videoRoot, '/\\') . DIRECTORY_SEPARATOR . $courseId;
        if (!is_dir($courseDir) && !@mkdir($courseDir, 0775, true)) {
            return $this->fail('Could not create video storage directory (storage/videos/' . $courseId . '). Check folder permissions.', 'storage_not_writable');
        }
        if (!is_writable($courseDir)) {
            return $this->fail('Video storage directory (storage/videos/' . $courseId . ') is not writable. Check folder permissions.', 'storage_not_writable');
        }

        $filename = bin2hex(random_bytes(16)) . '.mp4';
        $destination = $courseDir . DIRECTORY_SEPARATOR . $filename;
        $relativePath = $courseId . '/' . $filename;

        if (!is_uploaded_file($tmpPath) || !move_uploaded_file($tmpPath, $destination)) {
            return $this->fail('Could not write the uploaded video file to storage. Please try again.', 'cant_write');
        }

        // Probe real video dimensions & duration with ffprobe when available on the server.
        // If ffprobe is not installed, we fall back to client-reported metadata (display/validation fallback).
        $probed = $this->probeWithFfprobe($destination);
        if ($probed !== null) {
            if (!$probed['is_video'] || $probed['width'] <= 0 || $probed['height'] <= 0) {
                @unlink($destination);
                return $this->fail('The uploaded file is not a valid MP4 video stream.', 'ffprobe_failed');
            }

            $width = $probed['width'];
            $height = $probed['height'];
            $durationSeconds = $probed['duration_seconds'];

            if (!$this->withinMaxResolution($width, $height)) {
                @unlink($destination);
                return $this->fail($this->resolutionErrorMessage($width, $height), 'resolution_too_high');
            }
        } else {
            // Fallback: ffprobe is not available in this environment; use client-reported
            // width, height, and duration (still validating the 2K resolution limit).
            $width = max(0, (int) ($clientMeta['width'] ?? 0));
            $height = max(0, (int) ($clientMeta['height'] ?? 0));
            $durationSeconds = isset($clientMeta['duration_seconds']) && $clientMeta['duration_seconds'] !== null
                ? max(0, (int) $clientMeta['duration_seconds'])
                : null;

            if ($width > 0 && $height > 0 && !$this->withinMaxResolution($width, $height)) {
                @unlink($destination);
                return $this->fail($this->resolutionErrorMessage($width, $height), 'resolution_too_high');
            }
        }

        if ($oldRelativePath) {
            $this->deleteFile($oldRelativePath);
        }

        return [
            'ok' => true,
            'error_code' => null,
            'message' => 'Video uploaded successfully.',
            'video_path' => $relativePath,
            'width' => $width,
            'height' => $height,
            'duration_seconds' => $durationSeconds,
            'file_size' => $fileSize,
        ];
    }

    /**
     * Orientation-aware 2K resolution check:
     * longer side <= MAX_VIDEO_WIDTH (2560) and shorter side <= MAX_VIDEO_HEIGHT (1440).
     */
    public function withinMaxResolution(int $width, int $height): bool
    {
        $longer = max($width, $height);
        $shorter = min($width, $height);
        $maxLong = max($this->maxWidth, $this->maxHeight);
        $maxShort = min($this->maxWidth, $this->maxHeight);

        return $longer <= $maxLong && $shorter <= $maxShort;
    }

    /**
     * Format a clear user-facing error message when a video exceeds 2K resolution.
     */
    public function resolutionErrorMessage(int $width, int $height): string
    {
        $longer = max($width, $height);
        $shorter = min($width, $height);
        $tier = ($longer >= 3840 || $shorter >= 2160) ? ' (4K)' : '';
        return "This video is {$width}x{$height}{$tier}. Max allowed is {$this->maxWidth}x{$this->maxHeight} (2K). Please export at 1440p or lower.";
    }

    /**
     * Safely delete a stored lesson video file inside VIDEO_PATH (guarding against traversal).
     */
    public function deleteFile(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }

        $realRoot = realpath($this->videoRoot);
        if ($realRoot === false) {
            return;
        }

        $cleanRel = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($cleanRel === '' || str_contains($cleanRel, '..')) {
            return;
        }

        $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        $realFile = realpath($candidate);
        if ($realFile !== false && str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR) && is_file($realFile)) {
            @unlink($realFile);
        }
    }

    /**
     * Probe video width, height, and duration using ffprobe if available.
     * Returns null if ffprobe or shell_exec is unavailable on this server.
     *
     * @return array{is_video:bool, width:int, height:int, duration_seconds:?int}|null
     */
    public function probeWithFfprobe(string $localFilePath): ?array
    {
        if (!$this->isFfprobeAvailable()) {
            return null;
        }

        $cmd = 'ffprobe -v error -select_streams v:0 -show_entries stream=width,height -show_entries format=duration -of json '
            . escapeshellarg($localFilePath);
        $raw = @shell_exec($cmd);
        if (!is_string($raw) || trim($raw) === '') {
            return ['is_video' => false, 'width' => 0, 'height' => 0, 'duration_seconds' => null];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['is_video' => false, 'width' => 0, 'height' => 0, 'duration_seconds' => null];
        }

        $stream = $decoded['streams'][0] ?? null;
        if (!is_array($stream)) {
            return ['is_video' => false, 'width' => 0, 'height' => 0, 'duration_seconds' => null];
        }

        $width = (int) ($stream['width'] ?? 0);
        $height = (int) ($stream['height'] ?? 0);
        $durationRaw = $decoded['format']['duration'] ?? null;
        $durationSeconds = ($durationRaw !== null && is_numeric($durationRaw))
            ? max(0, (int) round((float) $durationRaw))
            : null;

        return [
            'is_video' => ($width > 0 && $height > 0),
            'width' => $width,
            'height' => $height,
            'duration_seconds' => $durationSeconds,
        ];
    }

    /**
     * Check once per request whether shell_exec and ffprobe are available.
     */
    private function isFfprobeAvailable(): bool
    {
        static $available = null;
        if ($available !== null) {
            return $available;
        }

        if (!function_exists('shell_exec')) {
            $available = false;
            return false;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('shell_exec', $disabled, true)) {
            $available = false;
            return false;
        }

        $check = @shell_exec('ffprobe -version 2>&1');
        $available = is_string($check) && str_contains(strtolower($check), 'ffprobe version');
        return $available;
    }

    private function mapPhpUploadErrorCode(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'ini_size',
            UPLOAD_ERR_PARTIAL => 'partial',
            UPLOAD_ERR_NO_FILE => 'no_file',
            UPLOAD_ERR_NO_TMP_DIR => 'no_tmp_dir',
            UPLOAD_ERR_CANT_WRITE => 'cant_write',
            default => 'upload_error',
        };
    }

    /**
     * Map PHP upload error codes to friendly, user-facing messages.
     */
    private function friendlyUploadError(int $code): string
    {
        $maxUpload = trim((string) ini_get('upload_max_filesize')) ?: 'server limit';
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "This file is larger than the server limit ({$maxUpload}). Ask the site admin to raise upload_max_filesize and post_max_size.",
            UPLOAD_ERR_PARTIAL => 'The video upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose an MP4 video file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is missing. Please contact the site admin.',
            UPLOAD_ERR_CANT_WRITE => 'Could not write the uploaded video to disk. Please try again.',
            UPLOAD_ERR_EXTENSION => 'A server extension blocked this upload. Please contact the site admin.',
            default => 'Could not upload the video file. Please try again.',
        };
    }

    private function fail(string $message, string $errorCode = 'upload_error'): array
    {
        return [
            'ok' => false,
            'error_code' => $errorCode,
            'message' => $message,
            'video_path' => null,
            'width' => 0,
            'height' => 0,
            'duration_seconds' => null,
            'file_size' => 0,
        ];
    }
}
