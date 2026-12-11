<?php
/**
 * CLI check for PHP upload/execution limits and course storage directories.
 *
 * Usage:
 *   C:\xampp\php\php.exe tutorconnect/tests/check_php_limits.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/config/config.php';

/**
 * Convert PHP shorthand size strings (e.g. "320M", "2G", "512K") to bytes.
 * Returns -1 for unlimited ("-1").
 */
function parseIniBytes(string $val): int
{
    $trimmed = trim($val);
    if ($trimmed === '' || $trimmed === '-1') {
        return -1;
    }

    $unit = strtolower(substr($trimmed, -1));
    $num = (float) $trimmed;

    return match ($unit) {
        'g' => (int) round($num * 1024 * 1024 * 1024),
        'm' => (int) round($num * 1024 * 1024),
        'k' => (int) round($num * 1024),
        default => (int) round($num),
    };
}

$iniPath = php_ini_loaded_file() ?: '(none)';
$sapi = PHP_SAPI;
echo "=== TutorConnect PHP Limits & Course Storage Check ===\n";
echo "Loaded php.ini : {$iniPath}\n";
echo "PHP SAPI       : {$sapi}\n";
echo "PHP Version    : " . PHP_VERSION . "\n";
echo "Note           : .user.ini is IGNORED under Apache mod_php (XAMPP) and CLI; edit {$iniPath} directly.\n\n";

$checks = [
    [
        'key' => 'upload_max_filesize',
        'current' => (string) ini_get('upload_max_filesize'),
        'required' => '320M',
        'type' => 'bytes',
        'min' => 320 * 1024 * 1024,
    ],
    [
        'key' => 'post_max_size',
        'current' => (string) ini_get('post_max_size'),
        'required' => '330M',
        'type' => 'bytes',
        'min' => 330 * 1024 * 1024,
    ],
    [
        'key' => 'max_execution_time',
        'current' => (string) ini_get('max_execution_time'),
        'required' => '300',
        'type' => 'seconds',
        'min' => 300,
    ],
    [
        'key' => 'memory_limit',
        'current' => (string) ini_get('memory_limit'),
        'required' => '256M',
        'type' => 'bytes',
        'min' => 256 * 1024 * 1024,
    ],
];

$warnings = 0;
foreach ($checks as $check) {
    if ($check['type'] === 'bytes') {
        $curBytes = parseIniBytes($check['current']);
        $ok = ($curBytes === -1) || ($curBytes >= $check['min']);
    } else {
        $curSec = (int) $check['current'];
        // 0 means unlimited in PHP CLI/web
        $ok = ($curSec === 0) || ($curSec >= $check['min']);
    }

    $status = $ok ? '[OK]  ' : '[WARN]';
    if (!$ok) {
        $warnings++;
    }
    printf(
        "%s %-20s current=%-8s recommended>=%s\n",
        $status,
        $check['key'],
        $check['current'],
        $check['required']
    );
}

echo "\n--- Storage Directories ---\n";
$dirs = [
    'VIDEO_PATH (outside public/)' => VIDEO_PATH,
    'Course thumbnails dir' => dirname(__DIR__) . '/public/uploads/courses',
];

foreach ($dirs as $label => $path) {
    $exists = is_dir($path);
    $writable = $exists && is_writable($path);
    $ok = $exists && $writable;
    if (!$ok) {
        $warnings++;
    }
    printf(
        "%s %-30s %s (%s)\n",
        $ok ? '[OK]  ' : '[WARN]',
        $label,
        $path,
        $ok ? 'exists & writable' : ($exists ? 'NOT writable' : 'MISSING')
    );
}

echo "\n--- Config Constants ---\n";
printf("MAX_VIDEO_BYTES  = %d bytes (%.0f MB)\n", MAX_VIDEO_BYTES, MAX_VIDEO_BYTES / (1024 * 1024));
printf("MAX_VIDEO_WIDTH  = %d px\n", MAX_VIDEO_WIDTH);
printf("MAX_VIDEO_HEIGHT = %d px\n", MAX_VIDEO_HEIGHT);
printf("MAX_THUMB_BYTES  = %d bytes (%.0f MB)\n", MAX_THUMB_BYTES, MAX_THUMB_BYTES / (1024 * 1024));

echo "\n";
if ($warnings > 0) {
    echo "WARNING: {$warnings} check(s) below recommended settings for 300 MB 2K video uploads.\n";
    echo "On XAMPP, edit {$iniPath} and set:\n";
    echo "  upload_max_filesize = 320M\n";
    echo "  post_max_size = 330M\n";
    echo "  max_execution_time = 300\n";
    echo "  memory_limit = 256M\n";
    echo "Then restart Apache in the XAMPP Control Panel.\n";
} else {
    echo "All PHP limits and course storage directories are ready for 300 MB 2K video uploads.\n";
}
