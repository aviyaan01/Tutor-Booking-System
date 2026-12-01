<?php
/**
 * Institution model for schools, colleges, universities, and coaching centers.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

class Institution extends Model
{
    public const VALID_TYPES = ['school', 'college', 'university', 'coaching', 'other'];

    /**
     * Return all active institutions ordered alphabetically by name.
     */
    public function activeList(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, type, email_domain, is_active
             FROM institutions
             WHERE is_active = ?
             ORDER BY name ASC'
        );
        $stmt->execute([1]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Return all institutions (active and inactive) for admin management.
     */
    public function all(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, type, email_domain, is_active
             FROM institutions
             ORDER BY name ASC'
        );
        $stmt->execute();
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Return all institutions with tutor usage counts, optionally filtered by search query.
     */
    public function allWithUsage(string $q = ''): array
    {
        $trimmed = trim($q);
        if ($trimmed === '') {
            $stmt = $this->db()->prepare(
                'SELECT i.id, i.name, i.type, i.email_domain, i.is_active,
                        (SELECT COUNT(*) FROM tutor_profiles tp WHERE tp.institution_id = i.id) AS tutor_count
                 FROM institutions i
                 ORDER BY i.name ASC'
            );
            $stmt->execute();
        } else {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $trimmed);
            $like = '%' . $escaped . '%';
            $stmt = $this->db()->prepare(
                "SELECT i.id, i.name, i.type, i.email_domain, i.is_active,
                        (SELECT COUNT(*) FROM tutor_profiles tp WHERE tp.institution_id = i.id) AS tutor_count
                 FROM institutions i
                 WHERE i.name LIKE ? ESCAPE '!'
                    OR i.type LIKE ? ESCAPE '!'
                    OR COALESCE(i.email_domain, '') LIKE ? ESCAPE '!'
                 ORDER BY i.name ASC"
            );
            $stmt->execute([$like, $like, $like]);
        }

        return array_map(function (array $row): array {
            $norm = $this->normalizeRow($row);
            $norm['tutor_count'] = (int) ($row['tutor_count'] ?? 0);
            return $norm;
        }, $stmt->fetchAll());
    }

    /**
     * Check whether an institution with the given name already exists (case-insensitive).
     */
    public function existsByName(string $name, ?int $excludeId = null): bool
    {
        $clean = strtolower(trim($name));
        if ($excludeId !== null) {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM institutions WHERE LOWER(name) = ? AND id <> ? LIMIT 1'
            );
            $stmt->execute([$clean, $excludeId]);
        } else {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM institutions WHERE LOWER(name) = ? LIMIT 1'
            );
            $stmt->execute([$clean]);
        }
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Return true if any tutor profile references this institution.
     */
    public function isUsedByTutors(int $id): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1 FROM tutor_profiles WHERE institution_id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Delete an unused institution by ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Find a single institution by ID.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, type, email_domain, is_active
             FROM institutions
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Create a new institution and return its inserted ID.
     */
    public function create(string $name, string $type, ?string $emailDomain = null, bool $isActive = true): int
    {
        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException("Invalid institution type '{$type}'.");
        }

        $cleanDomain = ($emailDomain !== null && trim($emailDomain) !== '')
            ? strtolower(ltrim(trim($emailDomain), '@'))
            : null;

        $stmt = $this->db()->prepare(
            'INSERT INTO institutions (name, type, email_domain, is_active)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($name),
            $cleanType,
            $cleanDomain,
            $isActive ? 1 : 0,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Update an existing institution.
     */
    public function update(int $id, string $name, string $type, ?string $emailDomain = null, bool $isActive = true): bool
    {
        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException("Invalid institution type '{$type}'.");
        }

        $cleanDomain = ($emailDomain !== null && trim($emailDomain) !== '')
            ? strtolower(ltrim(trim($emailDomain), '@'))
            : null;

        $stmt = $this->db()->prepare(
            'UPDATE institutions
             SET name = ?, type = ?, email_domain = ?, is_active = ?
             WHERE id = ?'
        );
        return $stmt->execute([
            trim($name),
            $cleanType,
            $cleanDomain,
            $isActive ? 1 : 0,
            $id,
        ]);
    }

    /**
     * Toggle an institution's is_active flag and return the new boolean state (or null if not found).
     */
    public function toggle(int $id): ?bool
    {
        $existing = $this->findById($id);
        if (!$existing) {
            return null;
        }

        $nextActive = !$existing['is_active'];
        $stmt = $this->db()->prepare('UPDATE institutions SET is_active = ? WHERE id = ?');
        $stmt->execute([$nextActive ? 1 : 0, $id]);

        return $nextActive;
    }

    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (int) ($row['is_active'] ?? 0) === 1;
        return $row;
    }
}
