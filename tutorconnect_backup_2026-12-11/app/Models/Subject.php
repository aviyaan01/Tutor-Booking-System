<?php
/**
 * Subject model for tutor subject assignment, search filters, and admin management.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class Subject extends Model
{
    public const MAX_CUSTOM_PER_SUBMIT = 3;
    public const MAX_PENDING_PER_TUTOR = 3;

    private ?bool $hasStatusColumn = null;

    public function hasStatusSchema(): bool
    {
        if ($this->hasStatusColumn !== null) {
            return $this->hasStatusColumn;
        }
        try {
            $stmt = $this->db()->prepare('SELECT status FROM subjects LIMIT 1');
            $stmt->execute();
            $this->hasStatusColumn = true;
        } catch (\Throwable $e) {
            $this->hasStatusColumn = false;
        }
        return $this->hasStatusColumn;
    }

    /**
     * Parse and validate a comma-separated string (or array) of custom subject names.
     * Rules: max 3 at a time, each 2-40 chars, letters/numbers/spaces/&/-/() only.
     *
     * @param string|array $raw
     * @return array{names: string[], errors: string[]}
     */
    public static function parseCustomSubjects($raw): array
    {
        $parts = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_string($item)) {
                    foreach (explode(',', $item) as $sub) {
                        $parts[] = $sub;
                    }
                }
            }
        } elseif (is_string($raw)) {
            if (trim($raw) !== '') {
                $parts = explode(',', $raw);
            }
        }

        $names = [];
        $seenLower = [];
        $errors = [];

        foreach ($parts as $part) {
            $clean = preg_replace('/\s+/', ' ', trim((string) $part));
            if ($clean === null || $clean === '') {
                continue;
            }
            $len = mb_strlen($clean);
            if ($len < 2 || $len > 40) {
                $errors[] = "Custom subject \"{$clean}\" must be between 2 and 40 characters.";
                continue;
            }
            if (!preg_match('/^[\p{L}\p{N} &\-\(\)]+$/u', $clean)) {
                $errors[] = "Custom subject \"{$clean}\" may only contain letters, numbers, spaces, &, -, and parentheses.";
                continue;
            }
            $lower = mb_strtolower($clean);
            if (!isset($seenLower[$lower])) {
                $seenLower[$lower] = true;
                $names[] = $clean;
            }
        }

        if (count($names) > self::MAX_CUSTOM_PER_SUBMIT) {
            $errors[] = 'You can add at most ' . self::MAX_CUSTOM_PER_SUBMIT . ' custom subjects at a time.';
        }

        return ['names' => $names, 'errors' => $errors];
    }

    public function allActive(): array
    {
        $where = $this->hasStatusSchema()
            ? 'WHERE is_active = ? AND status = ?'
            : 'WHERE is_active = ?';
        $params = $this->hasStatusSchema() ? [1, 'active'] : [1];

        $stmt = $this->db()->prepare(
            "SELECT id, name
             FROM subjects
             {$where}
             ORDER BY name ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function all(): array
    {
        $hasStatus = $this->hasStatusSchema();
        $where = $hasStatus ? "WHERE s.status = 'active'" : '';
        $selectCols = $hasStatus
            ? 's.id, s.name, s.is_active, s.status, s.requested_by, s.created_at'
            : 's.id, s.name, s.is_active';
        $groupCols = $hasStatus
            ? 's.id, s.name, s.is_active, s.status, s.requested_by, s.created_at'
            : 's.id, s.name, s.is_active';

        $stmt = $this->db()->prepare(
            "SELECT {$selectCols},
                    COUNT(DISTINCT ts.tutor_id) AS tutor_count
             FROM subjects s
             LEFT JOIN tutor_subjects ts ON ts.subject_id = s.id
             {$where}
             GROUP BY {$groupCols}
             ORDER BY LOWER(s.name) ASC, s.id ASC"
        );
        $stmt->execute();
        return array_map(static function (array $row) use ($hasStatus): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'is_active' => (int) ($row['is_active'] ?? 0) === 1,
                'status' => $hasStatus ? (string) ($row['status'] ?? 'active') : 'active',
                'requested_by' => $hasStatus && !empty($row['requested_by']) ? (int) $row['requested_by'] : null,
                'created_at' => $hasStatus ? ($row['created_at'] ?? null) : null,
                'tutor_count' => (int) ($row['tutor_count'] ?? 0),
            ];
        }, $stmt->fetchAll());
    }

    /**
     * Return all pending subject requests for admin review, with requester details.
     */
    public function pendingRequests(): array
    {
        if (!$this->hasStatusSchema()) {
            return [];
        }
        $stmt = $this->db()->prepare(
            'SELECT s.id, s.name, s.is_active, s.status, s.requested_by, s.created_at,
                    u.name AS requester_name, u.email AS requester_email,
                    COUNT(DISTINCT ts.tutor_id) AS tutor_count
             FROM subjects s
             LEFT JOIN users u ON u.id = s.requested_by
             LEFT JOIN tutor_subjects ts ON ts.subject_id = s.id
             WHERE s.status = ?
             GROUP BY s.id, s.name, s.is_active, s.status, s.requested_by, s.created_at, u.name, u.email
             ORDER BY s.created_at ASC, s.id ASC'
        );
        $stmt->execute(['pending']);
        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'is_active' => (int) ($row['is_active'] ?? 0) === 1,
                'status' => (string) ($row['status'] ?? 'pending'),
                'requested_by' => !empty($row['requested_by']) ? (int) $row['requested_by'] : null,
                'requester_name' => (string) ($row['requester_name'] ?? 'Tutor'),
                'requester_email' => (string) ($row['requester_email'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
                'tutor_count' => (int) ($row['tutor_count'] ?? 0),
            ];
        }, $stmt->fetchAll());
    }

    public function countPending(): int
    {
        if (!$this->hasStatusSchema()) {
            return 0;
        }
        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM subjects WHERE status = ?');
        $stmt->execute(['pending']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Return pending subjects currently linked to a given tutor (for their own profile editor).
     */
    public function pendingForTutor(int $tutorId): array
    {
        if (!$this->hasStatusSchema()) {
            return [];
        }
        $stmt = $this->db()->prepare(
            'SELECT s.id, s.name, s.status
             FROM subjects s
             INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
             WHERE ts.tutor_id = ? AND s.status = ?
             ORDER BY s.name ASC'
        );
        $stmt->execute([$tutorId, 'pending']);
        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'status' => (string) $row['status'],
            ];
        }, $stmt->fetchAll());
    }

    /**
     * Filter candidate IDs to pending subjects already linked to this tutor.
     *
     * @return int[]
     */
    public function filterOwnedPendingIds(int $tutorId, array $candidateIds): array
    {
        if (!$this->hasStatusSchema()) {
            return [];
        }
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $candidateIds),
            static fn(int $id): bool => $id > 0
        )));
        if (empty($cleanIds)) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db()->prepare(
            "SELECT s.id
             FROM subjects s
             INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
             WHERE ts.tutor_id = ? AND s.status = ? AND s.id IN ({$placeholders})"
        );
        $stmt->execute(array_merge([$tutorId, 'pending'], $cleanIds));
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function findById(int $id): ?array
    {
        $hasStatus = $this->hasStatusSchema();
        $selectCols = $hasStatus
            ? 's.id, s.name, s.is_active, s.status, s.requested_by, s.created_at'
            : 's.id, s.name, s.is_active';

        $stmt = $this->db()->prepare(
            "SELECT {$selectCols},
                    (SELECT COUNT(DISTINCT ts.tutor_id) FROM tutor_subjects ts WHERE ts.subject_id = s.id) AS tutor_count
             FROM subjects s
             WHERE s.id = ?
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'is_active' => (int) ($row['is_active'] ?? 0) === 1,
            'status' => $hasStatus ? (string) ($row['status'] ?? 'active') : 'active',
            'requested_by' => $hasStatus && !empty($row['requested_by']) ? (int) $row['requested_by'] : null,
            'created_at' => $hasStatus ? ($row['created_at'] ?? null) : null,
            'tutor_count' => (int) ($row['tutor_count'] ?? 0),
        ];
    }

    public function findByName(string $name): ?array
    {
        $hasStatus = $this->hasStatusSchema();
        $cols = $hasStatus ? 'id, name, is_active, status, requested_by' : 'id, name, is_active';
        $stmt = $this->db()->prepare(
            "SELECT {$cols}
             FROM subjects
             WHERE LOWER(name) = LOWER(?)
             LIMIT 1"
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
        if ($this->hasStatusSchema()) {
            $stmt = $this->db()->prepare(
                "SELECT id FROM subjects WHERE is_active = 1 AND status = 'active' AND id IN ({$placeholders})"
            );
        } else {
            $stmt = $this->db()->prepare(
                "SELECT id FROM subjects WHERE is_active = 1 AND id IN ({$placeholders})"
            );
        }
        $stmt->execute($cleanIds);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function create(string $name, bool $isActive = true): int
    {
        if ($this->hasStatusSchema()) {
            $stmt = $this->db()->prepare(
                'INSERT INTO subjects (name, is_active, status) VALUES (?, ?, ?)'
            );
            $stmt->execute([trim($name), $isActive ? 1 : 0, 'active']);
        } else {
            $stmt = $this->db()->prepare(
                'INSERT INTO subjects (name, is_active) VALUES (?, ?)'
            );
            $stmt->execute([trim($name), $isActive ? 1 : 0]);
        }
        return (int) $this->db()->lastInsertId();
    }

    /**
     * Approve a pending subject request (with optional rename).
     * Returns affected tutor IDs (requester + linked tutors) for notifications.
     *
     * @return array{subject: array, notify_tutor_ids: int[]}
     */
    public function approveRequest(int $id, ?string $newName = null): array
    {
        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $current = $this->findById($id);
            if (!$current) {
                throw new \RuntimeException('Subject not found.');
            }
            $finalName = $newName !== null ? trim($newName) : (string) $current['name'];

            $stmt = $pdo->prepare(
                'UPDATE subjects SET name = ?, status = ?, is_active = ? WHERE id = ?'
            );
            $stmt->execute([$finalName, 'active', 1, $id]);

            $tutorIds = $this->linkedTutorIds($id);
            if (!empty($current['requested_by'])) {
                $tutorIds[] = (int) $current['requested_by'];
            }
            $tutorIds = array_values(array_unique(array_filter($tutorIds, static fn(int $t): bool => $t > 0)));

            $pdo->commit();
            return [
                'subject' => $this->findById($id) ?? array_merge($current, ['name' => $finalName, 'status' => 'active', 'is_active' => true]),
                'notify_tutor_ids' => $tutorIds,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reject a pending subject request: sets status='rejected', is_active=0,
     * and removes it from tutor_subjects in a transaction.
     *
     * @return array{subject: array, notify_tutor_ids: int[]}
     */
    public function rejectRequest(int $id): array
    {
        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $current = $this->findById($id);
            if (!$current) {
                throw new \RuntimeException('Subject not found.');
            }

            $tutorIds = $this->linkedTutorIds($id);
            if (!empty($current['requested_by'])) {
                $tutorIds[] = (int) $current['requested_by'];
            }
            $tutorIds = array_values(array_unique(array_filter($tutorIds, static fn(int $t): bool => $t > 0)));

            $delStmt = $pdo->prepare('DELETE FROM tutor_subjects WHERE subject_id = ?');
            $delStmt->execute([$id]);

            $updStmt = $pdo->prepare('UPDATE subjects SET status = ?, is_active = ? WHERE id = ?');
            $updStmt->execute(['rejected', 0, $id]);

            $pdo->commit();
            return [
                'subject' => $this->findById($id) ?? array_merge($current, ['status' => 'rejected', 'is_active' => false, 'tutor_count' => 0]),
                'notify_tutor_ids' => $tutorIds,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return int[]
     */
    public function linkedTutorIds(int $subjectId): array
    {
        $stmt = $this->db()->prepare('SELECT DISTINCT tutor_id FROM tutor_subjects WHERE subject_id = ?');
        $stmt->execute([$subjectId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function update(int $id, string $name, bool $isActive): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE subjects SET name = ?, is_active = ? WHERE id = ?'
        );
        return $stmt->execute([trim($name), $isActive ? 1 : 0, $id]);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->db()->prepare('UPDATE subjects SET is_active = ? WHERE id = ?');
        return $stmt->execute([$isActive ? 1 : 0, $id]);
    }

    public function isUsedByTutors(int $id): bool
    {
        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM tutor_subjects WHERE subject_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
