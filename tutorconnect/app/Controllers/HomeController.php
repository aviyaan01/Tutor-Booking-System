<?php
/**
 * HomeController: landing page.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Subject;
use App\Models\TutorProfile;

class HomeController extends Controller
{
    public function index(): void
    {
        try {
            $subjectModel = new Subject();
            $tutorModel = new TutorProfile();

            $subjects = $subjectModel->allActive();
            $featuredTutors = array_slice($tutorModel->search(['sort' => 'rating']), 0, 6);

            $this->render('home/index', [
                'pageTitle' => 'Find Your Ideal Tutor',
                'subjects' => $subjects,
                'featuredTutors' => $featuredTutors,
            ]);
        } catch (\Throwable $e) {
            log_error('HomeController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}
