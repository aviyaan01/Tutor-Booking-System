<?php
/**
 * User model for authentication, profile updates, and admin account management.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

class User extends Model
{
    private const ALLOWED_ROLES = ['student', 'tutor', 'admin'];
    private const ALLOWED_STATUSES = ['active', 'suspended'];

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, email, password_hash, role, status, avatar, dark_mode, created_at
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, email, role, status, avatar, dark_mode, created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getAuthSource(int $id): string
    {
        $stmt = $this->db()->prepare(
            'SELECT auth_source FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $val = $stmt->fetchColumn();
        return $val === 'google' ? 'google' : 'password';
    }

    public function create(string $name, string $email, string $passwordHash, string $role = 'student'): int
    {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            throw new InvalidArgumentException('Invalid user role.');
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO users (name, email, password_hash, role, status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $passwordHash,
            $role,
            'active',
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Create a Google-authenticated user (student or tutor only; never admin).
     * Sets password_hash = NULL, auth_source = 'google', and email_verified_at = UTC_TIMESTAMP().
     */
    public function createWithGoogle(string $name, string $email, string $role = 'student'): int
    {
        if (!in_array($role, ['student', 'tutor'], true)) {
            throw new InvalidArgumentException('Invalid user role for Google signup.');
        }

        $stmt = $this->db()->prepare(
            "INSERT INTO users (name, email, password_hash, auth_source, email_verified_at, role, status)
             VALUES (?, ?, NULL, 'google', UTC_TIMESTAMP(), ?, 'active')"
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $role,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function emailExists(string $email, ?int $ignoreId = null): bool
    {
        $normalized = strtolower(trim($email));

        if ($ignoreId !== null) {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1'
            );
            $stmt->execute([$normalized, $ignoreId]);
        } else {
            $stmt = $this->db()->prepare(
                'SELECT 1 FROM users WHERE email = ? LIMIT 1'
            );
            $stmt->execute([$normalized]);
        }

        return (bool) $stmt->fetchColumn();
    }

    public function updateProfile(int $userId, string $name, string $email): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET name = ?, email = ? WHERE id = ?'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            $userId,
        ]);

        return $stmt->rowCount() >= 0;
    }

    public function updatePassword(int $userId, string $passwordHash): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET password_hash = ? WHERE id = ?'
        );
        return $stmt->execute([$passwordHash, $userId]);
    }

    public function getPasswordHash(int $userId): ?string
    {
        $stmt = $this->db()->prepare(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    /**
     * Read users.session_version for cross-session invalidation (schema-safe for minimal SQLite test DBs).
     */
    public function getSessionVersion(int $userId): ?int
    {
        try {
            $stmt = $this->db()->prepare(
                'SELECT session_version FROM users WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$userId]);
            $val = $stmt->fetchColumn();
            return $val !== false && $val !== null ? (int) $val : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Increment users.session_version to immediately invalidate all other active sessions for this user.
     */
    public function bumpSessionVersion(int $userId): bool
    {
        try {
            $stmt = $this->db()->prepare(
                'UPDATE users SET session_version = session_version + 1 WHERE id = ?'
            );
            return $stmt->execute([$userId]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function setStatus(int $userId, string $status): bool
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid user status.');
        }

        $stmt = $this->db()->prepare(
            'UPDATE users SET status = ? WHERE id = ?'
        );
        return $stmt->execute([$status, $userId]);
    }

    public function setAvatar(int $userId, ?string $avatarPath): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET avatar = ? WHERE id = ?'
        );
        return $stmt->execute([$avatarPath, $userId]);
    }

    public function setDarkMode(int $userId, bool $enabled): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users SET dark_mode = ? WHERE id = ?'
        );
        return $stmt->execute([$enabled ? 1 : 0, $userId]);
    }

    public function allForAdmin(): array
    {
        $stmt = $this->db()->prepare(
            'SELECT u.id, u.name, u.email, u.role, u.status, u.avatar, u.dark_mode, u.created_at,
                    tp.verified
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id = u.id
             ORDER BY u.created_at DESC, u.id DESC'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Enforce server-side admin account status rules.
     * Returns an error message if disallowed, or null if allowed.
     */
    public static function validateAdminStatusChange(int $actorAdminId, array $targetUser, string $newStatus): ?string
    {
        if (!in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            return 'Invalid target account status.';
        }

        $targetId = (int) ($targetUser['id'] ?? 0);
        $targetRole = (string) ($targetUser['role'] ?? '');

        if ($newStatus === 'suspended') {
            if ($targetId === $actorAdminId) {
                return 'You cannot suspend your own admin account.';
            }
            if ($targetRole === 'admin') {
                return 'You cannot suspend another administrator account.';
            }
        }

        return null;
    }

    /**
     * Paginated admin user search with name/email query, role, and status filters (10 per page).
     * Uses PDO prepared statements exclusively with whitelisted filter values.
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, per_page: int, total: int, total_pages: int}
     */
    public function searchForAdmin(
        string $query = '',
        string $role = '',
        string $status = '',
        int $page = 1,
        int $perPage = 10
    ): array {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $where = [];
        $params = [];

        $cleanQuery = mb_substr(trim($query), 0, 100);
        if ($cleanQuery !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($cleanQuery));
            $like = '%' . $escaped . '%';
            $where[] = "(LOWER(u.name) LIKE ? ESCAPE '\\' OR LOWER(u.email) LIKE ? ESCAPE '\\')";
            $params[] = $like;
            $params[] = $like;
        }

        $cleanRole = strtolower(trim($role));
        if ($cleanRole !== '' && in_array($cleanRole, self::ALLOWED_ROLES, true)) {
            $where[] = 'u.role = ?';
            $params[] = $cleanRole;
        }

        $cleanStatus = strtolower(trim($status));
        if ($cleanStatus !== '' && in_array($cleanStatus, self::ALLOWED_STATUSES, true)) {
            $where[] = 'u.status = ?';
            $params[] = $cleanStatus;
        }

        $whereSql = empty($where) ? '1 = 1' : implode(' AND ', $where);

        $countStmt = $this->db()->prepare("SELECT COUNT(*) FROM users u WHERE {$whereSql}");
        foreach ($params as $idx => $val) {
            $countStmt->bindValue($idx + 1, $val, \PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $dataStmt = $this->db()->prepare(
            "SELECT u.id, u.name, u.email, u.role, u.status, u.avatar, u.created_at,
                    tp.verified
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id = u.id
             WHERE {$whereSql}
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT ? OFFSET ?"
        );
        $i = 1;
        foreach ($params as $val) {
            $dataStmt->bindValue($i++, $val, \PDO::PARAM_STR);
        }
        $dataStmt->bindValue($i++, $perPage, \PDO::PARAM_INT);
        $dataStmt->bindValue($i, $offset, \PDO::PARAM_INT);
        $dataStmt->execute();

        $rows = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
                'status' => (string) $row['status'],
                'verified' => $row['verified'] !== null ? (int) $row['verified'] : null,
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }, $dataStmt->fetchAll());

        return [
            'items' => $rows,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }
}
