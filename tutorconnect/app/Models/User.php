<?php
/**
 * User model for authentication, profile updates, and admin account management.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

class User extends Model
{
    private const ALLOWED_ROLES = ['student', 'tutor', 'admin'];
    private const ALLOWED_STATUSES = ['active', 'suspended'];

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, email, password_hash, role, status, avatar, dark_mode, created_at
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, email, role, status, avatar, dark_mode, created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, string $email, string $passwordHash, string $role = 'student'): int
    {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            throw new InvalidArgumentException('Invalid user role.');
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO users (name, email, password_hash, role, status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $passwordHash,
            $role,
            'active',
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function emailExists(string $email, ?int $ignoreId = null): bool
    {
        $normalized = strtolower(trim($email));

        if ($ignoreId !== null) {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1'
            );
            $stmt->execute([$normalized, $ignoreId]);
        } else {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM users WHERE email = ? LIMIT 1'
            );
            $stmt->execute([$normalized]);
        }

        return (bool) $stmt->fetchColumn();
    }

    public function updateProfile(int $userId, string $name, string $email): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET name = ?, email = ? WHERE id = ?'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $userId,
        ]);

        return $stmt->rowCount() >= 0;
    }

    public function updatePassword(int $userId, string $passwordHash): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET password_hash = ? WHERE id = ?'
        );
        return $stmt->execute([$passwordHash, $userId]);
    }

    public function getPasswordHash(int $userId): ?string
    {
        $stmt = $this->db()->prepare(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    public function setStatus(int $userId, string $status): bool
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid user status.');
        }

        $stmt = $this->db()->prepare(
            'UPDATE users SET status = ? WHERE id = ?'
        );
        return $stmt->execute([$status, $userId]);
    }

    public function setAvatar(int $userId, ?string $avatarPath): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET avatar = ? WHERE id = ?'
        );
        return $stmt->execute([$avatarPath, $userId]);
    }

    public function setDarkMode(int $userId, bool $enabled): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET dark_mode = ? WHERE id = ?'
        );
        return $stmt->execute([$enabled ? 1 : 0, $userId]);
    }

    public function allForAdmin(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id, u.name, u.email, u.role, u.status, u.avatar, u.dark_mode, u.created_at,
                    tp.verified
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id = u.id
             ORDER BY u.created_at DESC, u.id DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
