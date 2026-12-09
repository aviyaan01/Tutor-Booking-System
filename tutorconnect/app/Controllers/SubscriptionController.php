<?php
/**
 * SubscriptionController: handles monthly subscription reservation API, simulated checkout,
 * idempotent payment API, and receipt/success page.
 * All prices and schedules are computed strictly on the server from the database.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Exceptions\SubscriptionConflictException;
use App\Services\SubscriptionService;
use InvalidArgumentException;
use RuntimeException;

class SubscriptionController extends Controller
{
    /**
     * POST /api/subscriptions — atomically create a pending_payment subscription and reserve all sessions.
     */
    public function apiCreate(): void
    {
        $student = $this->requireRole(['student'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $input = !empty($body) ? $body : $_POST;
        $tutorId = (int) ($input['tutor_id'] ?? 0);
        $planId = (int) ($input['plan_id'] ?? 0);
        $startDate = trim((string) ($input['start_date'] ?? ''));

        $rawDays = $input['days'] ?? [];
        if (is_string($rawDays)) {
            $rawDays = array_values(array_filter(array_map('trim', explode(',', $rawDays)), static fn (string $v): bool => $v !== ''));
        }
        $rawTimes = $input['times'] ?? [];
        if (is_string($rawTimes)) {
            $rawTimes = array_values(array_filter(array_map('trim', explode(',', $rawTimes)), static fn (string $v): bool => $v !== ''));
        }

        if (!is_array($rawDays) || !is_array($rawTimes)) {
            $this->json(false, 'days and times must be lists.', null, 422);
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
            $this->json(true, 'Schedule reserved for 15 minutes. Complete simulated payment to activate.', [
                'subscription_id' => $subId,
                'subscription' => $sub,
                'checkout_url' => url('subscribe/checkout/' . $subId),
            ], 201);
        } catch (SubscriptionConflictException $ce) {
            $this->json(false, $ce->getMessage(), [
                'conflicts' => $ce->getConflicts(),
            ], 409);
        } catch (InvalidArgumentException $ie) {
            $code = (int) $ie->getCode();
            $this->json(false, $ie->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (RuntimeException $re) {
            $code = (int) $re->getCode();
            $this->json(false, $re->getMessage(), null, ($code >= 400 && $code < 500) ? $code : 422);
        } catch (\Throwable $e) {
            log_error('SubscriptionController::apiCreate failed', $e);
            $this->json(false, 'Could not reserve your monthly plan right now. Please try again.', null, 500);
        }
    }

    /**
     * GET /subscribe/checkout/{id} — summary + simulated payment page (no real card data sent).
     */
    public function checkout(string $id): void
    {
        $student = $this->requireRole(['student'], false);

        if (!ctype_digit($id) || (int) $id <= 0) {
            http_response_code(404);
            $pageTitle = 'Checkout Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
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

            if (($sub['status'] ?? '') === 'active') {
                $this->redirect('subscribe/checkout/' . (int) $sub['id'] . '/success');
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
     * POST /api/subscriptions/{id}/pay — idempotent simulated payment & confirmation.
     */
    public function apiPay(string $id): void
    {
        $student = $this->requireRole(['student'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid subscription ID.', null, 422);
        }

        try {
            $service = new SubscriptionService();
            $result = $service->pay((int) $id, (int) $student['id']);
            $subId = (int) $id;

            $this->json(true, $result['already_paid']
                ? 'This subscription is already paid and active.'
                : 'Simulated payment confirmed! Your monthly subscription is now active.', [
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
}
