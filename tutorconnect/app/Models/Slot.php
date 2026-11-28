<?php
/**
 * Slot model for availability_slots management and overlap prevention.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Slot extends Model
{
    public function findById(int $slotId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, start_time, end_time, status
             FROM availability_slots
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$slotId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Check whether [startTime, endTime) overlaps any existing slot for this tutor.
     */
    public function hasOverlap(int $tutorId, string $startTime, string $endTime, ?int $ignoreSlotId = null): bool
    {
        if ($ignoreSlotId !== null) {
            $stmt = $this->db()->prepare(
                'SELECT 1
                 FROM availability_slots
                 WHERE tutor_id = ? AND id <> ? AND start_time < ? AND end_time > ?
                 LIMIT 1'
            );
            $stmt->execute([$tutorId, $ignoreSlotId, $endTime, $startTime]);
        } else {
            $stmt = $this->db()->prepare(
                'SELECT 1
                 FROM availability_slots
                 WHERE tutor_id = ? AND start_time < ? AND end_time > ?
                 LIMIT 1'
            );
            $stmt->execute([$tutorId, $endTime, $startTime]);
        }

        return (bool) $stmt->fetchColumn();
    }

    public function create(int $tutorId, string $startTime, string $endTime, string $status = 'open'): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO availability_slots (tutor_id, start_time, end_time, status)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$tutorId, $startTime, $endTime, $status]);
        return (int) $this->db()->lastInsertId();
    }

    public function countUpcomingForTutor(int $tutorId, ?string $nowStr = null): int
    {
        $now = $nowStr ?? date('Y-m-d H:i:s');
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*)
             FROM availability_slots
             WHERE tutor_id = ? AND end_time > ?'
        );
        $stmt->execute([$tutorId, $now]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Fetch paginated upcoming slots for a tutor (ordered soonest first).
     *
     * @return array{slots:array, total:int, page:int, per_page:int, total_pages:int}
     */
    public function getUpcomingPaginated(int $tutorId, int $page = 1, int $perPage = 10, ?string $nowStr = null): array
    {
        $now = $nowStr ?? date('Y-m-d H:i:s');
        $perPage = max(1, $perPage);
        $total = $this->countUpcomingForTutor($tutorId, $now);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, start_time, end_time, status
             FROM availability_slots
             WHERE tutor_id = ? AND end_time > ?
             ORDER BY start_time ASC
             LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $tutorId, PDO::PARAM_INT);
        $stmt->bindValue(2, $now, PDO::PARAM_STR);
        $stmt->bindValue(3, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(4, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'slots' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function getOpenSlotsForTutor(int $tutorId, ?string $nowStr = null): array
    {
        $now = $nowStr ?? date('Y-m-d H:i:s');
        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, start_time, end_time, status
             FROM availability_slots
             WHERE tutor_id = ? AND status = ? AND start_time > ?
             ORDER BY start_time ASC'
        );
        $stmt->execute([$tutorId, 'open', $now]);
        return $stmt->fetchAll();
    }

    public function deleteOwned(int $slotId, int $tutorId): bool
    {
        $stmt = $this->db()->prepare(
            'DELETE FROM availability_slots WHERE id = ? AND tutor_id = ? AND status <> ?'
        );
        $stmt->execute([$slotId, $tutorId, 'booked']);
        return $stmt->rowCount() > 0;
    }

    /**
     * Delete a slot only if owned by $tutorId and currently 'open'.
     *
     * @return array{ok:bool, status:int, message:string, data:?array}
     */
    public function deleteOpenOwned(int $slotId, int $tutorId): array
    {
        $pdo = $this->db();
        $pdo->beginTransaction();

        try {
            $slot = $this->lockSlotForUpdate($slotId);
            if (!$slot) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Slot not found.', 'data' => null];
            }
            if ((int) $slot['tutor_id'] !== $tutorId) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 403, 'message' => 'You do not own this slot.', 'data' => null];
            }
            if ($slot['status'] !== 'open') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => 'Only open slots can be deleted.', 'data' => null];
            }

            $del = $pdo->prepare('DELETE FROM availability_slots WHERE id = ? AND tutor_id = ? AND status = ?');
            $del->execute([$slotId, $tutorId, 'open']);
            $pdo->commit();

            return ['ok' => true, 'status' => 200, 'message' => 'Slot deleted successfully.', 'data' => ['slot_id' => $slotId]];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Transition an owned slot between 'open' and 'blocked' atomically.
     *
     * @return array{ok:bool, status:int, message:string, data:?array}
     */
    public function setBlockedStatusOwned(int $slotId, int $tutorId, bool $block): array
    {
        $expectedCurrent = $block ? 'open' : 'blocked';
        $targetStatus = $block ? 'blocked' : 'open';
        $invalidStatusMsg = $block
            ? 'Only open slots can be blocked.'
            : 'Only blocked slots can be unblocked.';
        $successMsg = $block ? 'Slot blocked successfully.' : 'Slot unblocked successfully.';

        $pdo = $this->db();
        $pdo->beginTransaction();

        try {
            $slot = $this->lockSlotForUpdate($slotId);
            if (!$slot) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'message' => 'Slot not found.', 'data' => null];
            }
            if ((int) $slot['tutor_id'] !== $tutorId) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 403, 'message' => 'You do not own this slot.', 'data' => null];
            }
            if ($slot['status'] !== $expectedCurrent) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'message' => $invalidStatusMsg, 'data' => null];
            }

            $upd = $pdo->prepare('UPDATE availability_slots SET status = ? WHERE id = ? AND tutor_id = ?');
            $upd->execute([$targetStatus, $slotId, $tutorId]);
            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'message' => $successMsg,
                'data' => ['slot_id' => $slotId, 'status' => $targetStatus],
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function lockSlotForUpdate(int $slotId): ?array
    {
        $forUpdate = $this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, status FROM availability_slots WHERE id = ?' . $forUpdate
        );
        $stmt->execute([$slotId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
