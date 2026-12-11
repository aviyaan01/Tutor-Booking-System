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
     * Return registered domains for a single institution from institution_domains.
     *
     * @return string[]
     */
    public function domainsFor(int $institutionId): array
    {
        if ($institutionId <= 0) {
            return [];
        }
        try {
            $stmt = $this->db()->prepare(
                'SELECT domain
                 FROM institution_domains
                 WHERE institution_id = ?
                 ORDER BY domain ASC'
            );
            $stmt->execute([$institutionId]);
            return array_values(array_filter(array_map(
                static fn($d): string => strtolower(trim((string) $d)),
                $stmt->fetchAll(\PDO::FETCH_COLUMN)
            )));
        } catch (\Throwable $e) {
            // Fallback if institution_domains table not migrated yet
            $stmt = $this->db()->prepare('SELECT email_domain FROM institutions WHERE id = ? LIMIT 1');
            $stmt->execute([$institutionId]);
            $single = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
            return $single !== '' ? [$single] : [];
        }
    }

    /**
     * Replace all registered domains for an institution atomically inside institution_domains.
     *
     * @param string[] $domains
     */
    public function replaceDomains(int $institutionId, array $domains): void
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn($d): string => strtolower(ltrim(trim((string) $d), '@')),
            $domains
        ))));

        $pdo = $this->db();
        $inTx = $pdo->inTransaction();
        if (!$inTx) {
            $pdo->beginTransaction();
        }
        try {
            $del = $pdo->prepare('DELETE FROM institution_domains WHERE institution_id = ?');
            $del->execute([$institutionId]);

            if (!empty($clean)) {
                $ins = $pdo->prepare('INSERT IGNORE INTO institution_domains (institution_id, domain) VALUES (?, ?)');
                foreach ($clean as $dom) {
                    $ins->execute([$institutionId, $dom]);
                }
            }
            if (!$inTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if (!$inTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Batch-load domains map [institution_id => string[]] for an array of institution IDs.
     *
     * @param int[] $ids
     * @return array<int, string[]>
     */
    private function domainsMapForIds(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (empty($cleanIds)) {
            return [];
        }
        try {
            $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
            $stmt = $this->db()->prepare(
                "SELECT institution_id, domain
                 FROM institution_domains
                 WHERE institution_id IN ({$placeholders})
                 ORDER BY domain ASC"
            );
            $stmt->execute($cleanIds);
            $map = [];
            foreach ($stmt->fetchAll() as $r) {
                $iid = (int) $r['institution_id'];
                $map[$iid][] = strtolower(trim((string) $r['domain']));
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Return all institutions with tutor usage counts and multi-domains, optionally filtered by search query.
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
                    OR EXISTS (
                        SELECT 1 FROM institution_domains idom
                        WHERE idom.institution_id = i.id AND idom.domain LIKE ? ESCAPE '!'
                    )
                 ORDER BY i.name ASC"
            );
            $stmt->execute([$like, $like, $like]);
        }

        $rows = $stmt->fetchAll();
        $domMap = $this->domainsMapForIds(array_column($rows, 'id'));

        return array_map(function (array $row) use ($domMap): array {
            $norm = $this->normalizeRow($row);
            $iid = (int) $norm['id'];
            $norm['domains'] = $domMap[$iid] ?? [];
            $norm['email_domain'] = $norm['domains'][0] ?? null;
            $norm['tutor_count'] = (int) ($row['tutor_count'] ?? 0);
            return $norm;
        }, $rows);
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
        if (!$row) {
            return null;
        }
        $norm = $this->normalizeRow($row);
        $norm['domains'] = $this->domainsFor((int) $norm['id']);
        $norm['email_domain'] = $norm['domains'][0] ?? null;
        return $norm;
    }

    /**
     * Create a new institution (with optional list of domains in institution_domains) and return its ID.
     *
     * @param string|string[]|null $domains
     */
    public function create(string $name, string $type, $domains = null, bool $isActive = true): int
    {
        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException("Invalid institution type '{$type}'.");
        }

        $domainList = is_array($domains)
            ? $domains
            : ($domains !== null && trim((string) $domains) !== '' ? [trim((string) $domains)] : []);

        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO institutions (name, type, email_domain, is_active)
                 VALUES (?, ?, NULL, ?)'
            );
            $stmt->execute([
                trim($name),
                $cleanType,
                $isActive ? 1 : 0,
            ]);
            $id = (int) $pdo->lastInsertId();
            if (!empty($domainList)) {
                $this->replaceDomains($id, $domainList);
            }
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update an existing institution and replace its domains in institution_domains.
     *
     * @param string|string[]|null $domains
     */
    public function update(int $id, string $name, string $type, $domains = null, bool $isActive = true): bool
    {
        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException("Invalid institution type '{$type}'.");
        }

        $domainList = is_array($domains)
            ? $domains
            : ($domains !== null && trim((string) $domains) !== '' ? [trim((string) $domains)] : []);

        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE institutions
                 SET name = ?, type = ?, email_domain = NULL, is_active = ?
                 WHERE id = ?'
            );
            $ok = $stmt->execute([
                trim($name),
                $cleanType,
                $isActive ? 1 : 0,
                $id,
            ]);
            $this->replaceDomains($id, $domainList);
            $pdo->commit();
            return $ok;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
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
