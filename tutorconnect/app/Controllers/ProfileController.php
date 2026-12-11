<?php
/**
 * ProfileController: allows any authenticated user (student, tutor, admin)
 * to view/update their name & email and change their password.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\AuditLog;
use App\Services\FileUploader;
use App\Services\GoogleOAuth;
use App\Services\Notifier;
use PDO;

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

        $userModel = new User();
        $uid = (int) $user['id'];
        $storedHash = $userModel->getPasswordHash($uid);
        $hasPassword = $storedHash !== null && $storedHash !== '';
        $authSource = $userModel->getAuthSource($uid);
        $isPasswordlessGoogle = ($authSource === 'google' && !$hasPassword);
        $googleIdentities = (new UserIdentity())->findByUser($uid, 'google');
        $googleIdentity = $googleIdentities[0] ?? null;

        $this->render('profile/index', [
            'pageTitle' => 'My Profile',
            'user' => $user,
            'next' => $next,
            'errors' => is_array($errors) ? $errors : [],
            'passwordErrors' => is_array($passwordErrors) ? $passwordErrors : [],
            'avatarErrors' => is_array($avatarErrors) ? $avatarErrors : [],
            'googleEnabled' => (new GoogleOAuth())->isEnabled(),
            'googleIdentity' => $googleIdentity,
            'hasPassword' => $hasPassword,
            'authSource' => $authSource,
            'isPasswordlessGoogle' => $isPasswordlessGoogle,
            'isRecentAuth' => Session::isRecentAuth(600),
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

        try {
            $result = $this->processPasswordUpdate((int) $user['id'], $_POST, Session::isRecentAuth(600));
            if (!$result['ok']) {
                if (!empty($result['errors'])) {
                    Session::set('_password_errors', $result['errors']);
                }
                flash('error', (string) $result['message']);
                $this->redirect('profile');
            }

            Session::regenerate();
            flash('success', (string) $result['message']);
            $this->redirect('profile');
        } catch (\Throwable $e) {
            log_error('ProfileController::changePassword failed', $e);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('profile');
        }
    }

    /**
     * Testable password change / password-less Google "Set password" handler.
     *
     * @return array{ok: bool, message: string, errors: array, mode: string}
     */
    public function processPasswordUpdate(int $userId, array $post, bool $isRecentAuth, ?PDO $db = null): array
    {
        $pdo = $db ?? Database::getConnection();
        $userModel = new User($pdo);
        $storedHash = $userModel->getPasswordHash($userId);
        $hasPassword = $storedHash !== null && $storedHash !== '';
        $authSource = $userModel->getAuthSource($userId);
        $isPasswordlessGoogle = ($authSource === 'google' && !$hasPassword);

        $newPassword = (string) ($post['new_password'] ?? '');
        $confirmPassword = (string) ($post['new_password_confirm'] ?? '');

        if ($isPasswordlessGoogle) {
            if (!$isRecentAuth) {
                return [
                    'ok' => false,
                    'mode' => 'set_password',
                    'message' => 'For your security, please sign in with Google again before setting a password.',
                    'errors' => ['new_password' => 'Recent Google authentication (within 10 minutes) is required to set a password.'],
                ];
            }

            $validator = new Validator();
            $validator->validate([
                'new_password' => $newPassword,
                'new_password_confirm' => $confirmPassword,
            ], [
                'new_password' => 'required|min:8|max:255',
                'new_password_confirm' => 'required|matches:new_password',
            ]);

            if ($validator->fails()) {
                return [
                    'ok' => false,
                    'mode' => 'set_password',
                    'message' => $validator->firstError() ?: 'Please fix the highlighted errors.',
                    'errors' => $validator->errors(),
                ];
            }

            $userModel->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));
            try {
                (new Notifier($pdo))->notify($userId, 'A password has been added to your TutorConnect account.');
            } catch (\Throwable $e) {
                // Non-fatal
            }

            return [
                'ok' => true,
                'mode' => 'set_password',
                'message' => 'Password set successfully. You can now also log in with email and password.',
                'errors' => [],
            ];
        }

        $currentPassword = (string) ($post['current_password'] ?? '');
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
            return [
                'ok' => false,
                'mode' => 'change_password',
                'message' => $validator->firstError() ?: 'Please fix the highlighted errors.',
                'errors' => $validator->errors(),
            ];
        }

        if (!$hasPassword || !password_verify($currentPassword, (string) $storedHash)) {
            $validator->addError('current_password', 'Current password is incorrect.');
            return [
                'ok' => false,
                'mode' => 'change_password',
                'message' => 'Current password is incorrect.',
                'errors' => $validator->errors(),
            ];
        }

        $userModel->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));

        return [
            'ok' => true,
            'mode' => 'change_password',
            'message' => 'Password changed successfully.',
            'errors' => [],
        ];
    }

    /**
     * POST /api/profile/google/disconnect — Disconnect Google account if user has a password set.
     */
    public function apiGoogleDisconnect(): void
    {
        $user = $this->requireLogin(true);
        $this->requireCsrf(true);

        $result = $this->processDisconnectGoogle((int) $user['id']);
        $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
    }

    /**
     * @return array{ok: bool, status: int, message: string, data: array}
     */
    public function processDisconnectGoogle(int $userId, ?PDO $db = null): array
    {
        $pdo = $db ?? Database::getConnection();
        $userModel = new User($pdo);
        $storedHash = $userModel->getPasswordHash($userId);

        if ($storedHash === null || $storedHash === '') {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please set a password first before disconnecting your Google account.',
                'data' => ['error_code' => 'password_required'],
            ];
        }

        $deleted = (new UserIdentity($pdo))->delete($userId, 'google');
        if (!$deleted) {
            return [
                'ok' => false,
                'status' => 404,
                'message' => 'No connected Google account found.',
                'data' => ['error_code' => 'not_connected'],
            ];
        }

        try {
            (new Notifier($pdo))->notify($userId, 'Your Google account has been disconnected from your TutorConnect profile.');
        } catch (\Throwable $e) {
            // Non-fatal
        }

        try {
            (new AuditLog($pdo))->log($userId, 'google_unlink', 'user', $userId, 'Disconnected Google account from profile');
        } catch (\Throwable $e) {
            // Non-fatal
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Google account disconnected.',
            'data' => [],
        ];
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
