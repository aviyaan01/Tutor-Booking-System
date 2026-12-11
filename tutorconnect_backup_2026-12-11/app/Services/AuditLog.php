<?php
/**
 * AuditLog service: records admin moderation decisions and private verification document views.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Services;

use App\Core\Database;
use PDO;

class AuditLog
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Insert an admin audit log entry and return its inserted ID.
     */
    public function log(
        int $adminId,
        string $action,
        string $targetType,
        int $targetId,
        ?string $details = null
    ): int {
        $cleanAction = mb_substr(trim($action), 0, 60);
        $cleanTargetType = mb_substr(trim($targetType), 0, 30);
        $cleanDetails = ($details !== null && trim($details) !== '')
            ? mb_substr(trim($details), 0, 255)
            : null;

        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (admin_id, action, target_type, target_id, details)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $adminId,
            $cleanAction,
            $cleanTargetType,
            $targetId,
            $cleanDetails,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Return recent audit log entries for a target (e.g. tutor verification review history).
     */
    public function forTarget(string $targetType, int $targetId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT al.id, al.admin_id, al.action, al.target_type, al.target_id, al.details, al.created_at,
                    u.name AS admin_name
             FROM audit_logs al
             INNER JOIN users u ON u.id = al.admin_id
             WHERE al.target_type = ? AND al.target_id = ?
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, trim($targetType), PDO::PARAM_STR);
        $stmt->bindValue(2, $targetId, PDO::PARAM_INT);
        $stmt->bindValue(3, max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Return a paginated list of all audit log entries (newest first) for /admin/audit-log.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginated(int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM audit_logs');
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            'SELECT al.id, al.admin_id, al.action, al.target_type, al.target_id, al.details, al.created_at,
                    u.name AS admin_name, u.email AS admin_email
             FROM audit_logs al
             INNER JOIN users u ON u.id = al.admin_id
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    private function db(): PDO
    {
        return $this->db;
    }
}
