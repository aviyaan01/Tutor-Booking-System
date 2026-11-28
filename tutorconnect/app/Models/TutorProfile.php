<?php
/**
 * TutorProfile model for tutor onboarding, subject replacement, search, and verification.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;

class TutorProfile extends Model
{
    public function createDefault(int $userId): void
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified)
             VALUES (?, ?, 25.00, ?, ?, 0, 0)'
        );
        $stmt->execute([$userId, '', 'online', '']);
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id, u.name, u.email, u.status, u.avatar,
                    tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                    tp.verified, tp.avg_rating, tp.review_count
             FROM users u
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             WHERE u.id = ? AND u.role = ?
             LIMIT 1'
        );
        $stmt->execute([$userId, 'tutor']);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $row['subjects'] = $this->getSubjects($userId);
        $row['subject_ids'] = array_map(static fn(array $s): int => (int) $s['id'], $row['subjects']);
        return $row;
    }

    public function getSubjects(int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT s.id, s.name
             FROM subjects s
             INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
             WHERE ts.tutor_id = ? AND s.is_active = 1
             ORDER BY s.name ASC'
        );
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    /**
     * Save tutor profile fields and replace the tutor's subject set atomically in a transaction.
     */
    public function saveTutorProfile(int $userId, array $data, array $subjectIds): void
    {
        $pdo = $this->db();
        $pdo->beginTransaction();

        try {
            $existsStmt = $pdo->prepare('SELECT 1 FROM tutor_profiles WHERE user_id = ? LIMIT 1');
            $existsStmt->execute([$userId]);

            if ($existsStmt->fetchColumn()) {
                $stmt = $pdo->prepare(
                    'UPDATE tutor_profiles
                     SET bio = ?, hourly_rate = ?, mode = ?, education = ?, experience_years = ?
                     WHERE user_id = ?'
                );
                $stmt->execute([
                    trim((string) $data['bio']),
                    (float) $data['hourly_rate'],
                    (string) $data['mode'],
                    trim((string) $data['education']),
                    (int) $data['experience_years'],
                    $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified)
                     VALUES (?, ?, ?, ?, ?, ?, 0)'
                );
                $stmt->execute([
                    $userId,
                    trim((string) $data['bio']),
                    (float) $data['hourly_rate'],
                    (string) $data['mode'],
                    trim((string) $data['education']),
                    (int) $data['experience_years'],
                ]);
            }

            // Replace tutor_subjects set inside the same transaction.
            $delStmt = $pdo->prepare('DELETE FROM tutor_subjects WHERE tutor_id = ?');
            $delStmt->execute([$userId]);

            $insStmt = $pdo->prepare('INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (?, ?)');
            foreach ($subjectIds as $subjectId) {
                $insStmt->execute([$userId, (int) $subjectId]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Search active, verified tutors using prepared statements and allowlisted sorting.
     */
    public function search(array $filters): array
    {
        $where = ['u.role = ?', 'u.status = ?', 'tp.verified = ?'];
        $params = ['tutor', 'active', 1];

        if (!empty($filters['subject_id'])) {
            $where[] = 'EXISTS (
                SELECT 1 FROM tutor_subjects ts_f
                INNER JOIN subjects s_f ON s_f.id = ts_f.subject_id AND s_f.is_active = 1
                WHERE ts_f.tutor_id = u.id AND ts_f.subject_id = ?
            )';
            $params[] = (int) $filters['subject_id'];
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== '' && is_numeric($filters['max_price'])) {
            $where[] = 'tp.hourly_rate <= ?';
            $params[] = (float) $filters['max_price'];
        }

        if (isset($filters['min_rating']) && $filters['min_rating'] !== '' && is_numeric($filters['min_rating'])) {
            $where[] = 'tp.avg_rating >= ?';
            $params[] = (float) $filters['min_rating'];
        }

        if (!empty($filters['mode']) && in_array($filters['mode'], ['online', 'offline', 'both'], true)) {
            if ($filters['mode'] === 'both') {
                $where[] = 'tp.mode = ?';
                $params[] = 'both';
            } else {
                $where[] = '(tp.mode = ? OR tp.mode = ?)';
                $params[] = $filters['mode'];
                $params[] = 'both';
            }
        }

        if (!empty($filters['q'])) {
            $like = '%' . trim((string) $filters['q']) . '%';
            $where[] = '(u.name LIKE ? OR tp.bio LIKE ? OR tp.education LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $orderBy = match ($filters['sort'] ?? 'rating') {
            'price_asc' => 'tp.hourly_rate ASC, tp.avg_rating DESC',
            'price_desc' => 'tp.hourly_rate DESC, tp.avg_rating DESC',
            default => 'tp.avg_rating DESC, tp.review_count DESC, u.name ASC',
        };

        $sql = 'SELECT u.id AS user_id, u.name, u.avatar,
                       tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                       tp.verified, tp.avg_rating, tp.review_count,
                       GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ", ") AS subject_names
                FROM users u
                INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                LEFT JOIN tutor_subjects ts ON ts.tutor_id = u.id
                LEFT JOIN subjects s ON s.id = ts.subject_id AND s.is_active = 1
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY u.id, u.name, u.avatar, tp.bio, tp.hourly_rate, tp.mode,
                         tp.education, tp.experience_years, tp.verified, tp.avg_rating, tp.review_count
                ORDER BY ' . $orderBy;

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listForAdmin(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id, u.name, u.email, u.status,
                    tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                    tp.verified, tp.avg_rating, tp.review_count,
                    GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ", ") AS subject_names
             FROM users u
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             LEFT JOIN tutor_subjects ts ON ts.tutor_id = u.id
             LEFT JOIN subjects s ON s.id = ts.subject_id
             WHERE u.role = ?
             GROUP BY u.id, u.name, u.email, u.status, tp.hourly_rate, tp.mode,
                      tp.education, tp.experience_years, tp.verified, tp.avg_rating, tp.review_count
             ORDER BY tp.verified ASC, u.created_at DESC'
        );
        $stmt->execute(['tutor']);
        return $stmt->fetchAll();
    }

    public function setVerified(int $tutorId, bool $verified): bool
    {
        $stmt = $this->db()->prepare('UPDATE tutor_profiles SET verified = ? WHERE user_id = ?');
        return $stmt->execute([$verified ? 1 : 0, $tutorId]);
    }
}
