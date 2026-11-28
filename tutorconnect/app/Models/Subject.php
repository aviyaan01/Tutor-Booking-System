<?php
/**
 * Subject model for tutor subject assignment, search filters, and admin management.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class Subject extends Model
{
    public function allActive(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name
             FROM subjects
             WHERE is_active = ?
             ORDER BY name ASC'
        );
        $stmt->execute([1]);
        return $stmt->fetchAll();
    }

    public function all(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT s.id, s.name, s.is_active,
                    COUNT(DISTINCT ts.tutor_id) AS tutor_count
             FROM subjects s
             LEFT JOIN tutor_subjects ts ON ts.subject_id = s.id
             GROUP BY s.id, s.name, s.is_active
             ORDER BY s.name ASC'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, is_active
             FROM subjects
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, is_active
             FROM subjects
             WHERE LOWER(name) = LOWER(?)
             LIMIT 1'
        );
        $stmt->execute([trim($name)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Filter an array of candidate IDs to only existing, active subject IDs.
     *
     * @return int[]
     */
    public function filterValidActiveIds(array $candidateIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $candidateIds),
            static fn(int $id): bool => $id > 0
        )));

        if (empty($cleanIds)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT id FROM subjects WHERE is_active = 1 AND id IN ({$placeholders})"
        );
        $stmt->execute($cleanIds);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function create(string $name, bool $isActive = true): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO subjects (name, is_active) VALUES (?, ?)'
        );
        $stmt->execute([trim($name), $isActive ? 1 : 0]);
        return (int) $this->db()->lastInsertId();
    }

    public function update(int $id, string $name, bool $isActive): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE subjects SET name = ?, is_active = ? WHERE id = ?'
        );
        return $stmt->execute([trim($name), $isActive ? 1 : 0, $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
