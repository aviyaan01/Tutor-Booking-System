<?php
/**
 * Application configuration for TutorConnect.
 */

date_default_timezone_set('UTC');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'TutorConnect');
}
if (!defined('APP_ENV')) {
    define('APP_ENV', 'development'); // Set to 'production' in live deployments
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
if (!defined('VERIFICATION_STORAGE_PATH')) {
    define('VERIFICATION_STORAGE_PATH', dirname(__DIR__) . '/storage/verification');
}
if (!defined('MAX_VERIFICATION_BYTES')) {
    define('MAX_VERIFICATION_BYTES', 5 * 1024 * 1024); // 5 MB
}
if (!defined('VERIFICATION_RETENTION_DAYS')) {
    define('VERIFICATION_RETENTION_DAYS', 30); // Delete ID files N days after review
}
if (!defined('ID_HASH_SALT')) {
    // IMPORTANT: Replace this placeholder with a long random secret string in production.
    define('ID_HASH_SALT', 'tc-dev-id-hash-salt-replace-in-production-9f8e7d6c5b4a');
}
if (!defined('OTP_TTL_SECONDS')) {
    define('OTP_TTL_SECONDS', 300); // 5 minutes
}
if (!defined('OTP_MAX_ATTEMPTS')) {
    define('OTP_MAX_ATTEMPTS', 3);
}
if (!defined('EMAIL_TOKEN_TTL_HOURS')) {
    define('EMAIL_TOKEN_TTL_HOURS', 24);
}
if (!defined('MAX_TUTOR_AREAS')) {
    define('MAX_TUTOR_AREAS', 5);
}
if (!defined('STUDENT_MAX_YEARS')) {
    define('STUDENT_MAX_YEARS', 6);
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
    'APP_ENV' => APP_ENV,
    'VERIFICATION_STORAGE_PATH' => VERIFICATION_STORAGE_PATH,
    'MAX_VERIFICATION_BYTES' => MAX_VERIFICATION_BYTES,
    'VERIFICATION_RETENTION_DAYS' => VERIFICATION_RETENTION_DAYS,
    'ID_HASH_SALT' => ID_HASH_SALT,
    'OTP_TTL_SECONDS' => OTP_TTL_SECONDS,
    'OTP_MAX_ATTEMPTS' => OTP_MAX_ATTEMPTS,
    'EMAIL_TOKEN_TTL_HOURS' => EMAIL_TOKEN_TTL_HOURS,
    'MAX_TUTOR_AREAS' => MAX_TUTOR_AREAS,
    'STUDENT_MAX_YEARS' => STUDENT_MAX_YEARS,
    'SESSION_TIMEOUT' => SESSION_TIMEOUT,
    'ITEMS_PER_PAGE' => ITEMS_PER_PAGE,
    'app_name' => APP_NAME,
    'env' => APP_ENV,
    // Slot duration in minutes used to split weekly availability into bookable slots.
    'slot_minutes' => 60,
    // Upload settings for tutor profile photos & course thumbnails.
    'upload_dir' => UPLOAD_PATH,
    'course_thumb_dir' => dirname(__DIR__) . '/public/uploads/courses',
    'max_upload_bytes' => 2 * 1024 * 1024, // 2 MB
    'log_file' => dirname(__DIR__) . '/storage/logs/app.log',
];
