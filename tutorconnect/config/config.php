<?php
/**
 * Application configuration for TutorConnect.
 * Reads all environment-specific and secret settings from .env via env() with safe defaults.
 */

date_default_timezone_set('UTC');

// Ensure Env and env() are available even when config.php is required directly by CLI/tests.
if (!class_exists(\App\Core\Env::class)) {
    require_once dirname(__DIR__) . '/app/Core/Env.php';
}
if (!function_exists('env')) {
    require_once dirname(__DIR__) . '/app/Core/helpers.php';
}
if (!\App\Core\Env::isLoaded()) {
    \App\Core\Env::load(dirname(__DIR__) . '/.env');
}

if (!defined('APP_NAME')) {
    define('APP_NAME', (string) env('APP_NAME', 'TutorConnect'));
}
if (!defined('APP_ENV')) {
    $rawEnv = strtolower(trim((string) env('APP_ENV', 'local')));
    define('APP_ENV', in_array($rawEnv, ['local', 'development', 'production'], true) ? $rawEnv : 'local');
}
if (!defined('APP_DEBUG')) {
    // Production never enables debug output even if APP_DEBUG=true was left in .env
    $rawDebug = env('APP_DEBUG', false);
    $debugBool = (APP_ENV !== 'production') && ($rawDebug === true || $rawDebug === '1' || $rawDebug === 1);
    define('APP_DEBUG', $debugBool);
}
if (!defined('PAYMENT_TEST_NOTICE')) {
    $rawPayNotice = env('PAYMENT_TEST_NOTICE', true);
    $payNoticeBool = !($rawPayNotice === false || $rawPayNotice === 'false' || $rawPayNotice === '0' || $rawPayNotice === 0);
    define('PAYMENT_TEST_NOTICE', $payNoticeBool);
}
if (!defined('PAYMENT_METHODS')) {
    define('PAYMENT_METHODS', trim((string) env('PAYMENT_METHODS', 'card,bkash,rocket,upay')));
}

