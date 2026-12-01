<?php
/**
 * AuthController: signup, login, and logout.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\LoginThrottle;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectByRole(Session::userRole() ?? 'student');
        }

        $errors = Session::get('_login_errors', []);
        Session::remove('_login_errors');

        $this->render('auth/login', [
            'pageTitle' => 'Log In',
            'errors' => is_array($errors) ? $errors : [],
        ]);
    }

    public function login(): void
    {
        $this->requireCsrf(false);

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        $validator = new Validator();
        $validator->validate([
            'email' => $email,
            'password' => $password,
        ], [
            'email' => 'required|email|max:150',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            Session::set('_login_errors', $validator->errors());
            flash_old(['email' => $email]);
            flash('error', $validator->firstError() ?: 'Please fix the highlighted errors.');
            $this->redirect('login');
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        try {
            $throttle = new LoginThrottle();
            $lockoutMessage = $throttle->getLockoutMessage($email, $ip);
            if ($lockoutMessage !== null) {
                flash_old(['email' => $email]);
                flash('error', $lockoutMessage);
                $this->redirect('login');
            }

            $userModel = new User();
            $user = $userModel->findByEmail($email);

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $throttle->recordFailure($email, $ip);
                flash_old(['email' => $email]);
                flash('error', 'Invalid email or password.');
                $this->redirect('login');
            }

            if (($user['status'] ?? '') !== 'active') {
                flash_old(['email' => $email]);
                flash('error', 'Your account has been suspended. Please contact an administrator.');
                $this->redirect('login');
            }

            $throttle->clear($email, $ip);
            Session::setUser($user);
            flash('success', 'Welcome back, ' . $user['name'] . '!');
            $this->redirectByRole($user['role']);
        } catch (\Throwable $e) {
            log_error('AuthController::login failed', $e);
            flash_old(['email' => $email]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('login');
        }
    }

    public function showSignup(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectByRole(Session::userRole() ?? 'student');
        }

        $errors = Session::get('_form_errors', []);
        Session::remove('_form_errors');

        $this->render('auth/signup', [
            'pageTitle' => 'Sign Up',
            'errors' => is_array($errors) ? $errors : [],
        ]);
    }

    public function showRegister(): void
    {
        $this->redirect('signup');
    }

    public function signup(): void
    {
        $this->requireCsrf(false);

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $role = trim((string) ($_POST['role'] ?? 'student'));
        $isAdultConfirmed = !empty($_POST['is_adult_confirmed']);

        $validator = new Validator();
        $validator->validate([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirm' => $confirm,
            'role' => $role,
        ], [
            'name' => 'required|min:2|max:100',
            'email' => 'required|email|max:150',
            'password' => 'required|min:8|max:255',
            'password_confirm' => 'required|matches:password',
            'role' => 'required|in:student,tutor',
        ]);

        if ($role === 'tutor' && !$isAdultConfirmed) {
            $validator->addError('is_adult_confirmed', 'You must confirm that you are 18 years or older to register as a tutor.');
        }

        if ($validator->fails()) {
            $this->failSignup($validator->errors(), $name, $email, $role);
        }

        try {
            $pdo = Database::getConnection();
            $userModel = new User($pdo);

            if ($userModel->emailExists($email)) {
                $validator->addError('email', 'An account with this email already exists.');
                $this->failSignup($validator->errors(), $name, $email, $role);
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            $userId = $userModel->create($name, $email, $passwordHash, $role);
            if ($role === 'tutor') {
                $tpModel = new TutorProfile($pdo);
                $tpModel->createDefault($userId);
                $tpModel->saveVerificationState($userId, ['is_adult_confirmed' => 1]);
            }
            $pdo->commit();

            flash('success', 'Account created successfully! Please log in.');
            $this->redirect('login');
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('AuthController::signup failed', $e);
            flash_old(['name' => $name, 'email' => $email, 'role' => $role]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('signup');
        }
    }

    public function register(): void
    {
        $this->signup();
    }

    public function logout(): void
    {
        $this->requireCsrf(false);
        Session::logout();
        Session::start();
        Session::regenerate();
        flash('success', 'You have been logged out.');
        $this->redirect('login');
    }

    private function failSignup(array $errors, string $name, string $email, string $role): never
    {
        Session::set('_form_errors', $errors);
        flash_old([
            'name' => $name,
            'email' => $email,
            'role' => in_array($role, ['student', 'tutor'], true) ? $role : 'student',
        ]);
        flash('error', reset($errors) ?: 'Please fix the highlighted errors.');
        $this->redirect('signup');
    }

    private function redirectByRole(string $role): never
    {
        match ($role) {
            'admin' => $this->redirect('admin'),
            'tutor' => $this->redirect('tutor/dashboard'),
            default => $this->redirect('student/dashboard'),
        };
    }
}
