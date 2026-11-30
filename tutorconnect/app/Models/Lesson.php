<?php
/**
 * Lesson model for video lessons belonging to a recorded course.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use Throwable;

class Lesson extends Model
{
    /**
     * Create a new lesson and return its inserted ID.
     */
    public function create(array $data): int
    {
        $courseId = (int) $data['course_id'];
        $position = isset($data['position']) && (int) $data['position'] > 0
            ? (int) $data['position']
            : $this->nextPosition($courseId);

        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;
        $durationSeconds = isset($data['duration_seconds']) && $data['duration_seconds'] !== '' && $data['duration_seconds'] !== null
            ? max(0, (int) $data['duration_seconds'])
            : null;

        $stmt = $this->db()->prepare(
            'INSERT INTO lessons (
                course_id, title, description, video_path, duration_seconds,
                width, height, file_size, position, is_free_preview
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $courseId,
            trim((string) $data['title']),
            $description,
            trim((string) $data['video_path']),
            $durationSeconds,
            (int) $data['width'],
            (int) $data['height'],
            (int) $data['file_size'],
            $position,
            !empty($data['is_free_preview']) ? 1 : 0,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Update allowed fields on an existing lesson.
     */
    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [];

        if (array_key_exists('title', $data)) {
            $sets[] = 'title = ?';
            $params[] = trim((string) $data['title']);
        }

        if (array_key_exists('description', $data)) {
            $desc = $data['description'] !== null ? trim((string) $data['description']) : null;
            $sets[] = 'description = ?';
            $params[] = ($desc !== '' ? $desc : null);
        }

        if (array_key_exists('video_path', $data)) {
            $sets[] = 'video_path = ?';
            $params[] = trim((string) $data['video_path']);
        }

        if (array_key_exists('duration_seconds', $data)) {
            $sets[] = 'duration_seconds = ?';
            $params[] = ($data['duration_seconds'] !== '' && $data['duration_seconds'] !== null)
                ? max(0, (int) $data['duration_seconds'])
                : null;
        }

        if (array_key_exists('width', $data)) {
            $sets[] = 'width = ?';
            $params[] = (int) $data['width'];
        }

        if (array_key_exists('height', $data)) {
            $sets[] = 'height = ?';
            $params[] = (int) $data['height'];
        }

        if (array_key_exists('file_size', $data)) {
            $sets[] = 'file_size = ?';
            $params[] = (int) $data['file_size'];
        }

        if (array_key_exists('position', $data)) {
            $sets[] = 'position = ?';
            $params[] = max(1, (int) $data['position']);
        }

        if (array_key_exists('is_free_preview', $data)) {
            $sets[] = 'is_free_preview = ?';
            $params[] = !empty($data['is_free_preview']) ? 1 : 0;
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $id;
        $sql = 'UPDATE lessons SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $stmt = $this->db()->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Delete a lesson by ID and return its video_path so the caller can remove the file from disk.
     * Returns null if the lesson does not exist.
     */
    public function delete(int $id): ?string
    {
        $lesson = $this->findById($id);
        if (!$lesson) {
            return null;
        }

        $stmt = $this->db()->prepare('DELETE FROM lessons WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            return null;
        }

        return (string) $lesson['video_path'];
    }

    /**
     * Return all lessons for a course ordered by position ascending.
     */
    public function forCourse(int $courseId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, course_id, title, description, video_path, duration_seconds,
                    width, height, file_size, position, is_free_preview, created_at
             FROM lessons
             WHERE course_id = ?
             ORDER BY position ASC, id ASC'
        );
        $stmt->execute([$courseId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Find a single lesson by ID.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, course_id, title, description, video_path, duration_seconds,
                    width, height, file_size, position, is_free_preview, created_at
             FROM lessons
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Return the next available 1-based position for a course's lessons.
     */
    public function nextPosition(int $courseId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COALESCE(MAX(position), 0) + 1 FROM lessons WHERE course_id = ?'
        );
        $stmt->execute([$courseId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Reorder lessons within a course atomically inside a transaction.
     * Uses a two-phase unsigned position shift to avoid UNIQUE(course_id, position) collisions.
     *
     * @param int[] $orderedIds
     */
    public function reorder(int $courseId, array $orderedIds): bool
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $orderedIds),
            static fn(int $id): bool => $id > 0
        )));

        if (empty($cleanIds)) {
            throw new InvalidArgumentException('Ordered lesson IDs cannot be empty.');
        }

        $pdo = $this->db();
        $startedTransaction = !$pdo->inTransaction();

        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $existingStmt = $pdo->prepare(
                'SELECT id FROM lessons WHERE course_id = ? ORDER BY position ASC, id ASC'
            );
            $existingStmt->execute([$courseId]);
            $existingIds = array_map('intval', $existingStmt->fetchAll(\PDO::FETCH_COLUMN));

            if (empty($existingIds)) {
                throw new InvalidArgumentException('Course has no lessons to reorder.');
            }

            // Ensure every supplied ID belongs to this course
            $existingLookup = array_flip($existingIds);
            foreach ($cleanIds as $lessonId) {
                if (!isset($existingLookup[$lessonId])) {
                    throw new InvalidArgumentException("Lesson #{$lessonId} does not belong to course #{$courseId}.");
                }
            }

            // Append any unmentioned lessons at the end in their existing order
            $finalOrder = $cleanIds;
            $seen = array_flip($cleanIds);
            foreach ($existingIds as $existingId) {
                if (!isset($seen[$existingId])) {
                    $finalOrder[] = $existingId;
                }
            }

            $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(position), 0) FROM lessons WHERE course_id = ?');
            $maxStmt->execute([$courseId]);
            $tempBase = (int) $maxStmt->fetchColumn() + 100000;

            $updateStmt = $pdo->prepare(
                'UPDATE lessons SET position = ? WHERE id = ? AND course_id = ?'
            );

            // Phase 1: move all lessons to non-overlapping temporary positions
            foreach ($finalOrder as $index => $lessonId) {
                $updateStmt->execute([$tempBase + $index + 1, $lessonId, $courseId]);
            }

            // Phase 2: assign final sequential 1..N positions
            foreach ($finalOrder as $index => $lessonId) {
                $updateStmt->execute([$index + 1, $lessonId, $courseId]);
            }

            if ($startedTransaction) {
                $pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cast numeric and boolean fields consistently on a fetched lesson row.
     */
    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['duration_seconds'] = $row['duration_seconds'] !== null ? (int) $row['duration_seconds'] : null;
        $row['width'] = (int) $row['width'];
        $row['height'] = (int) $row['height'];
        $row['file_size'] = (int) $row['file_size'];
        $row['position'] = (int) $row['position'];
        $row['is_free_preview'] = (int) ($row['is_free_preview'] ?? 0) === 1;
        return $row;
    }
}
