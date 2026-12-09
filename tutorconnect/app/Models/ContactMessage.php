<?php
/**
 * ContactMessage model for public /contact inquiries viewed by admins at /admin/messages.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class ContactMessage extends Model
{
    public function create(string $name, string $email, string $subject, string $message, string $ipAddress): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO contact_messages (name, email, subject, message, ip_address, is_read)
             VALUES (?, ?, ?, ?, ?, 0)'
        );
        $stmt->execute([
            trim($name),
            strtolower(trim($email)),
            trim($subject),
            trim($message),
            substr(trim($ipAddress), 0, 45),
        ]);
        return (int) $this->db()->lastInsertId();
    }

    public function countUnread(): int
    {
        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Paginated list of contact messages with optional read/unread filter.
     *
     * @param string $filter 'all' | 'unread' | 'read'
     * @return array{items: array<int, array<string, mixed>>, total: int, unread_count: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(string $filter = 'all', int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));

        $where = '';
        $params = [];
        if ($filter === 'unread') {
            $where = 'WHERE is_read = 0';
        } elseif ($filter === 'read') {
            $where = 'WHERE is_read = 1';
        }

        $cntStmt = $this->db()->prepare("SELECT COUNT(*) FROM contact_messages {$where}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db()->prepare(
            "SELECT id, name, email, subject, message, ip_address, is_read, created_at
             FROM contact_messages
             {$where}
             ORDER BY is_read ASC, created_at DESC, id DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'unread_count' => $this->countUnread(),
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function setReadStatus(int $id, bool $isRead): bool
    {
        $stmt = $this->db()->prepare('UPDATE contact_messages SET is_read = ? WHERE id = ?');
        $stmt->execute([$isRead ? 1 : 0, $id]);
        return $stmt->rowCount() > 0;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, name, email, subject, message, ip_address, is_read, created_at
             FROM contact_messages
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
