<?php
/**
 * StudentDashboardController: student dashboard with stat cards and booking tabs.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Booking;

class StudentDashboardController extends Controller
{
    public function index(): void
    {
        $student = $this->requireRole(['student'], false);

        try {
            $data = (new Booking())->getDashboardForStudent((int) $student['id']);

            $this->render('student/dashboard', [
                'pageTitle' => 'Student Dashboard',
                'user' => $student,
                'stats' => $data['stats'],
                'upcoming' => $data['upcoming'],
                'pending' => $data['pending'],
                'past' => $data['past'],
            ]);
        } catch (\Throwable $e) {
            log_error('StudentDashboardController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}
