<?php
/**
 * StudentDashboardController: student dashboard with stat cards and booking tabs.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Booking;
use App\Models\Enrollment;
use App\Services\SubscriptionService;

class StudentDashboardController extends Controller
{
    public function index(): void
    {
        $student = $this->requireRole(['student'], false);

        try {
            $studentId = (int) $student['id'];
            $data = (new Booking())->getDashboardForStudent($studentId);
            $enrolledCourses = [];
            try {
                $enrolledResult = (new Enrollment())->forStudent($studentId, 1, 3);
                $enrolledCourses = $enrolledResult['items'] ?? [];
            } catch (\Throwable $ce) {
                log_error('StudentDashboardController::index courses fetch skipped', $ce);
            }

            $activeSubscription = null;
            try {
                $subs = (new SubscriptionService())->listForStudent($studentId);
                foreach ($subs as $s) {
                    if (($s['status'] ?? '') === 'active') {
                        $activeSubscription = $s;
                        break;
                    }
                }
            } catch (\Throwable $se) {
                log_error('StudentDashboardController::index subscription fetch skipped', $se);
            }

            $this->render('student/dashboard', [
                'pageTitle' => 'Student Dashboard',
                'user' => $student,
                'stats' => $data['stats'],
                'upcoming' => $data['upcoming'],
                'pending' => $data['pending'],
                'past' => $data['past'],
                'enrolledCourses' => $enrolledCourses,
                'activeSubscription' => $activeSubscription,
            ]);
        } catch (\Throwable $e) {
            log_error('StudentDashboardController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}
