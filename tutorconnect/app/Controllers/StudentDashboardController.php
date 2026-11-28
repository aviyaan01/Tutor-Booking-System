<?php
/**
 * StudentDashboardController: student dashboard entry page.
 */

namespace App\Controllers;

use App\Core\Controller;

class StudentDashboardController extends Controller
{
    public function index(): void
    {
        $student = $this->requireRole(['student'], false);

        $this->render('student/dashboard', [
            'pageTitle' => 'Student Dashboard',
            'user' => $student,
        ]);
    }
}
