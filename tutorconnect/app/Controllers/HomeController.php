<?php
/**
 * HomeController: renders the public landing page.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Course;
use App\Models\Subject;
use App\Models\TutorProfile;

class HomeController extends Controller
{
    public function index(): void
    {
        $subjects = [];
        $topTutors = [];
        $popularCourses = [];

        try {
            $subjects = (new Subject())->allActive();
            $tutorModel = new TutorProfile();
            $topResult = $tutorModel->searchPaginated(['sort' => 'rating'], 1, 3);
            $topTutors = $topResult['items'] ?? [];
            foreach ($topTutors as &$tt) {
                try {
                    $tt['badges'] = $tutorModel->badges((int) ($tt['user_id'] ?? 0));
                } catch (\Throwable $be) {
                    $tt['badges'] = [];
                }
            }
            unset($tt);
            $courseResult = (new Course())->search(['sort' => 'popular'], 1, 3);
            $popularCourses = $courseResult['items'] ?? [];
        } catch (\Throwable $e) {
            // Keep landing page usable even before DB is initialized.
            log_error('HomeController::index data fetch skipped', $e);
        }

        $this->render('home/index', [
            'pageTitle' => 'Find Your Ideal Tutor',
            'subjects' => $subjects,
            'topTutors' => $topTutors,
            'popularCourses' => $popularCourses,
        ]);
    }
}
