<?php
/**
 * PhoneOtp model for simulated 6-digit phone verification codes (hashed only).
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class PhoneOtp extends Model
{
    /**
     * Store a new hashed OTP for a user and phone number, returning its inserted ID.
     */
    public function create(int $userId, string $phone, string $codeHash, ?int $ttlSeconds = null): int
    {
        $ttl = $ttlSeconds ?? (defined('OTP_TTL_SECONDS') ? (int) OTP_TTL_SECONDS : 300);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(30, $ttl));

        $stmt = $this->db()->prepare(
            'INSERT INTO phone_otps (user_id, phone, code_hash, expires_at, attempts)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            trim($phone),
            trim($codeHash),
            $expiresAt,
            0,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Return the most recent OTP record for a user.
     */
    public function latestForUser(int $userId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, phone, code_hash, expires_at, attempts, created_at
             FROM phone_otps
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['attempts'] = (int) $row['attempts'];
        return $row;
    }

    /**
     * Increment wrong attempt counter for an OTP row and return the updated count.
     */
    public function incrementAttempts(int $id): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE phone_otps SET attempts = attempts + 1 WHERE id = ?'
        );
        $stmt->execute([$id]);

        $readStmt = $this->db()->prepare('SELECT attempts FROM phone_otps WHERE id = ? LIMIT 1');
        $readStmt->execute([$id]);
        return (int) $readStmt->fetchColumn();
    }

    /**
     * Delete a single OTP record by ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM phone_otps WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Delete all OTP records belonging to a user (used after successful verification).
     */
    public function deleteForUser(int $userId): int
    {
        $stmt = $this->db()->prepare('DELETE FROM phone_otps WHERE user_id = ?');
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }
}
