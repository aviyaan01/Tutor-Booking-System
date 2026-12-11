<?php
/**
 * PasswordReset model mirroring EmailToken for single-use SHA-256 hashed password reset tokens.
 * Tokens are valid for 30 minutes and strictly single-use.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class PasswordReset extends Model
{
    public const TTL_MINUTES = 30;

    /**
     * Store a SHA-256 hashed password reset token (30-minute default TTL) and return its inserted ID.
     */
    public function create(int $userId, string $tokenHash, int $ttlMinutes = self::TTL_MINUTES): int
    {
        $minutes = max(1, $ttlMinutes);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + ($minutes * 60));

        $stmt = $this->db()->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            trim($tokenHash),
            $expiresAt,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Find any reset row by its SHA-256 hash regardless of expiry or used state.
     */
    public function findByHash(string $tokenHash): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, token_hash, expires_at, used_at, created_at
             FROM password_resets
             WHERE token_hash = ?
             LIMIT 1'
        );
        $stmt->execute([trim($tokenHash)]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        return $row;
    }

    /**
     * Find an unused, unexpired password reset row by its SHA-256 hash.
     */
    public function findValidByHash(string $tokenHash): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, token_hash, expires_at, used_at, created_at
             FROM password_resets
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?
             LIMIT 1'
        );
        $stmt->execute([trim($tokenHash), $now]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        return $row;
    }

    /**
     * Atomically mark a token as used (single-use enforcement).
     */
    public function markUsed(int $id): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE password_resets
             SET used_at = ?
             WHERE id = ? AND used_at IS NULL'
        );
        $stmt->execute([gmdate('Y-m-d H:i:s'), $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Invalidate all remaining unused reset tokens for a user.
     */
    public function invalidateAllForUser(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE password_resets
             SET used_at = ?
             WHERE user_id = ? AND used_at IS NULL'
        );
        $stmt->execute([gmdate('Y-m-d H:i:s'), $userId]);
        return $stmt->rowCount();
    }

    /**
     * Purge expired tokens to keep the table clean.
     */
    public function purgeExpired(): int
    {
        $stmt = $this->db()->prepare('DELETE FROM password_resets WHERE expires_at < ?');
        $stmt->execute([gmdate('Y-m-d H:i:s')]);
        return $stmt->rowCount();
    }
}
