<?php
/**
 * TutorProfile model for tutor onboarding, subject replacement, search, and verification.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use App\Exceptions\InvalidTransitionException;
use App\Services\VerificationStatus;
use InvalidArgumentException;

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
        $hasStatus = $this->hasSubjectStatusSchema();
        $where = $hasStatus
            ? "WHERE ts.tutor_id = ? AND s.is_active = 1 AND s.status = 'active'"
            : 'WHERE ts.tutor_id = ? AND s.is_active = 1';

        $stmt = $this->db()->prepare(
            "SELECT s.id, s.name
             FROM subjects s
             INNER JOIN tutor_subjects ts ON ts.subject_id = s.id
             {$where}
             ORDER BY s.name ASC"
        );
        $stmt->execute([$tutorId]);
        return $stmt->fetchAll();
    }

    /**
     * Save tutor profile fields, resolve/create custom subjects, and replace tutor_subjects atomically.
     *
     * @param int[]    $activeSubjectIds   Valid active subject IDs
     * @param string[] $customSubjectNames Normalized custom subject names (2-40 chars, max 3)
     * @param int[]    $keepPendingIds     Existing pending subject IDs kept by this tutor
     * @return array{subject_ids: int[], created_pending: string[], linked_existing: string[]}
     * @throws \InvalidArgumentException   When custom subject limit (max 3 pending per tutor) is exceeded
     */
    public function saveTutorProfile(
        int $userId,
        array $data,
        array $activeSubjectIds,
        array $customSubjectNames = [],
        array $keepPendingIds = []
    ): array {
        $pdo = $this->db();
        $hasSubjectStatus = $this->hasSubjectStatusSchema();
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

            $finalActiveIds = array_values(array_unique(array_filter(
                array_map('intval', $activeSubjectIds),
                static fn(int $id): bool => $id > 0
            )));
            $finalPendingIds = array_values(array_unique(array_filter(
                array_map('intval', $keepPendingIds),
                static fn(int $id): bool => $id > 0
            )));
            $createdPending = [];
            $linkedExisting = [];

            if ($hasSubjectStatus && !empty($customSubjectNames)) {
                $findStmt = $pdo->prepare(
                    'SELECT id, name, is_active, status
                     FROM subjects
                     WHERE LOWER(name) = LOWER(?)
                     LIMIT 1'
                );
                $insSubStmt = $pdo->prepare(
                    'INSERT INTO subjects (name, is_active, status, requested_by)
                     VALUES (?, 0, ?, ?)'
                );
                $reopenStmt = $pdo->prepare(
                    'UPDATE subjects SET status = ?, is_active = 0, requested_by = ? WHERE id = ?'
                );

                foreach ($customSubjectNames as $customName) {
                    $findStmt->execute([$customName]);
                    $existing = $findStmt->fetch();

                    if ($existing) {
                        $exId = (int) $existing['id'];
                        $exStatus = (string) ($existing['status'] ?? 'active');
                        $exActive = (int) ($existing['is_active'] ?? 0) === 1;

                        if ($exStatus === 'active' && $exActive) {
                            if (!in_array($exId, $finalActiveIds, true)) {
                                $finalActiveIds[] = $exId;
                                $linkedExisting[] = (string) $existing['name'];
                            }
                        } elseif ($exStatus === 'pending') {
                            if (!in_array($exId, $finalPendingIds, true)) {
                                if (count($finalPendingIds) >= Subject::MAX_PENDING_PER_TUTOR) {
                                    throw new InvalidArgumentException(
                                        'You can have at most ' . Subject::MAX_PENDING_PER_TUTOR . ' pending custom subjects at a time.'
                                    );
                                }
                                $finalPendingIds[] = $exId;
                                $linkedExisting[] = (string) $existing['name'];
                            }
                        } else {
                            // Previously rejected or disabled: re-queue as pending for admin review
                            if (!in_array($exId, $finalPendingIds, true)) {
                                if (count($finalPendingIds) >= Subject::MAX_PENDING_PER_TUTOR) {
                                    throw new InvalidArgumentException(
                                        'You can have at most ' . Subject::MAX_PENDING_PER_TUTOR . ' pending custom subjects at a time.'
                                    );
                                }
                                $reopenStmt->execute(['pending', $userId, $exId]);
                                $finalPendingIds[] = $exId;
                                $createdPending[] = (string) $existing['name'];
                            }
                        }
                    } else {
                        if (count($finalPendingIds) >= Subject::MAX_PENDING_PER_TUTOR) {
                            throw new InvalidArgumentException(
                                'You can have at most ' . Subject::MAX_PENDING_PER_TUTOR . ' pending custom subjects at a time.'
                            );
                        }
                        $insSubStmt->execute([$customName, 'pending', $userId]);
                        $newSubId = (int) $pdo->lastInsertId();
                        $finalPendingIds[] = $newSubId;
                        $createdPending[] = $customName;
                    }
                }
            }

            if (count($finalPendingIds) > Subject::MAX_PENDING_PER_TUTOR) {
                throw new InvalidArgumentException(
                    'You can have at most ' . Subject::MAX_PENDING_PER_TUTOR . ' pending custom subjects at a time.'
                );
            }

            $allSubjectIds = array_values(array_unique(array_merge($finalActiveIds, $finalPendingIds)));
            if (empty($allSubjectIds)) {
                throw new InvalidArgumentException('Please select at least one subject or add a custom subject.');
            }

            // Replace tutor_subjects set inside the same transaction.
            $delStmt = $pdo->prepare('DELETE FROM tutor_subjects WHERE tutor_id = ?');
            $delStmt->execute([$userId]);

            $insStmt = $pdo->prepare('INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (?, ?)');
            foreach ($allSubjectIds as $subjectId) {
                $insStmt->execute([$userId, (int) $subjectId]);
            }

            $pdo->commit();
            return [
                'subject_ids' => $allSubjectIds,
                'created_pending' => $createdPending,
                'linked_existing' => $linkedExisting,
            ];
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
        $hasSubStatus = $this->hasSubjectStatusSchema();
        $subActiveCond = $hasSubStatus ? "s_f.is_active = 1 AND s_f.status = 'active'" : 's_f.is_active = 1';
        $subJoinCond = $hasSubStatus ? "s.is_active = 1 AND s.status = 'active'" : 's.is_active = 1';

        $where = ['u.role = ?', 'u.status = ?', 'tp.verified = ?'];
        $params = ['tutor', 'active', 1];

        if (!empty($filters['subject_id'])) {
            $where[] = "EXISTS (
                SELECT 1 FROM tutor_subjects ts_f
                INNER JOIN subjects s_f ON s_f.id = ts_f.subject_id AND {$subActiveCond}
                WHERE ts_f.tutor_id = u.id AND ts_f.subject_id = ?
            )";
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
                LEFT JOIN subjects s ON s.id = ts.subject_id AND ' . $subJoinCond . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY u.id, u.name, u.avatar, tp.bio, tp.hourly_rate, tp.mode,
                         tp.education, tp.experience_years, tp.verified, tp.avg_rating, tp.review_count
                ORDER BY ' . $orderBy;

        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Paginated public tutor search for GET /api/tutors.
     * Enforces active user + verified tutor (verification_status = 'verified' AND verified = 1 when migrated)
     * and uses prepared statement placeholders and whitelisted values only.
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, per_page: int, total: int, total_pages: int}
     */
    public function searchPaginated(array $filters, int $page = 1, int $perPage = 10): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);
        $hasVerif = $this->hasVerificationSchema();

        $where = ['u.role = ?', 'u.status = ?', 'tp.verified = ?'];
        $params = ['tutor', 'active', 1];

        if ($hasVerif) {
            $where[] = 'tp.verification_status = ?';
            $params[] = VerificationStatus::VERIFIED;
        }

        if (!empty($filters['q'])) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $filters['q']);
            $like = '%' . $escaped . '%';
            $where[] = "(u.name LIKE ? ESCAPE '!' OR COALESCE(tp.bio, '') LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
        }

        $subjectIdsFilter = [];
        if (!empty($filters['subject_ids']) && is_array($filters['subject_ids'])) {
            foreach ($filters['subject_ids'] as $sid) {
                $sidInt = (int) $sid;
                if ($sidInt > 0 && !in_array($sidInt, $subjectIdsFilter, true)) {
                    $subjectIdsFilter[] = $sidInt;
                }
            }
        } elseif (!empty($filters['subject']) && (int) $filters['subject'] > 0) {
            $subjectIdsFilter[] = (int) $filters['subject'];
        }

        if (!empty($subjectIdsFilter)) {
            $hasSubStatus = $this->hasSubjectStatusSchema();
            $subStatusCond = $hasSubStatus ? " AND s_f.status = 'active'" : '';
            $placeholders = implode(', ', array_fill(0, count($subjectIdsFilter), '?'));
            $where[] = "EXISTS (
                SELECT 1 FROM tutor_subjects ts_f
                INNER JOIN subjects s_f ON s_f.id = ts_f.subject_id AND s_f.is_active = ?{$subStatusCond}
                WHERE ts_f.tutor_id = u.id AND ts_f.subject_id IN ({$placeholders})
            )";
            $params[] = 1;
            foreach ($subjectIdsFilter as $sidInt) {
                $params[] = $sidInt;
            }
        }

        if (isset($filters['min_rating']) && $filters['min_rating'] !== null) {
            $where[] = 'tp.avg_rating >= ?';
            $params[] = (float) $filters['min_rating'];
        }

        $hasPlans = $this->hasPlansSchema();

        $maxMonthly = $filters['max_monthly_price'] ?? ($filters['max_price'] ?? null);
        $classesPerMonth = isset($filters['classes_per_month']) && in_array((int) $filters['classes_per_month'], [12, 15], true)
            ? (int) $filters['classes_per_month']
            : null;

        if ($hasPlans && ($classesPerMonth !== null || ($maxMonthly !== null && $maxMonthly !== ''))) {
            $planConds = ['tp_mp.tutor_id = u.id', 'tp_mp.active = 1'];
            if ($classesPerMonth !== null) {
                $planConds[] = 'tp_mp.classes_per_month = ?';
                $params[] = $classesPerMonth;
            }
            if ($maxMonthly !== null && $maxMonthly !== '') {
                $planConds[] = 'tp_mp.price <= ?';
                $params[] = (float) $maxMonthly;
            }
            $where[] = 'EXISTS (SELECT 1 FROM tutor_plans tp_mp WHERE ' . implode(' AND ', $planConds) . ')';
        } elseif ($hasPlans && !empty($filters['require_active_plan'])) {
            $where[] = 'EXISTS (SELECT 1 FROM tutor_plans tp_req WHERE tp_req.tutor_id = u.id AND tp_req.active = 1)';
        } elseif (!$hasPlans && $maxMonthly !== null && $maxMonthly !== '') {
            $where[] = 'tp.hourly_rate <= ?';
            $params[] = (float) $maxMonthly;
        }

        $minExclusive = $filters['min_monthly_price_gt'] ?? null;
        if ($hasPlans && $minExclusive !== null && $minExclusive !== '') {
            $gtConds = ['tp_gt.tutor_id = u.id', 'tp_gt.active = 1'];
            $leConds = ['tp_le.tutor_id = u.id', 'tp_le.active = 1'];
            if ($classesPerMonth !== null) {
                $gtConds[] = 'tp_gt.classes_per_month = ?';
                $params[] = $classesPerMonth;
            }
            $gtConds[] = 'tp_gt.price > ?';
            $params[] = (float) $minExclusive;
            $where[] = 'EXISTS (SELECT 1 FROM tutor_plans tp_gt WHERE ' . implode(' AND ', $gtConds) . ')';

            if ($classesPerMonth !== null) {
                $leConds[] = 'tp_le.classes_per_month = ?';
                $params[] = $classesPerMonth;
            }
            $leConds[] = 'tp_le.price <= ?';
            $params[] = (float) $minExclusive;
            $where[] = 'NOT EXISTS (SELECT 1 FROM tutor_plans tp_le WHERE ' . implode(' AND ', $leConds) . ')';
        }

        $weekdaysFilter = [];
        if (!empty($filters['weekdays']) && is_array($filters['weekdays'])) {
            foreach ($filters['weekdays'] as $wd) {
                $wdInt = (int) $wd;
                if ($wdInt >= 1 && $wdInt <= 7 && !in_array($wdInt, $weekdaysFilter, true)) {
                    $weekdaysFilter[] = $wdInt;
                }
            }
        }
        $timeOfDay = isset($filters['time_of_day']) && in_array($filters['time_of_day'], ['morning', 'afternoon', 'evening'], true)
            ? (string) $filters['time_of_day']
            : null;

        if (!empty($weekdaysFilter) || $timeOfDay !== null) {
            $availConds = ['ta_f.tutor_id = u.id', 'ta_f.is_active = 1'];
            if (!empty($weekdaysFilter)) {
                $wdPlaceholders = implode(', ', array_fill(0, count($weekdaysFilter), '?'));
                $availConds[] = "ta_f.day_of_week IN ({$wdPlaceholders})";
                foreach ($weekdaysFilter as $wdInt) {
                    $params[] = $wdInt;
                }
            }
            if ($timeOfDay === 'morning') {
                $availConds[] = 'ta_f.start_time < ?';
                $params[] = '12:00:00';
            } elseif ($timeOfDay === 'afternoon') {
                $availConds[] = 'ta_f.start_time < ? AND ta_f.end_time > ?';
                $params[] = '17:00:00';
                $params[] = '12:00:00';
            } elseif ($timeOfDay === 'evening') {
                $availConds[] = 'ta_f.end_time > ?';
                $params[] = '17:00:00';
            }
            $where[] = 'EXISTS (SELECT 1 FROM tutor_availability ta_f WHERE ' . implode(' AND ', $availConds) . ')';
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

        $areaFilter = !empty($filters['area']) && (int) $filters['area'] > 0 ? (int) $filters['area'] : 0;
        $districtFilter = !empty($filters['district']) && (int) $filters['district'] > 0 ? (int) $filters['district'] : 0;
        $venueFilter = !empty($filters['venue']) && in_array($filters['venue'], ['student_home', 'tutor_place', 'public_place', 'campus'], true)
            ? (string) $filters['venue']
            : '';

        if ($hasVerif) {
            if ($areaFilter > 0) {
                $where[] = 'EXISTS (
                    SELECT 1 FROM tutor_locations tl_a
                    WHERE tl_a.tutor_id = u.id AND tl_a.location_id = ?
                )';
                $params[] = $areaFilter;
            } elseif ($districtFilter > 0) {
                $where[] = 'EXISTS (
                    SELECT 1 FROM tutor_locations tl_d
                    INNER JOIN locations loc_d ON loc_d.id = tl_d.location_id
                    WHERE tl_d.tutor_id = u.id AND loc_d.parent_id = ?
                )';
                $params[] = $districtFilter;
            }

            if ($venueFilter !== '') {
                $where[] = 'FIND_IN_SET(?, tp.teaching_venues) > 0';
                $params[] = $venueFilter;
            }
        }

        $whereSql = implode(' AND ', $where);

        $countSql = "SELECT COUNT(*)
                     FROM users u
                     INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                     WHERE {$whereSql}";
        $countStmt = $this->db()->prepare($countSql);
        foreach ($params as $i => $val) {
            $countStmt->bindValue($i + 1, $val, is_int($val) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $planCols = $hasPlans
            ? ", (SELECT MIN(tp_p.price) FROM tutor_plans tp_p WHERE tp_p.tutor_id = u.id AND tp_p.active = 1) AS min_monthly_price,
                 (SELECT COUNT(*) FROM tutor_plans tp_c WHERE tp_c.tutor_id = u.id AND tp_c.active = 1) AS active_plan_count"
            : '';

        if ($hasPlans) {
            $baseOrderBy = match ($filters['sort'] ?? 'rating') {
                'price_asc' => '(min_monthly_price IS NULL) ASC, min_monthly_price ASC, tp.avg_rating DESC, u.id ASC',
                'price_desc' => '(min_monthly_price IS NULL) ASC, min_monthly_price DESC, tp.avg_rating DESC, u.id ASC',
                'newest' => 'u.created_at DESC, u.id DESC',
                default => 'tp.avg_rating DESC, tp.review_count DESC, u.name ASC, u.id ASC',
            };
        } else {
            $baseOrderBy = match ($filters['sort'] ?? 'rating') {
                'price_asc' => 'tp.hourly_rate ASC, tp.avg_rating DESC, u.id ASC',
                'price_desc' => 'tp.hourly_rate DESC, tp.avg_rating DESC, u.id ASC',
                'newest' => 'u.created_at DESC, u.id DESC',
                default => 'tp.avg_rating DESC, tp.review_count DESC, u.name ASC, u.id ASC',
            };
        }

        $orderParams = [];
        $orderBy = $baseOrderBy;
        if ($hasVerif && $areaFilter > 0) {
            $orderBy = '(CASE WHEN EXISTS (SELECT 1 FROM tutor_locations tl_o WHERE tl_o.tutor_id = u.id AND tl_o.location_id = ?) THEN 0 ELSE 1 END) ASC, ' . $baseOrderBy;
            $orderParams[] = $areaFilter;
        }

        if ($hasVerif) {
            $dataSql = "SELECT u.id AS user_id, u.name, u.avatar, u.created_at,
                               tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                               tp.verified, tp.avg_rating, tp.review_count,
                               tp.tutor_type, tp.institution_other, tp.teaching_venues,
                               tp.verification_status,
                               i.name AS institution_name{$planCols}
                        FROM users u
                        INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                        LEFT JOIN institutions i ON i.id = tp.institution_id
                        WHERE {$whereSql}
                        ORDER BY {$orderBy}
                        LIMIT ? OFFSET ?";
        } else {
            $dataSql = "SELECT u.id AS user_id, u.name, u.avatar, u.created_at,
                               tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                               tp.verified, tp.avg_rating, tp.review_count{$planCols}
                        FROM users u
                        INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                        WHERE {$whereSql}
                        ORDER BY {$orderBy}
                        LIMIT ? OFFSET ?";
        }

        $dataStmt = $this->db()->prepare($dataSql);
        $idx = 1;
        foreach ($params as $val) {
            $dataStmt->bindValue($idx++, $val, is_int($val) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        foreach ($orderParams as $val) {
            $dataStmt->bindValue($idx++, $val, \PDO::PARAM_INT);
        }
        $dataStmt->bindValue($idx++, $perPage, \PDO::PARAM_INT);
        $dataStmt->bindValue($idx, $offset, \PDO::PARAM_INT);
        $dataStmt->execute();
        $rows = $dataStmt->fetchAll();

        if (!empty($rows)) {
            $tutorIds = array_map(static fn(array $r): int => (int) $r['user_id'], $rows);
            $placeholders = implode(', ', array_fill(0, count($tutorIds), '?'));
            $hasSubStatus = $this->hasSubjectStatusSchema();
            $subStatusCond = $hasSubStatus ? " AND s.status = 'active'" : '';
            $subSql = "SELECT ts.tutor_id, s.id, s.name
                       FROM tutor_subjects ts
                       INNER JOIN subjects s ON s.id = ts.subject_id
                       WHERE s.is_active = ?{$subStatusCond} AND ts.tutor_id IN ({$placeholders})
                       ORDER BY s.name ASC";
            $subStmt = $this->db()->prepare($subSql);
            $subStmt->bindValue(1, 1, \PDO::PARAM_INT);
            foreach ($tutorIds as $k => $tid) {
                $subStmt->bindValue($k + 2, $tid, \PDO::PARAM_INT);
            }
            $subStmt->execute();

            $subjectsByTutor = [];
            foreach ($subStmt->fetchAll() as $subRow) {
                $tid = (int) $subRow['tutor_id'];
                $subjectsByTutor[$tid][] = [
                    'id' => (int) $subRow['id'],
                    'name' => (string) $subRow['name'],
                ];
            }

            $areasByTutor = [];
            if ($hasVerif) {
                $areaSql = "SELECT tl.tutor_id, a.id, a.name, d.name AS district_name
                            FROM tutor_locations tl
                            INNER JOIN locations a ON a.id = tl.location_id
                            LEFT JOIN locations d ON d.id = a.parent_id
                            WHERE tl.tutor_id IN ({$placeholders})
                            ORDER BY d.name ASC, a.name ASC";
                $areaStmt = $this->db()->prepare($areaSql);
                foreach ($tutorIds as $k => $tid) {
                    $areaStmt->bindValue($k + 1, $tid, \PDO::PARAM_INT);
                }
                $areaStmt->execute();
                foreach ($areaStmt->fetchAll() as $aRow) {
                    $tid = (int) $aRow['tutor_id'];
                    $areasByTutor[$tid][] = [
                        'id' => (int) $aRow['id'],
                        'name' => (string) $aRow['name'],
                        'district_name' => $aRow['district_name'] ?? null,
                    ];
                }
            }

            foreach ($rows as &$row) {
                $tid = (int) $row['user_id'];
                $subs = $subjectsByTutor[$tid] ?? [];
                $areas = $areasByTutor[$tid] ?? [];
                $tutorType = !empty($row['tutor_type']) ? (string) $row['tutor_type'] : null;
                $instName = trim((string) ($row['institution_name'] ?? ''));
                if ($instName === '') {
                    $instName = trim((string) ($row['institution_other'] ?? ''));
                }
                $rawVenues = trim((string) ($row['teaching_venues'] ?? ''));
                $venues = $rawVenues !== '' ? array_values(array_filter(array_map('trim', explode(',', $rawVenues)))) : [];
                $matchesArea = false;
                if ($areaFilter > 0) {
                    foreach ($areas as $ar) {
                        if ((int) $ar['id'] === $areaFilter) {
                            $matchesArea = true;
                            break;
                        }
                    }
                }

                $row['user_id'] = $tid;
                $row['hourly_rate'] = (float) $row['hourly_rate'];
                $row['min_monthly_price'] = (isset($row['min_monthly_price']) && $row['min_monthly_price'] !== null)
                    ? round((float) $row['min_monthly_price'], 2)
                    : null;
                $row['active_plan_count'] = (int) ($row['active_plan_count'] ?? 0);
                $row['has_active_plan'] = $row['min_monthly_price'] !== null;
                $trialFlag = defined('TRIAL_ENABLED') ? (bool) TRIAL_ENABLED : true;
                $row['trial_enabled'] = $trialFlag && ($row['hourly_rate'] > 0);
                $row['experience_years'] = (int) $row['experience_years'];
                $row['verified'] = (int) $row['verified'];
                $row['avg_rating'] = (float) $row['avg_rating'];
                $row['review_count'] = (int) $row['review_count'];
                $row['avatar_url'] = !empty($row['avatar']) ? upload_url((string) $row['avatar']) : null;
                $row['subjects'] = $subs;
                $row['subject_names'] = implode(', ', array_column($subs, 'name'));
                $row['tutor_type'] = $tutorType;
                $row['tutor_type_label'] = $tutorType === 'teacher' ? 'Teacher' : ($tutorType === 'student' ? 'Student tutor' : '');
                $row['institution_name'] = $instName;
                $row['areas'] = $areas;
                $row['venues'] = $venues;
                $row['matches_area'] = $matchesArea;
            }
            unset($row);
        }

        return [
            'items' => $rows,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    private function hasPlansSchema(): bool
    {
        try {
            $stmt = $this->db()->prepare('SELECT 1 FROM tutor_plans LIMIT 1');
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function hasVerificationSchema(): bool
    {
        try {
            $stmt = $this->db()->prepare('SELECT verification_status FROM tutor_profiles LIMIT 1');
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function hasSubjectStatusSchema(): bool
    {
        try {
            $stmt = $this->db()->prepare('SELECT status FROM subjects LIMIT 1');
            $stmt->execute();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Evaluate whether a tutor's profile setup is complete (used by /tutor/profile stepper and /tutor/verification gate).
     *
     * @return array{
     *   complete: bool,
     *   missing: array<string, array{field: string, target: string, message: string}>,
     *   stepper_done: array{profile: bool, verification: bool, areas: bool, submit: bool}
     * }
     */
    public function evaluateSetupCompleteness(int $tutorId): array
    {
        $pdo = $this->db();
        $profile = $this->findByUserId($tutorId) ?? [];
        $details = [];
        try {
            $details = $this->findVerificationDetails($tutorId);
        } catch (\Throwable $e) {
            $details = [];
        }

        $missing = [];
        $tutorType = strtolower(trim((string) ($details['tutor_type'] ?? '')));
        if (!in_array($tutorType, ['teacher', 'student'], true)) {
            $missing['tutor_type'] = [
                'field' => 'tutor_type',
                'target' => 'tutorTypeTeacher',
                'message' => 'Select your tutor type (Teacher or Student tutor).',
            ];
        }

        $hasInst = !empty($details['institution_id']) || mb_strlen(trim((string) ($details['institution_other'] ?? ''))) >= 2;
        if (!$hasInst) {
            $missing['institution_choice'] = [
                'field' => 'institution_choice',
                'target' => 'tutorInstitutionSelect',
                'message' => 'Select your institution (or choose Other and enter its name).',
            ];
        }

        if ($tutorType === 'student') {
            $validUntil = trim((string) ($details['student_valid_until'] ?? ''));
            $ts = $validUntil !== '' ? strtotime($validUntil) : false;
            if ($ts === false || $ts <= strtotime(date('Y-m-d'))) {
                $missing['student_valid_until'] = [
                    'field' => 'student_valid_until',
                    'target' => 'studentValidUntil',
                    'message' => 'Enter a valid future "Student status valid until" date.',
                ];
            }
        }

        if (empty($details['is_adult_confirmed'])) {
            $missing['is_adult_confirmed'] = [
                'field' => 'is_adult_confirmed',
                'target' => 'tutorAdultConfirm',
                'message' => 'Confirm that you are 18 years or older.',
            ];
        }

        $bio = trim((string) ($profile['bio'] ?? ''));
        if (mb_strlen($bio) < 10) {
            $missing['bio'] = [
                'field' => 'bio',
                'target' => 'tutorBio',
                'message' => 'Add a teaching bio (at least 10 characters).',
            ];
        }

        $education = trim((string) ($profile['education'] ?? ''));
        if (mb_strlen($education) < 2) {
            $missing['education'] = [
                'field' => 'education',
                'target' => 'tutorEducation',
                'message' => 'Enter your education or qualifications.',
            ];
        }

        $mode = strtolower(trim((string) ($profile['mode'] ?? '')));
        if (!in_array($mode, ['online', 'offline', 'both'], true)) {
            $missing['mode'] = [
                'field' => 'mode',
                'target' => 'tutorMode',
                'message' => 'Select your teaching mode.',
            ];
        }

        $exp = $profile['experience_years'] ?? null;
        if ($exp === null || (int) $exp < 0) {
            $missing['experience_years'] = [
                'field' => 'experience_years',
                'target' => 'tutorExperience',
                'message' => 'Enter your years of experience (0 or more).',
            ];
        }

        // Subjects: active OR pending custom subject
        $subjectCount = count($profile['subject_ids'] ?? []);
        if ($subjectCount === 0) {
            try {
                $pendingSubs = (new Subject($pdo))->pendingForTutor($tutorId);
                $subjectCount += count($pendingSubs);
            } catch (\Throwable $e) {
                // ignore
            }
        }
        if ($subjectCount === 0) {
            $missing['subject_ids'] = [
                'field' => 'subject_ids',
                'target' => 'tutorSubjectsGroup',
                'message' => 'Select at least one subject (or add a custom subject).',
            ];
        }

        $rate = (float) ($profile['hourly_rate'] ?? 0);
        $minRate = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 100.0;
        $maxRate = defined('MAX_HOURLY_RATE') ? (float) MAX_HOURLY_RATE : 20000.0;
        if ($rate < $minRate || $rate > $maxRate) {
            $missing['hourly_rate'] = [
                'field' => 'hourly_rate',
                'target' => 'tutorRate',
                'message' => 'Set an hourly rate between ' . money($minRate) . ' and ' . money($maxRate) . '.',
            ];
        }

        $savedAreas = [];
        try {
            $savedAreas = (new TutorLocation($pdo))->forTutor($tutorId);
        } catch (\Throwable $e) {
            $savedAreas = [];
        }
        $rawVenues = trim((string) ($details['teaching_venues'] ?? ''));
        $savedVenues = $rawVenues !== '' ? array_values(array_filter(array_map('trim', explode(',', $rawVenues)))) : [];
        $areasDone = ($mode === 'online') || (!empty($savedAreas) && !empty($savedVenues));

        if (in_array($mode, ['offline', 'both'], true)) {
            if (empty($savedVenues)) {
                $missing['venues'] = [
                    'field' => 'venues',
                    'target' => 'tutorVenuesChipsWrap',
                    'message' => 'Select at least one meeting venue for in-person sessions.',
                ];
            }
            if (empty($savedAreas)) {
                $missing['location_ids'] = [
                    'field' => 'location_ids',
                    'target' => 'locQuickSearchInput',
                    'message' => 'Select at least one teaching area for in-person sessions.',
                ];
            }
        }

        $emailDone = !empty($details['email_verified_at']);
        $phoneDone = !empty($details['phone_verified_at']);
        $hasPathA = !empty($details['institution_email_verified_at']);
        $hasDoc = false;
        try {
            $docs = (new VerificationDocument($pdo))->forUser($tutorId);
            $reqType = $tutorType === 'student' ? 'student_id' : ($tutorType === 'teacher' ? 'teacher_id' : '');
            foreach ($docs as $doc) {
                if ($reqType !== '' && ($doc['doc_type'] ?? '') === $reqType && in_array($doc['status'] ?? '', ['approved', 'pending'], true)) {
                    $hasDoc = true;
                    break;
                }
            }
        } catch (\Throwable $e) {
            $hasDoc = false;
        }
        $verifStatus = (string) ($details['verification_status'] ?? VerificationStatus::UNVERIFIED);

        return [
            'complete' => empty($missing),
            'missing' => $missing,
            'stepper_done' => [
                'profile' => empty($missing),
                'verification' => $emailDone && $phoneDone && ($hasPathA || $hasDoc),
                'areas' => $areasDone,
                'submit' => in_array($verifStatus, [VerificationStatus::PENDING, VerificationStatus::VERIFIED], true),
            ],
        ];
    }

    public function listForAdmin(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id AS user_id, u.name, u.email, u.status, u.avatar, u.created_at,
                    tp.bio, tp.hourly_rate, tp.mode, tp.education, tp.experience_years,
                    tp.verified, tp.avg_rating, tp.review_count
             FROM users u
             INNER JOIN tutor_profiles tp ON tp.user_id = u.id
             WHERE u.role = ?
             ORDER BY tp.verified ASC, u.created_at DESC, u.id DESC'
        );
        $stmt->execute(['tutor']);
        $rows = $stmt->fetchAll();

        if (!empty($rows)) {
            $tutorIds = array_map(static fn(array $r): int => (int) $r['user_id'], $rows);
            $placeholders = implode(', ', array_fill(0, count($tutorIds), '?'));
            $subStmt = $this->db()->prepare(
                "SELECT ts.tutor_id, s.id, s.name
                 FROM tutor_subjects ts
                 INNER JOIN subjects s ON s.id = ts.subject_id
                 WHERE ts.tutor_id IN ({$placeholders})
                 ORDER BY s.name ASC"
            );
            foreach ($tutorIds as $idx => $tid) {
                $subStmt->bindValue($idx + 1, $tid, \PDO::PARAM_INT);
            }
            $subStmt->execute();

            $subjectsByTutor = [];
            foreach ($subStmt->fetchAll() as $subRow) {
                $tid = (int) $subRow['tutor_id'];
                $subjectsByTutor[$tid][] = [
                    'id' => (int) $subRow['id'],
                    'name' => (string) $subRow['name'],
                ];
            }

            foreach ($rows as &$row) {
                $tid = (int) $row['user_id'];
                $subs = $subjectsByTutor[$tid] ?? [];
                $row['user_id'] = $tid;
                $row['hourly_rate'] = (float) ($row['hourly_rate'] ?? 0);
                $row['experience_years'] = (int) ($row['experience_years'] ?? 0);
                $row['verified'] = (int) ($row['verified'] ?? 0);
                $row['avg_rating'] = (float) ($row['avg_rating'] ?? 0);
                $row['review_count'] = (int) ($row['review_count'] ?? 0);
                $row['subjects'] = $subs;
                $row['subject_names'] = implode(', ', array_column($subs, 'name'));
            }
            unset($row);
        }

        return $rows;
    }

    public function setVerified(int $tutorId, bool $verified): bool
    {
        $stmt = $this->db()->prepare('UPDATE tutor_profiles SET verified = ? WHERE user_id = ?');
        return $stmt->execute([$verified ? 1 : 0, $tutorId]);
    }

    /**
     * Save tutor type (teacher|student), institution details, optional student expiry, and 18+ confirmation.
     */
    public function saveTypeAndInstitution(
        int $tutorId,
        string $tutorType,
        ?int $institutionId,
        ?string $institutionOther,
        ?string $institutionEmail,
        ?string $studentValidUntil,
        bool $isAdultConfirmed
    ): bool {
        $cleanType = strtolower(trim($tutorType));
        if (!in_array($cleanType, ['teacher', 'student'], true)) {
            throw new InvalidArgumentException("Invalid tutor_type '{$tutorType}'.");
        }

        $cleanOther = ($institutionOther !== null && trim($institutionOther) !== '')
            ? mb_substr(trim($institutionOther), 0, 150)
            : null;
        $cleanEmail = ($institutionEmail !== null && trim($institutionEmail) !== '')
            ? strtolower(trim($institutionEmail))
            : null;
        $cleanValidUntil = ($cleanType === 'student' && $studentValidUntil !== null && trim($studentValidUntil) !== '')
            ? trim($studentValidUntil)
            : null;

        $stmt = $this->db()->prepare(
            'UPDATE tutor_profiles
             SET tutor_type = ?,
                 institution_id = ?,
                 institution_other = ?,
                 institution_email = ?,
                 student_valid_until = ?,
                 is_adult_confirmed = ?
             WHERE user_id = ?'
        );
        return $stmt->execute([
            $cleanType,
            $institutionId,
            $cleanOther,
            $cleanEmail,
            $cleanValidUntil,
            $isAdultConfirmed ? 1 : 0,
            $tutorId,
        ]);
    }

    /**
     * Update a whitelisted subset of verification/location columns on tutor_profiles.
     */
    public function saveVerificationState(int $tutorId, array $fields): bool
    {
        $allowed = [
            'tutor_type',
            'institution_id',
            'institution_other',
            'institution_email',
            'institution_email_verified_at',
            'student_valid_until',
            'teaching_venues',
            'is_adult_confirmed',
            'verification_submitted_at',
        ];

        $sets = [];
        $params = [];
        foreach ($allowed as $col) {
            if (!array_key_exists($col, $fields)) {
                continue;
            }
            $val = $fields[$col];
            if ($col === 'teaching_venues' && is_array($val)) {
                $allowedVenues = ['student_home', 'tutor_place', 'public_place', 'campus'];
                $cleanVenues = array_values(array_intersect($allowedVenues, array_map('strval', $val)));
                $val = !empty($cleanVenues) ? implode(',', $cleanVenues) : null;
            } elseif ($col === 'is_adult_confirmed') {
                $val = !empty($val) ? 1 : 0;
            }
            $sets[] = "{$col} = ?";
            $params[] = $val;
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $tutorId;
        $sql = 'UPDATE tutor_profiles SET ' . implode(', ', $sets) . ' WHERE user_id = ?';
        $stmt = $this->db()->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Transition tutor_profiles.verification_status using the central VerificationStatus state machine
     * and keep tutor_profiles.verified strictly in sync (1 only when status = 'verified').
     *
     * @throws InvalidTransitionException
     */
    public function setVerificationStatus(int $tutorId, string $newStatus): bool
    {
        $target = strtolower(trim($newStatus));
        $stmt = $this->db()->prepare(
            'SELECT verification_status, tutor_type
             FROM tutor_profiles
             WHERE user_id = ?
             LIMIT 1'
        );
        $stmt->execute([$tutorId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new InvalidArgumentException("Tutor profile #{$tutorId} not found.");
        }

        $current = (string) ($row['verification_status'] ?? VerificationStatus::UNVERIFIED);
        $tutorType = $row['tutor_type'] !== null ? (string) $row['tutor_type'] : null;

        if (!VerificationStatus::canTransition($current, $target, $tutorType)) {
            throw new InvalidTransitionException(
                "Invalid verification transition from '{$current}' to '{$target}'."
            );
        }

        $verifiedInt = ($target === VerificationStatus::VERIFIED) ? 1 : 0;
        $updStmt = $this->db()->prepare(
            'UPDATE tutor_profiles
             SET verification_status = ?, verified = ?
             WHERE user_id = ?'
        );
        return $updStmt->execute([$target, $verifiedInt, $tutorId]);
    }

    /**
     * Recompute verification badges for a tutor.
     */
    public function badges(int $tutorId): array
    {
        return VerificationStatus::badgesForTutor($tutorId, $this->db());
    }

    /**
     * Load verification/type/institution details for a tutor (kept separate from findByUserId for compatibility).
     */
    public function findVerificationDetails(int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT tp.tutor_type, tp.institution_id, tp.institution_other,
                    tp.institution_email, tp.institution_email_verified_at,
                    tp.student_valid_until, tp.teaching_venues, tp.is_adult_confirmed,
                    tp.verification_status, tp.verification_submitted_at, tp.verified,
                    i.name AS institution_name, i.email_domain AS institution_domain,
                    u.phone, u.email_verified_at, u.phone_verified_at
             FROM tutor_profiles tp
             INNER JOIN users u ON u.id = tp.user_id
             LEFT JOIN institutions i ON i.id = tp.institution_id
             WHERE tp.user_id = ?
             LIMIT 1'
        );
        $stmt->execute([$tutorId]);
        $row = $stmt->fetch();
        if (!$row) {
            return [
                'tutor_type' => null,
                'institution_id' => null,
                'institution_other' => null,
                'institution_name' => null,
                'institution_domain' => null,
                'institution_email' => null,
                'institution_email_verified_at' => null,
                'student_valid_until' => null,
                'teaching_venues' => null,
                'is_adult_confirmed' => 0,
                'verification_status' => VerificationStatus::UNVERIFIED,
                'verification_submitted_at' => null,
                'verified' => 0,
                'phone' => null,
                'email_verified_at' => null,
                'phone_verified_at' => null,
            ];
        }

        $row['institution_id'] = $row['institution_id'] !== null ? (int) $row['institution_id'] : null;
        $row['is_adult_confirmed'] = (int) ($row['is_adult_confirmed'] ?? 0);
        $row['verified'] = (int) ($row['verified'] ?? 0);
        return $row;
    }

    /**
     * Reset a verified/pending tutor back to unverified when tutor_type or institution changes.
     */
    public function resetVerificationOnIdentityChange(int $tutorId): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE tutor_profiles
             SET verification_status = ?,
                 verified = 0,
                 institution_email_verified_at = NULL,
                 verification_submitted_at = NULL
             WHERE user_id = ?'
        );
        return $stmt->execute([VerificationStatus::UNVERIFIED, $tutorId]);
    }

    /**
     * Find up to $limit closest tutors whose cheapest active plan exceeds $maxMonthlyPrice,
     * preserving other hard filters (subject_ids, mode, classes_per_month).
     *
     * @param array<string, mixed> $hardFilters
     * @return array<int, array<string, mixed>>
     */
    public function findClosestAboveBudget(array $hardFilters, float $maxMonthlyPrice, int $limit = 3): array
    {
        $limit = max(1, min(5, $limit));
        $queryFilters = [
            'subject_ids' => $hardFilters['subject_ids'] ?? [],
            'mode' => $hardFilters['mode'] ?? '',
            'classes_per_month' => $hardFilters['classes_per_month'] ?? null,
            'min_monthly_price_gt' => $maxMonthlyPrice,
            'require_active_plan' => true,
            'sort' => 'price_asc',
        ];

        $res = $this->searchPaginated($queryFilters, 1, $limit);
        $items = is_array($res['items'] ?? null) ? $res['items'] : [];

        foreach ($items as &$item) {
            $minPrice = (float) ($item['min_monthly_price'] ?? 0);
            $diff = max(1.0, round($minPrice - $maxMonthlyPrice));
            $item['over_budget_amount'] = (int) $diff;
            $item['over_budget_label'] = money($diff) . ' over your budget';
        }
        unset($item);

        return $items;
    }
}
