<?php
/**
 * AuthController: signup, login, and logout.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\PasswordReset;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\LoginThrottle;
use App\Services\Mailer;
use App\Services\Notifier;
use App\Services\RateLimiter;

class AuthController extends Controller
{
    private const FORGOT_GENERIC_MESSAGE = 'If that email exists we sent a link. Please check your inbox (links expire in 30 minutes).';
    private const RESET_RATE_MAX = 3;
    private const RESET_RATE_WINDOW = 3600; // 1 hour
    public function showLogin(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectByRole(Session::userRole() ?? 'student');
        }

        $errors = Session::get('_login_errors', []);
        Session::remove('_login_errors');
        $retryGoogle = (bool) Session::get('_auth_retry_google', false);
        Session::remove('_auth_retry_google');
        $googleOnlyNotice = (bool) Session::get('_login_google_only', false);
        Session::remove('_login_google_only');
        $next = $this->sanitizeNextPath((string) ($_GET['next'] ?? ''));

        $this->render('auth/login', [
            'pageTitle' => 'Log In',
            'errors' => is_array($errors) ? $errors : [],
            'next' => $next,
            'retryGoogle' => $retryGoogle,
            'googleOnlyNotice' => $googleOnlyNotice,
            'googleEnabled' => (new \App\Services\GoogleOAuth())->isEnabled(),
        ]);
    }

    public function login(): void
    {
        $this->requireCsrf(false);

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $next = $this->sanitizeNextPath((string) ($_POST['next'] ?? ''));
        $loginFailTarget = $next !== '' ? ('login?next=' . rawurlencode($next)) : 'login';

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
            $this->redirect($loginFailTarget);
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        try {
            $throttle = new LoginThrottle();
            $lockoutMessage = $throttle->getLockoutMessage($email, $ip);
            if ($lockoutMessage !== null) {
                flash_old(['email' => $email]);
                flash('error', $lockoutMessage);
                $this->redirect($loginFailTarget);
            }

            $userModel = new User();
            $user = $userModel->findByEmail($email);

            if ($user && ($user['password_hash'] === null || $user['password_hash'] === '')) {
                if ((new \App\Services\GoogleOAuth())->isEnabled()) {
                    Session::set('_login_google_only', true);
                    flash_old(['email' => $email]);
                    flash('info', 'This account uses Google sign-in. Click "Continue with Google" below to log in.');
                } else {
                    flash_old(['email' => $email]);
                    flash('error', 'Invalid email or password.');
                }
                $this->redirect($loginFailTarget);
            }

            if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                $throttle->recordFailure($email, $ip);
                flash_old(['email' => $email]);
                flash('error', 'Invalid email or password.');
                $this->redirect($loginFailTarget);
            }

            if (($user['status'] ?? '') !== 'active') {
                flash_old(['email' => $email]);
                flash('error', 'Your account has been suspended. Please contact an administrator.');
                $this->redirect($loginFailTarget);
            }

            $throttle->clear($email, $ip);
            Session::setUser($user);
            Session::setSessionVersion($userModel->getSessionVersion((int) $user['id']));
            flash('success', 'Welcome back, ' . $user['name'] . '!');
            if ($next !== '') {
                header('Location: ' . $next);
                exit;
            }
            $this->redirectByRole($user['role']);
        } catch (\Throwable $e) {
            log_error('AuthController::login failed', $e);
            flash_old(['email' => $email]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect($loginFailTarget);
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
            'googleEnabled' => (new \App\Services\GoogleOAuth())->isEnabled(),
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

    /**
     * GET /forgot-password
     */
    public function showForgotPassword(): void
    {
        $errors = Session::get('_forgot_errors', []);
        Session::remove('_forgot_errors');
        $submitted = (bool) Session::get('_forgot_submitted', false);
        Session::remove('_forgot_submitted');

        $this->render('auth/forgot_password', [
            'pageTitle' => 'Forgot Password',
            'errors' => is_array($errors) ? $errors : [],
            'submitted' => $submitted,
            'genericMessage' => self::FORGOT_GENERIC_MESSAGE,
        ]);
    }

    /**
     * POST /forgot-password
     * Always displays the same generic message to prevent user enumeration.
     * Rate-limited to 3 requests/hour per email+IP via RateLimiter.
     */
    public function sendResetLink(): void
    {
        $this->requireCsrf(false);

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $validator = new Validator();
        $validator->validate(
            ['email' => $email],
            ['email' => 'required|email|max:150']
        );

        if ($validator->fails()) {
            Session::set('_forgot_errors', $validator->errors());
            flash_old(['email' => $email]);
            flash('error', $validator->firstError() ?: 'Please enter a valid email address.');
            $this->redirect('forgot-password');
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rateKey = 'pw_reset:' . sha1($email . '|' . $ip);

        try {
            $limiter = new RateLimiter();
            if ($limiter->tooMany($rateKey, self::RESET_RATE_MAX, self::RESET_RATE_WINDOW)) {
                $waitSec = $limiter->remainingSeconds($rateKey, self::RESET_RATE_MAX, self::RESET_RATE_WINDOW);
                $waitMin = max(1, (int) ceil($waitSec / 60));
                flash_old(['email' => $email]);
                flash('error', "Too many password reset requests. Please try again in {$waitMin} " . ($waitMin === 1 ? 'minute' : 'minutes') . '.');
                $this->redirect('forgot-password');
            }

            // Record hit unconditionally so rate limiting cannot be used for email enumeration
            $limiter->hit($rateKey);

            $user = (new User())->findByEmail($email);
            if ($user && ($user['status'] ?? '') === 'active') {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                $resetModel = new PasswordReset();
                $resetModel->create((int) $user['id'], $tokenHash, PasswordReset::TTL_MINUTES);

                $resetUrl = $this->buildAbsoluteUrl('reset-password/' . $rawToken);
                $body = "Hi {$user['name']},\n\n"
                    . "We received a request to reset your " . APP_NAME . " password.\n"
                    . "Use the link below within " . PasswordReset::TTL_MINUTES . " minutes to choose a new password:\n\n"
                    . "{$resetUrl}\n\n"
                    . "If you did not request a password reset, you can safely ignore this email.\n\n"
                    . "— The " . APP_NAME . " Team";

                (new Mailer())->sendTemplate(
                    (string) $user['email'],
                    'Reset your ' . APP_NAME . ' password',
                    'Reset your password',
                    $body,
                    'Reset password',
                    $resetUrl
                );
            }

            Session::set('_forgot_submitted', true);
            flash('success', self::FORGOT_GENERIC_MESSAGE);
            $this->redirect('forgot-password');
        } catch (\Throwable $e) {
            log_error('AuthController::sendResetLink failed', $e);
            flash_old(['email' => $email]);
            flash('error', 'Something went wrong, please try again.');
            $this->redirect('forgot-password');
        }
    }

    /**
     * GET /reset-password/{token}
     */
    public function showResetPassword(string $token): void
    {
        $cleanToken = trim($token);
        $tokenState = $this->inspectResetToken($cleanToken);

        $errors = Session::get('_reset_errors', []);
        Session::remove('_reset_errors');

        $this->render('auth/reset_password', [
            'pageTitle' => 'Reset Password',
            'token' => $cleanToken,
            'tokenState' => $tokenState['state'],
            'tokenMessage' => $tokenState['message'],
            'errors' => is_array($errors) ? $errors : [],
        ]);
    }

    /**
     * POST /reset-password/{token}
     * Validates password with signup rules, updates password, invalidates token & other sessions, notifies user.
     */
    public function resetPassword(string $token): void
    {
        $this->requireCsrf(false);

        $cleanToken = trim($token);
        $tokenState = $this->inspectResetToken($cleanToken);
        if ($tokenState['state'] !== 'valid' || $tokenState['row'] === null) {
            flash('error', $tokenState['message']);
            $this->redirect('reset-password/' . rawurlencode($cleanToken));
        }

        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        $validator = new Validator();
        $validator->validate([
            'password' => $password,
            'password_confirm' => $confirm,
        ], [
            'password' => 'required|min:8|max:255',
            'password_confirm' => 'required|matches:password',
        ]);

        if ($validator->fails()) {
            Session::set('_reset_errors', $validator->errors());
            flash('error', $validator->firstError() ?: 'Please fix the highlighted errors.');
            $this->redirect('reset-password/' . rawurlencode($cleanToken));
        }

        $tokenHash = hash('sha256', $cleanToken);
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        try {
            $pdo = Database::getConnection();
            $resetModel = new PasswordReset($pdo);
            $userModel = new User($pdo);

            $pdo->beginTransaction();

            $validRow = $resetModel->findValidByHash($tokenHash);
            if (!$validRow || !$resetModel->markUsed((int) $validRow['id'])) {
                $pdo->rollBack();
                flash('error', 'This password reset link is no longer valid. Please request a new one.');
                $this->redirect('forgot-password');
            }

            $userId = (int) $validRow['user_id'];
            $user = $userModel->findById($userId);
            if (!$user || ($user['status'] ?? '') !== 'active') {
                $pdo->rollBack();
                flash('error', 'This account is not eligible for password reset.');
                $this->redirect('login');
            }

            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $userModel->updatePassword($userId, $newHash);
            $resetModel->invalidateAllForUser($userId);
            $userModel->bumpSessionVersion($userId);

            $pdo->commit();

            // Clear any login lockouts for this user's email + IP
            try {
                (new LoginThrottle($pdo))->clear((string) $user['email'], $ip);
            } catch (\Throwable $te) {
                // Non-fatal
            }

            // Notify user (in-app notification + confirmation email in mail.log)
            try {
                (new Notifier($pdo))->notify(
                    $userId,
                    'Your password was reset successfully. All other active sessions have been signed out.'
                );
            } catch (\Throwable $ne) {
                log_error('AuthController::resetPassword notification failed', $ne);
            }

            try {
                $confirmBody = "Hi {$user['name']},\n\n"
                    . "Your " . APP_NAME . " password was just changed.\n"
                    . "For your security, any other active sessions have been signed out.\n\n"
                    . "If you did not make this change, please contact support immediately.\n\n"
                    . "— The " . APP_NAME . " Team";
                (new Mailer())->send(
                    (string) $user['email'],
                    'Your ' . APP_NAME . ' password was changed',
                    $confirmBody
                );
            } catch (\Throwable $me) {
                log_error('AuthController::resetPassword confirmation email failed', $me);
            }

            // If this browser is currently signed in as the reset user, invalidate its session cleanly
            if (Session::userId() === $userId) {
                Session::logout();
                Session::start();
            }
            Session::regenerate();

            flash('success', 'Your password has been reset. Please log in with your new password.');
            $this->redirect('login');
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('AuthController::resetPassword failed', $e);
            flash('error', 'Something went wrong while resetting your password. Please try again.');
            $this->redirect('reset-password/' . rawurlencode($cleanToken));
        }
    }

    /**
     * Inspect a raw password reset token and classify its state: valid, invalid, used, or expired.
     *
     * @return array{state: string, message: string, row: ?array<string, mixed>}
     */
    private function inspectResetToken(string $rawToken): array
    {
        if (!ctype_xdigit($rawToken) || strlen($rawToken) !== 64) {
            return [
                'state' => 'invalid',
                'message' => 'This password reset link is invalid. Please request a new reset link.',
                'row' => null,
            ];
        }

        try {
            $row = (new PasswordReset())->findByHash(hash('sha256', $rawToken));
        } catch (\Throwable $e) {
            log_error('AuthController::inspectResetToken failed', $e);
            return [
                'state' => 'invalid',
                'message' => 'Unable to verify this reset link right now. Please request a new one.',
                'row' => null,
            ];
        }

        if ($row === null) {
            return [
                'state' => 'invalid',
                'message' => 'This password reset link is invalid or no longer exists.',
                'row' => null,
            ];
        }

        if (!empty($row['used_at'])) {
            return [
                'state' => 'used',
                'message' => 'This password reset link has already been used. Request a new link if you need to reset your password again.',
                'row' => null,
            ];
        }

        $expiresTs = strtotime((string) ($row['expires_at'] ?? '') . ' UTC');
        if ($expiresTs === false || $expiresTs <= time()) {
            return [
                'state' => 'expired',
                'message' => 'This password reset link has expired. Reset links are valid for 30 minutes.',
                'row' => null,
            ];
        }

        return [
            'state' => 'valid',
            'message' => '',
            'row' => $row,
        ];
    }

    private function buildAbsoluteUrl(string $path): string
    {
        $relative = url($path);
        if (preg_match('#^https?://#i', $relative)) {
            return $relative;
        }
        $scheme = Session::isHttpsRequest() ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return $scheme . '://' . $host . '/' . ltrim($relative, '/');
    }

    /**
     * Allow only local relative return paths starting with a single '/' (no protocol-relative // or CRLF).
     */
    private function sanitizeNextPath(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '' || str_contains($clean, "\r") || str_contains($clean, "\n")) {
            return '';
        }
        if (!str_starts_with($clean, '/') || str_starts_with($clean, '//') || str_starts_with($clean, '/\\')) {
            return '';
        }
        return mb_substr($clean, 0, 500);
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
