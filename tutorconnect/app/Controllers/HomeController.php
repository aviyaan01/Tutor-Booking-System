<?php
/**
 * HomeController: landing page.
 */

namespace App\Controllers;

use App\Core\Controller;

class HomeController extends Controller
{
    public function index(): void
    {
        $this->render('home/welcome', [
            'pageTitle' => 'Welcome',
            'subtitle' => 'Find verified tutors, view real-time open slots, and book conflict-free sessions.',
        ]);
    }
}
