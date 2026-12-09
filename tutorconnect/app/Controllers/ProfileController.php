<?php
/**
 * ProfileController: allows any authenticated user (student, tutor, admin)
 * to view/update their name & email and change their password.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Services\FileUploader;

class ProfileController extends Controller
{
    public function show(): void
    {
        $user = $this->requireLogin(false);

        $errors = Session::get('_profile_errors', []);
        Session::remove('_profile_errors');

        $passwordErrors = Session::get('_password_errors', []);
        Session::remove('_password_errors');

        $avatarErrors = Session::get('_avatar_errors', []);
        Session::remove('_avatar_errors');

        $next = trim((string) ($_GET['next'] ?? ''));
        if ($next !== '' && (!str_starts_with($next, '/') || str_starts_with($next, '//'))) {
            $next = '';
        }

        $this->render('profile/index', [
            'pageTitle' => 'My Profile',
            'user' => $user,
            'next' => $next,
            'errors' => is_array($errors) ? $errors : [],
            'passwordErrors' => is_array($passwordErrors) ? $passwordErrors : [],
            'avatarErrors' => is_array($avatarErrors) ? $avatarErrors : [],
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
            $next = trim((string) ($_POST['next'] ?? ''));
            if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
                header('Location: ' . $next);
                exit;
            }
            $this->redirect('profile');
        } catch (\Throwable $e) {
            log_error('ProfileController::update failed', $e);
            flash_old(['name' => $name, 'email' => $email]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('profile');
        }
    }

    public function changePassword(): void
    {
        $user = $this->requireLogin(false);
        $this->requireCsrf(false);

        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['new_password_confirm'] ?? '');

        $validator = new Validator();
        $validator->validate([
            'current_password' => $currentPassword,
            'new_password' => $newPassword,
            'new_password_confirm' => $confirmPassword,
        ], [
            'current_password' => 'required',
            'new_password' => 'required|min:8|max:255',
            'new_password_confirm' => 'required|matches:new_password',
        ]);

        if ($validator->fails()) {
            $this->failPasswordChange($validator->errors());
        }

        try {
            $userModel = new User();
            $storedHash = $userModel->getPasswordHash((int) $user['id']);

            if (!$storedHash || !password_verify($currentPassword, $storedHash)) {
                $validator->addError('current_password', 'Current password is incorrect.');
                $this->failPasswordChange($validator->errors());
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $userModel->updatePassword((int) $user['id'], $newHash);
            Session::regenerate();

            flash('success', 'Password changed successfully.');
            $this->redirect('profile');
        } catch (\Throwable $e) {
            log_error('ProfileController::changePassword failed', $e);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('profile');
        }
    }

    public function uploadAvatar(): void
    {
        $user = $this->requireLogin(false);
        $this->requireCsrf(false);

        try {
            $uploader = new FileUploader();
            $result = $uploader->uploadAvatar($_FILES['avatar'] ?? [], $user['avatar'] ?? null);

            if (!$result['ok']) {
                Session::set('_avatar_errors', ['avatar' => $result['message']]);
                flash('error', $result['message']);
                $this->redirect('profile');
            }

            $userModel = new User();
            $userModel->setAvatar((int) $user['id'], $result['filename']);

            $sessionUser = Session::user();
            if ($sessionUser) {
                $sessionUser['avatar'] = $result['filename'];
                Session::set('user', $sessionUser);
            }

            flash('success', 'Profile photo updated successfully.');
            $this->redirect('profile');
        } catch (\Throwable $e) {
            log_error('ProfileController::uploadAvatar failed', $e);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('profile');
        }
    }

    public function apiDarkMode(): void
    {
        $user = $this->requireLogin(true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $enabled = array_key_exists('dark_mode', $body)
            ? (bool) $body['dark_mode']
            : empty($user['dark_mode']);

        try {
            (new User())->setDarkMode((int) $user['id'], $enabled);

            $sessionUser = Session::user();
            if ($sessionUser) {
                $sessionUser['dark_mode'] = $enabled ? 1 : 0;
                Session::set('user', $sessionUser);
            }

            $this->json(true, 'Theme preference saved.', ['dark_mode' => $enabled], 200);
        } catch (\Throwable $e) {
            log_error('ProfileController::apiDarkMode failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    private function failUpdate(array $errors, string $name, string $email): never
    {
        Session::set('_profile_errors', $errors);
        flash_old(['name' => $name, 'email' => $email]);
        flash('error', reset($errors) ?: 'Please fix the highlighted errors.');
        $this->redirect('profile');
    }

    private function failPasswordChange(array $errors): never
    {
        Session::set('_password_errors', $errors);
        flash('error', reset($errors) ?: 'Please fix the highlighted password errors.');
        $this->redirect('profile');
    }
}
