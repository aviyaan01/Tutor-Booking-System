<?php
/**
 * Application configuration for TutorConnect.
 */

date_default_timezone_set('UTC');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'TutorConnect');
}
if (!defined('BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $baseDir = rtrim(dirname($scriptName), '/');
    define('BASE_URL', $baseDir === '/' ? '' : $baseDir);
}
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', dirname(__DIR__) . '/public/uploads/avatars');
}
if (!defined('VIDEO_PATH')) {
    define('VIDEO_PATH', dirname(__DIR__) . '/storage/videos');
}
if (!defined('MAX_VIDEO_BYTES')) {
    define('MAX_VIDEO_BYTES', 300 * 1024 * 1024); // 300 MB
}
if (!defined('MAX_VIDEO_WIDTH')) {
    define('MAX_VIDEO_WIDTH', 2560); // 2K max long edge
}
if (!defined('MAX_VIDEO_HEIGHT')) {
    define('MAX_VIDEO_HEIGHT', 1440); // 2K max short edge
}
if (!defined('MAX_THUMB_BYTES')) {
    define('MAX_THUMB_BYTES', 2 * 1024 * 1024); // 2 MB
}
if (!defined('COMMISSION_PERCENT')) {
    define('COMMISSION_PERCENT', 10); // Default platform fee % on course sales
}
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 1800); // 30 minutes
}
if (!defined('ITEMS_PER_PAGE')) {
    define('ITEMS_PER_PAGE', 10);
}

return [
    'APP_NAME' => APP_NAME,
    'BASE_URL' => BASE_URL,
    'UPLOAD_PATH' => UPLOAD_PATH,
    'VIDEO_PATH' => VIDEO_PATH,
    'MAX_VIDEO_BYTES' => MAX_VIDEO_BYTES,
    'MAX_VIDEO_WIDTH' => MAX_VIDEO_WIDTH,
    'MAX_VIDEO_HEIGHT' => MAX_VIDEO_HEIGHT,
    'MAX_THUMB_BYTES' => MAX_THUMB_BYTES,
    'COMMISSION_PERCENT' => COMMISSION_PERCENT,
    'commission_percent' => COMMISSION_PERCENT,
    'SESSION_TIMEOUT' => SESSION_TIMEOUT,
    'ITEMS_PER_PAGE' => ITEMS_PER_PAGE,
    'app_name' => APP_NAME,
    'env' => 'development',
    // Slot duration in minutes used to split weekly availability into bookable slots.
    'slot_minutes' => 60,
    // Upload settings for tutor profile photos & course thumbnails.
    'upload_dir' => UPLOAD_PATH,
    'course_thumb_dir' => dirname(__DIR__) . '/public/uploads/courses',
    'max_upload_bytes' => 2 * 1024 * 1024, // 2 MB
    'log_file' => dirname(__DIR__) . '/storage/logs/app.log',
];
