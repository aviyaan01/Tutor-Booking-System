<?php
/**
 * Generic RateLimiter backed by the rate_limits table.
 * Used to throttle OTP sends/confirmations and verification email sends per user + IP.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Services;

use App\Core\Database;
use PDO;

class RateLimiter
{
    public const PURGE_AGE_SECONDS = 86400; // 24 hours

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Return true if the key has reached or exceeded $max hits within the last $windowSeconds.
     */
    public function tooMany(string $key, int $max, int $windowSeconds, ?int $now = null): bool
    {
        $cleanKey = $this->normalizeKey($key);
        $currentTime = $now ?? time();
        $cutoff = gmdate('Y-m-d H:i:s', $currentTime - max(1, $windowSeconds));

        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM rate_limits
             WHERE rate_key = ? AND created_at >= ?'
        );
        $stmt->execute([$cleanKey, $cutoff]);

        return (int) $stmt->fetchColumn() >= $max;
    }

    /**
     * Record a hit for $key and occasionally purge entries older than 24 hours.
     */
    public function hit(string $key, ?int $now = null): void
    {
        $cleanKey = $this->normalizeKey($key);
        $currentTime = $now ?? time();
        $timestamp = gmdate('Y-m-d H:i:s', $currentTime);

        $stmt = $this->db->prepare(
            'INSERT INTO rate_limits (rate_key, created_at) VALUES (?, ?)'
        );
        $stmt->execute([$cleanKey, $timestamp]);

        // Occasionally prune stale rows (roughly 5% of hits)
        if (random_int(1, 20) === 1) {
            $this->purgeOld($currentTime);
        }
    }

    /**
     * Return seconds remaining until the oldest active hit exits the window (0 if not blocked).
     */
    public function remainingSeconds(string $key, int $max, int $windowSeconds, ?int $now = null): int
    {
        $cleanKey = $this->normalizeKey($key);
        $currentTime = $now ?? time();
        $cutoff = gmdate('Y-m-d H:i:s', $currentTime - max(1, $windowSeconds));

        $stmt = $this->db->prepare(
            'SELECT created_at
             FROM rate_limits
             WHERE rate_key = ? AND created_at >= ?
             ORDER BY created_at DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $cleanKey, PDO::PARAM_STR);
        $stmt->bindValue(2, $cutoff, PDO::PARAM_STR);
        $stmt->bindValue(3, max(1, $max), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $nthHitAt = $rows[$max - 1]['created_at'] ?? null;
        if (!$nthHitAt) {
            return 0;
        }

        $unlockTs = strtotime((string) $nthHitAt . ' UTC') + $windowSeconds;
        return max(1, $unlockTs - $currentTime);
    }

    /**
     * Clear all recorded hits for a key.
     */
    public function clear(string $key): void
    {
        $stmt = $this->db->prepare('DELETE FROM rate_limits WHERE rate_key = ?');
        $stmt->execute([$this->normalizeKey($key)]);
    }

    /**
     * Purge rate_limits rows older than 24 hours.
     */
    public function purgeOld(?int $now = null): int
    {
        $currentTime = $now ?? time();
        $cutoff = gmdate('Y-m-d H:i:s', $currentTime - self::PURGE_AGE_SECONDS);
        $stmt = $this->db->prepare('DELETE FROM rate_limits WHERE created_at < ?');
        $stmt->execute([$cutoff]);
        return $stmt->rowCount();
    }

    private function normalizeKey(string $key): string
    {
        return mb_substr(strtolower(trim($key)), 0, 120);
    }
}
