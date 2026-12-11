<?php
/**
 * AdminVerificationController: admin tutor verification review queue (/admin/verification),
 * secure admin-only document streaming (/admin/verification/file/{docId}),
 * approve / reject / revoke APIs, and read-only audit log page (/admin/audit-log).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\TutorProfile;
use App\Models\VerificationDocument;
use App\Services\AuditLog;
use App\Services\Notifier;
use App\Services\VerificationStatus;
use PDO;

class AdminVerificationController extends Controller
{
    private const QUEUE_TABS = ['pending', 'unverified', 'verified', 'rejected', 'expired'];
    private const PER_PAGE = 10;

    /**
     * GET /admin/verification — render the admin tutor verification review queue.
     */
    public function index(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/verification', [
            'pageTitle' => 'Tutor Verification Queue',
            'user' => $admin,
            'activeAdminNav' => 'verification',
        ]);
    }

    /**
     * GET /admin/audit-log — read-only paginated list of admin audit entries.
     */
    public function auditLog(): void
    {
        $admin = $this->requireRole(['admin'], false);
        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? (int) $_GET['page'] : 1;

        try {
            $result = (new AuditLog())->paginated($page, 20);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::auditLog failed', $e);
            $result = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 20, 'total_pages' => 1];
        }

        $this->render('admin/audit_log', [
            'pageTitle' => 'Admin Audit Log',
            'user' => $admin,
            'activeAdminNav' => 'audit_log',
            'audit' => $result,
        ]);
    }

    /**
     * GET /api/admin/verification — paginated, searchable tutor verification queue (10 per page).
     */
    public function apiList(): void
    {
        $this->requireRole(['admin'], true);

        $status = strtolower(trim((string) ($_GET['status'] ?? 'pending')));
        if (!in_array($status, self::QUEUE_TABS, true)) {
            $status = 'pending';
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $perPage = self::PER_PAGE;

        try {
            $pdo = Database::getConnection();

            // Tab badge counts across all 4 tabs
            $counts = array_fill_keys(self::QUEUE_TABS, 0);
            $cntStmt = $pdo->prepare(
                'SELECT tp.verification_status, COUNT(*) AS cnt
                 FROM tutor_profiles tp
                 INNER JOIN users u ON u.id = tp.user_id
                 WHERE u.role = ?
                 GROUP BY tp.verification_status'
            );
            $cntStmt->execute(['tutor']);
            foreach ($cntStmt->fetchAll() as $cRow) {
                $st = (string) ($cRow['verification_status'] ?? '');
                if (array_key_exists($st, $counts)) {
                    $counts[$st] = (int) $cRow['cnt'];
                }
            }

            $where = ['u.role = ?', 'tp.verification_status = ?'];
            $params = ['tutor', $status];

            if ($q !== '') {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
                $like = '%' . $escaped . '%';
                $where[] = "(u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR COALESCE(i.name, tp.institution_other, '') LIKE ? ESCAPE '!')";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $whereSql = implode(' AND ', $where);

            $totalStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM tutor_profiles tp
                 INNER JOIN users u ON u.id = tp.user_id
                 LEFT JOIN institutions i ON i.id = tp.institution_id
                 WHERE {$whereSql}"
            );
            $this->bindParams($totalStmt, $params);
            $totalStmt->execute();
            $total = (int) $totalStmt->fetchColumn();

            $totalPages = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($page, $totalPages));
            $offset = ($page - 1) * $perPage;

            $orderBy = $status === 'pending'
                ? 'COALESCE(tp.verification_submitted_at, u.created_at) ASC, u.id ASC'
                : 'COALESCE(tp.verification_submitted_at, u.created_at) DESC, u.id DESC';

            $sql = "SELECT u.id AS user_id, u.name, u.email, u.avatar, u.status AS user_status, u.created_at,
                           tp.tutor_type, tp.institution_other, tp.institution_email_verified_at,
                           tp.student_valid_until, tp.verification_status, tp.verification_submitted_at, tp.verified,
                           i.name AS institution_name,
                           (SELECT COUNT(*) FROM verification_documents vd WHERE vd.user_id = u.id) AS doc_count
                    FROM tutor_profiles tp
                    INNER JOIN users u ON u.id = tp.user_id
                    LEFT JOIN institutions i ON i.id = tp.institution_id
                    WHERE {$whereSql}
                    ORDER BY {$orderBy}
                    LIMIT ? OFFSET ?";

            $stmt = $pdo->prepare($sql);
            $nextIdx = $this->bindParams($stmt, $params);
            $stmt->bindValue($nextIdx, $perPage, PDO::PARAM_INT);
            $stmt->bindValue($nextIdx + 1, $offset, PDO::PARAM_INT);
            $stmt->execute();

            $items = [];
            foreach ($stmt->fetchAll() as $row) {
                $tutorType = !empty($row['tutor_type']) ? (string) $row['tutor_type'] : null;
                $typeLabel = match ($tutorType) {
                    'teacher' => 'Teacher',
                    'student' => 'Student tutor',
                    default => 'Unset',
                };
                $instName = trim((string) ($row['institution_name'] ?? ''));
                if ($instName === '') {
                    $instName = trim((string) ($row['institution_other'] ?? ''));
                }
                $hasPathA = !empty($row['institution_email_verified_at']);
                $hasDocs = (int) ($row['doc_count'] ?? 0) > 0;
                $pathLabel = $hasPathA ? 'Path A' : ($hasDocs ? 'Path B' : '—');

                $items[] = [
                    'user_id' => (int) $row['user_id'],
                    'name' => (string) $row['name'],
                    'email' => (string) $row['email'],
                    'avatar_url' => !empty($row['avatar']) ? upload_url((string) $row['avatar']) : null,
                    'tutor_type' => $tutorType,
                    'tutor_type_label' => $typeLabel,
                    'institution_name' => $instName !== '' ? $instName : 'Not specified',
                    'path' => $pathLabel,
                    'verification_status' => (string) $row['verification_status'],
                    'submitted_at' => $row['verification_submitted_at'] ?? $row['created_at'],
                    'student_valid_until' => $row['student_valid_until'],
                ];
            }

            $this->json(true, 'Verification queue loaded.', [
                'status' => $status,
                'items' => $items,
                'counts' => $counts,
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::apiList failed', $e);
            $this->json(false, 'Could not load verification queue.', null, 500);
        }
    }

    /**
     * GET /api/admin/verification/{userId} — full tutor review modal payload with documents & duplicate warnings.
     */
    public function apiDetail(string $userId): void
    {
        $this->requireRole(['admin'], true);

        if (!ctype_digit($userId) || (int) $userId <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $uid = (int) $userId;

        try {
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $profile = $profileModel->findByUserId($uid);
            if (!$profile) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }

            $details = $profileModel->findVerificationDetails($uid);
            $badges = $profileModel->badges($uid);
            $docModel = new VerificationDocument($pdo);
            $rawDocs = $docModel->forUser($uid);

            $documents = [];
            $duplicateWarnings = [];

            foreach ($rawDocs as $doc) {
                $filePath = (string) ($doc['file_path'] ?? '');
                $hasFile = $filePath !== '';
                $ext = $hasFile ? strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) : '';
                $mimeKind = $ext === 'pdf' ? 'pdf' : 'image';

                $dups = [];
                if (!empty($doc['id_hash'])) {
                    $dups = $docModel->duplicatesByHash((string) $doc['id_hash'], $uid);
                    foreach ($dups as $dup) {
                        $duplicateWarnings[] = [
                            'doc_id' => (int) $doc['id'],
                            'doc_type' => (string) $doc['doc_type'],
                            'id_last4' => $doc['id_last4'],
                            'other_user_id' => (int) $dup['user_id'],
                            'other_user_name' => (string) $dup['user_name'],
                            'other_user_email' => (string) $dup['user_email'],
                            'other_status' => (string) $dup['status'],
                        ];
                    }
                }

                // Never expose file_path or id_hash in API payload
                $documents[] = [
                    'id' => (int) $doc['id'],
                    'doc_type' => (string) $doc['doc_type'],
                    'status' => (string) $doc['status'],
                    'reject_reason' => $doc['reject_reason'],
                    'id_last4' => $doc['id_last4'],
                    'created_at' => $doc['created_at'],
                    'reviewed_at' => $doc['reviewed_at'],
                    'has_file' => $hasFile,
                    'mime_kind' => $mimeKind,
                    'view_url' => $hasFile ? url('admin/verification/file/' . (int) $doc['id']) : null,
                    'has_duplicate' => !empty($dups),
                ];
            }

            $this->json(true, 'Tutor verification details loaded.', [
                'tutor' => [
                    'user_id' => $uid,
                    'name' => (string) ($profile['name'] ?? ''),
                    'email' => (string) ($profile['email'] ?? ''),
                    'phone' => $details['phone'] ?? null,
                    'avatar_url' => !empty($profile['avatar']) ? upload_url((string) $profile['avatar']) : null,
                    'bio' => (string) ($profile['bio'] ?? ''),
                    'education' => (string) ($profile['education'] ?? ''),
                    'experience_years' => (int) ($profile['experience_years'] ?? 0),
                    'hourly_rate' => (float) ($profile['hourly_rate'] ?? 0),
                    'mode' => (string) ($profile['mode'] ?? 'online'),
                    'subjects' => $profile['subjects'] ?? [],
                    'tutor_type' => $details['tutor_type'],
                    'institution_name' => $details['institution_name'] ?: ($details['institution_other'] ?: 'Not specified'),
                    'institution_email' => $details['institution_email'],
                    'institution_email_verified_at' => $details['institution_email_verified_at'],
                    'student_valid_until' => $details['student_valid_until'],
                    'is_adult_confirmed' => !empty($details['is_adult_confirmed']),
                    'verification_status' => (string) ($details['verification_status'] ?? VerificationStatus::UNVERIFIED),
                    'verification_submitted_at' => $details['verification_submitted_at'],
                    'verified' => (int) ($details['verified'] ?? 0),
                ],
                'badges' => $badges,
                'documents' => $documents,
                'duplicate_warnings' => $duplicateWarnings,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::apiDetail failed', $e);
            $this->json(false, 'Could not load tutor verification details.', null, 500);
        }
    }

    /**
     * GET /admin/verification/file/{docId} — admin-only secure document streaming route.
     * Enforces finfo MIME, X-Content-Type-Options: nosniff, Cache-Control: private, inline disposition,
     * never exposes file_path, and logs 'view_document' in audit_logs.
     */
    public function streamFile(string $docId): void
    {
        // Strict 403 for both logged-out and non-admin callers on private file streaming route
        $sessionUser = \App\Core\Session::user();
        if (!$sessionUser || empty($sessionUser['id']) || ($sessionUser['role'] ?? '') !== 'admin') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Forbidden';
            exit;
        }
        $admin = $this->requireRole(['admin'], false);

        if (!ctype_digit($docId) || (int) $docId <= 0) {
            http_response_code(404);
            echo 'Document not found.';
            exit;
        }

        $id = (int) $docId;

        try {
            $pdo = Database::getConnection();
            $doc = (new VerificationDocument($pdo))->findById($id);
            if (!$doc || empty($doc['file_path'])) {
                http_response_code(404);
                echo 'Document file is no longer available.';
                exit;
            }

            $storageRoot = defined('VERIFICATION_STORAGE_PATH')
                ? VERIFICATION_STORAGE_PATH
                : dirname(__DIR__, 2) . '/storage/verification';
            $realRoot = realpath($storageRoot);
            if ($realRoot === false) {
                http_response_code(404);
                echo 'Document storage unavailable.';
                exit;
            }

            $cleanRel = ltrim(str_replace('\\', '/', (string) $doc['file_path']), '/');
            if ($cleanRel === '' || str_contains($cleanRel, '..')) {
                http_response_code(404);
                echo 'Document not found.';
                exit;
            }

            $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
            $realFile = realpath($candidate);
            if ($realFile === false || !str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR) || !is_file($realFile)) {
                http_response_code(404);
                echo 'Document file not found on disk.';
                exit;
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($realFile);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'application/pdf' => 'pdf',
            ];
            if (!is_string($mime) || !isset($allowedMimes[$mime])) {
                http_response_code(415);
                echo 'Unsupported document media type.';
                exit;
            }

            $ext = $allowedMimes[$mime];
            $fileSize = (int) filesize($realFile);

            // Audit every admin view of a private document
            (new AuditLog($pdo))->log(
                (int) $admin['id'],
                'view_document',
                'verification_document',
                $id,
                "Viewed {$doc['doc_type']} for tutor user #{$doc['user_id']}"
            );

            if (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Type: ' . $mime);
            header('Content-Length: ' . $fileSize);
            header('Content-Disposition: inline; filename="verification-doc-' . $id . '.' . $ext . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store, max-age=0');
            readfile($realFile);
            exit;
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::streamFile failed', $e);
            http_response_code(500);
            echo 'Could not stream document.';
            exit;
        }
    }

    /**
     * POST /api/admin/verification/{userId}/approve — approve a pending tutor verification.
     */
    public function apiApprove(string $userId): void
    {
        $admin = $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($userId) || (int) $userId <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $uid = (int) $userId;
        $adminId = (int) $admin['id'];

        try {
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $details = $profileModel->findVerificationDetails($uid);

            if (!$profileModel->findByUserId($uid)) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }
            if ((string) ($details['verification_status'] ?? '') !== VerificationStatus::PENDING) {
                $this->json(false, 'Only tutors with pending verification status can be approved.', null, 422);
            }

            $nowUtc = gmdate('Y-m-d H:i:s');
            $retentionDays = defined('VERIFICATION_RETENTION_DAYS') ? (int) VERIFICATION_RETENTION_DAYS : 30;
            $retentionDate = gmdate('Y-m-d', time() + ($retentionDays * 86400));

            $pdo->beginTransaction();
            try {
                $profileModel->setVerificationStatus($uid, VerificationStatus::VERIFIED);

                // Mark all pending documents approved (reviewed_at anchors retention deletion)
                $docStmt = $pdo->prepare(
                    'UPDATE verification_documents
                     SET status = ?, reject_reason = NULL, reviewed_by = ?, reviewed_at = ?
                     WHERE user_id = ? AND status = ?'
                );
                $docStmt->execute(['approved', $adminId, $nowUtc, $uid, 'pending']);

                (new AuditLog($pdo))->log(
                    $adminId,
                    'verification_approve',
                    'tutor',
                    $uid,
                    "Approved tutor verification; document retention cleanup scheduled after {$retentionDate}"
                );

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            (new Notifier($pdo))->tutorVerificationApproved($uid);

            $this->json(true, 'Tutor approved and notified.', [
                'user_id' => $uid,
                'verification_status' => VerificationStatus::VERIFIED,
                'verified' => true,
                'retention_until' => $retentionDate,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::apiApprove failed', $e);
            $this->json(false, 'Could not approve tutor verification.', null, 500);
        }
    }

    /**
     * POST /api/admin/verification/{userId}/reject — reject a pending tutor with a required reason (5–255 chars).
     */
    public function apiReject(string $userId): void
    {
        $admin = $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($userId) || (int) $userId <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $reason = trim((string) ($body['reason'] ?? ($_POST['reason'] ?? '')));
        $reasonLen = mb_strlen($reason);
        if ($reasonLen < 5 || $reasonLen > 255) {
            $this->json(false, 'Please provide a rejection reason between 5 and 255 characters.', null, 422);
        }

        $uid = (int) $userId;
        $adminId = (int) $admin['id'];

        try {
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $details = $profileModel->findVerificationDetails($uid);

            if (!$profileModel->findByUserId($uid)) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }
            if ((string) ($details['verification_status'] ?? '') !== VerificationStatus::PENDING) {
                $this->json(false, 'Only tutors with pending verification status can be rejected.', null, 422);
            }

            $nowUtc = gmdate('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                $profileModel->setVerificationStatus($uid, VerificationStatus::REJECTED);

                $docStmt = $pdo->prepare(
                    'UPDATE verification_documents
                     SET status = ?, reject_reason = ?, reviewed_by = ?, reviewed_at = ?
                     WHERE user_id = ? AND status = ?'
                );
                $docStmt->execute(['rejected', $reason, $adminId, $nowUtc, $uid, 'pending']);

                (new AuditLog($pdo))->log(
                    $adminId,
                    'verification_reject',
                    'tutor',
                    $uid,
                    json_encode(['reason' => $reason]) ?: $reason
                );

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            (new Notifier($pdo))->tutorVerificationRejected($uid, $reason);

            $this->json(true, 'Tutor verification rejected and tutor notified.', [
                'user_id' => $uid,
                'verification_status' => VerificationStatus::REJECTED,
                'verified' => false,
                'reason' => $reason,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::apiReject failed', $e);
            $this->json(false, 'Could not reject tutor verification.', null, 500);
        }
    }

    /**
     * POST /api/admin/verification/{userId}/revoke — revoke a verified tutor (verified -> rejected) with a reason.
     */
    public function apiRevoke(string $userId): void
    {
        $admin = $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($userId) || (int) $userId <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $reason = trim((string) ($body['reason'] ?? ($_POST['reason'] ?? '')));
        $reasonLen = mb_strlen($reason);
        if ($reasonLen < 5 || $reasonLen > 255) {
            $this->json(false, 'Please provide a revocation reason between 5 and 255 characters.', null, 422);
        }

        $uid = (int) $userId;
        $adminId = (int) $admin['id'];

        try {
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $details = $profileModel->findVerificationDetails($uid);

            if (!$profileModel->findByUserId($uid)) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }
            if ((string) ($details['verification_status'] ?? '') !== VerificationStatus::VERIFIED) {
                $this->json(false, 'Only currently verified tutors can be revoked.', null, 422);
            }

            $pdo->beginTransaction();
            try {
                $profileModel->setVerificationStatus($uid, VerificationStatus::REJECTED);

                (new AuditLog($pdo))->log(
                    $adminId,
                    'verification_revoke',
                    'tutor',
                    $uid,
                    json_encode(['reason' => $reason]) ?: $reason
                );

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            (new Notifier($pdo))->notify(
                $uid,
                "Your tutor verification was revoked by an administrator: {$reason}"
            );

            $this->json(true, 'Tutor verification revoked and tutor notified.', [
                'user_id' => $uid,
                'verification_status' => VerificationStatus::REJECTED,
                'verified' => false,
                'reason' => $reason,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminVerificationController::apiRevoke failed', $e);
            $this->json(false, 'Could not revoke tutor verification.', null, 500);
        }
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
}
