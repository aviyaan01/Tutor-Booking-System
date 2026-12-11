<?php
/**
 * Course model for recorded video courses.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;

class Course extends Model
{
    public const VALID_STATUSES = ['draft', 'pending', 'published', 'rejected'];
    public const VALID_SORTS = ['newest', 'price_asc', 'price_desc', 'popular', 'top_rated'];

    /**
     * Create a new course and return its inserted ID.
     */
    public function create(array $data): int
    {
        $status = isset($data['status']) ? strtolower(trim((string) $data['status'])) : 'draft';
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid course status '{$status}'.");
        }

        $subjectId = isset($data['subject_id']) && $data['subject_id'] !== '' && $data['subject_id'] !== null
            ? (int) $data['subject_id']
            : null;
        $price = number_format(max(0.0, (float) ($data['price'] ?? 0)), 2, '.', '');
        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;
        $thumbnail = isset($data['thumbnail']) && trim((string) $data['thumbnail']) !== ''
            ? trim((string) $data['thumbnail'])
            : null;

        $stmt = $this->db()->prepare(
            'INSERT INTO courses (tutor_id, subject_id, title, description, thumbnail, price, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['tutor_id'],
            $subjectId,
            trim((string) $data['title']),
            $description,
            $thumbnail,
            $price,
            $status,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Update allowed fields on an existing course.
     */
    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [];

        if (array_key_exists('subject_id', $data)) {
            $sets[] = 'subject_id = ?';
            $params[] = ($data['subject_id'] !== '' && $data['subject_id'] !== null)
                ? (int) $data['subject_id']
                : null;
        }

        if (array_key_exists('title', $data)) {
            $sets[] = 'title = ?';
            $params[] = trim((string) $data['title']);
        }

        if (array_key_exists('description', $data)) {
            $desc = $data['description'] !== null ? trim((string) $data['description']) : null;
            $sets[] = 'description = ?';
            $params[] = ($desc !== '' ? $desc : null);
        }

        if (array_key_exists('thumbnail', $data)) {
            $thumb = $data['thumbnail'] !== null ? trim((string) $data['thumbnail']) : null;
            $sets[] = 'thumbnail = ?';
            $params[] = ($thumb !== '' ? $thumb : null);
        }

        if (array_key_exists('price', $data)) {
            $sets[] = 'price = ?';
            $params[] = number_format(max(0.0, (float) $data['price']), 2, '.', '');
        }

        if (array_key_exists('status', $data)) {
            $status = strtolower(trim((string) $data['status']));
            if (!in_array($status, self::VALID_STATUSES, true)) {
                throw new InvalidArgumentException("Invalid course status '{$status}'.");
            }
            $sets[] = 'status = ?';
            $params[] = $status;
        }

        if (array_key_exists('reject_reason', $data)) {
            $reason = $data['reject_reason'] !== null ? trim((string) $data['reject_reason']) : null;
            $sets[] = 'reject_reason = ?';
            $params[] = ($reason !== '' ? $reason : null);
        }

        if (empty($sets)) {
            return false;
        }

        $params[] = $id;
        $sql = 'UPDATE courses SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $stmt = $this->db()->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Find a course by ID with tutor name, subject name, lesson count, total duration, and enrollment count.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.id, c.tutor_id, c.subject_id, c.title, c.description, c.thumbnail,
                    c.price, COALESCE(c.rating_avg, 0.00) AS rating_avg, COALESCE(c.rating_count, 0) AS rating_count,
                    c.status, c.reject_reason, c.created_at, c.updated_at,
                    u.name AS tutor_name, u.avatar AS tutor_avatar,
                    COALESCE(tp.verified, 0) AS tutor_verified,
                    s.name AS subject_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                    (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollment_count
             FROM courses c
             INNER JOIN users u ON u.id = c.tutor_id
             LEFT JOIN tutor_profiles tp ON tp.user_id = c.tutor_id
             LEFT JOIN subjects s ON s.id = c.subject_id
             WHERE c.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Return all courses owned by a tutor (all statuses), newest updated first.
     */
    public function forTutor(int $tutorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT c.id, c.tutor_id, c.subject_id, c.title, c.description, c.thumbnail,
                    c.price, c.status, c.reject_reason, c.created_at, c.updated_at,
                    u.name AS tutor_name, u.avatar AS tutor_avatar,
                    s.name AS subject_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                    (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollment_count
             FROM courses c
             INNER JOIN users u ON u.id = c.tutor_id
             LEFT JOIN subjects s ON s.id = c.subject_id
             WHERE c.tutor_id = ?
             ORDER BY c.updated_at DESC, c.id DESC'
        );
        $stmt->execute([$tutorId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Update a course's workflow status and optional rejection reason.
     */
    public function setStatus(int $id, string $status, ?string $reason = null): bool
    {
        $normalized = strtolower(trim($status));
        if (!in_array($normalized, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid course status '{$status}'.");
        }

        $cleanReason = null;
        if ($normalized === 'rejected' && $reason !== null && trim($reason) !== '') {
            $cleanReason = mb_substr(trim($reason), 0, 255);
        }

        $stmt = $this->db()->prepare(
            'UPDATE courses SET status = ?, reject_reason = ? WHERE id = ?'
        );
        return $stmt->execute([$normalized, $cleanReason, $id]);
    }

    /**
     * Search published courses with filters, whitelisted sorting, and pagination.
     *
     * Supported filters: q, subject, price_type (free|paid), min_price, max_price, sort (newest|price_asc|price_desc|popular).
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function search(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $where = ['c.status = ?', 'u.status = ?'];
        $params = ['published', 'active'];

        if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim((string) $filters['q']));
            $like = '%' . $escaped . '%';
            $where[] = "(c.title LIKE ? ESCAPE '!' OR COALESCE(c.description, '') LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!' OR COALESCE(s.name, '') LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $subjectFilter = $filters['subject'] ?? ($filters['subject_id'] ?? null);
        if ($subjectFilter !== null && $subjectFilter !== '' && (int) $subjectFilter > 0) {
            $where[] = 'c.subject_id = ?';
            $params[] = (int) $subjectFilter;
        }

        $priceType = isset($filters['price_type']) ? strtolower(trim((string) $filters['price_type'])) : '';
        if ($priceType === 'free') {
            $where[] = 'c.price = ?';
            $params[] = '0.00';
        } elseif ($priceType === 'paid') {
            $where[] = 'c.price > ?';
            $params[] = '0.00';
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== '' && is_numeric($filters['min_price'])) {
            $where[] = 'c.price >= ?';
            $params[] = number_format(max(0.0, (float) $filters['min_price']), 2, '.', '');
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== '' && is_numeric($filters['max_price'])) {
            $where[] = 'c.price <= ?';
            $params[] = number_format(max(0.0, (float) $filters['max_price']), 2, '.', '');
        }

        $whereSql = implode(' AND ', $where);

        $countSql = "SELECT COUNT(*)
                     FROM courses c
                     INNER JOIN users u ON u.id = c.tutor_id
                     LEFT JOIN subjects s ON s.id = c.subject_id
                     WHERE {$whereSql}";
        $countStmt = $this->db()->prepare($countSql);
        $this->bindParams($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sortKey = isset($filters['sort']) ? strtolower(trim((string) $filters['sort'])) : 'newest';
        $orderBy = match ($sortKey) {
            'price_asc' => 'c.price ASC, c.created_at DESC, c.id DESC',
            'price_desc' => 'c.price DESC, c.created_at DESC, c.id DESC',
            'popular' => 'enrollment_count DESC, c.created_at DESC, c.id DESC',
            'top_rated' => 'c.rating_avg DESC, c.rating_count DESC, c.created_at DESC, c.id DESC',
            default => 'c.created_at DESC, c.id DESC',
        };

        $sql = "SELECT c.id, c.tutor_id, c.subject_id, c.title, c.description, c.thumbnail,
                       c.price, COALESCE(c.rating_avg, 0.00) AS rating_avg, COALESCE(c.rating_count, 0) AS rating_count,
                       c.status, c.reject_reason, c.created_at, c.updated_at,
                       u.name AS tutor_name, u.avatar AS tutor_avatar,
                       COALESCE(tp.verified, 0) AS tutor_verified,
                       COALESCE(tp.avg_rating, 0) AS tutor_avg_rating,
                       COALESCE(tp.review_count, 0) AS tutor_review_count,
                       s.name AS subject_name,
                       (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                       (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollment_count
                FROM courses c
                INNER JOIN users u ON u.id = c.tutor_id
                LEFT JOIN tutor_profiles tp ON tp.user_id = c.tutor_id
                LEFT JOIN subjects s ON s.id = c.subject_id
                WHERE {$whereSql}
                ORDER BY {$orderBy}
                LIMIT ? OFFSET ?";

        $stmt = $this->db()->prepare($sql);
        $nextIndex = $this->bindParams($stmt, $params);
        $stmt->bindValue($nextIndex, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($nextIndex + 1, $offset, PDO::PARAM_INT);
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
     * Delete a course by ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db()->prepare('DELETE FROM courses WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Count courses currently awaiting admin review (status = 'pending').
     */
    public function countPending(): int
    {
        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM courses WHERE status = ?');
        $stmt->execute(['pending']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Aggregate platform-wide course metrics for the admin dashboard.
     *
     * @return array{pending_courses: int, total_course_revenue: float, total_course_enrollments: int}
     */
    public function getAdminCourseStats(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM courses WHERE status = ?) AS pending_courses,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = ?) AS total_course_revenue,
                (SELECT COUNT(*) FROM enrollments) AS total_course_enrollments'
        );
        $stmt->execute(['pending', 'paid']);
        $row = $stmt->fetch() ?: [];

        return [
            'pending_courses' => (int) ($row['pending_courses'] ?? 0),
            'total_course_revenue' => round((float) ($row['total_course_revenue'] ?? 0), 2),
            'total_course_enrollments' => (int) ($row['total_course_enrollments'] ?? 0),
        ];
    }

    /**
     * Aggregate course sales & enrollment stats for a single tutor, including a 14-day zero-filled
     * revenue series and per-course breakdown (gross + net after platform commission).
     *
     * @return array{
     *   total_courses: int,
     *   total_enrollments: int,
     *   total_revenue: float,
     *   commission_percent: float,
     *   net_earnings: float,
     *   per_course: array<int, array<string, mixed>>,
     *   revenue_per_day: array<int, array{date: string, revenue: float}>
     * }
     */
    public function getTutorCourseStats(int $tutorId, float $commissionPercent = 10.0): array
    {
        $commission = max(0.0, min(100.0, $commissionPercent));
        $keepRatio = (100.0 - $commission) / 100.0;

        // Per-course breakdown (enrollments + paid payments sum)
        $perCourseStmt = $this->db()->prepare(
            'SELECT c.id AS course_id, c.title, c.status, c.price,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollments,
                    (SELECT COALESCE(SUM(p.amount), 0)
                     FROM payments p
                     WHERE p.course_id = c.id AND p.status = ?) AS gross_revenue
             FROM courses c
             WHERE c.tutor_id = ?
             ORDER BY gross_revenue DESC, enrollments DESC, c.id DESC'
        );
        $perCourseStmt->execute(['paid', $tutorId]);

        $perCourse = [];
        $totalEnrollments = 0;
        $totalRevenue = 0.0;

        foreach ($perCourseStmt->fetchAll() as $row) {
            $enrollments = (int) ($row['enrollments'] ?? 0);
            $gross = round((float) ($row['gross_revenue'] ?? 0), 2);
            $net = round($gross * $keepRatio, 2);

            $totalEnrollments += $enrollments;
            $totalRevenue += $gross;

            $perCourse[] = [
                'course_id' => (int) $row['course_id'],
                'title' => (string) $row['title'],
                'status' => (string) $row['status'],
                'price' => round((float) $row['price'], 2),
                'enrollments' => $enrollments,
                'gross_revenue' => $gross,
                'net_earnings' => $net,
            ];
        }

        $totalRevenue = round($totalRevenue, 2);
        $netEarnings = round($totalRevenue * $keepRatio, 2);

        // Revenue per day for the last 14 days (UTC), zero-filled
        $startDate = gmdate('Y-m-d', strtotime('-13 days'));
        $dailyStmt = $this->db()->prepare(
            'SELECT DATE(p.created_at) AS pay_date, COALESCE(SUM(p.amount), 0) AS day_revenue
             FROM payments p
             INNER JOIN courses c ON c.id = p.course_id
             WHERE c.tutor_id = ? AND p.status = ? AND p.created_at >= ?
             GROUP BY DATE(p.created_at)
             ORDER BY pay_date ASC'
        );
        $dailyStmt->execute([$tutorId, 'paid', $startDate . ' 00:00:00']);

        $byDate = [];
        foreach ($dailyStmt->fetchAll() as $dRow) {
            $byDate[(string) $dRow['pay_date']] = round((float) ($dRow['day_revenue'] ?? 0), 2);
        }

        $revenuePerDay = [];
        for ($i = 13; $i >= 0; $i--) {
            $dateKey = gmdate('Y-m-d', strtotime("-{$i} days"));
            $revenuePerDay[] = [
                'date' => $dateKey,
                'revenue' => $byDate[$dateKey] ?? 0.0,
            ];
        }

        return [
            'total_courses' => count($perCourse),
            'total_enrollments' => $totalEnrollments,
            'total_revenue' => $totalRevenue,
            'commission_percent' => $commission,
            'net_earnings' => $netEarnings,
            'per_course' => $perCourse,
            'revenue_per_day' => $revenuePerDay,
        ];
    }

    /**
     * Paginated admin moderation list filtered by status (pending|published|rejected) and search query (title or tutor).
     *
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   total_pages: int,
     *   counts: array{pending: int, published: int, rejected: int}
     * }
     */
    public function listForAdmin(string $status = 'pending', string $q = '', int $page = 1, int $perPage = 10): array
    {
        $allowedStatuses = ['pending', 'published', 'rejected'];
        $cleanStatus = in_array(strtolower(trim($status)), $allowedStatuses, true)
            ? strtolower(trim($status))
            : 'pending';
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $where = ['c.status = ?'];
        $params = [$cleanStatus];

        $trimmedQ = trim($q);
        if ($trimmedQ !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $trimmedQ);
            $like = '%' . $escaped . '%';
            $where[] = "(c.title LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $countSql = "SELECT COUNT(*)
                     FROM courses c
                     INNER JOIN users u ON u.id = c.tutor_id
                     WHERE {$whereSql}";
        $countStmt = $this->db()->prepare($countSql);
        $this->bindParams($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT c.id, c.tutor_id, c.subject_id, c.title, c.description, c.thumbnail,
                       c.price, c.status, c.reject_reason, c.created_at, c.updated_at,
                       u.name AS tutor_name, u.avatar AS tutor_avatar,
                       s.name AS subject_name,
                       (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
                       (SELECT COALESCE(SUM(l.duration_seconds), 0) FROM lessons l WHERE l.course_id = c.id) AS total_duration,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrollment_count
                FROM courses c
                INNER JOIN users u ON u.id = c.tutor_id
                LEFT JOIN subjects s ON s.id = c.subject_id
                WHERE {$whereSql}
                ORDER BY c.updated_at DESC, c.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $this->db()->prepare($sql);
        $nextIndex = $this->bindParams($stmt, $params);
        $stmt->bindValue($nextIndex, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($nextIndex + 1, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $tabCounts = ['pending' => 0, 'published' => 0, 'rejected' => 0];
        $tabStmt = $this->db()->prepare(
            "SELECT status, COUNT(*) AS cnt
             FROM courses
             WHERE status IN (?, ?, ?)
             GROUP BY status"
        );
        $tabStmt->execute(['pending', 'published', 'rejected']);
        foreach ($tabStmt->fetchAll() as $row) {
            $st = (string) ($row['status'] ?? '');
            if (array_key_exists($st, $tabCounts)) {
                $tabCounts[$st] = (int) $row['cnt'];
            }
        }

        return [
            'items' => array_map([$this, 'normalizeRow'], $stmt->fetchAll()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'counts' => $tabCounts,
        ];
    }

    /**
     * Bind positional parameters with explicit types and return the next 1-based parameter index.
     */
    private function bindParams(\PDOStatement $stmt, array $params): int
    {
        $index = 1;
        foreach ($params as $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($index, $value, $type);
            $index++;
        }
        return $index;
    }

    /**
     * Cast numeric fields consistently on a fetched course row.
     */
    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['tutor_id'] = (int) $row['tutor_id'];
        $row['subject_id'] = $row['subject_id'] !== null ? (int) $row['subject_id'] : null;
        $row['price'] = (float) $row['price'];
        $row['rating_avg'] = round((float) ($row['rating_avg'] ?? 0.0), 2);
        $row['rating_count'] = (int) ($row['rating_count'] ?? 0);
        $row['lesson_count'] = (int) ($row['lesson_count'] ?? 0);
        $row['total_duration'] = (int) ($row['total_duration'] ?? 0);
        $row['enrollment_count'] = (int) ($row['enrollment_count'] ?? 0);
        $row['tutor_verified'] = (int) ($row['tutor_verified'] ?? 0) === 1;
        $row['tutor_avg_rating'] = round((float) ($row['tutor_avg_rating'] ?? 0), 1);
        $row['tutor_review_count'] = (int) ($row['tutor_review_count'] ?? 0);
        return $row;
    }
}
