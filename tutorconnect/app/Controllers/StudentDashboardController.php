<?php
/**
 * StudentDashboardController: student dashboard with stat cards and booking tabs.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Booking;
use App\Models\Enrollment;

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

            $this->render('student/dashboard', [
                'pageTitle' => 'Student Dashboard',
                'user' => $student,
                'stats' => $data['stats'],
                'upcoming' => $data['upcoming'],
                'pending' => $data['pending'],
                'past' => $data['past'],
                'enrolledCourses' => $enrolledCourses,
            ]);
        } catch (\Throwable $e) {
            log_error('StudentDashboardController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}
