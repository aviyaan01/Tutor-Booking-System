<?php
/**
 * CLI maintenance script:
 * - Delete reviewed verification files older than VERIFICATION_RETENTION_DAYS (unlink file, set file_path NULL, keep row)
 * - Purge expired email_tokens
 * - Purge expired phone_otps
 * - Purge old rate_limits rows (> 24 hours)
 *
 * Refuses to execute over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/cleanup_verification_files.php
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Database;
use App\Models\EmailToken;
use App\Models\VerificationDocument;
use App\Services\VerificationUploader;

try {
    $pdo = Database::getConnection();
    $retentionDays = defined('VERIFICATION_RETENTION_DAYS') ? (int) VERIFICATION_RETENTION_DAYS : 30;

    // 1. Delete reviewed verification files older than VERIFICATION_RETENTION_DAYS (keep DB row, set file_path = NULL)
    $docModel = new VerificationDocument($pdo);
    $uploader = new VerificationUploader();
    $expiredDocs = $docModel->expiredFiles($retentionDays);
    $filesCleaned = 0;

    foreach ($expiredDocs as $doc) {
        $docId = (int) ($doc['id'] ?? 0);
        $relPath = isset($doc['file_path']) ? (string) $doc['file_path'] : null;
        if ($relPath !== null && $relPath !== '') {
            $uploader->deleteFile($relPath);
        }
        if ($docId > 0) {
            $docModel->setFileNull($docId);
            $filesCleaned++;
        }
    }

    // 2. Purge expired email tokens
    $emailTokensPurged = (new EmailToken($pdo))->purgeExpired();

    // 3. Purge expired phone OTP rows
    $nowUtc = gmdate('Y-m-d H:i:s');
    $otpStmt = $pdo->prepare('DELETE FROM phone_otps WHERE expires_at < ?');
    $otpStmt->execute([$nowUtc]);
    $otpsPurged = $otpStmt->rowCount();

    // 4. Purge old rate_limits rows (> 24 hours old)
    $rateCutoff = gmdate('Y-m-d H:i:s', time() - 86400);
    $rateStmt = $pdo->prepare('DELETE FROM rate_limits WHERE created_at < ?');
    $rateStmt->execute([$rateCutoff]);
    $rateLimitsPurged = $rateStmt->rowCount();

    echo sprintf(
        "[%s UTC] Cleanup complete — verification files deleted: %d | expired email tokens purged: %d | old OTPs purged: %d | old rate_limits purged: %d\n",
        gmdate('Y-m-d H:i:s'),
        $filesCleaned,
        $emailTokensPurged,
        $otpsPurged,
        $rateLimitsPurged
    );
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error running cleanup_verification_files.php: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
