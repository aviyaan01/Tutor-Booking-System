<?php
/**
 * FileUploader service for safe image uploads (real MIME check via finfo, size limit,
 * random filenames, and cleanup of replaced files).
 */

namespace App\Services;

class FileUploader
{
    public const MAX_BYTES = 2 * 1024 * 1024; // 2 MB

    private const ALLOWED_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private string $uploadDir;

    public function __construct(?string $uploadDir = null)
    {
        $this->uploadDir = $uploadDir ?? (defined('UPLOAD_PATH') ? UPLOAD_PATH : dirname(__DIR__, 2) . '/public/uploads/avatars');
    }

    /**
     * Validate and store an uploaded avatar image, deleting the previous avatar if replaced.
     *
     * @return array{ok:bool, filename:?string, message:string}
     */
    public function uploadAvatar(array $file, ?string $oldFilename = null): array
    {
        return $this->uploadImage($file, $oldFilename, 'avatar_', 'Avatar uploaded successfully.');
    }

    /**
     * Validate and store an uploaded course thumbnail image, deleting the previous thumbnail if replaced.
     *
     * @return array{ok:bool, filename:?string, message:string}
     */
    public function uploadCourseThumbnail(array $file, ?string $oldFilename = null): array
    {
        return $this->uploadImage($file, $oldFilename, 'course_', 'Thumbnail uploaded successfully.');
    }

    /**
     * Shared image upload handler: validates MIME via finfo + getimagesize, generates random name,
     * moves the uploaded file, and removes any previous file.
     *
     * @return array{ok:bool, filename:?string, message:string}
     */
    private function uploadImage(array $file, ?string $oldFilename, string $prefix, string $successMessage): array
    {
        $validation = $this->validateImageFile($file);
        if (!$validation['ok']) {
            return ['ok' => false, 'filename' => null, 'message' => $validation['message']];
        }

        if (!is_dir($this->uploadDir) && !@mkdir($this->uploadDir, 0755, true)) {
            return ['ok' => false, 'filename' => null, 'message' => 'Could not prepare upload directory.'];
        }

        $filename = $prefix . bin2hex(random_bytes(16)) . '.' . $validation['ext'];
        $destination = rtrim($this->uploadDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!is_uploaded_file($file['tmp_name']) || !move_uploaded_file($file['tmp_name'], $destination)) {
            return ['ok' => false, 'filename' => null, 'message' => 'Could not save uploaded image. Please try again.'];
        }

        $this->deleteOldFile($oldFilename);

        return ['ok' => true, 'filename' => $filename, 'message' => $successMessage];
    }

    /**
     * Validate upload error code, max size (2MB), and real MIME type via finfo.
     *
     * @return array{ok:bool, ext:?string, message:string}
     */
    public function validateImageFile(array $file): array
    {
        $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'ext' => null, 'message' => 'Please choose an image file to upload.'];
        }
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'ext' => null, 'message' => 'Image size must not exceed 2 MB.'];
        }
        if ($errorCode !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file($file['tmp_name'])) {
            return ['ok' => false, 'ext' => null, 'message' => 'Could not upload the file. Please try again.'];
        }

        $size = (int) ($file['size'] ?? filesize($file['tmp_name']));
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['ok' => false, 'ext' => null, 'message' => 'Image size must not exceed 2 MB.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!is_string($mime) || !isset(self::ALLOWED_MIME_MAP[$mime])) {
            return ['ok' => false, 'ext' => null, 'message' => 'Only JPG, PNG, and WEBP image files are allowed.'];
        }

        // Verify the file is a genuinely decodable image (blocks polyglot/corrupt payloads).
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            return ['ok' => false, 'ext' => null, 'message' => 'Uploaded file is not a valid image.'];
        }

        return ['ok' => true, 'ext' => self::ALLOWED_MIME_MAP[$mime], 'message' => 'OK'];
    }

    /**
     * Delete an old uploaded file safely within the configured upload directory.
     */
    public function deleteOldFile(?string $oldFilename): void
    {
        if (!$oldFilename) {
            return;
        }

        $safeName = basename($oldFilename);
        if ($safeName === '' || $safeName === '.' || $safeName === '..') {
            return;
        }

        $fullPath = rtrim($this->uploadDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
