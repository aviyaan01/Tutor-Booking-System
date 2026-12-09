<?php
/**
 * Coupon model for course-specific (tutor) and global (admin) course discount codes.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Coupon extends Model
{
    public const VALID_TYPES = ['percent', 'fixed'];

    /**
     * Normalize coupon code to uppercase trimmed string.
     */
    public static function normalizeCode(string $raw): string
    {
        return strtoupper(trim($raw));
    }

    /**
     * Check whether a normalized coupon code matches 3-30 uppercase alphanumeric/dash/underscore chars.
     */
    public static function isValidCodeFormat(string $code): bool
    {
        return (bool) preg_match('/^[A-Z0-9_-]{3,30}$/', $code);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT cp.id, cp.code, cp.type, cp.value, cp.course_id, cp.max_uses, cp.used_count,
                    cp.expires_at, cp.active, cp.created_by, cp.created_at,
                    c.title AS course_title, c.tutor_id AS course_tutor_id,
                    u.name AS creator_name, u.role AS creator_role
             FROM coupons cp
             LEFT JOIN courses c ON c.id = cp.course_id
             INNER JOIN users u ON u.id = cp.created_by
             WHERE cp.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    public function findByCode(string $code): ?array
    {
        $clean = self::normalizeCode($code);
        if ($clean === '') {
            return null;
        }
        $stmt = $this->db()->prepare(
            'SELECT cp.id, cp.code, cp.type, cp.value, cp.course_id, cp.max_uses, cp.used_count,
                    cp.expires_at, cp.active, cp.created_by, cp.created_at
             FROM coupons cp
             WHERE cp.code = ?
             LIMIT 1'
        );
        $stmt->execute([$clean]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Lock coupon row FOR UPDATE inside an active transaction before incrementing used_count.
     */
    public function findByCodeForUpdate(string $code): ?array
    {
        $clean = self::normalizeCode($code);
        if ($clean === '') {
            return null;
        }
        $stmt = $this->db()->prepare(
            'SELECT cp.id, cp.code, cp.type, cp.value, cp.course_id, cp.max_uses, cp.used_count,
                    cp.expires_at, cp.active, cp.created_by, cp.created_at
             FROM coupons cp
             WHERE cp.code = ?
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([$clean]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Atomically increment used_count while enforcing active, max_uses, and expires_at at DB level.
     */
    public function incrementUsedAtomic(int $couponId): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE coupons
             SET used_count = used_count + 1
             WHERE id = ?
               AND active = 1
               AND (max_uses IS NULL OR used_count < max_uses)
               AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())'
        );
        $stmt->execute([$couponId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Evaluate whether a coupon applies to a course and compute server-authoritative discount.
     *
     * @return array{
     *   valid: bool,
     *   error: ?string,
     *   original_price: float,
     *   discount_amount: float,
     *   final_price: float,
     *   is_free: bool
     * }
     */
    public static function evaluateForCourse(array $coupon, int $courseId, float $coursePrice, ?int $nowTs = null): array
    {
        $original = round(max(0.0, $coursePrice), 2);
        $now = $nowTs ?? time();

        if (empty($coupon['active'])) {
            return [
                'valid' => false,
                'error' => 'This coupon is inactive.',
                'original_price' => $original,
                'discount_amount' => 0.0,
                'final_price' => $original,
                'is_free' => false,
            ];
        }

        $couponCourseId = isset($coupon['course_id']) && $coupon['course_id'] !== null
            ? (int) $coupon['course_id']
            : null;
        if ($couponCourseId !== null && $couponCourseId !== $courseId) {
            return [
                'valid' => false,
                'error' => 'This coupon is not valid for this course.',
                'original_price' => $original,
                'discount_amount' => 0.0,
                'final_price' => $original,
                'is_free' => false,
            ];
        }

        if (!empty($coupon['expires_at'])) {
            $expTs = strtotime((string) $coupon['expires_at'] . ' UTC');
            if ($expTs !== false && $expTs <= $now) {
                return [
                    'valid' => false,
                    'error' => 'This coupon has expired.',
                    'original_price' => $original,
                    'discount_amount' => 0.0,
                    'final_price' => $original,
                    'is_free' => false,
                ];
            }
        }

        $maxUses = isset($coupon['max_uses']) && $coupon['max_uses'] !== null ? (int) $coupon['max_uses'] : null;
        $usedCount = (int) ($coupon['used_count'] ?? 0);
        if ($maxUses !== null && $usedCount >= $maxUses) {
            return [
                'valid' => false,
                'error' => 'This coupon has reached its maximum usage limit.',
                'original_price' => $original,
                'discount_amount' => 0.0,
                'final_price' => $original,
                'is_free' => false,
            ];
        }

        $type = strtolower((string) ($coupon['type'] ?? ''));
        $value = max(0.0, (float) ($coupon['value'] ?? 0));

        if ($type === 'percent') {
            $pct = min(100.0, $value);
            $discount = round(($original * $pct) / 100.0, 2);
            if ($pct >= 100.0) {
                $discount = $original;
            }
        } elseif ($type === 'fixed') {
            $discount = round(min($original, $value), 2);
        } else {
            return [
                'valid' => false,
                'error' => 'Invalid coupon configuration.',
                'original_price' => $original,
                'discount_amount' => 0.0,
                'final_price' => $original,
                'is_free' => false,
            ];
        }

        $finalPrice = max(0.0, round($original - $discount, 2));
        if ($finalPrice <= 0.0001) {
            $finalPrice = 0.0;
            $discount = $original;
        }

        return [
            'valid' => true,
            'error' => null,
            'original_price' => $original,
            'discount_amount' => $discount,
            'final_price' => $finalPrice,
            'is_free' => $finalPrice <= 0.0001,
        ];
    }

    /**
     * List coupons belonging to courses owned by a tutor.
     */
    public function listForTutor(int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT cp.id, cp.code, cp.type, cp.value, cp.course_id, cp.max_uses, cp.used_count,
                    cp.expires_at, cp.active, cp.created_by, cp.created_at,
                    c.title AS course_title, c.price AS course_price, c.tutor_id AS course_tutor_id
             FROM coupons cp
             INNER JOIN courses c ON c.id = cp.course_id
             WHERE c.tutor_id = ?
             ORDER BY cp.created_at DESC, cp.id DESC'
        );
        $stmt->execute([$tutorId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * List all coupons (global + course-specific) for admin management.
     */
    public function listAllForAdmin(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT cp.id, cp.code, cp.type, cp.value, cp.course_id, cp.max_uses, cp.used_count,
                    cp.expires_at, cp.active, cp.created_by, cp.created_at,
                    c.title AS course_title, c.price AS course_price,
                    u.name AS creator_name, u.role AS creator_role
             FROM coupons cp
             LEFT JOIN courses c ON c.id = cp.course_id
             INNER JOIN users u ON u.id = cp.created_by
             ORDER BY cp.course_id IS NOT NULL ASC, cp.created_at DESC, cp.id DESC'
        );
        $stmt->execute();
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Create a new coupon and return its inserted ID.
     */
    public function create(array $data): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO coupons (code, type, value, course_id, max_uses, used_count, expires_at, active, created_by)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)'
        );
        $stmt->execute([
            self::normalizeCode((string) $data['code']),
            (string) $data['type'],
            number_format((float) $data['value'], 2, '.', ''),
            $data['course_id'] !== null ? (int) $data['course_id'] : null,
            $data['max_uses'] !== null ? (int) $data['max_uses'] : null,
            $data['expires_at'] !== null ? (string) $data['expires_at'] : null,
            !empty($data['active']) ? 1 : 0,
            (int) $data['created_by'],
        ]);
        return (int) $this->db()->lastInsertId();
    }

    public function setActive(int $id, bool $active): bool
    {
        $stmt = $this->db()->prepare('UPDATE coupons SET active = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, $id]);
        return $stmt->rowCount() > 0;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM coupons WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['value'] = (float) $row['value'];
        $row['course_id'] = $row['course_id'] !== null ? (int) $row['course_id'] : null;
        $row['max_uses'] = $row['max_uses'] !== null ? (int) $row['max_uses'] : null;
        $row['used_count'] = (int) ($row['used_count'] ?? 0);
        $row['active'] = !empty($row['active']);
        $row['created_by'] = (int) ($row['created_by'] ?? 0);
        if (array_key_exists('course_tutor_id', $row) && $row['course_tutor_id'] !== null) {
            $row['course_tutor_id'] = (int) $row['course_tutor_id'];
        }
        return $row;
    }
}
