<?php
/**
 * CLI maintenance script: expire student tutors whose student_valid_until date is in the past.
 * Refuses to execute over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/expire_students.php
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
use App\Models\TutorProfile;
use App\Services\Notifier;
use App\Services\VerificationStatus;

try {
    $pdo = Database::getConnection();
    $todayUtc = gmdate('Y-m-d');

    $stmt = $pdo->prepare(
        'SELECT tp.user_id, u.name, tp.student_valid_until
         FROM tutor_profiles tp
         INNER JOIN users u ON u.id = tp.user_id
         WHERE tp.tutor_type = ?
           AND tp.verification_status = ?
           AND tp.student_valid_until IS NOT NULL
           AND tp.student_valid_until < ?'
    );
    $stmt->execute(['student', VerificationStatus::VERIFIED, $todayUtc]);
    $candidates = $stmt->fetchAll();

    $profileModel = new TutorProfile($pdo);
    $notifier = new Notifier($pdo);
    $expiredCount = 0;

    foreach ($candidates as $row) {
        $tutorId = (int) ($row['user_id'] ?? 0);
        if ($tutorId <= 0) {
            continue;
        }

        // Uses VerificationStatus state machine (verified -> expired for student tutors) and sets verified = 0
        $profileModel->setVerificationStatus($tutorId, VerificationStatus::EXPIRED);

        $validUntil = (string) ($row['student_valid_until'] ?? '');
        $verifyPath = '/tutor/verification';
        $notifier->notify(
            $tutorId,
            "Your student tutor verification expired (valid until {$validUntil}). Please update your student status and re-verify at {$verifyPath} to appear in student search again."
        );

        $expiredCount++;
    }

    echo sprintf("[%s UTC] Expired student tutors: %d\n", gmdate('Y-m-d H:i:s'), $expiredCount);
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error running expire_students.php: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
