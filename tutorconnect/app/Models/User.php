<?php
/**
 * User model for authentication and admin user management.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class User
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, email, password_hash, role, is_active, created_at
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
        $stmt = $this->db->prepare(
            'SELECT id, name, email, role, is_active, created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, string $email, string $passwordHash, string $role): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, role, is_active)
             VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $passwordHash,
            $role,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function allForAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at,
                    tp.is_verified
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id = u.id
             ORDER BY u.created_at DESC, u.id DESC'
        );
        return $stmt->fetchAll();
    }

    public function setActive(int $userId, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE users SET is_active = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, $userId]);
        return $stmt->rowCount() > 0;
    }
}
