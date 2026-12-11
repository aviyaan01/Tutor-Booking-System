<?php
/**
 * Notifier service for emitting in-app notifications on booking lifecycle events.
 */

namespace App\Services;

use App\Models\Notification;
use PDO;

class Notifier
{
    private Notification $notificationModel;
    private ?PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db;
        $this->notificationModel = new Notification($db);
    }

    public function notify(int $userId, string $message): int
    {
        return $this->notificationModel->create($userId, $message);
    }

    /**
     * Send an in-app notification to all active admin users.
     */
    public function notifyAdmins(string $message): int
    {
        $pdo = $this->db ?? \App\Core\Database::getConnection();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE role = ? AND status = ?');
        $stmt->execute(['admin', 'active']);
        $count = 0;
        foreach ($stmt->fetchAll() as $row) {
            $adminId = (int) ($row['id'] ?? 0);
            if ($adminId > 0) {
                $this->notify($adminId, $message);
                $count++;
            }
        }
        return $count;
    }

    public function bookingRequested(array $booking): ?int
    {
        $tutorId = (int) ($booking['tutor_id'] ?? 0);
        if ($tutorId <= 0) {
            return null;
        }
        $studentName = trim((string) ($booking['student_name'] ?? 'A student'));
        $when = $this->formatSlotTime($booking);

        return $this->notify($tutorId, "New booking request from {$studentName} for {$when}.");
    }

    public function bookingConfirmed(array $booking): ?int
    {
        $studentId = (int) ($booking['student_id'] ?? 0);
        if ($studentId <= 0) {
            return null;
        }
        $tutorName = trim((string) ($booking['tutor_name'] ?? 'Your tutor'));
        $when = $this->formatSlotTime($booking);

        return $this->notify($studentId, "{$tutorName} confirmed your booking for {$when}.");
    }

    public function bookingRejected(array $booking): ?int
    {
        $studentId = (int) ($booking['student_id'] ?? 0);
        if ($studentId <= 0) {
            return null;
        }
        $tutorName = trim((string) ($booking['tutor_name'] ?? 'Your tutor'));
        $when = $this->formatSlotTime($booking);

        return $this->notify($studentId, "{$tutorName} declined your booking request for {$when}.");
    }

    public function bookingCancelled(array $booking, int $actorUserId): ?int
    {
        $studentId = (int) ($booking['student_id'] ?? 0);
        $tutorId = (int) ($booking['tutor_id'] ?? 0);
        $when = $this->formatSlotTime($booking);

        if ($actorUserId === $studentId && $tutorId > 0) {
            $studentName = trim((string) ($booking['student_name'] ?? 'The student'));
            return $this->notify($tutorId, "{$studentName} cancelled the booking for {$when}.");
        }

        if ($actorUserId === $tutorId && $studentId > 0) {
            $tutorName = trim((string) ($booking['tutor_name'] ?? 'Your tutor'));
            return $this->notify($studentId, "{$tutorName} cancelled your booking for {$when}.");
        }

        return null;
    }

    public function bookingCompleted(array $booking): ?int
    {
        $studentId = (int) ($booking['student_id'] ?? 0);
        if ($studentId <= 0) {
            return null;
        }
        $tutorName = trim((string) ($booking['tutor_name'] ?? 'Your tutor'));
        $when = $this->formatSlotTime($booking);

        return $this->notify($studentId, "Your session with {$tutorName} on {$when} is completed. You can now leave a review!");
    }

    public function tutorVerificationApproved(int $tutorId): int
    {
        return $this->notify(
            $tutorId,
            'Congratulations! Your tutor profile has been verified. Students can now find and book you.'
        );
    }

    public function subjectRequestApproved(int $tutorId, string $subjectName, ?string $originalName = null): int
    {
        $cleanName = trim($subjectName);
        if ($originalName !== null && strcasecmp(trim($originalName), $cleanName) !== 0) {
            return $this->notify(
                $tutorId,
                'Your custom subject "' . trim($originalName) . '" was approved as "' . $cleanName . '" and is now visible on your public profile.'
            );
        }
        return $this->notify(
            $tutorId,
            'Your custom subject "' . $cleanName . '" was approved and is now visible on your public profile.'
        );
    }

    public function subjectRequestRejected(int $tutorId, string $subjectName): int
    {
        return $this->notify(
            $tutorId,
            'Your custom subject request "' . trim($subjectName) . '" was not approved and has been removed from your profile.'
        );
    }

    public function tutorVerificationRevoked(int $tutorId): int
    {
        return $this->notify(
            $tutorId,
            'Your tutor verification status was removed by an administrator. Please review your profile.'
        );
    }

    public function tutorVerificationRejected(int $tutorId, string $reason = ''): int
    {
        $cleanReason = trim($reason);
        $msg = $cleanReason !== ''
            ? "Your tutor verification request was declined: {$cleanReason}"
            : 'Your tutor verification request was declined. Please update your profile details and try again.';

        return $this->notify($tutorId, $msg);
    }

    /**
     * Notify both the owning tutor and the enrolled student when a course enrollment completes.
     */
    public function courseEnrolled(int $tutorId, int $studentId, string $courseTitle, string $paymentSummary = ''): void
    {
        $title = trim($courseTitle) !== '' ? trim($courseTitle) : 'your course';
        $suffix = trim($paymentSummary) !== '' ? ' (' . trim($paymentSummary) . ')' : '';
        if ($tutorId > 0) {
            $this->notify($tutorId, "New student enrolled in {$title}{$suffix}");
        }
        if ($studentId > 0) {
            $this->notify($studentId, "You are enrolled in {$title}{$suffix}");
        }
    }

    /**
     * Notify the owning tutor that their course was approved and published.
     */
    public function courseApproved(int $tutorId, string $courseTitle): int
    {
        $title = trim($courseTitle) !== '' ? trim($courseTitle) : 'your course';
        return $this->notify(
            $tutorId,
            "Your course \"{$title}\" has been approved and is now published!"
        );
    }

    /**
     * Notify the owning tutor that their course was rejected, including the admin's reason.
     */
    public function courseRejected(int $tutorId, string $courseTitle, string $reason): int
    {
        $title = trim($courseTitle) !== '' ? trim($courseTitle) : 'your course';
        $cleanReason = trim($reason);
        $msg = $cleanReason !== ''
            ? "Your course \"{$title}\" was rejected: {$cleanReason}"
            : "Your course \"{$title}\" was rejected. Please review and resubmit.";

        return $this->notify($tutorId, $msg);
    }

    private function formatSlotTime(array $booking): string
    {
        $startStr = (string) ($booking['start_time'] ?? '');
        $ts = $startStr !== '' ? strtotime($startStr) : false;
        if ($ts === false) {
            return 'your scheduled session';
        }
        return date('M j, Y H:i', $ts) . ' UTC';
    }
}
