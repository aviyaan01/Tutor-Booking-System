<?php
/**
 * Enrollment model tracking student enrollments in recorded courses.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Enrollment extends Model
{
    /**
     * Check whether a student is enrolled in a given course.
     */
    public function isEnrolled(int $studentId, int $courseId): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1
             FROM enrollments
             WHERE student_id = ? AND course_id = ?
             LIMIT 1'
        );
        $stmt->execute([$studentId, $courseId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Find an existing enrollment row for a student and course.
     */
    public function findByStudentAndCourse(int $studentId, int $courseId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, student_id, course_id, price_paid, created_at
             FROM enrollments
             WHERE student_id = ? AND course_id = ?
             LIMIT 1'
        );
        $stmt->execute([$studentId, $courseId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['student_id'] = (int) $row['student_id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['price_paid'] = (float) $row['price_paid'];
        return $row;
    }

    /**
     * Enroll a student in a course and return the inserted enrollment ID.
     */
    public function create(int $studentId, int $courseId, float $pricePaid = 0.0): int
    {
        $amount = number_format(max(0.0, $pricePaid), 2, '.', '');
        $stmt = $this->db()->prepare(
            'INSERT INTO enrollments (student_id, course_id, price_paid)
             VALUES (?, ?, ?)'
        );
        $stmt->execute([$studentId, $courseId, $amount]);
        return (int) $this->db()->lastInsertId();
    }

    /**
     * Paginated list of courses a student is enrolled in, with progress summary.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function forStudent(int $studentId, int $page = 1, int $perPage = 10): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $countStmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM enrollments WHERE student_id = ?'
        );
        $countStmt->execute([$studentId]);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $hasCertTable = false;
        try {
            $chk = $this->db()->prepare('SELECT 1 FROM certificates LIMIT 1');
            $chk->execute();
            $hasCertTable = true;
        } catch (\Throwable $e) {
            $hasCertTable = false;
        }

        $certSelect = $hasCertTable ? ', cert.code AS certificate_code, cert.issued_at AS certificate_issued_at' : '';
        $certJoin = $hasCertTable ? 'LEFT JOIN certificates cert ON cert.enrollment_id = e.id' : '';

        $sql = "SELECT e.id AS enrollment_id, e.student_id, e.course_id, e.price_paid,
                       e.created_at AS enrolled_at,
                       c.title, c.description, c.thumbnail, c.price, c.status AS course_status,
                       c.tutor_id, c.subject_id,
                       u.name AS tutor_name, u.avatar AS tutor_avatar,
                       s.name AS subject_name,
                       (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                       (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                       (SELECT COUNT(*)
                        FROM lesson_progress lp
                        INNER JOIN lessons l2 ON l2.id = lp.lesson_id
                        WHERE lp.student_id = e.student_id AND l2.course_id = c.id) AS completed_lessons{$certSelect}
                FROM enrollments e
                INNER JOIN courses c ON c.id = e.course_id
                INNER JOIN users u ON u.id = c.tutor_id
                LEFT JOIN subjects s ON s.id = c.subject_id
                {$certJoin}
                WHERE e.student_id = ?
                ORDER BY e.created_at DESC, e.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $this->db()->prepare($sql);
        $stmt->bindValue(1, $studentId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(static function (array $row): array {
            $lessonCount = (int) ($row['lesson_count'] ?? 0);
            $completedLessons = (int) ($row['completed_lessons'] ?? 0);
            $progressPercent = $lessonCount > 0
                ? (int) min(100, round(($completedLessons / $lessonCount) * 100))
                : 0;

            $row['enrollment_id'] = (int) $row['enrollment_id'];
            $row['student_id'] = (int) $row['student_id'];
            $row['course_id'] = (int) $row['course_id'];
            $row['tutor_id'] = (int) $row['tutor_id'];
            $row['subject_id'] = $row['subject_id'] !== null ? (int) $row['subject_id'] : null;
            $row['price_paid'] = (float) $row['price_paid'];
            $row['price'] = (float) $row['price'];
            $row['lesson_count'] = $lessonCount;
            $row['total_duration'] = (int) ($row['total_duration'] ?? 0);
            $row['completed_lessons'] = $completedLessons;
            $row['progress_percent'] = $progressPercent;
            $row['certificate_code'] = !empty($row['certificate_code']) ? (string) $row['certificate_code'] : null;
            return $row;
        }, $stmt->fetchAll());

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Count total enrollments for a course.
     */
    public function countForCourse(int $courseId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM enrollments WHERE course_id = ?'
        );
        $stmt->execute([$courseId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Return true if the course has at least one paid enrollment (price_paid > 0).
     */
    public function hasPaidEnrollments(int $courseId): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1
             FROM enrollments
             WHERE course_id = ? AND price_paid > ?
             LIMIT 1'
        );
        $stmt->execute([$courseId, '0.00']);
        return (bool) $stmt->fetchColumn();
    }
}
