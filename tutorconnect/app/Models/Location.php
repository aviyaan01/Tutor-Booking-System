<?php
/**
 * Location model for Bangladesh hierarchical locations (Division -> District -> Area).
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Location extends Model
{
    /**
     * Return direct children of $parentId (or top-level divisions when $parentId is null).
     */
    public function children(?int $parentId = null): array
    {
        if ($parentId === null) {
            $stmt = $this->db()->prepare(
                'SELECT id, parent_id, name, level
                 FROM locations
                 WHERE parent_id IS NULL
                 ORDER BY name ASC'
            );
            $stmt->execute();
        } else {
            $stmt = $this->db()->prepare(
                'SELECT id, parent_id, name, level
                 FROM locations
                 WHERE parent_id = ?
                 ORDER BY name ASC'
            );
            $stmt->execute([$parentId]);
        }

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Find a single location by ID.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, parent_id, name, level
             FROM locations
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Build a readable path string for a location (e.g. "Dhaka > Dhanmondi" or "Chattogram > Cumilla > Kotbari").
     * Consecutive duplicate names (such as Division "Dhaka" -> District "Dhaka") are collapsed.
     */
    public function pathString(int $id): string
    {
        $stmt = $this->db()->prepare(
            'SELECT l.name AS n0, p1.name AS n1, p2.name AS n2
             FROM locations l
             LEFT JOIN locations p1 ON p1.id = l.parent_id
             LEFT JOIN locations p2 ON p2.id = p1.parent_id
             WHERE l.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return '';
        }

        $rawParts = array_filter([
            $row['n2'] ?? null,
            $row['n1'] ?? null,
            $row['n0'] ?? null,
        ], static fn($v): bool => is_string($v) && trim($v) !== '');

        $parts = [];
        foreach ($rawParts as $part) {
            if (empty($parts) || end($parts) !== $part) {
                $parts[] = $part;
            }
        }

        return implode(' > ', $parts);
    }

    /**
     * Return all area-level locations directly under a district.
     */
    public function areasForDistrict(int $districtId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, parent_id, name, level
             FROM locations
             WHERE parent_id = ? AND level = ?
             ORDER BY name ASC'
        );
        $stmt->execute([$districtId, 'area']);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Search area-level locations by area, district, or division name.
     */
    public function searchAreas(string $q, int $limit = 20): array
    {
        $trimmed = trim($q);
        $limit = max(1, min(50, $limit));

        if ($trimmed === '') {
            $stmt = $this->db()->prepare(
                'SELECT a.id, a.parent_id, a.name, a.level,
                        d.name AS district_name,
                        v.name AS division_name
                 FROM locations a
                 LEFT JOIN locations d ON d.id = a.parent_id
                 LEFT JOIN locations v ON v.id = d.parent_id
                 WHERE a.level = ?
                 ORDER BY d.name ASC, a.name ASC
                 LIMIT ?'
            );
            $stmt->bindValue(1, 'area', PDO::PARAM_STR);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $trimmed);
            $like = '%' . $escaped . '%';
            $stmt = $this->db()->prepare(
                "SELECT a.id, a.parent_id, a.name, a.level,
                        d.name AS district_name,
                        v.name AS division_name
                 FROM locations a
                 LEFT JOIN locations d ON d.id = a.parent_id
                 LEFT JOIN locations v ON v.id = d.parent_id
                 WHERE a.level = ?
                   AND (a.name LIKE ? ESCAPE '!' OR COALESCE(d.name, '') LIKE ? ESCAPE '!' OR COALESCE(v.name, '') LIKE ? ESCAPE '!')
                 ORDER BY a.name ASC
                 LIMIT ?"
            );
            $stmt->bindValue(1, 'area', PDO::PARAM_STR);
            $stmt->bindValue(2, $like, PDO::PARAM_STR);
            $stmt->bindValue(3, $like, PDO::PARAM_STR);
            $stmt->bindValue(4, $like, PDO::PARAM_STR);
            $stmt->bindValue(5, $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        return array_map(static function (array $row): array {
            $rawParts = array_filter([
                $row['division_name'] ?? null,
                $row['district_name'] ?? null,
                $row['name'] ?? null,
            ], static fn($v): bool => is_string($v) && trim($v) !== '');

            $parts = [];
            foreach ($rawParts as $part) {
                if (empty($parts) || end($parts) !== $part) {
                    $parts[] = $part;
                }
            }

            return [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'name' => (string) $row['name'],
                'level' => (string) $row['level'],
                'district_name' => $row['district_name'] ?? null,
                'division_name' => $row['division_name'] ?? null,
                'path' => implode(' > ', $parts),
            ];
        }, $stmt->fetchAll());
    }

    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['parent_id'] = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        return $row;
    }
}
