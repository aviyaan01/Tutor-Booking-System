<?php
/**
 * CLI maintenance script: send 24-hour and 1-hour session reminders for confirmed bookings.
 * Emits both in-app notifications (Notifier) and emails (Mailer -> storage/logs/mail.log) to both parties,
 * and marks bookings.reminder_24h_sent / bookings.reminder_1h_sent atomically to prevent duplicates.
 *
 * Refuses to execute over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/send_reminders.php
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
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Database;
use App\Services\Mailer;
use App\Services\Notifier;

$venueLabels = [
    'student_home' => "Student's home",
    'tutor_place' => "Tutor's place",
    'public_place' => 'Public place',
    'campus' => 'Campus',
];

try {
    $pdo = Database::getConnection();
    $notifier = new Notifier($pdo);
    $mailer = new Mailer();

    $hasLocCols = false;
    try {
        $chk = $pdo->prepare('SELECT venue_type, meeting_place FROM bookings LIMIT 1');
        $chk->execute();
        $hasLocCols = true;
    } catch (\Throwable $e) {
        $hasLocCols = false;
    }

    $locSelect = $hasLocCols
        ? ', b.venue_type, b.meeting_place, loc_a.name AS area_name'
        : '';
    $locJoin = $hasLocCols
        ? 'LEFT JOIN locations loc_a ON loc_a.id = b.location_id'
        : '';

    $windows = [
        '24h' => [
            'column' => 'reminder_24h_sent',
            'label' => 'in 24 hours',
            'subjectPrefix' => 'Session reminder (24 hours)',
            'minMinutes' => 70,    // > 1h10m away so 1h window handles imminent sessions
            'maxMinutes' => 1500,  // up to 25h away so every-15m cron never misses
        ],
        '1h' => [
            'column' => 'reminder_1h_sent',
            'label' => 'in 1 hour',
            'subjectPrefix' => 'Session starting soon (1 hour)',
            'minMinutes' => 1,
            'maxMinutes' => 70,    // within ~1h10m so every-15m cron catches it cleanly
        ],
    ];

    $counts = ['24h' => 0, '1h' => 0];

    foreach ($windows as $key => $cfg) {
        $col = $cfg['column'];
        $stmt = $pdo->prepare(
            "SELECT b.id, b.student_id, b.tutor_id, b.meeting_link,
                    s.start_time, s.end_time,
                    stu.name AS student_name, stu.email AS student_email,
                    tut.name AS tutor_name, tut.email AS tutor_email{$locSelect}
             FROM bookings b
             INNER JOIN availability_slots s ON s.id = b.slot_id
             INNER JOIN users stu ON stu.id = b.student_id
             INNER JOIN users tut ON tut.id = b.tutor_id
             {$locJoin}
             WHERE b.status = 'confirmed'
               AND b.{$col} IS NULL
               AND s.start_time >= DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE)
               AND s.start_time <= DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE)
             ORDER BY s.start_time ASC"
        );
        $stmt->execute([$cfg['minMinutes'], $cfg['maxMinutes']]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $bookingId = (int) ($row['id'] ?? 0);
            $studentId = (int) ($row['student_id'] ?? 0);
            $tutorId = (int) ($row['tutor_id'] ?? 0);
            if ($bookingId <= 0 || $studentId <= 0 || $tutorId <= 0) {
                continue;
            }

            // Atomically claim reminder flag first to prevent duplicates across concurrent cron runs
            $claim = $pdo->prepare(
                "UPDATE bookings SET {$col} = UTC_TIMESTAMP() WHERE id = ? AND status = 'confirmed' AND {$col} IS NULL"
            );
            $claim->execute([$bookingId]);
            if ($claim->rowCount() !== 1) {
                continue;
            }

            $startTs = strtotime((string) ($row['start_time'] ?? '')) ?: time();
            $endTs = strtotime((string) ($row['end_time'] ?? '')) ?: ($startTs + 3600);
            $whenText = gmdate('D, M j, Y g:i A', $startTs) . ' – ' . gmdate('g:i A', $endTs) . ' UTC';

            $studentName = (string) ($row['student_name'] ?? 'Student');
            $studentEmail = (string) ($row['student_email'] ?? '');
            $tutorName = (string) ($row['tutor_name'] ?? 'Tutor');
            $tutorEmail = (string) ($row['tutor_email'] ?? '');

            $meetingLink = trim((string) ($row['meeting_link'] ?? ''));
            if ($meetingLink !== '') {
                $locationDetail = "Online meeting link: {$meetingLink}";
            } else {
                $vKey = (string) ($row['venue_type'] ?? '');
                $vLabel = $venueLabels[$vKey] ?? ($vKey !== '' ? ucfirst(str_replace('_', ' ', $vKey)) : 'In-person');
                $area = trim((string) ($row['area_name'] ?? ''));
                $place = trim((string) ($row['meeting_place'] ?? ''));
                $parts = array_values(array_filter([$vLabel, $area, $place]));
                $locationDetail = 'In-person venue: ' . (!empty($parts) ? implode(' - ', $parts) : 'See dashboard');
            }

            // 1. Notify Student (in-app + email)
            $notifier->notify(
                $studentId,
                "Reminder: Your session with {$tutorName} starts {$cfg['label']} ({$whenText}). {$locationDetail}"
            );
            if ($studentEmail !== '') {
                $mailer->send(
                    $studentEmail,
                    APP_NAME . ': ' . $cfg['subjectPrefix'] . " with {$tutorName}",
                    "Hi {$studentName},\n\n"
                    . "This is a reminder that your confirmed tutoring session with {$tutorName} starts {$cfg['label']}.\n"
                    . "When: {$whenText}\n"
                    . "{$locationDetail}\n\n"
                    . "— The " . APP_NAME . " Team"
                );
            }

            // 2. Notify Tutor (in-app + email)
            $notifier->notify(
                $tutorId,
                "Reminder: Your session with {$studentName} starts {$cfg['label']} ({$whenText}). {$locationDetail}"
            );
            if ($tutorEmail !== '') {
                $mailer->send(
                    $tutorEmail,
                    APP_NAME . ': ' . $cfg['subjectPrefix'] . " with {$studentName}",
                    "Hi {$tutorName},\n\n"
                    . "This is a reminder that your confirmed tutoring session with {$studentName} starts {$cfg['label']}.\n"
                    . "When: {$whenText}\n"
                    . "{$locationDetail}\n\n"
                    . "— The " . APP_NAME . " Team"
                );
            }

            $counts[$key]++;
        }
    }

    echo sprintf(
        "[%s UTC] Reminders sent — 24h: %d, 1h: %d\n",
        gmdate('Y-m-d H:i:s'),
        $counts['24h'],
        $counts['1h']
    );
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error running send_reminders.php: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
