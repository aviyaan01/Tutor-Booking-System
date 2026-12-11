<?php
/**
 * SubscriptionController: handles monthly subscription reservation API, checkout,
 * idempotent payment API, and receipt/success page.
 * All prices and schedules are computed strictly on the server from the database.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Exceptions\SubscriptionActionException;
use App\Exceptions\SubscriptionConflictException;
use App\Models\SubscriptionStudyPlan;
use App\Services\AiStudyPlanService;
use App\Services\SubscriptionService;
use InvalidArgumentException;
use RuntimeException;

class SubscriptionController extends Controller
{
    /**
     * POST /api/subscriptions — atomically create a pending_payment subscription and reserve all sessions.
     * Always returns structured actionable error payloads {error_code, action_url, action_label} on failure.
     */
    public function apiCreate(): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $input = !empty($body) ? $body : $_POST;
        $tutorId = (int) ($input['tutor_id'] ?? 0);
        $planId = (int) ($input['plan_id'] ?? 0);
        $startDate = trim((string) ($input['start_date'] ?? ''));

        $tutorReturnPath = $tutorId > 0 ? url('tutors/' . $tutorId) : url('tutors');

        // 1. Auth check -> structured not_logged_in (401)
        $sessionUser = Session::user();
        if (!$sessionUser || empty($sessionUser['id'])) {
            $this->json(false, 'Please log in as a student to continue.', [
                'error_code' => 'not_logged_in',
                'action_url' => url('login?next=' . rawurlencode($tutorReturnPath)),
                'action_label' => 'Log in to continue',
            ], 401);
        }

        $student = $this->requireLogin(true);
        $role = (string) ($student['role'] ?? '');

        // 2. Own profile or wrong role -> structured 403
        if ($role === 'tutor' && $tutorId > 0 && (int) $student['id'] === $tutorId) {
            $this->json(false, 'This is your own tutor profile. Edit your monthly plans instead.', [
                'error_code' => 'own_profile',
                'action_url' => url('tutor/plans'),
                'action_label' => 'Edit plans',
            ], 403);
        }
        if ($role !== 'student') {
            $dashUrl = $role === 'admin' ? url('admin') : url('tutor/dashboard');
            $this->json(false, 'Only student accounts can subscribe to a monthly plan.', [
                'error_code' => 'wrong_role',
                'action_url' => $dashUrl,
                'action_label' => 'Go to my dashboard',
            ], 403);
        }

        // 3. Profile completeness check (name & email required before booking)
        $studentName = trim((string) ($student['name'] ?? ''));
        $studentEmail = trim((string) ($student['email'] ?? ''));
        if (mb_strlen($studentName) < 2 || $studentEmail === '') {
            $anchor = mb_strlen($studentName) < 2 ? '#profileName' : '#profileEmail';
            $this->json(false, 'Complete your profile first so your tutor knows who is subscribing.', [
                'error_code' => 'profile_incomplete',
                'action_url' => url('profile?next=' . rawurlencode($tutorReturnPath)) . $anchor,
                'action_label' => 'Complete profile',
            ], 422);
        }

        $rawDays = $input['days'] ?? [];
        if (is_string($rawDays)) {
            $rawDays = array_values(array_filter(array_map('trim', explode(',', $rawDays)), static fn (string $v): bool => $v !== ''));
        }
        $rawTimes = $input['times'] ?? [];
        if (is_string($rawTimes)) {
            $rawTimes = array_values(array_filter(array_map('trim', explode(',', $rawTimes)), static fn (string $v): bool => $v !== ''));
        }

        if (!is_array($rawDays) || !is_array($rawTimes)) {
            $this->json(false, 'Please select your weekly days and start times.', [
                'error_code' => 'validation_error',
                'focus_field' => 'days',
                'action_url' => null,
                'action_label' => 'Fix this',
            ], 422);
        }

        $days = array_map('intval', $rawDays);
        $times = array_map(static fn ($t): string => trim((string) $t), $rawTimes);

        try {
            $service = new SubscriptionService();
            $sub = $service->createPendingSubscription(
                (int) $student['id'],
                $tutorId,
                $planId,
                $days,
                $times,
                $startDate
            );

            $subId = (int) ($sub['id'] ?? 0);
            $this->json(true, 'Schedule reserved for 15 minutes. Complete payment to activate.', [
                'subscription_id' => $subId,
                'subscription' => $sub,
                'checkout_url' => url('subscribe/checkout/' . $subId),
            ], 201);
        } catch (SubscriptionConflictException $ce) {
            $this->json(false, $ce->getMessage(), [
                'error_code' => 'slot_conflict',
                'conflicts' => $ce->getConflicts(),
                'action_url' => null,
                'action_label' => 'Change days/times',
            ], 409);
        } catch (SubscriptionActionException $ae) {
            $status = (int) $ae->getCode();
            if ($status < 400 || $status >= 600) {
                $status = 422;
            }
            $data = $this->buildActionErrorPayload($ae->getErrorCode(), $ae->getMeta(), $tutorId, $tutorReturnPath);
            $this->json(false, $ae->getMessage(), $data, $status);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), [
                'error_code' => 'validation_error',
                'action_url' => null,
                'action_label' => 'Fix this',
            ], ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), [
                'error_code' => 'server_error',
                'action_url' => url('contact'),
                'action_label' => 'Try again',
            ], ($code >= 400 && $code < 500) ? $code : 422);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiCreate failed', $e);
            $this->json(false, 'Something went wrong while reserving your plan. Please try again.', [
                'error_code' => 'server_error',
                'action_url' => url('contact'),
                'action_label' => 'Try again',
            ], 500);
        }
    }

    /**
     * Map machine error_code -> canonical {error_code, action_url, action_label, ...}.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function buildActionErrorPayload(string $errorCode, array $meta, int $tutorId, string $tutorReturnPath): array
    {
        $payload = array_merge($meta, [
            'error_code' => $errorCode,
            'action_url' => null,
            'action_label' => 'Try again',
        ]);

        switch ($errorCode) {
            case 'not_logged_in':
                $payload['action_url'] = url('login?next=' . rawurlencode($tutorReturnPath));
                $payload['action_label'] = 'Log in to continue';
                break;
            case 'own_profile':
                $payload['action_url'] = url('tutor/plans');
                $payload['action_label'] = 'Edit plans';
                break;
            case 'plan_not_found':
            case 'plan_disabled':
                $payload['action_url'] = null;
                $payload['action_label'] = 'Choose another plan';
                break;
            case 'tutor_not_bookable':
                $subjectQuery = '';
                if ($tutorId > 0) {
                    try {
                        $stmt = Database::getConnection()->prepare(
                            'SELECT subject_id FROM tutor_subjects WHERE tutor_id = ? ORDER BY subject_id ASC LIMIT 1'
                        );
                        $stmt->execute([$tutorId]);
                        $subId = (int) $stmt->fetchColumn();
                        if ($subId > 0) {
                            $subjectQuery = '?subject=' . $subId;
                        }
                    } catch (\Throwable $e) {
                        $subjectQuery = '';
                    }
                }
                $payload['action_url'] = url('tutors' . $subjectQuery);
                $payload['action_label'] = 'Find other tutors';
                break;
            case 'already_subscribed':
                $payload['action_url'] = url('student/subscriptions');
                $payload['action_label'] = 'Open my subscription';
                break;
            case 'pending_payment_exists':
                $existingId = (int) ($meta['subscription_id'] ?? 0);
                $payload['action_url'] = $existingId > 0
                    ? url('subscribe/checkout/' . $existingId)
                    : url('student/subscriptions');
                $payload['action_label'] = 'Continue to payment';
                break;
            case 'validation_error':
                $payload['action_url'] = null;
                $payload['action_label'] = 'Fix this';
                break;
            default:
                $payload['action_url'] = url('contact');
                $payload['action_label'] = 'Try again';
                break;
        }

        return $payload;
    }

    /**
     * GET /subscribe/checkout/{id} — summary + payment page (no card data sent).
     */
    public function checkout(string $id): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            http_response_code(404);
            $pageTitle = 'Checkout Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return;
        }

        $sessionUser = Session::user();
        if (!$sessionUser || empty($sessionUser['id'])) {
            $this->renderCheckoutBlocked(401, [
                'blockedIcon' => 'bi-box-arrow-in-right',
                'blockedTitle' => 'Log in to continue',
                'blockedMessage' => 'Sign in with the student account that reserved this schedule to complete payment.',
                'blockedActionLabel' => 'Log in',
                'blockedActionHref' => url('login?next=' . rawurlencode(url('subscribe/checkout/' . (int) $id))),
                'blockedSecondaryLabel' => 'Browse tutors',
                'blockedSecondaryHref' => url('tutors'),
            ]);
            return;
        }

        $student = $this->requireLogin(false);
        if (($student['role'] ?? '') !== 'student') {
            $role = (string) ($student['role'] ?? '');
            $this->renderCheckoutBlocked(403, [
                'blockedIcon' => 'bi-mortarboard',
                'blockedTitle' => 'Only students can subscribe',
                'blockedMessage' => 'Monthly plan checkout is available to student accounts.',
                'blockedActionLabel' => 'Go to my dashboard',
                'blockedActionHref' => url($role === 'admin' ? 'admin' : 'tutor/dashboard'),
            ]);
            return;
        }

        try {
            $service = new SubscriptionService();
            $sub = $service->findWithDetails((int) $id);
            if (!$sub) {
                http_response_code(404);
                $pageTitle = 'Checkout Not Found';
                require dirname(__DIR__) . '/Views/errors/404.php';
                return;
            }

            if ((int) $sub['student_id'] !== (int) $student['id']) {
                http_response_code(403);
                $pageTitle = 'Forbidden';
                require dirname(__DIR__) . '/Views/errors/403.php';
                return;
            }

            if (in_array((string) ($sub['status'] ?? ''), ['active', 'completed'], true)) {
                $this->renderCheckoutBlocked(200, [
                    'blockedIcon' => 'bi-check-circle-fill',
                    'blockedTitle' => 'This plan is already active',
                    'blockedMessage' => 'Payment for this monthly plan was already received, so there is nothing more to pay.',
                    'blockedActionLabel' => 'Open my subscription',
                    'blockedActionHref' => url('student/subscriptions'),
                    'blockedSecondaryLabel' => 'View receipt',
                    'blockedSecondaryHref' => url('subscribe/checkout/' . (int) $sub['id'] . '/success'),
                ]);
                return;
            }

            $this->render('subscriptions/checkout', [
                'pageTitle' => 'Monthly Plan Checkout — ' . ($sub['tutor_name'] ?? 'Tutor'),
                'subscription' => $sub,
                'ttlMinutes' => SubscriptionService::PENDING_TTL_MINUTES,
            ]);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::checkout failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * Render the friendly checkout gate page (reuses the actionable error component).
     *
     * @param array<string, mixed> $data
     */
    private function renderCheckoutBlocked(int $status, array $data): void
    {
        http_response_code($status);
        $this->render('checkout/blocked', array_merge(['pageTitle' => 'Checkout', 'blockedTone' => 'info'], $data));
    }

    /**
     * POST /api/subscriptions/{id}/pay — idempotent payment & confirmation.
     */
    public function apiPay(string $id): void
    {
        $student = $this->requireRole(['student'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subscription ID.', null, 422);
        }

        $rawMethod = (string) ($body['method'] ?? ($_POST['method'] ?? 'card'));
        $rawWallet = isset($body['wallet_number'])
            ? (string) $body['wallet_number']
            : (isset($_POST['wallet_number']) ? (string) $_POST['wallet_number'] : null);

        try {
            $service = new SubscriptionService();
            $result = $service->pay((int) $id, (int) $student['id'], $rawMethod, $rawWallet);
            $subId = (int) $id;

            $this->json(true, $result['already_paid']
                ? 'This subscription is already paid and active.'
                : 'Payment confirmed! Your monthly subscription is now active.', [
                'subscription_id' => $subId,
                'already_paid' => $result['already_paid'],
                'payment' => $result['payment'],
                'redirect_url' => url('subscribe/checkout/' . $subId . '/success'),
            ], 200);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 409);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiPay failed', $e);
            $this->json(false, 'Payment could not be completed right now. Please try again.', null, 500);
        }
    }

    /**
     * GET /subscribe/checkout/{id}/success — receipt & confirmation page.
     */
    public function success(string $id): void
    {
        $student = $this->requireRole(['student'], false);

        if (!ctype_digit($id) || (int) $id <= 0) {
            http_response_code(404);
            $pageTitle = 'Receipt Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return;
        }

        try {
            $service = new SubscriptionService();
            $sub = $service->findWithDetails((int) $id);
            if (!$sub) {
                http_response_code(404);
                $pageTitle = 'Receipt Not Found';
                require dirname(__DIR__) . '/Views/errors/404.php';
                return;
            }

            if ((int) $sub['student_id'] !== (int) $student['id']) {
                http_response_code(403);
                $pageTitle = 'Forbidden';
                require dirname(__DIR__) . '/Views/errors/403.php';
                return;
            }

            if (($sub['status'] ?? '') === 'pending_payment') {
                $this->redirect('subscribe/checkout/' . (int) $sub['id']);
            }

            if (($sub['status'] ?? '') !== 'active' && ($sub['status'] ?? '') !== 'completed') {
                flash('error', 'This subscription is no longer active.');
                $this->redirect('tutors/' . (int) $sub['tutor_id']);
            }

            $this->render('subscriptions/success', [
                'pageTitle' => 'Subscription Confirmed',
                'subscription' => $sub,
            ]);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::success failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /student/subscriptions — student monthly plan management page.
     */
    public function studentIndex(): void
    {
        $student = $this->requireRole(['student'], false);

        try {
            $subscriptions = (new SubscriptionService())->listForStudent((int) $student['id']);
            $subscriptions = $this->attachStudyPlans($subscriptions);
            $this->render('subscriptions/student', [
                'pageTitle' => 'My Monthly Plans',
                'user' => $student,
                'subscriptions' => $subscriptions,
            ]);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::studentIndex failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /tutor/subscriptions — tutor monthly subscription management page.
     */
    public function tutorIndex(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        try {
            $subscriptions = (new SubscriptionService())->listForTutor((int) $tutor['id']);
            $subscriptions = $this->attachStudyPlans($subscriptions);
            $this->render('subscriptions/tutor', [
                'pageTitle' => 'Monthly Subscriptions',
                'user' => $tutor,
                'subscriptions' => $subscriptions,
            ]);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::tutorIndex failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /api/subscriptions/{id}/sessions/{bookingId}/complete — tutor marks a class completed.
     */
    public function apiCompleteSession(string $id, string $bookingId): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || !ctype_digit($bookingId)) {
            $this->json(false, 'Invalid subscription or class ID.', null, 422);
        }

        try {
            $result = (new SubscriptionService())->completeSession((int) $id, (int) $bookingId, (int) $tutor['id']);
            $msg = !empty($result['subscription_completed'])
                ? 'Class marked completed! All classes in this monthly plan are now finished.'
                : 'Class marked as completed.';
            $this->json(true, $msg, $result, 200);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 409);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiCompleteSession failed', $e);
            $this->json(false, 'Could not mark class completed right now.', null, 500);
        }
    }

    /**
     * POST /api/subscriptions/{id}/sessions/{bookingId}/reschedule — student or tutor reschedules 1 class.
     */
    public function apiRescheduleSession(string $id, string $bookingId): void
    {
        $user = $this->requireRole(['student', 'tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || !ctype_digit($bookingId)) {
            $this->json(false, 'Invalid subscription or class ID.', null, 422);
        }

        $input = !empty($body) ? $body : $_POST;
        $newDate = trim((string) ($input['date'] ?? ''));
        $newStartTime = trim((string) ($input['start_time'] ?? ''));

        try {
            $result = (new SubscriptionService())->rescheduleSession(
                (int) $id,
                (int) $bookingId,
                (int) $user['id'],
                $newDate,
                $newStartTime
            );
            $this->json(true, 'Class rescheduled successfully.', $result, 200);
        } catch (SubscriptionConflictException $ce) {
            $this->json(false, $ce->getMessage(), null, 409);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 409);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiRescheduleSession failed', $e);
            $this->json(false, 'Could not reschedule this class right now.', null, 500);
        }
    }

    /**
     * POST /api/subscriptions/{id}/cancel — student or tutor cancels an active subscription with reason.
     */
    public function apiCancel(string $id): void
    {
        $user = $this->requireRole(['student', 'tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid subscription ID.', null, 422);
        }

        $input = !empty($body) ? $body : $_POST;
        $reason = trim((string) ($input['reason'] ?? ''));

        try {
            $result = (new SubscriptionService())->cancelSubscription((int) $id, (int) $user['id'], $reason);
            $this->json(true, 'Monthly subscription cancelled and remaining slots released.', $result, 200);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 409);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiCancel failed', $e);
            $this->json(false, 'Could not cancel subscription right now.', null, 500);
        }
    }

    /**
     * POST /api/subscriptions/{id}/study-plan — student generates an AI study plan draft.
     */
    public function apiGenerateStudyPlan(string $id): void
    {
        $student = $this->requireRole(['student'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid subscription ID.', null, 422);
        }

        $goal = (string) ($body['goal'] ?? '');
        $examDate = isset($body['exam_date']) ? (string) $body['exam_date'] : null;

        try {
            $result = (new AiStudyPlanService())->generateForStudent(
                (int) $id,
                (int) $student['id'],
                $goal,
                $examDate,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiGenerateStudyPlan failed', $e);
            $this->json(false, 'Could not generate study plan right now.', null, 500);
        }
    }

    /**
     * POST /api/subscriptions/{id}/study-plan/save — tutor edits and/or approves the study plan.
     */
    public function apiSaveStudyPlan(string $id): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid subscription ID.', null, 422);
        }

        $items = isset($body['items']) && is_array($body['items']) ? $body['items'] : [];
        $approve = !empty($body['approve']);

        try {
            $result = (new AiStudyPlanService())->saveByTutor(
                (int) $id,
                (int) $tutor['id'],
                $items,
                $approve
            );
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiSaveStudyPlan failed', $e);
            $this->json(false, 'Could not save study plan right now.', null, 500);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $subscriptions
     * @return array<int, array<string, mixed>>
     */
    private function attachStudyPlans(array $subscriptions): array
    {
        if (empty($subscriptions)) {
            return $subscriptions;
        }

        try {
            $ids = array_map(static fn (array $s): int => (int) ($s['id'] ?? 0), $subscriptions);
            $planMap = (new SubscriptionStudyPlan())->mapBySubscriptionIds($ids);
            foreach ($subscriptions as &$sub) {
                $sid = (int) ($sub['id'] ?? 0);
                $sub['study_plan'] = $planMap[$sid] ?? null;
            }
            unset($sub);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::attachStudyPlans failed', $e);
        }

        return $subscriptions;
    }
}