// Always direct PHP error logs to storage/logs/app.log and hide display_errors in production
$appLogFile = dirname(__DIR__) . '/storage/logs/app.log';
if (!is_dir(dirname($appLogFile))) {
    @mkdir(dirname($appLogFile), 0755, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $appLogFile);
if (APP_ENV === 'production' || !APP_DEBUG) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}
if (!defined('BASE_URL')) {
    $envBase = trim((string) env('BASE_URL', ''));
    if ($envBase !== '') {
        define('BASE_URL', rtrim($envBase, '/'));
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $baseDir = rtrim(dirname($scriptName), '/');
        define('BASE_URL', $baseDir === '/' ? '' : $baseDir);
    }
}
if (!defined('MAIL_DRIVER')) {
    define('MAIL_DRIVER', strtolower(trim((string) env('MAIL_DRIVER', 'log'))));
}
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', trim((string) env('SMTP_HOST', '')));
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', (int) env('SMTP_PORT', 587));
}
if (!defined('SMTP_USER')) {
    define('SMTP_USER', trim((string) env('SMTP_USER', '')));
}
if (!defined('SMTP_PASS')) {
    define('SMTP_PASS', (string) env('SMTP_PASS', ''));
}
if (!defined('SMTP_FROM')) {
    define('SMTP_FROM', trim((string) env('SMTP_FROM', 'no-reply@tutorconnect.local')));
}
if (!defined('SMTP_SECURE')) {
    define('SMTP_SECURE', strtolower(trim((string) env('SMTP_SECURE', 'tls'))));
}
if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', (string) env('CURRENCY_SYMBOL', '৳'));
}
if (!defined('CURRENCY_CODE')) {
    define('CURRENCY_CODE', (string) env('CURRENCY_CODE', 'BDT'));
}
if (!defined('MIN_HOURLY_RATE')) {
    define('MIN_HOURLY_RATE', (float) env('MIN_HOURLY_RATE', 100));
}
if (!defined('MAX_HOURLY_RATE')) {
    define('MAX_HOURLY_RATE', (float) env('MAX_HOURLY_RATE', 20000));
}
if (!defined('MAX_COURSE_PRICE')) {
    define('MAX_COURSE_PRICE', (float) env('MAX_COURSE_PRICE', 5000));
}
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', dirname(__DIR__) . '/uploads/avatars');
}
if (!defined('VIDEO_PATH')) {
    define('VIDEO_PATH', dirname(__DIR__) . '/storage/videos');
}
if (!defined('MAX_VIDEO_BYTES')) {
    define('MAX_VIDEO_BYTES', (int) env('MAX_VIDEO_BYTES', 300 * 1024 * 1024));
}
if (!defined('MAX_VIDEO_WIDTH')) {
    define('MAX_VIDEO_WIDTH', (int) env('MAX_VIDEO_WIDTH', 2560));
}
if (!defined('MAX_VIDEO_HEIGHT')) {
    define('MAX_VIDEO_HEIGHT', (int) env('MAX_VIDEO_HEIGHT', 1440));
}
if (!defined('MAX_THUMB_BYTES')) {
    define('MAX_THUMB_BYTES', (int) env('MAX_THUMB_BYTES', 2 * 1024 * 1024));
}
if (!defined('COMMISSION_PERCENT')) {
    define('COMMISSION_PERCENT', (int) env('COMMISSION_PERCENT', 10));
}
if (!defined('VERIFICATION_STORAGE_PATH')) {
    define('VERIFICATION_STORAGE_PATH', dirname(__DIR__) . '/storage/verification');
}
if (!defined('MAX_VERIFICATION_BYTES')) {
    define('MAX_VERIFICATION_BYTES', (int) env('MAX_VERIFICATION_BYTES', 5 * 1024 * 1024));
}
if (!defined('VERIFICATION_RETENTION_DAYS')) {
    define('VERIFICATION_RETENTION_DAYS', (int) env('VERIFICATION_RETENTION_DAYS', 30));
}
if (!defined('ID_HASH_SALT')) {
    define('ID_HASH_SALT', (string) env('ID_HASH_SALT', 'change-me'));
}
if (!defined('OTP_TTL_SECONDS')) {
    define('OTP_TTL_SECONDS', (int) env('OTP_TTL_SECONDS', 300));
}
if (!defined('OTP_MAX_ATTEMPTS')) {
    define('OTP_MAX_ATTEMPTS', (int) env('OTP_MAX_ATTEMPTS', 3));
}
if (!defined('EMAIL_TOKEN_TTL_HOURS')) {
    define('EMAIL_TOKEN_TTL_HOURS', (int) env('EMAIL_TOKEN_TTL_HOURS', 24));
}
if (!defined('MAX_TUTOR_AREAS')) {
    define('MAX_TUTOR_AREAS', (int) env('MAX_TUTOR_AREAS', 5));
}
if (!defined('STUDENT_MAX_YEARS')) {
    define('STUDENT_MAX_YEARS', (int) env('STUDENT_MAX_YEARS', 6));
}
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', (int) env('SESSION_TIMEOUT', 1800));
}
if (!defined('ITEMS_PER_PAGE')) {
    define('ITEMS_PER_PAGE', (int) env('ITEMS_PER_PAGE', 10));
}
if (!defined('TRIAL_ENABLED')) {
    $rawTrial = env('TRIAL_ENABLED', true);
    $trialBool = !($rawTrial === false || $rawTrial === 'false' || $rawTrial === '0' || $rawTrial === 0);
    define('TRIAL_ENABLED', $trialBool);
}
if (!defined('AI_ENABLED')) {
    $rawAi = env('AI_ENABLED', false);
    $aiBool = ($rawAi === true || $rawAi === 'true' || $rawAi === '1' || $rawAi === 1);
    define('AI_ENABLED', $aiBool);
}
if (!defined('AI_BASE_URL')) {
    define('AI_BASE_URL', rtrim(trim((string) env('AI_BASE_URL', 'https://api.openai.com/v1')), '/'));
}
if (!defined('AI_API_KEY')) {
    define('AI_API_KEY', trim((string) env('AI_API_KEY', '')));
}
if (!defined('AI_MODEL')) {
    define('AI_MODEL', trim((string) env('AI_MODEL', 'gpt-4o-mini')));
}
if (!defined('AI_TIMEOUT')) {
    define('AI_TIMEOUT', max(5, (int) env('AI_TIMEOUT', 20)));
}
if (!defined('AI_MAX_OUTPUT_TOKENS')) {
    define('AI_MAX_OUTPUT_TOKENS', max(64, (int) env('AI_MAX_OUTPUT_TOKENS', 600)));
}
if (!defined('AI_DAILY_BUDGET_REQUESTS')) {
    define('AI_DAILY_BUDGET_REQUESTS', max(1, (int) env('AI_DAILY_BUDGET_REQUESTS', 200)));
}
if (!defined('GOOGLE_AUTH_ENABLED')) {
    $rawGoogle = env('GOOGLE_AUTH_ENABLED', false);
    $googleBool = ($rawGoogle === true || $rawGoogle === 'true' || $rawGoogle === '1' || $rawGoogle === 1);
    define('GOOGLE_AUTH_ENABLED', $googleBool);
}
if (!defined('GOOGLE_CLIENT_ID')) {
    define('GOOGLE_CLIENT_ID', trim((string) env('GOOGLE_CLIENT_ID', '')));
}
if (!defined('GOOGLE_CLIENT_SECRET')) {
    define('GOOGLE_CLIENT_SECRET', trim((string) env('GOOGLE_CLIENT_SECRET', '')));
}
if (!defined('GOOGLE_REDIRECT_URI')) {
    define('GOOGLE_REDIRECT_URI', trim((string) env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/auth/google/callback')));
}

return [
    'APP_NAME' => APP_NAME,
    'APP_ENV' => APP_ENV,
    'APP_DEBUG' => APP_DEBUG,
    'PAYMENT_TEST_NOTICE' => PAYMENT_TEST_NOTICE,
    'PAYMENT_METHODS' => PAYMENT_METHODS,
    'AI_ENABLED' => AI_ENABLED,
    'AI_BASE_URL' => AI_BASE_URL,
    'AI_MODEL' => AI_MODEL,
    'AI_TIMEOUT' => AI_TIMEOUT,
    'AI_MAX_OUTPUT_TOKENS' => AI_MAX_OUTPUT_TOKENS,
    'AI_DAILY_BUDGET_REQUESTS' => AI_DAILY_BUDGET_REQUESTS,
    'GOOGLE_AUTH_ENABLED' => GOOGLE_AUTH_ENABLED,
    'GOOGLE_REDIRECT_URI' => GOOGLE_REDIRECT_URI,
    'BASE_URL' => BASE_URL,
    'MAIL_DRIVER' => MAIL_DRIVER,
    'CURRENCY_SYMBOL' => CURRENCY_SYMBOL,
    'CURRENCY_CODE' => CURRENCY_CODE,
    'UPLOAD_PATH' => UPLOAD_PATH,
    'VIDEO_PATH' => VIDEO_PATH,
    'MAX_VIDEO_BYTES' => MAX_VIDEO_BYTES,
    'MAX_VIDEO_WIDTH' => MAX_VIDEO_WIDTH,
    'MAX_VIDEO_HEIGHT' => MAX_VIDEO_HEIGHT,
    'MAX_THUMB_BYTES' => MAX_THUMB_BYTES,
    'COMMISSION_PERCENT' => COMMISSION_PERCENT,
    'commission_percent' => COMMISSION_PERCENT,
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
    'TRIAL_ENABLED' => TRIAL_ENABLED,
    'app_name' => APP_NAME,
    'env' => APP_ENV,
    'slot_minutes' => 60,
    'upload_dir' => UPLOAD_PATH,
    'course_thumb_dir' => dirname(__DIR__) . '/uploads/courses',
    'max_upload_bytes' => 2 * 1024 * 1024,
    'log_file' => dirname(__DIR__) . '/storage/logs/app.log',
];
