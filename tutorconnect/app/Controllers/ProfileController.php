<?php
/**
 * ProfileController: allows any authenticated user (student, tutor, admin)
 * to view and update their name and email.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;

class ProfileController extends Controller
{
    public function show(): void
    {
        $user = $this->requireLogin(false);

        $errors = Session::get('_profile_errors', []);
        Session::remove('_profile_errors');

        $this->render('profile/index', [
            'pageTitle' => 'My Profile',
            'user' => $user,
            'errors' => is_array($errors) ? $errors : [],
        ]);
    }

    public function update(): void
    {
        $user = $this->requireLogin(false);
        $this->requireCsrf(false);

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));

        $validator = new Validator();
        $validator->validate([
            'name' => $name,
            'email' => $email,
        ], [
            'name' => 'required|min:2|max:100',
            'email' => 'required|email|max:150',
        ]);

        if ($validator->fails()) {
            $this->failUpdate($validator->errors(), $name, $email);
        }

        try {
            $userModel = new User();

            if ($userModel->emailExists($email, (int) $user['id'])) {
                $validator->addError('email', 'An account with this email already exists.');
                $this->failUpdate($validator->errors(), $name, $email);
            }

            $userModel->updateProfile((int) $user['id'], $name, $email);

            $sessionUser = Session::user();
            if ($sessionUser) {
                $sessionUser['name'] = $name;
                $sessionUser['email'] = $email;
                Session::set('user', $sessionUser);
            }

            flash('success', 'Profile updated successfully.');
            $this->redirect('profile');
        } catch (\Throwable $e) {
            log_error('ProfileController::update failed', $e);
            flash_old(['name' => $name, 'email' => $email]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('profile');
        }
    }

    private function failUpdate(array $errors, string $name, string $email): never
    {
        Session::set('_profile_errors', $errors);
        flash_old(['name' => $name, 'email' => $email]);
        flash('error', reset($errors) ?: 'Please fix the highlighted errors.');
        $this->redirect('profile');
    }
}
