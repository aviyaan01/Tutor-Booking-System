<?php
/**
 * AuthController: login, registration, and logout with password_hash/password_verify.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\TutorProfile;
use App\Models\User;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectByRole(Session::userRole() ?? 'student');
        }

        $this->render('auth/login', [
            'pageTitle' => 'Log In',
        ]);
    }

    public function login(): void
    {
        $this->requireCsrf(false);

        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $validator = new Validator();
        $validator->required(['email' => $email, 'password' => $password], ['email' => 'Email', 'password' => 'Password'])
            ->email('email', $email);

        if ($validator->fails()) {
            Session::flash('error', $validator->firstError());
            redirect('login');
        }

        try {
            $userModel = new User();
            $user = $userModel->findByEmail($email);

            if (!$user || !password_verify($password, $user['password_hash'])) {
                Session::flash('error', 'Invalid email or password.');
                redirect('login');
            }

            if ((int) $user['is_active'] !== 1) {
                Session::flash('error', 'Your account has been deactivated. Contact an administrator.');
                redirect('login');
            }

            Session::setUser($user);
            Session::flash('success', 'Welcome back, ' . $user['name'] . '!');
            $this->redirectByRole($user['role']);
        } catch (\Throwable $e) {
            log_error('AuthController::login failed', $e);
            Session::flash('error', 'Something went wrong, please try again.');
            redirect('login');
        }
    }

    public function showRegister(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectByRole(Session::userRole() ?? 'student');
        }

        $this->render('auth/register', [
            'pageTitle' => 'Create Account',
        ]);
    }

    public function register(): void
    {
        $this->requireCsrf(false);

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $role = trim((string) ($_POST['role'] ?? 'student'));

        $validator = new Validator();
        $validator->required([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirm' => $confirm,
            'role' => $role,
        ], [
            'name' => 'Full name',
            'email' => 'Email',
            'password' => 'Password',
            'password_confirm' => 'Password confirmation',
            'role' => 'Account type',
        ])
            ->minLength('name', $name, 2, 'Full name')
            ->maxLength('name', $name, 100, 'Full name')
            ->email('email', $email)
            ->maxLength('email', $email, 150)
            ->minLength('password', $password, 8, 'Password')
            ->inArray('role', $role, ['student', 'tutor'], 'Account type');

        if ($password !== $confirm) {
            $validator->addError('password_confirm', 'Passwords do not match.');
        }

        if ($validator->fails()) {
            Session::flash('error', $validator->firstError());
            redirect('register');
        }

        try {
            $pdo = Database::getConnection();
            $userModel = new User($pdo);

            if ($userModel->findByEmail($email)) {
                Session::flash('error', 'An account with this email already exists.');
                redirect('register');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            $userId = $userModel->create($name, $email, $hash, $role);
            if ($role === 'tutor') {
                (new TutorProfile($pdo))->createDefault($userId);
            }
            $pdo->commit();

            $created = $userModel->findById($userId);
            if ($created) {
                Session::setUser($created);
            }

            if ($role === 'tutor') {
                Session::flash('success', 'Tutor account created! Complete your profile and wait for admin verification.');
                redirect('tutor/dashboard');
            }

            Session::flash('success', 'Account created! Start searching for a tutor.');
            redirect('tutors');
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('AuthController::register failed', $e);
            Session::flash('error', 'Something went wrong, please try again.');
            redirect('register');
        }
    }

    public function logout(): void
    {
        $this->requireCsrf(false);
        Session::logout();
        Session::start();
        Session::flash('success', 'You have been logged out.');
        redirect('login');
    }

    private function redirectByRole(string $role): never
    {
        match ($role) {
            'admin' => redirect('admin'),
            'tutor' => redirect('tutor/dashboard'),
            default => redirect('tutors'),
        };
    }
}
