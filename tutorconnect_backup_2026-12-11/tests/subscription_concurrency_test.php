<?php
/**
 * Concurrency test: fires 10 parallel subscription reservation attempts against MySQL
 * for the exact same tutor, plan, days, times, and start date, and proves that
 * EXACTLY 1 succeeds and 9 fail cleanly with HTTP 409 conflict (zero double-booking, zero deadlocks).
 *
 * Usage:
 *   php tutorconnect/tests/subscription_concurrency_test.php
 */

declare(strict_types=1);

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

use App\Core\Database;
use App\Exceptions\SubscriptionConflictException;
use App\Models\Availability;
use App\Models\TutorPlan;
use App\Services\SubscriptionService;

// Worker mode: invoked in parallel by parent orchestrator
if (in_array('--worker', $argv, true)) {
    $studentId = (int) ($argv[2] ?? 0);
    $tutorId = (int) ($argv[3] ?? 0);
    $planId = (int) ($argv[4] ?? 0);
    $startDate = (string) ($argv[5] ?? '');
    $goAt = (float) ($argv[6] ?? 0.0);

    // Synchronized start barrier so all 10 workers hit MySQL simultaneously
    while (microtime(true) < $goAt) {
        usleep(5000);
    }

    try {
        $service = new SubscriptionService(Database::getConnection());
        $sub = $service->createPendingSubscription(
            $studentId,
            $tutorId,
            $planId,
            [6, 1, 3],
            ['18:00', '18:00', '18:00'],
            $startDate
        );
        echo json_encode([
            'ok' => true,
            'code' => 201,
            'subscription_id' => (int) ($sub['id'] ?? 0),
            'student_id' => $studentId,
        ]);
        exit(0);
    } catch (SubscriptionConflictException $ce) {
        echo json_encode([
            'ok' => false,
            'code' => 409,
            'message' => $ce->getMessage(),
            'conflicts_count' => count($ce->getConflicts()),
            'student_id' => $studentId,
        ]);
        exit(0);
    } catch (\Throwable $e) {
        echo json_encode([
            'ok' => false,
            'code' => (int) ($e->getCode() ?: 500),
            'error' => get_class($e) . ': ' . $e->getMessage(),
            'student_id' => $studentId,
        ]);
        exit(1);
    }
}

// Orchestrator mode
echo "=== TutorConnect 10-Way Parallel Subscription Concurrency Test ===\n";

$pdo = Database::getConnection();
$tutorId = 2; // Maya Rahman (has Sat/Mon/Wed 17:00-21:00 GMT+6 and active 12-class plan)
$planModel = new TutorPlan($pdo);
$plans = $planModel->getForTutor($tutorId, true);
$plan12 = null;
foreach ($plans as $p) {
    if ((int) $p['classes_per_month'] === 12) {
        $plan12 = $p;
        break;
    }
}
if (!$plan12) {
    fwrite(STDERR, "[FAIL] Tutor #{$tutorId} has no active 12-class plan.\n");
    exit(1);
}
$planId = (int) $plan12['id'];

$tzDhaka = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
$startDate = (new DateTimeImmutable('today', $tzDhaka))->modify('+20 days')->format('Y-m-d');

$workerCount = 10;
$tempStudentIds = [];
$createdSubIds = [];

try {
    // Create 10 temporary student users so each parallel attempt is a distinct student
    $insUser = $pdo->prepare(
        "INSERT INTO users (name, email, password_hash, role, status)
         VALUES (?, ?, ?, 'student', 'active')"
    );
    $pwHash = password_hash('Password123', PASSWORD_BCRYPT);
    $runTag = bin2hex(random_bytes(4));

    for ($i = 1; $i <= $workerCount; $i++) {
        $insUser->execute([
            "Conc Student {$i}",
            "conc_{$runTag}_{$i}@tutorconnect.local",
            $pwHash,
        ]);
        $tempStudentIds[] = (int) $pdo->lastInsertId();
    }

    $phpBin = PHP_BINARY;
    $script = __FILE__;
    $goAt = microtime(true) + 1.0; // launch barrier 1s from now so all 10 processes are booted

    $procs = [];
    $pipesList = [];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    foreach ($tempStudentIds as $sid) {
        $cmd = sprintf(
            '%s %s --worker %d %d %d %s %.4F',
            escapeshellarg($phpBin),
            escapeshellarg($script),
            $sid,
            $tutorId,
            $planId,
            escapeshellarg($startDate),
            $goAt
        );
        $proc = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException('Failed to spawn parallel worker process.');
        }
        fclose($pipes[0]);
        $procs[] = $proc;
        $pipesList[] = $pipes;
    }

    $results = [];
    foreach ($procs as $idx => $proc) {
        $stdout = stream_get_contents($pipesList[$idx][1]);
        $stderr = stream_get_contents($pipesList[$idx][2]);
        fclose($pipesList[$idx][1]);
        fclose($pipesList[$idx][2]);
        $exitCode = proc_close($proc);

        $decoded = json_decode((string) $stdout, true);
        if (!is_array($decoded)) {
            $decoded = ['ok' => false, 'code' => 500, 'raw' => trim($stdout . ' ' . $stderr), 'exit' => $exitCode];
        }
        $results[] = $decoded;
        if (!empty($decoded['subscription_id'])) {
            $createdSubIds[] = (int) $decoded['subscription_id'];
        }
    }

    $succeeded = array_values(array_filter($results, static fn (array $r): bool => !empty($r['ok']) && ($r['code'] ?? 0) === 201));
    $conflicts = array_values(array_filter($results, static fn (array $r): bool => empty($r['ok']) && ($r['code'] ?? 0) === 409));
    $errors = array_values(array_filter($results, static fn (array $r): bool => empty($r['ok']) && ($r['code'] ?? 0) !== 409));

    echo sprintf(
        "Workers: %d | Succeeded (201): %d | Conflicts (409): %d | Other errors: %d\n",
        $workerCount,
        count($succeeded),
        count($conflicts),
        count($errors)
    );

    if (!empty($errors)) {
        foreach ($errors as $err) {
            echo "  [ERR] " . json_encode($err) . "\n";
        }
    }

    $winnerSubId = (int) ($succeeded[0]['subscription_id'] ?? 0);
    $bookedCount = 0;
    if ($winnerSubId > 0) {
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE subscription_id = ? AND status = 'pending'");
        $cntStmt->execute([$winnerSubId]);
        $bookedCount = (int) $cntStmt->fetchColumn();
    }

    $pass = (count($succeeded) === 1)
        && (count($conflicts) === ($workerCount - 1))
        && empty($errors)
        && ($bookedCount === 12);

    if ($pass) {
        echo "[PASS] Exactly 1 of {$workerCount} parallel subscription attempts succeeded (sub #{$winnerSubId}, {$bookedCount} bookings reserved) and 9 failed cleanly with 409 conflict.\n";
    } else {
        echo "[FAIL] Concurrency invariant violated!\n";
    }
} finally {
    // Clean up all temporary bookings, slots, subscriptions, and users
    foreach ($createdSubIds as $subId) {
        $slotStmt = $pdo->prepare('SELECT slot_id FROM bookings WHERE subscription_id = ?');
        $slotStmt->execute([$subId]);
        $slotIds = $slotStmt->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare('DELETE FROM bookings WHERE subscription_id = ?')->execute([$subId]);
        $pdo->prepare('DELETE FROM subscriptions WHERE id = ?')->execute([$subId]);
        foreach ($slotIds as $slId) {
            $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([(int) $slId]);
        }
    }
    foreach ($tempStudentIds as $uid) {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
    }
}

exit(!empty($pass) ? 0 : 1);
