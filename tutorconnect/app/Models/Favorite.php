<?php
/**
 * Favorite model for student-saved tutors and recorded courses.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

class Favorite extends Model
{
    public const VALID_TYPES = ['tutor', 'course'];

    /**
     * Check whether a user has saved a given tutor or course.
     */
    public function isFavorited(int $userId, string $type, int $targetId): bool
    {
        $cleanType = $this->assertValidType($type);
        $stmt = $this->db()->prepare(
            'SELECT 1 FROM favorites WHERE user_id = ? AND type = ? AND target_id = ? LIMIT 1'
        );
        $stmt->execute([$userId, $cleanType, $targetId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Return all saved target_ids for a user and type (as an int map [target_id => true]).
     *
     * @return array<int, bool>
     */
    public function getTargetMapForUser(int $userId, string $type): array
    {
        $cleanType = $this->assertValidType($type);
        $stmt = $this->db()->prepare(
            'SELECT target_id FROM favorites WHERE user_id = ? AND type = ?'
        );
        $stmt->execute([$userId, $cleanType]);
        $map = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $tid) {
            $map[(int) $tid] = true;
        }
        return $map;
    }

    /**
     * Toggle a favorite entry atomically. Returns true if saved, false if removed.
     */
    public function toggle(int $userId, string $type, int $targetId): bool
    {
        $cleanType = $this->assertValidType($type);

        $del = $this->db()->prepare(
            'DELETE FROM favorites WHERE user_id = ? AND type = ? AND target_id = ?'
        );
        $del->execute([$userId, $cleanType, $targetId]);
        if ($del->rowCount() > 0) {
            return false;
        }

        $ins = $this->db()->prepare(
            'INSERT IGNORE INTO favorites (user_id, type, target_id) VALUES (?, ?, ?)'
        );
        $ins->execute([$userId, $cleanType, $targetId]);
        return true;
    }

    /**
     * Return saved verified active tutors for /student/saved (newest saved first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSavedTutorsForUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT u.id AS user_id, u.name, u.avatar,
                    tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                    tp.verified, tp.avg_rating, tp.review_count,
                    f.created_at AS saved_at
             FROM favorites f
             INNER JOIN users u ON u.id = f.target_id
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             WHERE f.user_id = ? AND f.type = 'tutor'
               AND u.role = 'tutor' AND u.status = 'active' AND tp.verified = 1
             ORDER BY f.created_at DESC, f.id DESC"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $tutorModel = new TutorProfile($this->db());
        $planMap = [];
        try {
            $planMap = (new TutorPlan($this->db()))->cheapestActiveMapForTutors(
                array_map(static fn (array $r): int => (int) ($r['user_id'] ?? 0), $rows)
            );
        } catch (\Throwable $pe) {
            $planMap = [];
        }
        foreach ($rows as &$row) {
            $tid = (int) $row['user_id'];
            $row['user_id'] = $tid;
            $row['hourly_rate'] = (float) ($row['hourly_rate'] ?? 0);
            $row['min_monthly_price'] = isset($planMap[$tid]) ? (float) $planMap[$tid]['min_monthly_price'] : null;
            $row['has_active_plan'] = isset($planMap[$tid]);
            $row['avg_rating'] = round((float) ($row['avg_rating'] ?? 0), 1);
            $row['review_count'] = (int) ($row['review_count'] ?? 0);
            $row['verified'] = (int) ($row['verified'] ?? 0);
            $row['avatar_url'] = !empty($row['avatar']) ? upload_url((string) $row['avatar']) : null;
            $row['subjects'] = $tutorModel->getSubjects($tid);
            $row['is_favorited'] = true;
        }
        unset($row);

        return $rows;
    }

    /**
     * Return saved published courses for /student/saved (newest saved first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSavedCoursesForUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT c.id, c.tutor_id, c.subject_id, c.title, c.description, c.thumbnail,
                    c.price, COALESCE(c.rating_avg, 0.00) AS rating_avg, COALESCE(c.rating_count, 0) AS rating_count,
                    c.status, c.created_at, c.updated_at,
                    u.name AS tutor_name,
                    COALESCE(tp.verified, 0) AS tutor_verified,
                    s.name AS subject_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                    (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollment_count,
                    f.created_at AS saved_at
             FROM favorites f
             INNER JOIN courses c ON c.id = f.target_id
             INNER JOIN users u ON u.id = c.tutor_id
             LEFT JOIN tutor_profiles tp ON tp.user_id = c.tutor_id
             LEFT JOIN subjects s ON s.id = c.subject_id
             WHERE f.user_id = ? AND f.type = 'course'
               AND c.status = 'published' AND u.status = 'active'
             ORDER BY f.created_at DESC, f.id DESC"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['tutor_id'] = (int) $row['tutor_id'];
            $row['price'] = (float) ($row['price'] ?? 0);
            $row['rating_avg'] = round((float) ($row['rating_avg'] ?? 0), 2);
            $row['rating_count'] = (int) ($row['rating_count'] ?? 0);
            $row['lesson_count'] = (int) ($row['lesson_count'] ?? 0);
            $row['total_duration'] = (int) ($row['total_duration'] ?? 0);
            $row['enrollment_count'] = (int) ($row['enrollment_count'] ?? 0);
            $row['tutor_verified'] = (int) ($row['tutor_verified'] ?? 0) === 1;
            $row['thumbnail_url'] = !empty($row['thumbnail']) ? course_thumb_url((string) $row['thumbnail']) : null;
            $row['is_favorited'] = true;
        }
        unset($row);

        return $rows;
    }

    private function assertValidType(string $type): string
    {
        $clean = strtolower(trim($type));
        if (!in_array($clean, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException("Invalid favorite type '{$type}'.");
        }
        return $clean;
    }
}
