<?php
/**
 * EmailToken model for single-use hashed email verification links (account & institution email).
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class EmailToken extends Model
{
    /**
     * Store a hashed email verification token and return its inserted ID.
     */
    public function create(
        int $userId,
        string $email,
        string $tokenHash,
        string $purpose,
        ?int $ttlHours = null
    ): int {
        $hours = $ttlHours ?? (defined('EMAIL_TOKEN_TTL_HOURS') ? (int) EMAIL_TOKEN_TTL_HOURS : 24);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (max(1, $hours) * 3600));

        $stmt = $this->db()->prepare(
            'INSERT INTO email_tokens (user_id, email, token_hash, purpose, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            strtolower(trim($email)),
            trim($tokenHash),
            trim($purpose),
            $expiresAt,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Find any token row by its SHA-256 hash regardless of expiry or used state (for specific error messages).
     */
    public function findByHash(string $tokenHash): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, email, token_hash, purpose, expires_at, used_at, created_at
             FROM email_tokens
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
     * Find an unused, unexpired token by its SHA-256 hash (optionally scoped to a purpose).
     */
    public function findValidByHash(string $tokenHash, ?string $purpose = null): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($purpose !== null && trim($purpose) !== '') {
            $stmt = $this->db()->prepare(
                'SELECT id, user_id, email, token_hash, purpose, expires_at, used_at, created_at
                 FROM email_tokens
                 WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > ?
                 LIMIT 1'
            );
            $stmt->execute([trim($tokenHash), trim($purpose), $now]);
        } else {
            $stmt = $this->db()->prepare(
                'SELECT id, user_id, email, token_hash, purpose, expires_at, used_at, created_at
                 FROM email_tokens
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?
                 LIMIT 1'
            );
            $stmt->execute([trim($tokenHash), $now]);
        }

        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        return $row;
    }

    /**
     * Mark a token as used (single-use enforcement).
     */
    public function markUsed(int $id): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE email_tokens
             SET used_at = ?
             WHERE id = ? AND used_at IS NULL'
        );
        $stmt->execute([gmdate('Y-m-d H:i:s'), $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Delete expired tokens to keep the table clean.
     */
    public function purgeExpired(): int
    {
        $stmt = $this->db()->prepare('DELETE FROM email_tokens WHERE expires_at < ?');
        $stmt->execute([gmdate('Y-m-d H:i:s')]);
        return $stmt->rowCount();
    }
}
