<?php
/**
 * EnrollmentController: handles free course enrollment and paid course checkout.
 * Prices are always read from the database (never trusted from the client).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\Notifier;
use App\Services\PaymentMethods;
use PDOException;

class EnrollmentController extends Controller
{
    /**
     * POST /api/courses/{id}/enroll — enroll a student in a free published course (idempotent).
     */
    public function apiEnrollFree(string $id): void
    {
        $user = $this->requireRole(['student'], true);
        $this->requireCsrf(true);

        $course = $this->findPublishedCourseOrAbort($id, true);
        if (!$course) {
            return;
        }

        $studentId = (int) $user['id'];
        $courseId = (int) $course['id'];

        if ($studentId === (int) $course['tutor_id']) {
            $this->json(false, 'You cannot enroll in your own course.', null, 403);
        }

        $price = (float) ($course['price'] ?? 0);
        if ($price > 0) {
            $this->json(false, 'This is a paid course. Please complete checkout to enroll.', [
                'checkout_url' => url('checkout/' . $courseId),
            ], 422);
        }

        $redirectUrl = url('learn/' . $courseId);

        try {
            $enrollmentModel = new Enrollment();
            $existing = $enrollmentModel->findByStudentAndCourse($studentId, $courseId);
            if ($existing) {
                $this->json(true, 'You are already enrolled in this course.', [
                    'enrollment_id' => $existing['id'],
                    'course_id' => $courseId,
                    'redirect_url' => $redirectUrl,
                ], 200);
            }

            $createdNew = false;
            try {
                $enrollmentId = $enrollmentModel->create($studentId, $courseId, 0.00);
                $createdNew = true;
            } catch (PDOException $e) {
                if ($this->isDuplicateKeyError($e)) {
                    $existing = $enrollmentModel->findByStudentAndCourse($studentId, $courseId);
                    $enrollmentId = $existing ? (int) $existing['id'] : 0;
                } else {
                    throw $e;
                }
            }

            if ($createdNew) {
                try {
                    (new Notifier())->courseEnrolled(
                        (int) $course['tutor_id'],
                        $studentId,
                        (string) $course['title']
                    );
                } catch (\Throwable $ne) {
                    log_error('EnrollmentController::apiEnrollFree notification failed', $ne);
                }
            }

            $this->json(true, 'Enrolled successfully! Redirecting to your course...', [
                'enrollment_id' => $enrollmentId,
                'course_id' => $courseId,
                'redirect_url' => $redirectUrl,
            ], 200);
        } catch (\Throwable $e) {
            log_error('EnrollmentController::apiEnrollFree failed', $e);
            $this->json(false, 'Could not complete enrollment. Please try again.', null, 500);
        }
    }

    /**
     * GET /checkout/{courseId} — render the checkout page for a paid course.
     */
    public function checkout(string $courseId): void
    {
        // Course lookup first so unknown IDs are a plain 404 for everyone.
        $course = $this->findPublishedCourseOrAbort($courseId, false);
        if (!$course) {
            return;
        }

        $cid = (int) $course['id'];
        $sessionUser = \App\Core\Session::user();

        if (!$sessionUser || empty($sessionUser['id'])) {
            $this->renderCheckoutBlocked(401, [
                'blockedIcon' => 'bi-box-arrow-in-right',
                'blockedTitle' => 'Log in to continue',
                'blockedMessage' => 'Sign in with your student account to enroll in this course.',
                'blockedActionLabel' => 'Log in',
                'blockedActionHref' => url('login?next=' . rawurlencode(url('checkout/' . $cid))),
                'blockedSecondaryLabel' => 'Back to course',
                'blockedSecondaryHref' => url('courses/' . $cid),
            ]);
            return;
        }

        $user = $this->requireLogin(false);
        $studentId = (int) $user['id'];
        $role = (string) ($user['role'] ?? '');
        $dashboardUrl = url($role === 'admin' ? 'admin' : ($role === 'tutor' ? 'tutor/dashboard' : 'student/dashboard'));

        if ($studentId === (int) $course['tutor_id']) {
            $this->renderCheckoutBlocked(403, [
                'blockedIcon' => 'bi-person-badge',
                'blockedTitle' => 'This is your course',
                'blockedMessage' => 'You cannot buy your own course. You can edit it or review its lessons instead.',
                'blockedActionLabel' => 'Manage my course',
                'blockedActionHref' => url('tutor/courses/' . $cid . '/edit'),
                'blockedSecondaryLabel' => 'Back to course',
                'blockedSecondaryHref' => url('courses/' . $cid),
            ]);
            return;
        }

        if ($role !== 'student') {
            $this->renderCheckoutBlocked(403, [
                'blockedIcon' => 'bi-mortarboard',
                'blockedTitle' => 'Only students can enroll',
                'blockedMessage' => 'Course checkout is available to student accounts.',
                'blockedActionLabel' => 'Go to my dashboard',
                'blockedActionHref' => $dashboardUrl,
                'blockedSecondaryLabel' => 'Back to course',
                'blockedSecondaryHref' => url('courses/' . $cid),
            ]);
            return;
        }

        try {
            if ((new Enrollment())->isEnrolled($studentId, $cid)) {
                $this->renderCheckoutBlocked(200, [
                    'blockedIcon' => 'bi-check-circle-fill',
                    'blockedTitle' => "You're already enrolled",
                    'blockedMessage' => 'You already have full access to this course, so there is nothing to pay.',
                    'blockedActionLabel' => 'Go to my course',
                    'blockedActionHref' => url('learn/' . $cid),
                    'blockedSecondaryLabel' => 'View receipt',
                    'blockedSecondaryHref' => url('checkout/' . $cid . '/success'),
                ]);
                return;
            }

            if ((float) ($course['price'] ?? 0) <= 0) {
                $this->redirect('courses/' . $cid);
            }

            $this->render('checkout/show', [
                'pageTitle' => 'Checkout — ' . $course['title'],
                'course' => $course,
            ]);
        } catch (\Throwable $e) {
            log_error('EnrollmentController::checkout failed', $e);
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
     * POST /api/checkout/{courseId}/coupon — validate a coupon server-side and return discounted pricing.
     */
    public function apiValidateCoupon(string $courseId): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $user = $this->requireRole(['student'], true);

        $course = $this->findPublishedCourseOrAbort($courseId, true);
        if (!$course) {
            return;
        }

        $studentId = (int) $user['id'];
        $cid = (int) $course['id'];

        if ($studentId === (int) $course['tutor_id']) {
            $this->json(false, 'You cannot enroll in your own course.', null, 403);
        }

        $dbPrice = round((float) ($course['price'] ?? 0), 2);
        if ($dbPrice <= 0) {
            $this->json(false, 'This course is already free.', null, 422);
        }

        $rawCode = (string) ($body['code'] ?? ($_POST['code'] ?? ''));
        $code = Coupon::normalizeCode($rawCode);
        if ($code === '' || !Coupon::isValidCodeFormat($code)) {
            $this->json(false, 'Please enter a valid coupon code.', null, 422);
        }

        try {
            $coupon = (new Coupon())->findByCode($code);
            if (!$coupon) {
                $this->json(false, 'Coupon code not found.', null, 422);
            }

            $eval = Coupon::evaluateForCourse($coupon, $cid, $dbPrice);
            if (!$eval['valid']) {
                $this->json(false, (string) ($eval['error'] ?? 'This coupon cannot be applied.'), null, 422);
            }

            $this->json(true, $eval['is_free'] ? 'Coupon applied! This course is now free.' : 'Coupon applied!', [
                'code' => $coupon['code'],
                'type' => $coupon['type'],
                'value' => $coupon['value'],
                'original_price' => $eval['original_price'],
                'discount_amount' => $eval['discount_amount'],
                'final_price' => $eval['final_price'],
                'is_free' => $eval['is_free'],
                'formatted' => [
                    'original' => money($eval['original_price']),
                    'discount' => money($eval['discount_amount']),
                    'final' => money($eval['final_price']),
                ],
            ], 200);
        } catch (\Throwable $e) {
            log_error('EnrollmentController::apiValidateCoupon failed', $e);
            $this->json(false, 'Could not validate coupon right now. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/checkout/{courseId}/pay — transactional payment + enrollment (idempotent).
     * Final price and optional coupon discount are ALWAYS recomputed from the database inside the transaction.
     */
    public function apiPay(string $courseId): void
    {
        $body = $this->jsonBody();
        $user = $this->requireRole(['student'], true);
        $this->requireCsrf(true, $body);

        $course = $this->findPublishedCourseOrAbort($courseId, true);
        if (!$course) {
            return;
        }

        $studentId = (int) $user['id'];
        $cid = (int) $course['id'];

        if ($studentId === (int) $course['tutor_id']) {
            $this->json(false, 'You cannot enroll in your own course.', null, 403);
        }

        // Always read the price from the database; never trust client input.
        $dbPrice = round((float) ($course['price'] ?? 0), 2);
        if ($dbPrice <= 0) {
            $this->json(false, 'This course is free and does not require checkout.', null, 422);
        }

        $rawCoupon = (string) ($body['coupon_code'] ?? ($body['code'] ?? ($_POST['coupon_code'] ?? '')));
        $couponCode = Coupon::normalizeCode($rawCoupon);

        $rawMethod = (string) ($body['method'] ?? ($_POST['method'] ?? 'card'));
        $rawWallet = isset($body['wallet_number'])
            ? (string) $body['wallet_number']
            : (isset($_POST['wallet_number']) ? (string) $_POST['wallet_number'] : null);
        $methodCheck = PaymentMethods::validateAccount($rawMethod, $rawWallet);
        if (!$methodCheck['ok']) {
            $this->json(false, (string) ($methodCheck['error'] ?? 'Invalid payment method.'), null, 422);
        }
        $paymentMethod = $methodCheck['method'];
        $paymentHint = $methodCheck['account_hint'];

        $pdo = Database::getConnection();
        $enrollmentModel = new Enrollment($pdo);
        $paymentModel = new Payment($pdo);
        $couponModel = new Coupon($pdo);

        $enrollmentId = 0;
        $reference = '';
        $amountPaid = $dbPrice;
        $appliedCouponCode = null;
        $enrolledFreeWithCoupon = false;
        $createdNew = false;

        try {
            $pdo->beginTransaction();

            // Re-check inside transaction for idempotency BEFORE touching coupon usage
            $existing = $enrollmentModel->findByStudentAndCourse($studentId, $cid);
            if ($existing) {
                $pdo->commit();
                $latestPay = $paymentModel->findLatestForStudentCourse($studentId, $cid);
                $reference = (string) ($latestPay['reference'] ?? '');
                $amountPaid = $latestPay ? (float) $latestPay['amount'] : (float) $existing['price_paid'];
                $paymentMethod = (string) ($latestPay['method'] ?? 'card');
                $paymentHint = $latestPay['account_hint'] ?? null;
                $enrollmentId = (int) $existing['id'];
            } else {
                // Re-read authoritative course price from DB inside transaction
                $coursePriceStmt = $pdo->prepare(
                    "SELECT price FROM courses WHERE id = ? AND status = 'published' LIMIT 1"
                );
                $coursePriceStmt->execute([$cid]);
                $freshPriceRaw = $coursePriceStmt->fetchColumn();
                if ($freshPriceRaw === false) {
                    $pdo->rollBack();
                    $this->json(false, 'Course is no longer available for enrollment.', null, 404);
                }
                $authoritativePrice = round((float) $freshPriceRaw, 2);
                $finalPrice = $authoritativePrice;

                if ($couponCode !== '') {
                    if (!Coupon::isValidCodeFormat($couponCode)) {
                        $pdo->rollBack();
                        $this->json(false, 'Invalid coupon code.', null, 422);
                    }

                    $lockedCoupon = $couponModel->findByCodeForUpdate($couponCode);
                    if (!$lockedCoupon) {
                        $pdo->rollBack();
                        $this->json(false, 'Coupon code not found.', null, 422);
                    }

                    $eval = Coupon::evaluateForCourse($lockedCoupon, $cid, $authoritativePrice);
                    if (!$eval['valid']) {
                        $pdo->rollBack();
                        $this->json(false, (string) ($eval['error'] ?? 'This coupon cannot be applied.'), null, 422);
                    }

                    // Increment used_count atomically inside the same transaction
                    if (!$couponModel->incrementUsedAtomic((int) $lockedCoupon['id'])) {
                        $pdo->rollBack();
                        $this->json(false, 'This coupon is no longer available or has reached its usage limit.', null, 422);
                    }

                    $finalPrice = $eval['final_price'];
                    $appliedCouponCode = (string) $lockedCoupon['code'];
                }

                $amountPaid = $finalPrice;

                if ($finalPrice <= 0.0001) {
                    // 100% off coupon: enroll for free directly with price_paid = 0.00
                    $enrollmentId = $enrollmentModel->create($studentId, $cid, 0.00);
                    $amountPaid = 0.00;
                    $enrolledFreeWithCoupon = true;
                } else {
                    $reference = PaymentMethods::generateReference($paymentMethod, 'PAY-');

                    // 1. Create payment record (status = pending) with server-computed discounted amount
                    $paymentModel->create([
                        'enrollment_id' => null,
                        'student_id' => $studentId,
                        'course_id' => $cid,
                        'amount' => $finalPrice,
                        'status' => 'pending',
                        'method' => $paymentMethod,
                        'account_hint' => $paymentHint,
                        'reference' => $reference,
                    ]);

                    // 2. Create enrollment with discounted price_paid from DB
                    $enrollmentId = $enrollmentModel->create($studentId, $cid, $finalPrice);

                    // 3. Mark payment as paid and link enrollment_id
                    $paymentModel->markPaid($reference, $enrollmentId);
                }

                $pdo->commit();
                $createdNew = true;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($this->isDuplicateKeyError($e)) {
                // Concurrent duplicate request hit UNIQUE(student_id, course_id): rollback reverted used_count & payment;
                // return existing enrollment idempotently.
                $existing = $enrollmentModel->findByStudentAndCourse($studentId, $cid);
                if ($existing) {
                    $latestPay = $paymentModel->findLatestForStudentCourse($studentId, $cid);
                    $enrollmentId = (int) $existing['id'];
                    $reference = (string) ($latestPay['reference'] ?? '');
                    $amountPaid = $latestPay ? (float) $latestPay['amount'] : (float) $existing['price_paid'];
                    $paymentMethod = (string) ($latestPay['method'] ?? 'card');
                    $paymentHint = $latestPay['account_hint'] ?? null;
                } else {
                    log_error('EnrollmentController::apiPay duplicate key without existing enrollment', $e);
                    $this->json(false, 'Could not complete payment. Please try again.', null, 500);
                }
            } else {
                log_error('EnrollmentController::apiPay failed', $e);
                $this->json(false, 'Could not complete payment. Please try again.', null, 500);
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('EnrollmentController::apiPay failed', $e);
            $this->json(false, 'Could not complete payment. Please try again.', null, 500);
        }

        $paymentSummary = $enrolledFreeWithCoupon
            ? 'Free enrollment'
            : PaymentMethods::formatSummary($paymentMethod, $paymentHint);

        if ($createdNew) {
            try {
                (new Notifier())->courseEnrolled(
                    (int) $course['tutor_id'],
                    $studentId,
                    (string) $course['title'],
                    $paymentSummary
                );
            } catch (\Throwable $ne) {
                log_error('EnrollmentController::apiPay notification failed', $ne);
            }

            if (!empty($user['email'])) {
                try {
                    $courseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : 'http://localhost:8000'), '/') . '/learn/' . $cid;
                    (new \App\Services\Mailer())->sendTemplate(
                        (string) $user['email'],
                        'Enrollment confirmed: ' . (string) $course['title'],
                        'You are enrolled!',
                        "Hi {$user['name']},\n\nYou now have full access to \"{$course['title']}\".\nAmount paid: " . money($amountPaid) . "\nPayment method: {$paymentSummary}" . ($reference !== '' ? "\nReceipt reference: {$reference}" : ''),
                        'Start learning',
                        $courseUrl
                    );
                } catch (\Throwable $me) {
                    log_error('EnrollmentController::apiPay mail failed', $me);
                }
            }
        }

        $successUrl = url('checkout/' . $cid . '/success');
        if ($reference !== '') {
            $successUrl .= '?ref=' . rawurlencode($reference);
        }

        $successMsg = $enrolledFreeWithCoupon
            ? 'Coupon applied — enrolled for free!'
            : 'Payment confirmed! You are now enrolled.';

        $this->json(true, $successMsg, [
            'enrollment_id' => $enrollmentId,
            'course_id' => $cid,
            'reference' => $reference,
            'amount' => $amountPaid,
            'method' => $enrolledFreeWithCoupon ? null : $paymentMethod,
            'account_hint' => $enrolledFreeWithCoupon ? null : $paymentHint,
            'payment_summary' => $paymentSummary,
            'coupon_code' => $appliedCouponCode,
            'enrolled_free' => $enrolledFreeWithCoupon,
            'redirect_url' => $successUrl,
        ], 200);
    }

    /**
     * GET /checkout/{courseId}/success — show payment receipt and "Start learning" CTA.
     */
    public function success(string $courseId): void
    {
        $user = $this->requireRole(['student'], false);

        if (!ctype_digit($courseId) || (int) $courseId <= 0) {
            http_response_code(404);
            $pageTitle = 'Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return;
        }

        try {
            $cid = (int) $courseId;
            $studentId = (int) $user['id'];
            $course = (new Course())->findById($cid);
            if (!$course) {
                http_response_code(404);
                $pageTitle = 'Course Not Found';
                require dirname(__DIR__) . '/Views/errors/404.php';
                return;
            }

            $enrollment = (new Enrollment())->findByStudentAndCourse($studentId, $cid);
            if (!$enrollment) {
                $this->redirect('courses/' . $cid);
            }

            $paymentModel = new Payment();
            $receipt = null;
            $refParam = trim((string) ($_GET['ref'] ?? ''));
            if ($refParam !== '') {
                $byRef = $paymentModel->findByReference($refParam);
                if ($byRef && (int) $byRef['student_id'] === $studentId && (int) $byRef['course_id'] === $cid) {
                    $receipt = $byRef;
                }
            }
            if (!$receipt) {
                $receipt = $paymentModel->findLatestForStudentCourse($studentId, $cid);
            }

            $this->render('checkout/success', [
                'pageTitle' => 'Enrollment Confirmed — ' . $course['title'],
                'course' => $course,
                'enrollment' => $enrollment,
                'receipt' => $receipt,
            ]);
        } catch (\Throwable $e) {
            log_error('EnrollmentController::success failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * Load a published course by ID, or abort with 404.
     */
    private function findPublishedCourseOrAbort(string $id, bool $isApi): ?array
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            if ($isApi) {
                $this->json(false, 'Course not found.', null, 404);
            }
            http_response_code(404);
            $pageTitle = 'Course Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return null;
        }

        $course = (new Course())->findById((int) $id);
        if (!$course || ($course['status'] ?? '') !== 'published') {
            if ($isApi) {
                $this->json(false, 'Course not found.', null, 404);
            }
            http_response_code(404);
            $pageTitle = 'Course Not Found';
            require dirname(__DIR__) . '/Views/errors/404.php';
            return null;
        }

        return $course;
    }

    private function isDuplicateKeyError(PDOException $e): bool
    {
        return (string) $e->getCode() === '23000' || (string) ($e->errorInfo[0] ?? '') === '23000';
    }
}
