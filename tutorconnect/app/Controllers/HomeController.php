<?php
/**
 * HomeController: renders the public landing page.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;

class HomeController extends Controller
{
    public function index(): void
    {
        $subjects = [];
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->query('SELECT id, name FROM subjects WHERE is_active = 1 ORDER BY name ASC');
            $subjects = $stmt->fetchAll();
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
