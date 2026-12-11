<?php
/**
 * LoginThrottle: rate-limits repeated failed login attempts by email + IP
 * using the login_attempts table and PDO prepared statements.
 */

namespace App\Services;

use App\Core\Database;
use PDO;

class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;      // 15 minutes
    public const CLEANUP_AGE_SECONDS = 86400; // 1 day

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Check whether the email + IP pair has reached 5 failed attempts within 15 minutes.
     */
    public function isBlocked(string $email, string $ip, ?int $now = null): bool
    {
        $currentTime = $now ?? time();
        $cutoff = date('Y-m-d H:i:s', $currentTime - self::WINDOW_SECONDS);

        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM login_attempts
             WHERE email = ? AND ip = ? AND attempted_at >= ?'
        );
        $stmt->execute([$this->normalizeEmail($email), trim($ip), $cutoff]);

        return (int) $stmt->fetchColumn() >= self::MAX_ATTEMPTS;
    }

    /**
     * Compute whole minutes remaining until the oldest active attempt exits the 15-minute window.
     */
    public function remainingMinutes(string $email, string $ip, ?int $now = null): int
    {
        $currentTime = $now ?? time();
        $cutoff = date('Y-m-d H:i:s', $currentTime - self::WINDOW_SECONDS);

        $stmt = $this->db->prepare(
            'SELECT attempted_at
             FROM login_attempts
             WHERE email = ? AND ip = ? AND attempted_at >= ?
             ORDER BY attempted_at DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $this->normalizeEmail($email), PDO::PARAM_STR);
        $stmt->bindValue(2, trim($ip), PDO::PARAM_STR);
        $stmt->bindValue(3, $cutoff, PDO::PARAM_STR);
        $stmt->bindValue(4, self::MAX_ATTEMPTS, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $fifthAttemptAt = $rows[self::MAX_ATTEMPTS - 1]['attempted_at'] ?? null;

        if (!$fifthAttemptAt) {
            return 0;
        }

        $unlockTimestamp = strtotime((string) $fifthAttemptAt) + self::WINDOW_SECONDS;
        $secondsRemaining = max(1, $unlockTimestamp - $currentTime);

        return (int) ceil($secondsRemaining / 60);
    }

    /**
     * Return user-facing lockout message if blocked, or null if login may proceed.
     */
    public function getLockoutMessage(string $email, string $ip, ?int $now = null): ?string
    {
        if (!$this->isBlocked($email, $ip, $now)) {
            return null;
        }

        $minutes = max(1, $this->remainingMinutes($email, $ip, $now));
        return "Too many attempts. Try again in {$minutes} minutes.";
    }

    /**
     * Record a failed login attempt and occasionally prune entries older than 1 day.
     */
    public function recordFailure(string $email, string $ip, ?int $now = null): void
    {
        $currentTime = $now ?? time();
        $attemptedAt = date('Y-m-d H:i:s', $currentTime);

        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$this->normalizeEmail($email), trim($ip), $attemptedAt]);

        // Occasionally clean up records older than 1 day (roughly 5% of failed logins).
        if (random_int(1, 20) === 1) {
            $this->pruneOldAttempts($currentTime);
        }
    }

    /**
     * Clear recorded failed attempts for this email + IP after a successful login.
     */
    public function clear(string $email, string $ip): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM login_attempts WHERE email = ? AND ip = ?'
        );
        $stmt->execute([$this->normalizeEmail($email), trim($ip)]);
    }

    /**
     * Delete failed login attempt records older than 1 day.
     */
    public function pruneOldAttempts(?int $now = null): int
    {
        $currentTime = $now ?? time();
        $cutoff = date('Y-m-d H:i:s', $currentTime - self::CLEANUP_AGE_SECONDS);

        $stmt = $this->db->prepare(
            'DELETE FROM login_attempts WHERE attempted_at < ?'
        );
        $stmt->execute([$cutoff]);

        return $stmt->rowCount();
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
