<?php
/**
 * EnrollmentController: handles free course enrollment and simulated paid course checkout.
 * Prices are always read from the database (never trusted from the client).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\Notifier;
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

        $redirectUrl = url('courses/' . $courseId . '/learn');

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
     * GET /checkout/{courseId} — render the simulated checkout page for a paid course.
     */
    public function checkout(string $courseId): void
    {
        $user = $this->requireRole(['student'], false);

        $course = $this->findPublishedCourseOrAbort($courseId, false);
        if (!$course) {
            return;
        }

        $studentId = (int) $user['id'];
        $cid = (int) $course['id'];

        if ($studentId === (int) $course['tutor_id']) {
            http_response_code(403);
            $pageTitle = 'Forbidden';
            require dirname(__DIR__) . '/Views/errors/403.php';
            return;
        }

        try {
            if ((new Enrollment())->isEnrolled($studentId, $cid)) {
                flash('info', 'You are already enrolled in this course.');
                $this->redirect('checkout/' . $cid . '/success');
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
     * POST /api/checkout/{courseId}/pay — simulated transactional payment + enrollment (idempotent).
     */
    public function apiPay(string $courseId): void
    {
        $user = $this->requireRole(['student'], true);
        $this->requireCsrf(true);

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

        $pdo = Database::getConnection();
        $enrollmentModel = new Enrollment($pdo);
        $paymentModel = new Payment($pdo);

        $enrollmentId = 0;
        $reference = '';
        $amountPaid = $dbPrice;
        $createdNew = false;

        try {
            $pdo->beginTransaction();

            // Re-check inside transaction for idempotency
            $existing = $enrollmentModel->findByStudentAndCourse($studentId, $cid);
            if ($existing) {
                $pdo->commit();
                $latestPay = $paymentModel->findLatestForStudentCourse($studentId, $cid);
                $reference = (string) ($latestPay['reference'] ?? '');
                $amountPaid = $latestPay ? (float) $latestPay['amount'] : (float) $existing['price_paid'];
                $enrollmentId = (int) $existing['id'];
            } else {
                $reference = 'SIM-' . strtoupper(bin2hex(random_bytes(8)));

                // 1. Create payment record (status = pending)
                $paymentModel->create([
                    'enrollment_id' => null,
                    'student_id' => $studentId,
                    'course_id' => $cid,
                    'amount' => $dbPrice,
                    'status' => 'pending',
                    'reference' => $reference,
                ]);

                // 2. Create enrollment with price_paid from DB
                $enrollmentId = $enrollmentModel->create($studentId, $cid, $dbPrice);

                // 3. Mark payment as paid and link enrollment_id
                $paymentModel->markPaid($reference, $enrollmentId);

                $pdo->commit();
                $createdNew = true;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($this->isDuplicateKeyError($e)) {
                // Concurrent duplicate request hit UNIQUE(student_id, course_id): return existing enrollment idempotently.
                $existing = $enrollmentModel->findByStudentAndCourse($studentId, $cid);
                if ($existing) {
                    $latestPay = $paymentModel->findLatestForStudentCourse($studentId, $cid);
                    $enrollmentId = (int) $existing['id'];
                    $reference = (string) ($latestPay['reference'] ?? '');
                    $amountPaid = $latestPay ? (float) $latestPay['amount'] : (float) $existing['price_paid'];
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

        if ($createdNew) {
            try {
                (new Notifier())->courseEnrolled(
                    (int) $course['tutor_id'],
                    $studentId,
                    (string) $course['title']
                );
            } catch (\Throwable $ne) {
                log_error('EnrollmentController::apiPay notification failed', $ne);
            }
        }

        $successUrl = url('checkout/' . $cid . '/success');
        if ($reference !== '') {
            $successUrl .= '?ref=' . rawurlencode($reference);
        }

        $this->json(true, 'Payment confirmed! You are now enrolled.', [
            'enrollment_id' => $enrollmentId,
            'course_id' => $cid,
            'reference' => $reference,
            'amount' => $amountPaid,
            'redirect_url' => $successUrl,
        ], 200);
    }

    /**
     * GET /checkout/{courseId}/success — show simulated payment receipt and "Start learning" CTA.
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
