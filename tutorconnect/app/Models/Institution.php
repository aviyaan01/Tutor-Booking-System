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
