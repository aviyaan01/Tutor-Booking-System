<?php
/**
 * TutorPlan model for monthly tutoring plans (12 or 15 classes/month).
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;

class TutorPlan extends Model
{
    public const ALLOWED_CLASSES = [12, 15];
    public const ALLOWED_MINUTES = [30, 45, 60, 90];
    public const MIN_PRICE = 500.00;
    public const MAX_PRICE = 50000.00;

    public function findById(int $planId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, classes_per_month, session_minutes, price, active, created_at, updated_at
             FROM tutor_plans
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$planId]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Return all plans (or active-only) for a tutor ordered by classes_per_month ASC.
     */
    public function getForTutor(int $tutorId, bool $activeOnly = false): array
    {
        $sql = 'SELECT id, tutor_id, classes_per_month, session_minutes, price, active, created_at, updated_at
                FROM tutor_plans
                WHERE tutor_id = ?';
        if ($activeOnly) {
            $sql .= ' AND active = 1';
        }
        $sql .= ' ORDER BY classes_per_month ASC';

        $stmt = $this->db()->prepare($sql);
        $stmt->execute([$tutorId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Return plans keyed by classes_per_month ([12 => ?array, 15 => ?array]).
     *
     * @return array<int, ?array<string, mixed>>
     */
    public function getKeyedForTutor(int $tutorId): array
    {
        $keyed = [12 => null, 15 => null];
        foreach ($this->getForTutor($tutorId, false) as $plan) {
            $cpm = (int) $plan['classes_per_month'];
            if (array_key_exists($cpm, $keyed)) {
                $keyed[$cpm] = $plan;
            }
        }
        return $keyed;
    }

    /**
     * Return the cheapest active monthly plan for a tutor, or null if none.
     */
    public function cheapestActiveForTutor(int $tutorId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, tutor_id, classes_per_month, session_minutes, price, active, created_at, updated_at
             FROM tutor_plans
             WHERE tutor_id = ? AND active = 1
             ORDER BY price ASC, classes_per_month ASC
             LIMIT 1'
        );
        $stmt->execute([$tutorId]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Batch-fetch cheapest active monthly price & count per tutor ID (avoids N+1 queries).
     *
     * @param int[] $tutorIds
     * @return array<int, array{min_monthly_price: float, active_plan_count: int}>
     */
    public function cheapestActiveMapForTutors(array $tutorIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $tutorIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare(
            "SELECT tutor_id, MIN(price) AS min_monthly_price, COUNT(*) AS active_plan_count
             FROM tutor_plans
             WHERE active = 1 AND tutor_id IN ({$placeholders})
             GROUP BY tutor_id"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['tutor_id']] = [
                'min_monthly_price' => round((float) $row['min_monthly_price'], 2),
                'active_plan_count' => (int) $row['active_plan_count'],
            ];
        }
        return $map;
    }

    public function hasActivePlan(int $tutorId): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1 FROM tutor_plans WHERE tutor_id = ? AND active = 1 LIMIT 1'
        );
        $stmt->execute([$tutorId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Insert or update a single monthly plan (12 or 15 classes/month) for a tutor.
     */
    public function upsert(int $tutorId, int $classesPerMonth, int $sessionMinutes, float $price, bool $active): array
    {
        if (!in_array($classesPerMonth, self::ALLOWED_CLASSES, true)) {
            throw new InvalidArgumentException('Classes per month must be 12 or 15.');
        }
        if (!in_array($sessionMinutes, self::ALLOWED_MINUTES, true)) {
            throw new InvalidArgumentException('Session length must be 30, 45, 60, or 90 minutes.');
        }
        $cleanPrice = round($price, 2);
        if ($cleanPrice < self::MIN_PRICE || $cleanPrice > self::MAX_PRICE) {
            throw new InvalidArgumentException('Monthly plan price must be between 500 and 50000 BDT.');
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 session_minutes = VALUES(session_minutes),
                 price = VALUES(price),
                 active = VALUES(active)'
        );
        $stmt->execute([
            $tutorId,
            $classesPerMonth,
            $sessionMinutes,
            number_format($cleanPrice, 2, '.', ''),
            $active ? 1 : 0,
        ]);

        $fetch = $this->db()->prepare(
            'SELECT id, tutor_id, classes_per_month, session_minutes, price, active, created_at, updated_at
             FROM tutor_plans
             WHERE tutor_id = ? AND classes_per_month = ?
             LIMIT 1'
        );
        $fetch->execute([$tutorId, $classesPerMonth]);
        $row = $fetch->fetch();
        return $row ? $this->normalizeRow($row) : [
            'tutor_id' => $tutorId,
            'classes_per_month' => $classesPerMonth,
            'session_minutes' => $sessionMinutes,
            'price' => $cleanPrice,
            'active' => $active,
        ];
    }

    /**
     * Atomically save both 12-class and 15-class plans and optional 1-hour trial rate (tutor_profiles.hourly_rate).
     *
     * @param array<int, array{classes_per_month:int, session_minutes:int, price:float, active:bool}> $plans
     */
    public function saveAllForTutor(int $tutorId, array $plans, ?float $trialHourlyRate = null): array
    {
        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $saved = [];
            foreach ($plans as $plan) {
                $saved[] = $this->upsert(
                    $tutorId,
                    (int) $plan['classes_per_month'],
                    (int) $plan['session_minutes'],
                    (float) $plan['price'],
                    (bool) $plan['active']
                );
            }

            if ($trialHourlyRate !== null) {
                $updTrial = $pdo->prepare(
                    'UPDATE tutor_profiles SET hourly_rate = ? WHERE user_id = ?'
                );
                $updTrial->execute([number_format(max(0.0, round($trialHourlyRate, 2)), 2, '.', ''), $tutorId]);
            }

            $pdo->commit();
            return $saved;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function perClassPrice(float $price, int $classesPerMonth): float
    {
        if ($classesPerMonth <= 0) {
            return 0.0;
        }
        return round($price / $classesPerMonth, 2);
    }

    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['tutor_id'] = (int) $row['tutor_id'];
        $row['classes_per_month'] = (int) $row['classes_per_month'];
        $row['session_minutes'] = (int) $row['session_minutes'];
        $row['price'] = round((float) $row['price'], 2);
        $row['per_class_price'] = self::perClassPrice($row['price'], $row['classes_per_month']);
        $row['active'] = !empty($row['active']);
        return $row;
    }
}
