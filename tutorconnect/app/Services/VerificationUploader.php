<?php
/**
 * VerificationUploader service for private tutor identity documents.
 * Validates upload errors, file size (<= MAX_VERIFICATION_BYTES, default 5 MB),
 * and real MIME type via finfo (jpg, png, pdf). Stores files in private storage under
 * storage/verification/<userId>/<random>.<ext> without ever using user input in paths.
 */

namespace App\Services;

class VerificationUploader
{
    private const ALLOWED_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    private string $storageRoot;
    private int $maxBytes;

    public function __construct(?string $storageRoot = null, ?int $maxBytes = null)
    {
        $this->storageRoot = $storageRoot
            ?? (defined('VERIFICATION_STORAGE_PATH') ? VERIFICATION_STORAGE_PATH : dirname(__DIR__, 2) . '/storage/verification');
        $this->maxBytes = $maxBytes
            ?? (defined('MAX_VERIFICATION_BYTES') ? MAX_VERIFICATION_BYTES : 5 * 1024 * 1024);
    }

    /**
     * Validate and store an uploaded verification document for a user.
     *
     * @param int $userId Authenticated user ID (integer; never raw user input)
     * @param array<string, mixed> $file $_FILES['file'] entry
     * @return array{ok:bool, message:string, path:?string, mime:?string, size:int}
     */
    public function upload(int $userId, array $file): array
    {
        if ($userId <= 0) {
            return $this->fail('Invalid user account for document upload.');
        }

        $validation = $this->validate($file);
        if (!$validation['ok']) {
            return $this->fail($validation['message']);
        }

        $ext = (string) $validation['ext'];
        $tmpPath = (string) $file['tmp_name'];
        $fileSize = (int) $validation['size'];
        $mime = (string) $validation['mime'];

        $userDir = rtrim($this->storageRoot, '/\\') . DIRECTORY_SEPARATOR . $userId;
        if (!is_dir($userDir) && !@mkdir($userDir, 0755, true)) {
            return $this->fail('Could not prepare secure document storage directory.');
        }

        // Random hex filename + MIME-derived extension (never use user input in paths)
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destination = $userDir . DIRECTORY_SEPARATOR . $filename;
        $relativePath = $userId . '/' . $filename;

        if (!is_uploaded_file($tmpPath) || !move_uploaded_file($tmpPath, $destination)) {
            return $this->fail('Could not save the uploaded document. Please try again.');
        }

        return [
            'ok' => true,
            'message' => 'Document uploaded successfully.',
            'path' => $relativePath,
            'mime' => $mime,
            'size' => $fileSize,
        ];
    }

    /**
     * Validate PHP upload error code, size (<= 5 MB), real MIME via finfo, and file signature.
     *
     * @param array<string, mixed> $file
     * @return array{ok:bool, message:string, ext:?string, mime:?string, size:int}
     */
    public function validate(array $file): array
    {
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            return [
                'ok' => false,
                'message' => $this->friendlyUploadError($errorCode),
                'ext' => null,
                'mime' => null,
                'size' => 0,
            ];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return [
                'ok' => false,
                'message' => 'Could not read the uploaded file. Please try again.',
                'ext' => null,
                'mime' => null,
                'size' => 0,
            ];
        }

        $size = (int) ($file['size'] ?? filesize($tmpPath));
        if ($size <= 0) {
            return [
                'ok' => false,
                'message' => 'The uploaded file is empty.',
                'ext' => null,
                'mime' => null,
                'size' => 0,
            ];
        }

        if ($size > $this->maxBytes) {
            $maxMb = (int) round($this->maxBytes / (1024 * 1024));
            return [
                'ok' => false,
                'message' => "File size must not exceed {$maxMb} MB.",
                'ext' => null,
                'mime' => null,
                'size' => $size,
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpPath);
        if (!is_string($detectedMime) || !isset(self::ALLOWED_MIME_MAP[$detectedMime])) {
            return [
                'ok' => false,
                'message' => 'Only JPG, PNG, and PDF files are allowed.',
                'ext' => null,
                'mime' => null,
                'size' => $size,
            ];
        }

        $ext = self::ALLOWED_MIME_MAP[$detectedMime];

        if ($ext === 'jpg' || $ext === 'png') {
            $imageInfo = @getimagesize($tmpPath);
            if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
                return [
                    'ok' => false,
                    'message' => 'The uploaded image file appears to be corrupted or invalid.',
                    'ext' => null,
                    'mime' => null,
                    'size' => $size,
                ];
            }
        } elseif ($ext === 'pdf') {
            $fh = @fopen($tmpPath, 'rb');
            $header = $fh ? (string) fread($fh, 5) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($header !== '%PDF-') {
                return [
                    'ok' => false,
                    'message' => 'The uploaded PDF file appears to be invalid.',
                    'ext' => null,
                    'mime' => null,
                    'size' => $size,
                ];
            }
        }

        return [
            'ok' => true,
            'message' => 'OK',
            'ext' => $ext,
            'mime' => $detectedMime,
            'size' => $size,
        ];
    }

    /**
     * Safely delete a stored verification file inside VERIFICATION_STORAGE_PATH.
     */
    public function deleteFile(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }

        $realRoot = realpath($this->storageRoot);
        if ($realRoot === false) {
            return;
        }

        $cleanRel = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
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
     * Map PHP upload error codes to friendly user-facing messages.
     */
    private function friendlyUploadError(int $code): string
    {
        $maxMb = (int) round($this->maxBytes / (1024 * 1024));
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "File exceeds the maximum allowed size of {$maxMb} MB.",
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted before completing. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose a JPG, PNG, or PDF document to upload.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Server storage error while receiving your document. Please try again.',
            default => 'Could not upload the document. Please try again.',
        };
    }

    private function fail(string $message): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'path' => null,
            'mime' => null,
            'size' => 0,
        ];
    }
}
