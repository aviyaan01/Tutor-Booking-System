<?php
/**
 * Subject model for catalog and admin management.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class Subject
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function allActive(): array
    {
        $stmt = $this->db->query(
            'SELECT id, name, description
             FROM subjects
             WHERE is_active = 1
             ORDER BY name ASC'
        );
        return $stmt->fetchAll();
    }

    public function all(): array
    {
        $stmt = $this->db->query(
            'SELECT s.id, s.name, s.description, s.is_active, s.created_at,
                    COUNT(DISTINCT ts.tutor_id) AS tutor_count
             FROM subjects s
             LEFT JOIN tutor_subjects ts ON ts.subject_id = s.id
             GROUP BY s.id
             ORDER BY s.name ASC'
        );
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, description, is_active FROM subjects WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name FROM subjects WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([trim($name)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, ?string $description): int
    {
        $stmt = $this->db->prepare('INSERT INTO subjects (name, description, is_active) VALUES (?, ?, 1)');
        $stmt->execute([trim($name), $description !== null ? trim($description) : null]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $name, ?string $description, bool $isActive): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE subjects SET name = ?, description = ?, is_active = ? WHERE id = ?'
        );
        $stmt->execute([
            trim($name),
            $description !== null ? trim($description) : null,
            $isActive ? 1 : 0,
            $id,
        ]);
        return $stmt->rowCount() >= 0;
    }

    public function isUsedInBookings(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM bookings WHERE subject_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
