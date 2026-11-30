<?php
/**
 * CourseController: renders the public recorded courses catalog page.
 */

namespace App\Controllers;

use App\Controllers\Api\CourseApiController;
use App\Core\Controller;
use App\Models\Subject;

class CourseController extends Controller
{
    public function index(): void
    {
        try {
            $filters = CourseApiController::parseParams($_GET);
            $subjects = (new Subject())->allActive();

            $this->render('courses/index', [
                'pageTitle' => 'Browse Courses',
                'subjects' => $subjects,
                'filters' => $filters,
            ]);
        } catch (\Throwable $e) {
            log_error('CourseController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}
