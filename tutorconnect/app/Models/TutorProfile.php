<?php
/**
 * TutorProfile model for search, profile management, and admin verification.
 */

namespace App\Models;

use App\Core\Database;
use PDO;

class TutorProfile
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function createDefault(int $userId): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO tutor_profiles (user_id, bio, hourly_rate, teaching_mode, is_verified)
             VALUES (?, ?, 25.00, ?, 0)'
        );
        $stmt->execute([$userId, '', 'online']);
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id AS user_id, u.name, u.email, u.is_active,
                    tp.bio, tp.hourly_rate, tp.teaching_mode, tp.location, tp.avatar_path, tp.is_verified,
                    COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
                    COUNT(DISTINCT r.id) AS review_count
             FROM users u
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             LEFT JOIN reviews r ON r.tutor_id = u.id
             WHERE u.id = ? AND u.role = ?
             GROUP BY u.id, u.name, u.email, u.is_active,
                      tp.bio, tp.hourly_rate, tp.teaching_mode, tp.location, tp.avatar_path, tp.is_verified
             LIMIT 1'
        );
        $stmt->execute([$userId, 'tutor']);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $row['subjects'] = $this->getSubjects($userId);
        $row['subject_ids'] = array_map(static fn($s) => (int) $s['id'], $row['subjects']);
        return $row;
    }

    public function getSubjects(int $tutorId): array
    {
        $stmt = $this->db->prepare(
            'SELECT s.id, s.name
             FROM subjects s
             INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
             WHERE ts.tutor_id = ? AND s.is_active = 1
             ORDER BY s.name ASC'
        );
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    public function updateProfile(int $userId, array $data, array $subjectIds): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE users SET name = ? WHERE id = ? AND role = ?'
            );
            $stmt->execute([trim($data['name']), $userId, 'tutor']);

            if (array_key_exists('avatar_path', $data)) {
                $stmt = $this->db->prepare(
                    'UPDATE tutor_profiles
                     SET bio = ?, hourly_rate = ?, teaching_mode = ?, location = ?, avatar_path = ?
                     WHERE user_id = ?'
                );
                $stmt->execute([
                    trim((string) $data['bio']),
                    (float) $data['hourly_rate'],
                    $data['teaching_mode'],
                    trim((string) ($data['location'] ?? '')),
                    $data['avatar_path'],
                    $userId,
                ]);
            } else {
                $stmt = $this->db->prepare(
                    'UPDATE tutor_profiles
                     SET bio = ?, hourly_rate = ?, teaching_mode = ?, location = ?
                     WHERE user_id = ?'
                );
                $stmt->execute([
                    trim((string) $data['bio']),
                    (float) $data['hourly_rate'],
                    $data['teaching_mode'],
                    trim((string) ($data['location'] ?? '')),
                    $userId,
                ]);
            }

            // Replace tutor subjects cleanly inside the same transaction.
            $delStmt = $this->db->prepare('DELETE FROM tutor_subjects WHERE tutor_id = ?');
            $delStmt->execute([$userId]);

            $insStmt = $this->db->prepare('INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (?, ?)');
            foreach ($subjectIds as $subjectId) {
                $insStmt->execute([$userId, (int) $subjectId]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Search active, verified tutors using prepared statements and allowlisted sorting.
     */
    public function search(array $filters): array
    {
        $where = ['u.role = ?', 'u.is_active = 1', 'tp.is_verified = 1'];
        $params = ['tutor'];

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

        if (!empty($filters['mode']) && in_array($filters['mode'], ['online', 'in_person', 'both'], true)) {
            if ($filters['mode'] === 'both') {
                $where[] = 'tp.teaching_mode = ?';
                $params[] = 'both';
            } else {
                // Tutors offering 'both' match either online or in_person searches.
                $where[] = '(tp.teaching_mode = ? OR tp.teaching_mode = ?)';
                $params[] = $filters['mode'];
                $params[] = 'both';
            }
        }

        if (!empty($filters['q'])) {
            $like = '%' . trim((string) $filters['q']) . '%';
            $where[] = '(u.name LIKE ? OR tp.bio LIKE ? OR tp.location LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $having = '';
        if (isset($filters['min_rating']) && $filters['min_rating'] !== '' && is_numeric($filters['min_rating'])) {
            $having = 'HAVING avg_rating >= ?';
            $params[] = (float) $filters['min_rating'];
        }

        $orderBy = match ($filters['sort'] ?? 'rating') {
            'price_asc' => 'tp.hourly_rate ASC, avg_rating DESC',
            'price_desc' => 'tp.hourly_rate DESC, avg_rating DESC',
            default => 'avg_rating DESC, review_count DESC, u.name ASC',
        };

        $sql = 'SELECT u.id AS user_id, u.name, tp.bio, tp.hourly_rate, tp.teaching_mode,
                       tp.location, tp.avatar_path, tp.is_verified,
                       COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
                       COUNT(DISTINCT r.id) AS review_count,
                       GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ", ") AS subject_names
                FROM users u
                INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                LEFT JOIN tutor_subjects ts ON ts.tutor_id = u.id
                LEFT JOIN subjects s ON s.id = ts.subject_id AND s.is_active = 1
                LEFT JOIN reviews r ON r.tutor_id = u.id
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY u.id, u.name, tp.bio, tp.hourly_rate, tp.teaching_mode,
                         tp.location, tp.avatar_path, tp.is_verified
                ' . $having . '
                ORDER BY ' . $orderBy;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listForAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT u.id AS user_id, u.name, u.email, u.is_active,
                    tp.hourly_rate, tp.teaching_mode, tp.is_verified,
                    COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
                    COUNT(DISTINCT r.id) AS review_count,
                    GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ", ") AS subject_names
             FROM users u
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             LEFT JOIN tutor_subjects ts ON ts.tutor_id = u.id
             LEFT JOIN subjects s ON s.id = ts.subject_id
             LEFT JOIN reviews r ON r.tutor_id = u.id
             WHERE u.role = "tutor"
             GROUP BY u.id, u.name, u.email, u.is_active,
                      tp.hourly_rate, tp.teaching_mode, tp.is_verified
             ORDER BY tp.is_verified ASC, u.created_at DESC'
        );
        return $stmt->fetchAll();
    }

    public function setVerified(int $tutorId, bool $verified): bool
    {
        $stmt = $this->db->prepare('UPDATE tutor_profiles SET is_verified = ? WHERE user_id = ?');
        $stmt->execute([$verified ? 1 : 0, $tutorId]);
        return $stmt->rowCount() > 0;
    }
}
