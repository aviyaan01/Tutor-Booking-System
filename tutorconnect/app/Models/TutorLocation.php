<?php
/**
 * TutorLocation model managing the area-level service locations (up to MAX_TUTOR_AREAS)
 * for offline/both tutors. All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;
use Throwable;

class TutorLocation extends Model
{
    /**
     * Return all service areas assigned to a tutor with district/division names and path string.
     */
    public function forTutor(int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT a.id, a.parent_id, a.name, a.level,
                    d.name AS district_name,
                    v.name AS division_name
             FROM tutor_locations tl
             INNER JOIN locations a ON a.id = tl.location_id
             LEFT JOIN locations d ON d.id = a.parent_id
             LEFT JOIN locations v ON v.id = d.parent_id
             WHERE tl.tutor_id = ?
             ORDER BY d.name ASC, a.name ASC'
        );
        $stmt->execute([$tutorId]);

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

    /**
     * Atomically replace a tutor's service areas inside a transaction.
     * Enforces at most MAX_TUTOR_AREAS (5) and verifies every ID is a valid level='area' location.
     *
     * @param int[] $locationIds
     */
    public function replaceForTutor(int $tutorId, array $locationIds): bool
    {
        $maxAreas = defined('MAX_TUTOR_AREAS') ? (int) MAX_TUTOR_AREAS : 5;
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $locationIds),
            static fn(int $id): bool => $id > 0
        )));

        if (count($cleanIds) > $maxAreas) {
            throw new InvalidArgumentException("You can select at most {$maxAreas} service areas.");
        }

        $pdo = $this->db();
        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            if (!empty($cleanIds)) {
                $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
                $checkStmt = $pdo->prepare(
                    "SELECT id FROM locations WHERE level = ? AND id IN ({$placeholders})"
                );
                $checkStmt->bindValue(1, 'area', PDO::PARAM_STR);
                foreach ($cleanIds as $idx => $locId) {
                    $checkStmt->bindValue($idx + 2, $locId, PDO::PARAM_INT);
                }
                $checkStmt->execute();
                $validIds = array_map('intval', $checkStmt->fetchAll(PDO::FETCH_COLUMN));

                if (count($validIds) !== count($cleanIds)) {
                    throw new InvalidArgumentException('All selected locations must be valid area-level locations.');
                }
            }

            $delStmt = $pdo->prepare('DELETE FROM tutor_locations WHERE tutor_id = ?');
            $delStmt->execute([$tutorId]);

            if (!empty($cleanIds)) {
                $insStmt = $pdo->prepare(
                    'INSERT INTO tutor_locations (tutor_id, location_id) VALUES (?, ?)'
                );
                foreach ($cleanIds as $locId) {
                    $insStmt->execute([$tutorId, $locId]);
                }
            }

            if ($startedTx) {
                $pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
