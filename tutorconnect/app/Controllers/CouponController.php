<?php
/**
 * CouponController: tutor coupon management (/tutor/coupons) for own courses
 * and admin coupon management (/admin/coupons) including global coupons.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Coupon;
use App\Models\Course;
use PDOException;

class CouponController extends Controller
{
    /**
     * GET /tutor/coupons — Tutor coupon management page for their own courses.
     */
    public function tutorIndex(): void
    {
        $tutor = $this->requireRole(['tutor'], false);
        $tutorId = (int) $tutor['id'];

        try {
            $courses = (new Course())->forTutor($tutorId);
            $paidCourses = array_values(array_filter(
                $courses,
                static fn (array $c): bool => (float) ($c['price'] ?? 0) > 0
            ));
            $coupons = (new Coupon())->listForTutor($tutorId);

            $this->render('coupons/manage', [
                'pageTitle' => 'Course Coupons',
                'isAdminMode' => false,
                'courses' => $paidCourses,
                'allCoursesCount' => count($courses),
                'coupons' => $coupons,
                'apiBase' => url('api/tutor/coupons'),
            ]);
        } catch (\Throwable $e) {
            log_error('CouponController::tutorIndex failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /admin/coupons — Admin coupon management page (global + course-specific coupons).
     */
    public function adminIndex(): void
    {
        $this->requireRole(['admin'], false);

        try {
            $pdo = \App\Core\Database::getConnection();
            $stmt = $pdo->prepare(
                'SELECT id, title, price, status FROM courses WHERE price > 0 ORDER BY title ASC'
            );
            $stmt->execute();
            $paidCourses = $stmt->fetchAll();

            $coupons = (new Coupon())->listAllForAdmin();

            $this->render('coupons/manage', [
                'pageTitle' => 'Manage Coupons',
                'isAdminMode' => true,
                'courses' => $paidCourses,
                'allCoursesCount' => count($paidCourses),
                'coupons' => $coupons,
                'apiBase' => url('api/admin/coupons'),
            ]);
        } catch (\Throwable $e) {
            log_error('CouponController::adminIndex failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /api/tutor/coupons — Create a coupon for one of the tutor's own paid courses.
     */
    public function apiTutorCreate(): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $tutor = $this->requireRole(['tutor'], true);
        $this->handleCreate($tutor, false, $body);
    }

    /**
     * POST /api/admin/coupons — Create a global (course_id = NULL) or course-specific coupon.
     */
    public function apiAdminCreate(): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $admin = $this->requireRole(['admin'], true);
        $this->handleCreate($admin, true, $body);
    }

    /**
     * POST /api/tutor/coupons/{id}/toggle — Toggle active flag for an owned course coupon.
     */
    public function apiTutorToggle(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $tutor = $this->requireRole(['tutor'], true);
        $this->handleToggle($id, $tutor, false);
    }

    /**
     * POST /api/admin/coupons/{id}/toggle — Toggle active flag for any coupon.
     */
    public function apiAdminToggle(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $admin = $this->requireRole(['admin'], true);
        $this->handleToggle($id, $admin, true);
    }

    /**
     * POST /api/tutor/coupons/{id}/delete — Delete an owned course coupon.
     */
    public function apiTutorDelete(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $tutor = $this->requireRole(['tutor'], true);
        $this->handleDelete($id, $tutor, false);
    }

    /**
     * POST /api/admin/coupons/{id}/delete — Delete any coupon.
     */
    public function apiAdminDelete(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $admin = $this->requireRole(['admin'], true);
        $this->handleDelete($id, $admin, true);
    }

    private function handleCreate(array $user, bool $isAdmin, array $body): void
    {
        $rawCode = (string) ($body['code'] ?? ($_POST['code'] ?? ''));
        $code = Coupon::normalizeCode($rawCode);
        if (!Coupon::isValidCodeFormat($code)) {
            $this->json(false, 'Coupon code must be 3–30 characters (letters, numbers, hyphen, or underscore).', null, 422);
        }

        $type = strtolower(trim((string) ($body['type'] ?? ($_POST['type'] ?? ''))));
        if (!in_array($type, Coupon::VALID_TYPES, true)) {
            $this->json(false, 'Discount type must be either percent or fixed.', null, 422);
        }

        $rawValue = $body['value'] ?? ($_POST['value'] ?? '');
        if (!is_numeric($rawValue)) {
            $this->json(false, 'Please enter a valid discount value.', null, 422);
        }
        $value = round((float) $rawValue, 2);
        if ($type === 'percent') {
            if ($value <= 0 || $value > 100) {
                $this->json(false, 'Percentage discount must be between 1 and 100.', null, 422);
            }
        } else {
            $maxAllowed = defined('MAX_COURSE_PRICE') ? (float) MAX_COURSE_PRICE : 5000.0;
            if ($value <= 0 || $value > $maxAllowed) {
                $this->json(false, 'Fixed discount must be greater than 0 and within course price limits.', null, 422);
            }
        }

        // Scope check: tutors MUST choose one of their own courses; admins may leave course_id empty for global
        $rawCourseId = $body['course_id'] ?? ($_POST['course_id'] ?? null);
        $courseId = null;
        if ($rawCourseId !== null && $rawCourseId !== '' && $rawCourseId !== '0' && $rawCourseId !== 0) {
            if (!is_numeric($rawCourseId) || (int) $rawCourseId <= 0) {
                $this->json(false, 'Invalid course selected.', null, 422);
            }
            $courseId = (int) $rawCourseId;
        }

        if (!$isAdmin && $courseId === null) {
            $this->json(false, 'Tutors can only create coupons for their own courses (global coupons are admin-only).', null, 403);
        }

        if ($courseId !== null) {
            $course = (new Course())->findById($courseId);
            if (!$course) {
                $this->json(false, 'Selected course was not found.', null, 404);
            }
            if (!$isAdmin && (int) $course['tutor_id'] !== (int) $user['id']) {
                $this->json(false, 'You can only create coupons for courses you own.', null, 403);
            }
            if ((float) ($course['price'] ?? 0) <= 0) {
                $this->json(false, 'Coupons can only be created for paid courses.', null, 422);
            }
        }

        // Optional max_uses
        $rawMaxUses = $body['max_uses'] ?? ($_POST['max_uses'] ?? null);
        $maxUses = null;
        if ($rawMaxUses !== null && trim((string) $rawMaxUses) !== '') {
            if (!ctype_digit(trim((string) $rawMaxUses)) || (int) trim((string) $rawMaxUses) < 1) {
                $this->json(false, 'Max uses must be a whole number of at least 1.', null, 422);
            }
            $maxUses = (int) trim((string) $rawMaxUses);
        }

        // Optional expires_at (accepts YYYY-MM-DD or YYYY-MM-DDTHH:MM / YYYY-MM-DD HH:MM:SS)
        $rawExpires = trim((string) ($body['expires_at'] ?? ($_POST['expires_at'] ?? '')));
        $expiresAt = null;
        if ($rawExpires !== '') {
            $normalizedExp = str_replace('T', ' ', $rawExpires);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $normalizedExp)) {
                $normalizedExp .= ' 23:59:59';
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalizedExp)) {
                $normalizedExp .= ':00';
            }
            $ts = strtotime($normalizedExp . ' UTC');
            if ($ts === false || $ts <= time()) {
                $this->json(false, 'Expiry date must be a valid future date/time.', null, 422);
            }
            $expiresAt = gmdate('Y-m-d H:i:s', $ts);
        }

        try {
            $model = new Coupon();
            $couponId = $model->create([
                'code' => $code,
                'type' => $type,
                'value' => $value,
                'course_id' => $courseId,
                'max_uses' => $maxUses,
                'expires_at' => $expiresAt,
                'active' => true,
                'created_by' => (int) $user['id'],
            ]);
            $coupon = $model->findById($couponId);
            $this->json(true, 'Coupon created successfully.', ['coupon' => $coupon], 201);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->json(false, 'A coupon with this code already exists.', null, 409);
            }
            log_error('CouponController::handleCreate failed', $e);
            $this->json(false, 'Could not create coupon. Please try again.', null, 500);
        } catch (\Throwable $e) {
            log_error('CouponController::handleCreate failed', $e);
            $this->json(false, 'Could not create coupon. Please try again.', null, 500);
        }
    }

    private function handleToggle(string $id, array $user, bool $isAdmin): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid coupon ID.', null, 422);
        }
        try {
            $model = new Coupon();
            $coupon = $model->findById((int) $id);
            if (!$coupon) {
                $this->json(false, 'Coupon not found.', null, 404);
            }
            if (!$isAdmin) {
                $ownerId = (int) ($coupon['course_tutor_id'] ?? 0);
                if ($coupon['course_id'] === null || $ownerId !== (int) $user['id']) {
                    $this->json(false, 'You do not have permission to manage this coupon.', null, 403);
                }
            }
            $nextActive = !$coupon['active'];
            $model->setActive((int) $coupon['id'], $nextActive);
            $this->json(true, $nextActive ? 'Coupon activated.' : 'Coupon deactivated.', [
                'id' => (int) $coupon['id'],
                'active' => $nextActive,
            ], 200);
        } catch (\Throwable $e) {
            log_error('CouponController::handleToggle failed', $e);
            $this->json(false, 'Could not update coupon status.', null, 500);
        }
    }

    private function handleDelete(string $id, array $user, bool $isAdmin): void
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid coupon ID.', null, 422);
        }
        try {
            $model = new Coupon();
            $coupon = $model->findById((int) $id);
            if (!$coupon) {
                $this->json(false, 'Coupon not found.', null, 404);
            }
            if (!$isAdmin) {
                $ownerId = (int) ($coupon['course_tutor_id'] ?? 0);
                if ($coupon['course_id'] === null || $ownerId !== (int) $user['id']) {
                    $this->json(false, 'You do not have permission to delete this coupon.', null, 403);
                }
            }
            $model->delete((int) $coupon['id']);
            $this->json(true, 'Coupon deleted.', ['id' => (int) $coupon['id']], 200);
        } catch (\Throwable $e) {
            log_error('CouponController::handleDelete failed', $e);
            $this->json(false, 'Could not delete coupon.', null, 500);
        }
    }
}
