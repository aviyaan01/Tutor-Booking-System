<?php
/**
 * Message model for booking-based student-tutor chat.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDO;

class Message extends Model
{
    public const MAX_BODY_LENGTH = 1000;

    /**
     * Sanitize plain-text chat body:
     * - Normalize CRLF/CR to LF
     * - Strip ASCII and C1 control characters (keeping newlines, turning tabs into spaces)
     * - Strip HTML tags so no HTML is stored (plain text only, no link previews)
     * - Trim surrounding whitespace and collapse excessive blank lines
     */
    public static function sanitizeBody(string $raw): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $raw);
        $text = str_replace("\t", ' ', $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = (string) preg_replace('/[\x{0080}-\x{009F}]/u', '', $text);
        // Strip HTML tags like <script>, <b>, <img ...>, <a href=...> without breaking math like "x < 5"
        $text = (string) preg_replace('/<\/?[a-zA-Z][a-zA-Z0-9:-]*(?:\s[^>]*)?\/?>/u', '', $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }

    /**
     * Insert a new message and update conversations.last_message_at atomically.
     */
    public function create(int $conversationId, int $senderId, string $body): array
    {
        $pdo = $this->db();
        $nowUtc = gmdate('Y-m-d H:i:s');

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO messages (conversation_id, sender_id, body, created_at)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$conversationId, $senderId, $body, $nowUtc]);
            $messageId = (int) $pdo->lastInsertId();

            $touch = $pdo->prepare(
                'UPDATE conversations SET last_message_at = ? WHERE id = ?'
            );
            $touch->execute([$nowUtc, $conversationId]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $this->findById($messageId) ?? [
            'id' => $messageId,
            'conversation_id' => $conversationId,
            'sender_id' => $senderId,
            'body' => $body,
            'read_at' => null,
            'created_at' => $nowUtc,
        ];
    }

    /**
     * Fetch a single message along with conversation participant IDs.
     */
    public function findById(int $messageId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT m.id, m.conversation_id, m.sender_id, m.body, m.read_at, m.created_at,
                    u.name AS sender_name, u.avatar AS sender_avatar, u.role AS sender_role,
                    c.student_id, c.tutor_id
             FROM messages m
             INNER JOIN users u ON u.id = m.sender_id
             INNER JOIN conversations c ON c.id = m.conversation_id
             WHERE m.id = ?
             LIMIT 1'
        );
        $stmt->execute([$messageId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Fetch the most recent N messages in chronological order (ASC) for initial thread view.
     */
    public function getRecent(int $conversationId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->db()->prepare(
            'SELECT sub.id, sub.conversation_id, sub.sender_id, sub.body, sub.read_at, sub.created_at,
                    u.name AS sender_name, u.avatar AS sender_avatar, u.role AS sender_role
             FROM (
                 SELECT id, conversation_id, sender_id, body, read_at, created_at
                 FROM messages
                 WHERE conversation_id = ?
                 ORDER BY id DESC
                 LIMIT ?
             ) sub
             INNER JOIN users u ON u.id = sub.sender_id
             ORDER BY sub.id ASC'
        );
        $stmt->bindValue(1, $conversationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Fetch messages strictly after $afterId (uses INDEX(conversation_id, id)).
     */
    public function listAfter(int $conversationId, int $afterId = 0, int $limit = 100): array
    {
        $afterId = max(0, $afterId);
        $limit = max(1, min(200, $limit));

        $stmt = $this->db()->prepare(
            'SELECT m.id, m.conversation_id, m.sender_id, m.body, m.read_at, m.created_at,
                    u.name AS sender_name, u.avatar AS sender_avatar, u.role AS sender_role
             FROM messages m
             INNER JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = ? AND m.id > ?
             ORDER BY m.id ASC
             LIMIT ?'
        );
        $stmt->bindValue(1, $conversationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $afterId, PDO::PARAM_INT);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Mark all unread incoming messages in a conversation as read by $viewerId.
     */
    public function markIncomingRead(int $conversationId, int $viewerId): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE messages
             SET read_at = UTC_TIMESTAMP()
             WHERE conversation_id = ?
               AND sender_id <> ?
               AND read_at IS NULL'
        );
        $stmt->execute([$conversationId, $viewerId]);
        return $stmt->rowCount();
    }

    /**
     * Return highest message ID sent by $senderId that has been read by the partner.
     */
    public function latestReadIdBySender(int $conversationId, int $senderId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COALESCE(MAX(id), 0)
             FROM messages
             WHERE conversation_id = ?
               AND sender_id = ?
               AND read_at IS NOT NULL'
        );
        $stmt->execute([$conversationId, $senderId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Count total unread messages across all conversations for a user.
     */
    public function countUnreadForUser(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*)
             FROM messages m
             INNER JOIN conversations c ON c.id = m.conversation_id
             WHERE (c.student_id = ? OR c.tutor_id = ?)
               AND m.sender_id <> ?
               AND m.read_at IS NULL'
        );
        $stmt->execute([$userId, $userId, $userId]);
        return (int) $stmt->fetchColumn();
    }
}
