<?php
/**
 * VideoController: streams lesson MP4 videos from outside the webroot (storage/videos/)
 * with strict access control and HTTP Range (206 Partial Content / 416) support for seeking.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;

class VideoController extends Controller
{
    private const CHUNK_BYTES = 8192;

    /**
     * GET /video/{lessonId} — authorize access and stream the MP4 with Range support.
     */
    public function stream(string $lessonId): void
    {
        if (!ctype_digit($lessonId) || (int) $lessonId <= 0) {
            $this->plainError(404, 'Video not found.');
        }

        $lesson = (new Lesson())->findById((int) $lessonId);
        if (!$lesson) {
            $this->plainError(404, 'Video not found.');
        }

        $course = (new Course())->findById((int) $lesson['course_id']);
        if (!$course) {
            $this->plainError(404, 'Video not found.');
        }

        $user = auth();
        $isAllowed = $this->canAccessLesson($user, $course, $lesson);

        // Release the session lock before streaming so parallel requests are never blocked.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (!$isAllowed) {
            $this->plainError(403, 'Forbidden');
        }

        $realFile = $this->resolveVideoFile((string) ($lesson['video_path'] ?? ''));
        if ($realFile === null) {
            $this->plainError(404, 'Video file not found.');
        }

        $fileSize = @filesize($realFile);
        if ($fileSize === false || $fileSize <= 0) {
            $this->plainError(404, 'Video file not found.');
        }

        $this->streamFileWithRanges($realFile, (int) $fileSize);
    }

    /**
     * Determine whether the current visitor/user may stream the lesson video.
     *
     * Allowed if:
     *   - lesson is_free_preview AND course is published
     *   - OR logged-in user is admin
     *   - OR logged-in user is the owning tutor
     *   - OR logged-in user is enrolled in the course
     */
    private function canAccessLesson(?array $user, array $course, array $lesson): bool
    {
        $isFreePreview = !empty($lesson['is_free_preview']);
        $isPublished = (($course['status'] ?? '') === 'published');
        if ($isFreePreview && $isPublished) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        $userId = (int) ($user['id'] ?? 0);
        $role = (string) ($user['role'] ?? '');

        if ($role === 'admin') {
            return true;
        }

        if ($userId > 0 && $userId === (int) ($course['tutor_id'] ?? 0)) {
            return true;
        }

        if ($userId > 0 && (new Enrollment())->isEnrolled($userId, (int) $course['id'])) {
            return true;
        }

        return false;
    }

    /**
     * Resolve a relative lesson video_path safely within VIDEO_PATH without exposing filesystem paths.
     */
    private function resolveVideoFile(string $relativePath): ?string
    {
        $videoRoot = defined('VIDEO_PATH') ? VIDEO_PATH : dirname(__DIR__, 2) . '/storage/videos';
        $realRoot = realpath($videoRoot);
        if ($realRoot === false) {
            return null;
        }

        $cleanRel = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($cleanRel === '' || str_contains($cleanRel, '..')) {
            return null;
        }

        $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        $realFile = realpath($candidate);
        if (
            $realFile === false
            || !str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR)
            || !is_file($realFile)
            || !is_readable($realFile)
        ) {
            return null;
        }

        return $realFile;
    }

    /**
     * Stream an MP4 file with full HTTP Range (200 / 206 / 416) support in 8 KB chunks.
     */
    private function streamFileWithRanges(string $realFile, int $fileSize): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        ignore_user_abort(false);

        $start = 0;
        $end = $fileSize - 1;
        $isPartial = false;

        $rangeHeader = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
        if ($rangeHeader !== '') {
            $parsed = $this->parseRangeHeader($rangeHeader, $fileSize);
            if ($parsed === null) {
                http_response_code(416);
                header('Content-Type: text/plain; charset=utf-8');
                header('Accept-Ranges: bytes');
                header("Content-Range: bytes */{$fileSize}");
                header('Cache-Control: private');
                header('X-Content-Type-Options: nosniff');
                echo 'Requested Range Not Satisfiable';
                exit;
            }
            $start = $parsed['start'];
            $end = $parsed['end'];
            $isPartial = true;
        }

        $length = $end - $start + 1;

        $handle = @fopen($realFile, 'rb');
        if ($handle === false) {
            $this->plainError(404, 'Video file not found.');
        }

        if ($isPartial) {
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
        } else {
            http_response_code(200);
        }

        header('Content-Type: video/mp4');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('Cache-Control: private');
        header('X-Content-Type-Options: nosniff');

        if ($start > 0) {
            fseek($handle, $start);
        }

        $remaining = $length;
        while ($remaining > 0 && !feof($handle) && !connection_aborted()) {
            $readLen = min(self::CHUNK_BYTES, $remaining);
            $buffer = fread($handle, $readLen);
            if ($buffer === false || $buffer === '') {
                break;
            }
            echo $buffer;
            flush();
            $remaining -= strlen($buffer);
        }

        fclose($handle);
        exit;
    }

    /**
     * Parse a single RFC 7233 byte Range header (e.g. "bytes=0-1023", "bytes=1024-", "bytes=-512").
     * Returns null for invalid, multi-range, or out-of-bounds ranges (caller returns 416).
     *
     * @return array{start:int, end:int}|null
     */
    private function parseRangeHeader(string $rangeHeader, int $fileSize): ?array
    {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $rangeHeader, $matches)) {
            return null;
        }

        $startRaw = $matches[1];
        $endRaw = $matches[2];

        if ($startRaw === '' && $endRaw === '') {
            return null;
        }

        if ($startRaw === '') {
            // Suffix byte range: bytes=-500
            $suffix = (int) $endRaw;
            if ($suffix <= 0) {
                return null;
            }
            $start = max(0, $fileSize - $suffix);
            $end = $fileSize - 1;
        } else {
            $start = (int) $startRaw;
            $end = ($endRaw === '') ? ($fileSize - 1) : min((int) $endRaw, $fileSize - 1);
        }

        if ($start < 0 || $start >= $fileSize || $start > $end) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Send a plain-text HTTP error response and terminate.
     */
    private function plainError(int $statusCode, string $message): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($statusCode);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private');
        header('X-Content-Type-Options: nosniff');
        echo $message;
        exit;
    }
}
