<?php
/**
 * AdminController: tutor verification, user management, subject CRUD, and Chart.js statistics.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Validator;
use App\Models\Booking;
use App\Models\Course;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\Notifier;

class AdminController extends Controller
{
    public function index(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/dashboard', [
            'pageTitle' => 'Admin Dashboard',
            'user' => $admin,
            'activeAdminNav' => 'dashboard',
        ]);
    }

    public function tutors(): void
    {
        $this->requireRole(['admin'], false);
        $this->redirect('admin/verification');
    }

    public function users(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/users', [
            'pageTitle' => 'Manage Users',
            'user' => $admin,
            'activeAdminNav' => 'users',
        ]);
    }

    public function subjects(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/subjects', [
            'pageTitle' => 'Manage Subjects',
            'user' => $admin,
            'activeAdminNav' => 'subjects',
        ]);
    }

    public function apiStats(): void
    {
        $this->requireRole(['admin'], true);

        try {
            $stats = (new Booking())->getAdminStats();
            try {
                $pdo = \App\Core\Database::getConnection();
                $pStmt = $pdo->prepare(
                    'SELECT COUNT(*)
                     FROM tutor_profiles tp
                     INNER JOIN users u ON u.id = tp.user_id
                     WHERE u.role = ? AND tp.verification_status = ?'
                );
                $pStmt->execute(['tutor', 'pending']);
                $stats['pending_verifications'] = (int) $pStmt->fetchColumn();
            } catch (\Throwable $ve) {
                // Keep legacy verified = 0 count if verification_status column is not present
            }
            try {
                $courseStats = (new Course())->getAdminCourseStats();
                $stats['pending_courses'] = $courseStats['pending_courses'];
                $stats['total_course_revenue'] = $courseStats['total_course_revenue'];
                $stats['total_course_enrollments'] = $courseStats['total_course_enrollments'];
            } catch (\Throwable $ce) {
                $stats['pending_courses'] = 0;
                $stats['total_course_revenue'] = 0.0;
                $stats['total_course_enrollments'] = 0;
            }
            try {
                $stats['pending_subjects'] = (new Subject())->countPending();
            } catch (\Throwable $se) {
                $stats['pending_subjects'] = 0;
            }
            try {
                $subStats = (new \App\Services\SubscriptionService())->getAdminAnalytics();
                $stats['total_subscription_revenue'] = $subStats['total_subscription_revenue'];
                $stats['active_subscriptions'] = $subStats['active_subscriptions'];
                $stats['new_subscriptions_per_day'] = $subStats['new_subscriptions_per_day'];
            } catch (\Throwable $subErr) {
                $stats['total_subscription_revenue'] = 0.0;
                $stats['active_subscriptions'] = 0;
                $stats['new_subscriptions_per_day'] = [];
            }
            $this->json(true, 'Stats loaded.', $stats, 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiStats failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleVerifyTutor(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $tutorId = (int) $id;
        if (array_key_exists('verified', $body)) {
            $verified = (bool) $body['verified'];
        } elseif (array_key_exists('is_verified', $body)) {
            $verified = (bool) $body['is_verified'];
        } else {
            $verified = true;
        }

        try {
            $profileModel = new TutorProfile();
            if (!$profileModel->findByUserId($tutorId)) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }

            $profileModel->setVerified($tutorId, $verified);

            $notifier = new Notifier();
            if ($verified) {
                $notifier->tutorVerificationApproved($tutorId);
            } else {
                $notifier->tutorVerificationRevoked($tutorId);
            }

            $msg = $verified
                ? 'Tutor approved and notified.'
                : 'Tutor unverified and notified.';
            $this->json(true, $msg, [
                'tutor_id' => $tutorId,
                'verified' => $verified,
                'is_verified' => $verified,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiToggleVerifyTutor failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiRejectTutor(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid tutor ID.', null, 422);
        }

        $rawReason = $body['reason'] ?? ($body['message'] ?? '');
        if (!is_string($rawReason) && $rawReason !== null) {
            $this->json(false, 'Rejection reason must be a string.', null, 422);
        }
        $reason = trim((string) ($rawReason ?? ''));
        if (mb_strlen($reason) > 200) {
            $this->json(false, 'Rejection reason must be 200 characters or fewer.', null, 422);
        }

        $tutorId = (int) $id;

        try {
            $profileModel = new TutorProfile();
            if (!$profileModel->findByUserId($tutorId)) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }

            // Keep tutor unverified and notify them with the decision/reason.
            $profileModel->setVerified($tutorId, false);
            (new Notifier())->tutorVerificationRejected($tutorId, $reason);

            $this->json(true, 'Tutor rejected and notified.', [
                'tutor_id' => $tutorId,
                'verified' => false,
                'reason' => $reason,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiRejectTutor failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiUsers(): void
    {
        $admin = $this->requireRole(['admin'], true);

        $q = trim((string) ($_GET['q'] ?? ''));
        $role = strtolower(trim((string) ($_GET['role'] ?? '')));
        $status = strtolower(trim((string) ($_GET['status'] ?? '')));
        $rawPage = $_GET['page'] ?? '1';
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;

        $allowedRoles = ['student', 'tutor', 'admin'];
        if ($role !== '' && !in_array($role, $allowedRoles, true)) {
            $this->json(false, 'Invalid role filter.', null, 422);
        }

        $allowedStatuses = ['active', 'suspended'];
        if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
            $this->json(false, 'Invalid status filter.', null, 422);
        }

        try {
            $result = (new User())->searchForAdmin($q, $role, $status, $page, 10);
            $this->json(true, 'Users loaded.', [
                'items' => $result['items'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages'],
                'current_admin_id' => (int) $admin['id'],
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiUsers failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiSuspendUser(string $id): void
    {
        $this->handleUserStatusChange($id, 'suspended', 'User account suspended.');
    }

    public function apiReactivateUser(string $id): void
    {
        $this->handleUserStatusChange($id, 'active', 'User account reactivated.');
    }

    private function handleUserStatusChange(string $id, string $newStatus, string $successMessage): void
    {
        $admin = $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid user ID.', null, 422);
        }

        $targetId = (int) $id;

        try {
            $userModel = new User();
            $targetUser = $userModel->findById($targetId);
            if (!$targetUser) {
                $this->json(false, 'User not found.', null, 404);
            }

            $ruleError = User::validateAdminStatusChange((int) $admin['id'], $targetUser, $newStatus);
            if ($ruleError !== null) {
                $this->json(false, $ruleError, null, 403);
            }

            $userModel->setStatus($targetId, $newStatus);
            $updated = $userModel->findById($targetId) ?? array_merge($targetUser, ['status' => $newStatus]);

            $this->json(true, $successMessage, [
                'user' => [
                    'id' => (int) $updated['id'],
                    'name' => (string) $updated['name'],
                    'email' => (string) $updated['email'],
                    'role' => (string) $updated['role'],
                    'status' => (string) $updated['status'],
                ],
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::handleUserStatusChange failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleUserActive(string $id): void
    {
        $body = $this->jsonBody();
        $active = !empty($body['is_active']);
        $this->handleUserStatusChange(
            $id,
            $active ? 'active' : 'suspended',
            $active ? 'User account reactivated.' : 'User account suspended.'
        );
    }

    public function apiSubjects(): void
    {
        $this->requireRole(['admin'], true);

        try {
            $subjectModel = new Subject();
            $subjects = $subjectModel->all();
            $requests = $subjectModel->pendingRequests();
            $this->json(true, 'Subjects loaded.', [
                'items' => $subjects,
                'requests' => $requests,
                'total' => count($subjects),
                'pending_count' => count($requests),
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiSubjects failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiCreateSubject(): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $name = trim((string) ($body['name'] ?? ''));

        $validator = new Validator();
        $validator->required(['name' => $name], ['name' => 'Subject name'])
            ->minLength('name', $name, 2, 'Subject name')
            ->maxLength('name', $name, 100, 'Subject name');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $subjectModel = new Subject();
            if ($subjectModel->findByName($name)) {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }

            $id = $subjectModel->create($name, true);
            $created = $subjectModel->findById($id);
            $this->json(true, 'Subject added successfully.', [
                'subject' => $created,
            ], 201);
        } catch (\PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }
            log_error('AdminController::apiCreateSubject PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('AdminController::apiCreateSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiUpdateSubject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subject ID.', null, 422);
        }

        $subjectId = (int) $id;
        $name = trim((string) ($body['name'] ?? ''));

        $validator = new Validator();
        $validator->required(['name' => $name], ['name' => 'Subject name'])
            ->minLength('name', $name, 2, 'Subject name')
            ->maxLength('name', $name, 100, 'Subject name');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), null, 422);
        }

        try {
            $subjectModel = new Subject();
            $current = $subjectModel->findById($subjectId);
            if (!$current) {
                $this->json(false, 'Subject not found.', null, 404);
            }

            $existing = $subjectModel->findByName($name);
            if ($existing && (int) $existing['id'] !== $subjectId) {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }

            $isActive = array_key_exists('is_active', $body)
                ? (bool) $body['is_active']
                : (bool) $current['is_active'];

            $subjectModel->update($subjectId, $name, $isActive);
            $updated = $subjectModel->findById($subjectId);
            $this->json(true, 'Subject updated successfully.', [
                'subject' => $updated,
            ], 200);
        } catch (\PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }
            log_error('AdminController::apiUpdateSubject PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('AdminController::apiUpdateSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleSubject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subject ID.', null, 422);
        }

        $subjectId = (int) $id;

        try {
            $subjectModel = new Subject();
            $current = $subjectModel->findById($subjectId);
            if (!$current) {
                $this->json(false, 'Subject not found.', null, 404);
            }

            $nextActive = array_key_exists('is_active', $body)
                ? (bool) $body['is_active']
                : !(bool) $current['is_active'];

            $subjectModel->setActive($subjectId, $nextActive);
            $updated = $subjectModel->findById($subjectId);
            $msg = $nextActive ? 'Subject enabled.' : 'Subject disabled.';

            $this->json(true, $msg, [
                'subject' => $updated,
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiToggleSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiDeleteSubject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subject ID.', null, 422);
        }

        $subjectId = (int) $id;

        try {
            $subjectModel = new Subject();
            if (!$subjectModel->findById($subjectId)) {
                $this->json(false, 'Subject not found.', null, 404);
            }

            if ($subjectModel->isUsedByTutors($subjectId)) {
                $this->json(false, 'Subject is in use, disable it instead', null, 409);
            }

            $subjectModel->delete($subjectId);
            $this->json(true, 'Subject deleted successfully.', ['deleted_id' => $subjectId], 200);
        } catch (\PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                $this->json(false, 'Subject is in use, disable it instead', null, 409);
            }
            log_error('AdminController::apiDeleteSubject PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('AdminController::apiDeleteSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiApproveSubject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subject ID.', null, 422);
        }

        $subjectId = (int) $id;
        $hasCustomName = array_key_exists('name', $body) && trim((string) $body['name']) !== '';
        $newName = $hasCustomName ? preg_replace('/\s+/', ' ', trim((string) $body['name'])) : null;

        if ($newName !== null) {
            $validator = new Validator();
            $validator->required(['name' => $newName], ['name' => 'Subject name'])
                ->minLength('name', $newName, 2, 'Subject name')
                ->maxLength('name', $newName, 100, 'Subject name');
            if ($validator->fails()) {
                $this->json(false, $validator->firstError(), null, 422);
            }
        }

        try {
            $subjectModel = new Subject();
            $current = $subjectModel->findById($subjectId);
            if (!$current) {
                $this->json(false, 'Subject request not found.', null, 404);
            }
            if (($current['status'] ?? 'active') !== 'pending') {
                $this->json(false, 'Only pending subject requests can be approved.', null, 422);
            }

            if ($newName !== null) {
                $existing = $subjectModel->findByName($newName);
                if ($existing && (int) $existing['id'] !== $subjectId) {
                    $this->json(false, 'A subject with this name already exists.', null, 409);
                }
            }

            $originalName = (string) $current['name'];
            $result = $subjectModel->approveRequest($subjectId, $newName);
            $approvedSubject = $result['subject'];

            $notifier = new Notifier();
            foreach ($result['notify_tutor_ids'] as $tutorId) {
                try {
                    $notifier->subjectRequestApproved(
                        (int) $tutorId,
                        (string) $approvedSubject['name'],
                        $originalName
                    );
                } catch (\Throwable $ne) {
                    log_error('AdminController::apiApproveSubject notify failed', $ne);
                }
            }

            $this->json(true, 'Subject approved and added to the public catalog.', [
                'subject' => $approvedSubject,
                'pending_count' => $subjectModel->countPending(),
            ], 200);
        } catch (\PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }
            log_error('AdminController::apiApproveSubject PDOException', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('AdminController::apiApproveSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiRejectSubject(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subject ID.', null, 422);
        }

        $subjectId = (int) $id;

        try {
            $subjectModel = new Subject();
            $current = $subjectModel->findById($subjectId);
            if (!$current) {
                $this->json(false, 'Subject request not found.', null, 404);
            }
            if (($current['status'] ?? 'active') !== 'pending') {
                $this->json(false, 'Only pending subject requests can be rejected.', null, 422);
            }

            $result = $subjectModel->rejectRequest($subjectId);

            $notifier = new Notifier();
            foreach ($result['notify_tutor_ids'] as $tutorId) {
                try {
                    $notifier->subjectRequestRejected((int) $tutorId, (string) $current['name']);
                } catch (\Throwable $ne) {
                    log_error('AdminController::apiRejectSubject notify failed', $ne);
                }
            }

            $this->json(true, 'Subject request rejected and removed from tutor profiles.', [
                'subject' => $result['subject'],
                'pending_count' => $subjectModel->countPending(),
            ], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiRejectSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    /**
     * GET /admin/ai — Read-only AI status & metadata-only request log.
     */
    public function aiStatus(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $aiClient = new \App\Services\AiClient();
        $aiEnabledFlag = defined('AI_ENABLED') ? (bool) AI_ENABLED : false;
        $aiReady = $aiClient->isEnabled();
        $modelName = defined('AI_MODEL') && AI_MODEL !== '' ? (string) AI_MODEL : 'Not configured';
        $dailyBudget = defined('AI_DAILY_BUDGET_REQUESTS') ? (int) AI_DAILY_BUDGET_REQUESTS : 200;

        $requestsToday = 0;
        $errorsToday = 0;
        $avgLatencyMs = 0;
        $recentRequests = [];
        $tableError = false;

        try {
            $db = \App\Core\Database::getConnection();
            $todayStartUtc = gmdate('Y-m-d 00:00:00');

            $statsStmt = $db->prepare(
                "SELECT
                    COUNT(*) AS total_today,
                    SUM(CASE WHEN status IN ('error', 'blocked') THEN 1 ELSE 0 END) AS errors_today,
                    COALESCE(ROUND(AVG(NULLIF(latency_ms, 0))), 0) AS avg_latency_ms
                 FROM ai_requests
                 WHERE created_at >= ?"
            );
            $statsStmt->execute([$todayStartUtc]);
            $statsRow = $statsStmt->fetch() ?: [];

            $requestsToday = (int) ($statsRow['total_today'] ?? 0);
            $errorsToday = (int) ($statsRow['errors_today'] ?? 0);
            $avgLatencyMs = (int) ($statsRow['avg_latency_ms'] ?? 0);

            $listStmt = $db->prepare(
                'SELECT id, user_id, feature, status, latency_ms, input_chars, output_chars, error_code, created_at
                 FROM ai_requests
                 ORDER BY id DESC
                 LIMIT 20'
            );
            $listStmt->execute();
            $recentRequests = $listStmt->fetchAll() ?: [];
        } catch (\Throwable $e) {
            $tableError = true;
            log_error('AdminController::aiStatus failed', $e);
        }

        $this->render('admin/ai', [
            'pageTitle' => 'AI Status & Logs',
            'user' => $admin,
            'activeAdminNav' => 'ai',
            'aiEnabledFlag' => $aiEnabledFlag,
            'aiReady' => $aiReady,
            'modelName' => $modelName,
            'dailyBudget' => $dailyBudget,
            'requestsToday' => $requestsToday,
            'errorsToday' => $errorsToday,
            'avgLatencyMs' => $avgLatencyMs,
            'recentRequests' => $recentRequests,
            'tableError' => $tableError,
        ]);
    }

    /**
     * POST /admin/ai/test — Admin-only CSRF-protected AI connection diagnostic test.
     * Never exposes AI_API_KEY.
     */
    public function apiAiTest(): void
    {
        $this->enableJsonFatalHandler('AI connection check failed.');
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        try {
            $result = (new \App\Services\AiClient())->ping();
            $this->json(true, (string) $result['message'], $result, 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiAiTest failed', $e);
            $this->json(false, 'Unable to run AI connection test.', ['error_code' => 'fatal_error'], 500);
        }
    }
}
