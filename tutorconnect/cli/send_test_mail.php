<?php
/**
 * CLI tool to test SMTP / Mailer settings and HTML email template rendering.
 * Refuses to execute over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/send_test_mail.php [recipient@tutorconnect.bd]
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Env.php';
\App\Core\Env::load($rootDir . '/.env');
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $rel . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Services\Mailer;

$recipient = trim((string) ($argv[1] ?? 'test@tutorconnect.local'));
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "[ERROR] Invalid recipient email: {$recipient}\n");
    exit(1);
}

$mailer = new Mailer();
echo "=== TutorConnect Mailer Test ===\n";
echo 'SMTP_HOST:   ' . (SMTP_HOST !== '' ? SMTP_HOST : '(not configured — using mail.log)') . "\n";
echo 'SMTP_PORT:   ' . SMTP_PORT . "\n";
echo 'SMTP_SECURE: ' . SMTP_SECURE . "\n";
echo 'SMTP_FROM:   ' . SMTP_FROM . "\n";
echo 'SMTP_USER:   ' . (SMTP_USER !== '' ? SMTP_USER : '(none)') . "\n";
echo 'Recipient:   ' . $recipient . "\n\n";

$baseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : 'http://localhost:8000'), '/');
$ok = $mailer->sendTemplate(
    $recipient,
    'TutorConnect Test Email',
    'Your email setup is working!',
    "Hi there,\n\nThis is a test message sent from TutorConnect via cli/send_test_mail.php.\nTimestamp: " . gmdate('Y-m-d H:i:s') . ' UTC.',
    'Open TutorConnect',
    $baseUrl . '/'
);

$res = $mailer->getLastResult();
echo 'Sent OK:     ' . ($ok ? 'yes' : 'no') . "\n";
echo 'Transport:   ' . ($res['transport'] ?? 'unknown') . "\n";
if (!empty($res['error'])) {
    echo 'Fallback err:' . ' ' . $res['error'] . "\n";
}
if (($res['transport'] ?? '') !== 'smtp') {
    echo "Log file:    storage/logs/mail.log\n";
}

exit($ok ? 0 : 1);
