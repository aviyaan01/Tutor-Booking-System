<?php
/**
 * VerificationDocument model for private tutor identity proofs (stored in private storage/verification/).
 * Never stores raw ID numbers; only salted SHA-256 id_hash and id_last4.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;
use PDO;

class VerificationDocument extends Model
{
    public const VALID_DOC_TYPES = ['teacher_id', 'student_id', 'selfie', 'certificate'];
    public const VALID_STATUSES = ['pending', 'approved', 'rejected'];

    /**
     * Create a verification document record and return its inserted ID.
     */
    public function create(array $data): int
    {
        $docType = strtolower(trim((string) ($data['doc_type'] ?? '')));
        if (!in_array($docType, self::VALID_DOC_TYPES, true)) {
            throw new InvalidArgumentException("Invalid verification document type '{$docType}'.");
        }

        $status = strtolower(trim((string) ($data['status'] ?? 'pending')));
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid verification document status '{$status}'.");
        }

        $filePath = isset($data['file_path']) && trim((string) $data['file_path']) !== ''
            ? trim((string) $data['file_path'])
            : null;
        $originalName = isset($data['original_name']) && trim((string) $data['original_name']) !== ''
            ? mb_substr(trim((string) $data['original_name']), 0, 150)
            : null;
        $idHash = isset($data['id_hash']) && trim((string) $data['id_hash']) !== ''
            ? trim((string) $data['id_hash'])
            : null;
        $idLast4 = isset($data['id_last4']) && trim((string) $data['id_last4']) !== ''
            ? mb_substr(trim((string) $data['id_last4']), 0, 4)
            : null;
        $consentAt = !empty($data['consent_at'])
            ? (string) $data['consent_at']
            : gmdate('Y-m-d H:i:s');

        $stmt = $this->db()->prepare(
            'INSERT INTO verification_documents (
                user_id, doc_type, file_path, original_name,
                id_hash, id_last4, consent_at, status
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['user_id'],
            $docType,
            $filePath,
            $originalName,
            $idHash,
            $idLast4,
            $consentAt,
            $status,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Return all verification documents uploaded by a user, newest first.
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, doc_type, file_path, original_name, id_hash, id_last4,
                    consent_at, status, reject_reason, reviewed_by, reviewed_at, created_at
             FROM verification_documents
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$userId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Find a verification document by ID with user details.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT vd.id, vd.user_id, vd.doc_type, vd.file_path, vd.original_name,
                    vd.id_hash, vd.id_last4, vd.consent_at, vd.status, vd.reject_reason,
                    vd.reviewed_by, vd.reviewed_at, vd.created_at,
                    u.name AS user_name, u.email AS user_email
             FROM verification_documents vd
             INNER JOIN users u ON u.id = vd.user_id
             WHERE vd.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Paginated admin moderation queue for verification documents.
     *
     * Supported filters: status (default 'pending'), doc_type, q (user name/email/institution).
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function pendingQueue(int $page = 1, array $filters = [], int $perPage = 10): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $status = strtolower(trim((string) ($filters['status'] ?? 'pending')));
        if (!in_array($status, self::VALID_STATUSES, true)) {
            $status = 'pending';
        }

        $where = ['vd.status = ?'];
        $params = [$status];

        if (!empty($filters['doc_type']) && in_array(strtolower((string) $filters['doc_type']), self::VALID_DOC_TYPES, true)) {
            $where[] = 'vd.doc_type = ?';
            $params[] = strtolower((string) $filters['doc_type']);
        }

        if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim((string) $filters['q']));
            $like = '%' . $escaped . '%';
            $where[] = "(u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR COALESCE(i.name, tp.institution_other, '') LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $countSql = "SELECT COUNT(*)
                     FROM verification_documents vd
                     INNER JOIN users u ON u.id = vd.user_id
                     LEFT JOIN tutor_profiles tp ON tp.user_id = vd.user_id
                     LEFT JOIN institutions i ON i.id = tp.institution_id
                     WHERE {$whereSql}";
        $countStmt = $this->db()->prepare($countSql);
        $this->bindParams($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT vd.id, vd.user_id, vd.doc_type, vd.file_path, vd.original_name,
                       vd.id_hash, vd.id_last4, vd.consent_at, vd.status, vd.reject_reason,
                       vd.reviewed_by, vd.reviewed_at, vd.created_at,
                       u.name AS user_name, u.email AS user_email,
                       tp.tutor_type, tp.verification_status,
                       COALESCE(i.name, tp.institution_other) AS institution_name
                FROM verification_documents vd
                INNER JOIN users u ON u.id = vd.user_id
                LEFT JOIN tutor_profiles tp ON tp.user_id = vd.user_id
                LEFT JOIN institutions i ON i.id = tp.institution_id
                WHERE {$whereSql}
                ORDER BY vd.created_at ASC, vd.id ASC
                LIMIT ? OFFSET ?";

        $stmt = $this->db()->prepare($sql);
        $nextIdx = $this->bindParams($stmt, $params);
        $stmt->bindValue($nextIdx, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($nextIdx + 1, $offset, PDO::PARAM_INT);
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
     * Update a document's review status, reviewer ID, timestamp, and optional rejection reason.
     */
    public function setStatus(int $id, string $status, int $reviewedBy, ?string $rejectReason = null): bool
    {
        $cleanStatus = strtolower(trim($status));
        if (!in_array($cleanStatus, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid verification document status '{$status}'.");
        }

        $cleanReason = ($cleanStatus === 'rejected' && $rejectReason !== null && trim($rejectReason) !== '')
            ? mb_substr(trim($rejectReason), 0, 255)
            : null;

        $stmt = $this->db()->prepare(
            'UPDATE verification_documents
             SET status = ?, reject_reason = ?, reviewed_by = ?, reviewed_at = ?
             WHERE id = ?'
        );
        return $stmt->execute([
            $cleanStatus,
            $cleanReason,
            $reviewedBy,
            gmdate('Y-m-d H:i:s'),
            $id,
        ]);
    }

    /**
     * Return all pending verification documents for a user and document type.
     */
    public function pendingForUserByType(int $userId, string $docType): array
    {
        $cleanType = strtolower(trim($docType));
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, doc_type, file_path, original_name, status, created_at
             FROM verification_documents
             WHERE user_id = ? AND doc_type = ? AND status = ?
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$userId, $cleanType, 'pending']);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Delete a pending verification document row owned by a user (used when replacing a pending upload).
     */
    public function deletePendingById(int $id, int $userId): bool
    {
        $stmt = $this->db()->prepare(
            'DELETE FROM verification_documents
             WHERE id = ? AND user_id = ? AND status = ?'
        );
        $stmt->execute([$id, $userId, 'pending']);
        return $stmt->rowCount() > 0;
    }

    /**
     * Null out file_path after retention deletion while preserving the audit row.
     */
    public function setFileNull(int $id): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE verification_documents SET file_path = NULL WHERE id = ?'
        );
        return $stmt->execute([$id]);
    }

    /**
     * Find documents belonging to other users that share the same salted id_hash (duplicate warning).
     */
    public function duplicatesByHash(string $hash, int $excludeUserId): array
    {
        $cleanHash = trim($hash);
        if ($cleanHash === '') {
            return [];
        }

        $stmt = $this->db()->prepare(
            'SELECT vd.id, vd.user_id, vd.doc_type, vd.id_last4, vd.status, vd.created_at,
                    u.name AS user_name, u.email AS user_email
             FROM verification_documents vd
             INNER JOIN users u ON u.id = vd.user_id
             WHERE vd.id_hash = ? AND vd.user_id <> ?
             ORDER BY vd.created_at DESC'
        );
        $stmt->execute([$cleanHash, $excludeUserId]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    /**
     * Return reviewed (approved/rejected) documents whose files are older than $days and still on disk.
     */
    public function expiredFiles(int $days): array
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - (max(0, $days) * 86400));
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, doc_type, file_path, status, reviewed_at
             FROM verification_documents
             WHERE file_path IS NOT NULL
               AND status IN (?, ?)
               AND reviewed_at IS NOT NULL
               AND reviewed_at <= ?
             ORDER BY reviewed_at ASC'
        );
        $stmt->execute(['approved', 'rejected', $cutoff]);
        return array_map([$this, 'normalizeRow'], $stmt->fetchAll());
    }

    private function bindParams(\PDOStatement $stmt, array $params): int
    {
        $idx = 1;
        foreach ($params as $val) {
            $stmt->bindValue($idx, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $idx++;
        }
        return $idx;
    }

    private function normalizeRow(array $row): array
    {
        if (isset($row['id'])) {
            $row['id'] = (int) $row['id'];
        }
        if (isset($row['user_id'])) {
            $row['user_id'] = (int) $row['user_id'];
        }
        if (array_key_exists('reviewed_by', $row)) {
            $row['reviewed_by'] = $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null;
        }
        return $row;
    }
}
