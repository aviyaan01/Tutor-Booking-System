<?php
/**
 * UserIdentity model for external OAuth identities (e.g. Google 'sub').
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class UserIdentity
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Find an identity row by provider name and provider user ID (e.g. 'google', sub).
     *
     * @return array<string, mixed>|null
     */
    public function findByProvider(string $provider, string $providerUserId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id, provider, provider_user_id, email, created_at, last_login_at
             FROM user_identities
             WHERE provider = ? AND provider_user_id = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($provider)), trim($providerUserId)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find linked identities for a local user (optionally filtered by provider).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByUser(int $userId, ?string $provider = null): array
    {
        if ($provider !== null && trim($provider) !== '') {
            $stmt = $this->db->prepare(
                'SELECT id, user_id, provider, provider_user_id, email, created_at, last_login_at
                 FROM user_identities
                 WHERE user_id = ? AND provider = ?
                 ORDER BY id ASC'
            );
            $stmt->execute([$userId, strtolower(trim($provider))]);
            return $stmt->fetchAll();
        }

        $stmt = $this->db->prepare(
            'SELECT id, user_id, provider, provider_user_id, email, created_at, last_login_at
             FROM user_identities
             WHERE user_id = ?
             ORDER BY id ASC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Link a new external provider identity to a local user and return its ID.
     */
    public function create(int $userId, string $provider, string $providerUserId, string $email): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO user_identities (user_id, provider, provider_user_id, email, last_login_at)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $userId,
            strtolower(trim($provider)),
            mb_substr(trim($providerUserId), 0, 64, 'UTF-8'),
            mb_substr(strtolower(trim($email)), 0, 190, 'UTF-8'),
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Update last_login_at timestamp for an existing identity.
     */
    public function touchLogin(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE user_identities SET last_login_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$id]);
    }

    /**
     * Unlink an external provider identity from a user.
     */
    public function delete(int $userId, string $provider): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM user_identities WHERE user_id = ? AND provider = ?'
        );
        return $stmt->execute([$userId, strtolower(trim($provider))]);
    }
}
