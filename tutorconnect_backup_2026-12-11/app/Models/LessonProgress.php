<?php
/**
 * LessonProgress model tracking per-student lesson completions and course progress percentage.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class LessonProgress extends Model
{
    /**
     * Mark a lesson as completed for a student (idempotent).
     */
    public function markComplete(int $studentId, int $lessonId): bool
    {
        $stmt = $this->db()->prepare(
            'INSERT IGNORE INTO lesson_progress (student_id, lesson_id)
             VALUES (?, ?)'
        );
        return $stmt->execute([$studentId, $lessonId]);
    }

    /**
     * Remove a student's completion record for a lesson.
     */
    public function unmark(int $studentId, int $lessonId): bool
    {
        $stmt = $this->db()->prepare(
            'DELETE FROM lesson_progress
             WHERE student_id = ? AND lesson_id = ?'
        );
        $stmt->execute([$studentId, $lessonId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Return the list of completed lesson IDs for a student within a course.
     *
     * @return int[]
     */
    public function completedLessonIds(int $studentId, int $courseId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT lp.lesson_id
             FROM lesson_progress lp
             INNER JOIN lessons l ON l.id = lp.lesson_id
             WHERE lp.student_id = ? AND l.course_id = ?
             ORDER BY l.position ASC, l.id ASC'
        );
        $stmt->execute([$studentId, $courseId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Return completion percentage (0..100) for a student in a course.
     */
    public function percent(int $studentId, int $courseId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM lessons WHERE course_id = ?) AS total_lessons,
                (SELECT COUNT(*)
                 FROM lesson_progress lp
                 INNER JOIN lessons l ON l.id = lp.lesson_id
                 WHERE lp.student_id = ? AND l.course_id = ?) AS completed_lessons'
        );
        $stmt->execute([$courseId, $studentId, $courseId]);
        $row = $stmt->fetch();

        $total = (int) ($row['total_lessons'] ?? 0);
        if ($total <= 0) {
            return 0;
        }

        $completed = (int) ($row['completed_lessons'] ?? 0);
        return (int) max(0, min(100, round(($completed / $total) * 100)));
    }
}
