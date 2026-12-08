<?php
/**
 * CourseReview model for enrolled-student course ratings & reviews.
 * One review per (course_id, student_id) with edit support and transactional avg/count recalculation.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class CourseReview extends Model
{
    public const MAX_COMMENT_LENGTH = 500;

    /**
     * Find a student's existing review for a course, if any.
     */
    public function findByCourseAndStudent(int $courseId, int $studentId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT cr.id, cr.course_id, cr.student_id, cr.rating, cr.comment, cr.created_at, cr.updated_at,
                    u.name AS student_name, u.avatar AS student_avatar
             FROM course_reviews cr
             INNER JOIN users u ON u.id = cr.student_id
             WHERE cr.course_id = ? AND cr.student_id = ?
             LIMIT 1'
        );
        $stmt->execute([$courseId, $studentId]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Return rating average, count, and 5-to-1 star breakdown for a course.
     *
     * @return array{rating_avg: float, rating_count: int, breakdown: array<int, int>}
     */
    public function getSummaryForCourse(int $courseId): array
    {
        $breakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $total = 0;
        $sum = 0;

        $stmt = $this->db()->prepare(
            'SELECT rating, COUNT(*) AS cnt
             FROM course_reviews
             WHERE course_id = ?
             GROUP BY rating'
        );
        $stmt->execute([$courseId]);
        foreach ($stmt->fetchAll() as $row) {
            $star = (int) ($row['rating'] ?? 0);
            $cnt = (int) ($row['cnt'] ?? 0);
            if ($star >= 1 && $star <= 5) {
                $breakdown[$star] = $cnt;
                $total += $cnt;
                $sum += ($star * $cnt);
            }
        }

        $avg = $total > 0 ? round($sum / $total, 2) : 0.0;

        return [
            'rating_avg' => $avg,
            'rating_count' => $total,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Paginated list of reviews for a course, newest first.
     *
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   total_pages: int
     * }
     */
    public function paginateForCourse(int $courseId, int $page = 1, int $perPage = 5): array
    {
        $perPage = max(1, min(20, $perPage));
        $page = max(1, $page);

        $countStmt = $this->db()->prepare('SELECT COUNT(*) FROM course_reviews WHERE course_id = ?');
        $countStmt->execute([$courseId]);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db()->prepare(
            'SELECT cr.id, cr.course_id, cr.student_id, cr.rating, cr.comment, cr.created_at, cr.updated_at,
                    u.name AS student_name, u.avatar AS student_avatar
             FROM course_reviews cr
             INNER JOIN users u ON u.id = cr.student_id
             WHERE cr.course_id = ?
             ORDER BY cr.updated_at DESC, cr.id DESC
             LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $courseId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map([$this, 'normalizeRow'], $stmt->fetchAll()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Create or update a student's review for a course inside a transaction and recompute
     * courses.rating_avg and courses.rating_count atomically.
     *
     * @return array{
     *   is_new: bool,
     *   review: array<string, mixed>,
     *   summary: array{rating_avg: float, rating_count: int, breakdown: array<int, int>}
     * }
     */
    public function upsertAndRecalculate(int $courseId, int $studentId, int $rating, ?string $comment): array
    {
        $pdo = $this->db();
        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            $cleanComment = $comment !== null ? trim($comment) : null;
            if ($cleanComment === '') {
                $cleanComment = null;
            }

            $existingStmt = $pdo->prepare(
                'SELECT id FROM course_reviews WHERE course_id = ? AND student_id = ? FOR UPDATE'
            );
            $existingStmt->execute([$courseId, $studentId]);
            $existingId = $existingStmt->fetchColumn();
            $isNew = ($existingId === false);

            if ($isNew) {
                $ins = $pdo->prepare(
                    'INSERT INTO course_reviews (course_id, student_id, rating, comment)
                     VALUES (?, ?, ?, ?)'
                );
                $ins->execute([$courseId, $studentId, $rating, $cleanComment]);
            } else {
                $upd = $pdo->prepare(
                    'UPDATE course_reviews
                     SET rating = ?, comment = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?'
                );
                $upd->execute([$rating, $cleanComment, (int) $existingId]);
            }

            $aggStmt = $pdo->prepare(
                'SELECT COALESCE(ROUND(AVG(rating), 2), 0.00) AS avg_rating,
                        COUNT(*) AS total_count
                 FROM course_reviews
                 WHERE course_id = ?'
            );
            $aggStmt->execute([$courseId]);
            $agg = $aggStmt->fetch() ?: ['avg_rating' => 0.00, 'total_count' => 0];

            $updCourse = $pdo->prepare(
                'UPDATE courses
                 SET rating_avg = ?, rating_count = ?
                 WHERE id = ?'
            );
            $updCourse->execute([
                number_format((float) ($agg['avg_rating'] ?? 0), 2, '.', ''),
                (int) ($agg['total_count'] ?? 0),
                $courseId,
            ]);

            if ($startedTx) {
                $pdo->commit();
            }

            return [
                'is_new' => $isNew,
                'review' => $this->findByCourseAndStudent($courseId, $studentId) ?? [],
                'summary' => $this->getSummaryForCourse($courseId),
            ];
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['course_id'] = (int) ($row['course_id'] ?? 0);
        $row['student_id'] = (int) ($row['student_id'] ?? 0);
        $row['rating'] = (int) ($row['rating'] ?? 0);
        $row['comment'] = isset($row['comment']) && $row['comment'] !== null ? (string) $row['comment'] : null;
        $row['student_avatar_url'] = !empty($row['student_avatar']) ? upload_url((string) $row['student_avatar']) : null;
        $ts = strtotime((string) ($row['updated_at'] ?? ($row['created_at'] ?? 'now')));
        $row['date_label'] = $ts ? date('M j, Y', $ts) : '';
        return $row;
    }
}
