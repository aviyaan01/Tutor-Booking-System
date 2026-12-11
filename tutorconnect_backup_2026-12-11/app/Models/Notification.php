<?php
/**
 * Notification model for storing and reading in-app user notifications.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Notification extends Model
{
    public function create(int $userId, string $message): int
    {
        $cleanMessage = mb_substr(trim($message), 0, 255);
        $stmt = $this->db()->prepare(
            'INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)'
        );
        $stmt->execute([$userId, $cleanMessage]);
        return (int) $this->db()->lastInsertId();
    }

    /**
     * Fetch the latest notifications for a user.
     *
     * @return array<int, array{id: int, user_id: int, message: string, is_read: bool, created_at: string}>
     */
    public function getLatestForUser(int $userId, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, message, is_read, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'message' => (string) $row['message'],
                'is_read' => (int) ($row['is_read'] ?? 0) === 1,
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }, $rows);
    }

    public function countUnread(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function markAllRead(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    public function markReadById(int $userId, int $notificationId): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND is_read = 0'
        );
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount();
    }
}
