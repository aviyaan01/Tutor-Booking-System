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
    'SESSION_TIMEOUT' => SESSION_TIMEOUT,
    'ITEMS_PER_PAGE' => ITEMS_PER_PAGE,
    'app_name' => APP_NAME,
    'env' => 'development',
    // Slot duration in minutes used to split weekly availability into bookable slots.
    'slot_minutes' => 60,
    // Upload settings for tutor profile photos.
    'upload_dir' => UPLOAD_PATH,
    'max_upload_bytes' => 2 * 1024 * 1024, // 2 MB
    'log_file' => dirname(__DIR__) . '/storage/logs/app.log',
];
