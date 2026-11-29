<?php
/**
 * HomeController: renders the public landing page.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Subject;

class HomeController extends Controller
{
    public function index(): void
    {
        $subjects = [];
        try {
            $subjects = (new Subject())->allActive();
        } catch (\Throwable $e) {
            // Keep landing page usable even before DB is initialized.
            log_error('HomeController::index subject fetch skipped', $e);
        }

        $this->render('home/index', [
            'pageTitle' => 'Find Your Ideal Tutor',
            'subjects' => $subjects,
        ]);
    }
}
