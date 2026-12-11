<?php
/**
 * Google OAuth 2.0 / OpenID Connect login start, callback, complete-signup, and linking controller.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Exceptions\GoogleOAuthException;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\AuditLog;
use App\Services\GoogleOAuth;
use App\Services\LoginThrottle;
use App\Services\Notifier;
use App\Services\RateLimiter;
use PDO;
use Throwable;

class GoogleAuthController extends Controller
{
    private const PENDING_TTL_SECONDS = 900; // 15 minutes
    private const LINK_INTENT_TTL_SECONDS = 600; // 10 minutes
    private const CALLBACK_RATE_MAX = 10;
    private const CALLBACK_RATE_WINDOW = 60;

    private GoogleOAuth $oauth;
    private ?PDO $db;

    public function __construct(?GoogleOAuth $oauth = null, ?PDO $db = null)
    {
        $this->oauth = $oauth ?? new GoogleOAuth();
        $this->db = $db;
    }

    /**
     * GET /auth/google — Start Google OAuth flow with PKCE + state + nonce.
     */
    public function start(): void
    {
        Session::start();
        $this->abortIfDisabled(false);

        $next = $this->sanitizeNextPath((string) ($_GET['next'] ?? ''));

        try {
            $authUrl = $this->oauth->buildAuthUrl($_SESSION, ['next' => $next]);
        } catch (Throwable $e) {
            $refId = $this->logError('start', 'start_failed', $e->getMessage());
            Session::flash('error', "Could not start Google sign-in. Please try again. (Reference: {$refId})");
            Session::set('_auth_retry_google', true);
            $this->redirect('login');
        }

        header('Location: ' . $authUrl, true, 302);
        exit;
    }

    /**
     * POST /api/profile/google/link-start — Start Google OAuth flow bound to the logged-in user.
     */
    public function apiProfileLinkStart(): void
    {
        $this->abortIfDisabled(true);
        $user = $this->requireLogin(true);
        $this->requireCsrf(true);

        try {
            $authUrl = $this->buildProfileLinkStartData((int) $user['id'], $_SESSION);
            $this->json(true, 'Redirecting to Google...', ['auth_url' => $authUrl], 200);
        } catch (Throwable $e) {
            $refId = $this->logError((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 'profile_link_start_failed', $e->getMessage());
            $this->json(false, "Could not start Google linking. (Reference: {$refId})", ['error_code' => 'start_failed'], 500);
        }
    }

    /**
     * Build Google OAuth URL with a session-bound link intent for an authenticated user.
     */
    public function buildProfileLinkStartData(int $userId, array &$session, ?int $now = null): string
    {
        $currentTime = $now ?? time();
        $session['_google_link_intent'] = [
            'user_id' => $userId,
            'expires_at' => $currentTime + self::LINK_INTENT_TTL_SECONDS,
        ];

        return $this->oauth->buildAuthUrl($session, [
            'intent' => 'link',
            'link_user_id' => $userId,
            'next' => '/profile',
        ], $currentTime);
    }

    /**
     * GET /auth/google/callback — Handle Google OAuth redirect callback.
     */
    public function callback(): void
    {
        Session::start();
        $this->abortIfDisabled(false);
        $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $result = $this->processCallback($_GET, $_SESSION, $clientIp);

        if (!empty($result['login_user']) && is_array($result['login_user'])) {
            Session::setUser($result['login_user']);
            Session::setSessionVersion($result['session_version'] ?? null);
        }

        if (!empty($result['retry_google'])) {
            Session::set('_auth_retry_google', true);
        }

        if (!empty($result['flash_type']) && !empty($result['flash_message'])) {
            Session::flash((string) $result['flash_type'], (string) $result['flash_message']);
        }

        $this->redirect((string) $result['redirect']);
    }

    /**
     * GET /auth/google/complete — Render profile-completion form for first-time Google signups.
     */
    public function showComplete(): void
    {
        Session::start();
        $this->abortIfDisabled(false);

        if (Session::isLoggedIn()) {
            $role = (string) (Session::user()['role'] ?? 'student');
            $this->redirect($this->dashboardPathForRole($role));
        }

        $pending = $this->getValidPendingSignup($_SESSION);
        if ($pending === null) {
            unset($_SESSION['_google_pending_signup']);
            Session::flash('error', 'Your Google sign-up session expired. Please try again.');
            $this->redirect('login');
        }

        $errors = Session::get('_google_complete_errors', []);
        Session::remove('_google_complete_errors');

        $oldRole = old('role', 'student');
        if (!in_array($oldRole, ['student', 'tutor'], true)) {
            $oldRole = 'student';
        }

        $this->render('auth/google_complete', [
            'pageTitle' => 'Complete Google Sign Up',
            'pending' => $pending,
            'errors' => is_array($errors) ? $errors : [],
            'oldName' => old('name', (string) ($pending['name'] ?? '')),
            'oldRole' => $oldRole,
            'oldAdult' => old('is_adult_confirmed', '') === '1',
            'oldTerms' => old('accept_terms', '') === '1',
        ]);
    }

    /**
     * POST /auth/google/complete — Create Google-backed account from valid pending claims.
     */
    public function submitComplete(): void
    {
        Session::start();
        $this->abortIfDisabled(false);
        $this->requireCsrf(false);

        if (Session::isLoggedIn()) {
            $role = (string) (Session::user()['role'] ?? 'student');
            $this->redirect($this->dashboardPathForRole($role));
        }

        $result = $this->processComplete($_POST, $_SESSION);

        if (!empty($result['errors'])) {
            Session::set('_google_complete_errors', $result['errors']);
            flash_old([
                'name' => trim((string) ($_POST['name'] ?? '')),
                'role' => strtolower(trim((string) ($_POST['role'] ?? 'student'))),
                'is_adult_confirmed' => !empty($_POST['is_adult_confirmed']) ? '1' : '',
                'accept_terms' => !empty($_POST['accept_terms']) ? '1' : '',
            ]);
            Session::flash('error', (string) ($result['flash_message'] ?? 'Please fix the highlighted fields.'));
            $this->redirect('auth/google/complete');
        }

        if (!empty($result['login_user']) && is_array($result['login_user'])) {
            Session::setUser($result['login_user']);
            Session::setSessionVersion($result['session_version'] ?? null);
        }

        if (!empty($result['flash_type']) && !empty($result['flash_message'])) {
            Session::flash((string) $result['flash_type'], (string) $result['flash_message']);
        }

        $this->redirect((string) $result['redirect']);
    }

    /**
     * Testable processor for POST /auth/google/complete.
     */
    public function processComplete(array $post, array &$session, ?int $now = null): array
    {
        $currentTime = $now ?? time();
        $pending = $this->getValidPendingSignup($session, $currentTime);
        if ($pending === null) {
            unset($session['_google_pending_signup']);
            return [
                'outcome' => 'expired',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => 'Your Google sign-up session expired. Please try again.',
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $name = trim((string) ($post['name'] ?? $pending['name'] ?? ''));
        $role = strtolower(trim((string) ($post['role'] ?? '')));
        $isAdultConfirmed = !empty($post['is_adult_confirmed']);
        $acceptTerms = !empty($post['accept_terms']);

        $validator = new Validator();
        $validator->validate([
            'name' => $name,
            'role' => $role,
        ], [
            'name' => 'required|min:2|max:100',
            'role' => 'required|in:student,tutor',
        ]);

        if ($role === 'tutor' && !$isAdultConfirmed) {
            $validator->addError('is_adult_confirmed', 'You must confirm that you are 18 years or older to register as a tutor.');
        }

        if (!$acceptTerms) {
            $validator->addError('accept_terms', 'You must agree to the Terms of Service and Privacy Policy.');
        }

        if ($validator->fails()) {
            return [
                'outcome' => 'validation_failed',
                'redirect' => 'auth/google/complete',
                'flash_type' => 'error',
                'flash_message' => $validator->firstError() ?: 'Please fix the highlighted fields.',
                'errors' => $validator->errors(),
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $db = $this->getDb();
        $userModel = new User($db);
        $identityModel = new UserIdentity($db);

        try {
            $db->beginTransaction();

            // Guard against race or replay creating duplicate user/identity
            if ($identityModel->findByProvider('google', (string) $pending['sub']) !== null || $userModel->emailExists((string) $pending['email'])) {
                $db->rollBack();
                unset($session['_google_pending_signup'], $session['_google_last_completed_state'], $session['_google_last_completed_next']);
                return [
                    'outcome' => 'conflict',
                    'redirect' => 'login',
                    'flash_type' => 'error',
                    'flash_message' => 'An account with this email already exists. Please log in.',
                    'errors' => [],
                    'login_user' => null,
                    'session_version' => null,
                ];
            }

            $userId = $userModel->createWithGoogle($name, (string) $pending['email'], $role);
            if ($role === 'tutor') {
                $tpModel = new TutorProfile($db);
                $tpModel->createDefault($userId);
                $tpModel->saveVerificationState($userId, ['is_adult_confirmed' => 1]);
            }
            $identityModel->create($userId, 'google', (string) $pending['sub'], (string) $pending['email']);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $refId = $this->logError((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 'google_complete_failed', $e->getMessage());
            return [
                'outcome' => 'error',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => "Could not create your account. Please try again. (Reference: {$refId})",
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $next = $this->sanitizeNextPath((string) ($pending['next'] ?? ''));
        unset($session['_google_pending_signup'], $session['_google_last_completed_state'], $session['_google_last_completed_next']);

        $user = $userModel->findById($userId);
        $sessionVersion = $userModel->getSessionVersion($userId);

        try {
            (new Notifier($db))->notify(
                $userId,
                "Welcome to TutorConnect, {$name}! Your account is ready."
            );
        } catch (Throwable $e) {
            // Welcome notification failure must not block signup
        }

        try {
            (new AuditLog($db))->log(
                $userId,
                'google_signup',
                'user',
                $userId,
                "Signed up with Google as {$role}"
            );
        } catch (Throwable $e) {
            // Audit log failure must not block signup
        }

        $redirect = $next !== '' ? ltrim($next, '/') : $this->dashboardPathForRole($role);

        return [
            'outcome' => 'created',
            'redirect' => $redirect,
            'flash_type' => 'success',
            'flash_message' => 'Welcome to TutorConnect, ' . ($user['name'] ?? $name) . '!',
            'errors' => [],
            'login_user' => $user,
            'session_version' => $sessionVersion,
        ];
    }

    /**
     * GET /auth/google/link — Confirm password to link Google to an existing local account.
     */
    public function showLink(): void
    {
        Session::start();
        $this->abortIfDisabled(false);

        $pending = $this->getValidPendingLink($_SESSION);
        if ($pending === null) {
            unset($_SESSION['_google_pending_link']);
            Session::flash('error', 'Your Google sign-in session expired. Please try again.');
            $this->redirect('login');
        }

        $db = $this->getDb();
        $userModel = new User($db);
        $targetUser = $userModel->findById((int) $pending['target_user_id']);
        if (!$targetUser) {
            unset($_SESSION['_google_pending_link']);
            Session::flash('error', 'Account not found. Please log in.');
            $this->redirect('login');
        }

        if (($targetUser['status'] ?? '') !== 'active') {
            unset($_SESSION['_google_pending_link']);
            Session::flash('error', 'Your account has been suspended. Please contact an administrator.');
            $this->redirect('login');
        }

        $passwordHash = $userModel->getPasswordHash((int) $targetUser['id']);
        $hasPassword = $passwordHash !== null && $passwordHash !== '';

        $errors = Session::get('_google_link_errors', []);
        Session::remove('_google_link_errors');

        $this->render('auth/google_link', [
            'pageTitle' => 'Connect Google Account',
            'pending' => $pending,
            'hasPassword' => $hasPassword,
            'errors' => is_array($errors) ? $errors : [],
        ]);
    }

    /**
     * POST /auth/google/link — Verify password (with LoginThrottle) and link Google identity.
     */
    public function submitLink(): void
    {
        Session::start();
        $this->abortIfDisabled(false);
        $this->requireCsrf(false);

        $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $result = $this->processLink($_POST, $_SESSION, $clientIp);

        if (!empty($result['errors'])) {
            Session::set('_google_link_errors', $result['errors']);
            Session::flash('error', (string) ($result['flash_message'] ?? 'Could not connect Google account.'));
            $this->redirect('auth/google/link');
        }

        if (!empty($result['login_user']) && is_array($result['login_user'])) {
            Session::setUser($result['login_user']);
            Session::setSessionVersion($result['session_version'] ?? null);
        }

        if (!empty($result['flash_type']) && !empty($result['flash_message'])) {
            Session::flash((string) $result['flash_type'], (string) $result['flash_message']);
        }

        $this->redirect((string) $result['redirect']);
    }

    /**
     * Testable processor for POST /auth/google/link.
     */
    public function processLink(array $post, array &$session, string $clientIp, ?int $now = null): array
    {
        $currentTime = $now ?? time();
        $pending = $this->getValidPendingLink($session, $currentTime);
        if ($pending === null) {
            unset($session['_google_pending_link']);
            return [
                'outcome' => 'expired',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => 'Your Google sign-in session expired. Please try again.',
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $db = $this->getDb();
        $userModel = new User($db);
        $identityModel = new UserIdentity($db);
        $targetUser = $userModel->findById((int) $pending['target_user_id']);

        if (!$targetUser) {
            unset($session['_google_pending_link']);
            return [
                'outcome' => 'missing_user',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => 'Account not found. Please log in.',
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        if (($targetUser['status'] ?? '') !== 'active') {
            unset($session['_google_pending_link']);
            return [
                'outcome' => 'suspended',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => 'Your account has been suspended. Please contact an administrator.',
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $passwordHash = $userModel->getPasswordHash((int) $targetUser['id']);
        if ($passwordHash === null || $passwordHash === '') {
            return [
                'outcome' => 'no_password',
                'redirect' => 'auth/google/link',
                'flash_type' => 'error',
                'flash_message' => 'Use the sign-in method you used before',
                'errors' => ['password' => 'Use the sign-in method you used before'],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $throttle = new LoginThrottle($db);
        $email = (string) $targetUser['email'];

        if ($throttle->isBlocked($email, $clientIp, $currentTime)) {
            $msg = $throttle->getLockoutMessage($email, $clientIp, $currentTime)
                ?? 'Too many failed password attempts. Please try again later.';
            return [
                'outcome' => 'throttled',
                'redirect' => 'auth/google/link',
                'flash_type' => 'error',
                'flash_message' => $msg,
                'errors' => ['password' => $msg],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $password = (string) ($post['password'] ?? '');
        if ($password === '' || !password_verify($password, $passwordHash)) {
            $throttle->recordFailure($email, $clientIp, $currentTime);
            $msg = $throttle->isBlocked($email, $clientIp, $currentTime)
                ? ($throttle->getLockoutMessage($email, $clientIp, $currentTime) ?? 'Too many failed password attempts. Please try again later.')
                : 'Incorrect password. Please try again.';
            return [
                'outcome' => 'wrong_password',
                'redirect' => 'auth/google/link',
                'flash_type' => 'error',
                'flash_message' => $msg,
                'errors' => ['password' => $msg],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        $throttle->clear($email, $clientIp);

        $existingIdentity = $identityModel->findByProvider('google', (string) $pending['sub']);
        if ($existingIdentity !== null && (int) $existingIdentity['user_id'] !== (int) $targetUser['id']) {
            unset($session['_google_pending_link']);
            return [
                'outcome' => 'already_linked_other',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => 'This Google account is already linked to another user.',
                'errors' => [],
                'login_user' => null,
                'session_version' => null,
            ];
        }

        if ($existingIdentity === null) {
            $identityModel->create((int) $targetUser['id'], 'google', (string) $pending['sub'], (string) $pending['email']);
        } else {
            $identityModel->touchLogin((int) $existingIdentity['id']);
        }

        $next = $this->sanitizeNextPath((string) ($pending['next'] ?? ''));
        unset($session['_google_pending_link'], $session['_google_last_completed_state'], $session['_google_last_completed_next']);

        $sessionVersion = $userModel->getSessionVersion((int) $targetUser['id']);

        try {
            (new Notifier($db))->notify(
                (int) $targetUser['id'],
                'Your Google account has been connected to your TutorConnect profile.'
            );
        } catch (Throwable $e) {
            // Non-fatal
        }

        try {
            (new AuditLog($db))->log(
                (int) $targetUser['id'],
                'google_link',
                'user',
                (int) $targetUser['id'],
                'Linked Google account via password confirmation'
            );
        } catch (Throwable $e) {
            // Non-fatal
        }

        $redirect = $next !== '' ? ltrim($next, '/') : $this->dashboardPathForRole((string) $targetUser['role']);

        return [
            'outcome' => 'linked',
            'redirect' => $redirect,
            'flash_type' => 'success',
            'flash_message' => 'Google account connected! Welcome back, ' . $targetUser['name'] . '.',
            'errors' => [],
            'login_user' => $targetUser,
            'session_version' => $sessionVersion,
        ];
    }

    /**
     * Pure-ish callback processor returning the outcome & session mutations for testability.
     *
     * @return array{
     *   outcome: string,
     *   redirect: string,
     *   flash_type: ?string,
     *   flash_message: ?string,
     *   retry_google: bool,
     *   login_user: ?array,
     *   session_version: ?int,
     *   ref_id: ?string
     * }
     */
    public function processCallback(array $query, array &$session, string $clientIp, ?int $now = null): array
    {
        $currentTime = $now ?? time();

        // Idempotent against browser back/refresh after login has already completed.
        if (!empty($session['user']['id']) && empty($session['_google_oauth'])) {
            $incomingState = (string) ($query['state'] ?? '');
            $lastCompletedHash = (string) ($session['_google_last_completed_state'] ?? '');
            if (
                $incomingState === ''
                || ($lastCompletedHash !== '' && hash_equals($lastCompletedHash, hash('sha256', $incomingState)))
            ) {
                $role = (string) ($session['user']['role'] ?? 'student');
                $savedNext = $this->sanitizeNextPath((string) ($session['_google_last_completed_next'] ?? ''));
                return [
                    'outcome' => 'idempotent_refresh',
                    'redirect' => $savedNext !== '' ? ltrim($savedNext, '/') : $this->dashboardPathForRole($role),
                    'flash_type' => null,
                    'flash_message' => null,
                    'retry_google' => false,
                    'login_user' => null,
                    'session_version' => null,
                    'ref_id' => null,
                ];
            }
        }

        // Also idempotent if user hits back/refresh on pending signup or pending link right after callback.
        if (empty($session['_google_oauth']) && !empty($query['state'])) {
            $incomingHash = hash('sha256', (string) $query['state']);
            $lastCompletedHash = (string) ($session['_google_last_completed_state'] ?? '');
            if ($lastCompletedHash !== '' && hash_equals($lastCompletedHash, $incomingHash)) {
                if (!empty($session['_google_pending_signup']) && (int) ($session['_google_pending_signup']['expires_at'] ?? 0) > $currentTime) {
                    return [
                        'outcome' => 'idempotent_pending_signup',
                        'redirect' => 'auth/google/complete',
                        'flash_type' => null,
                        'flash_message' => null,
                        'retry_google' => false,
                        'login_user' => null,
                        'session_version' => null,
                        'ref_id' => null,
                    ];
                }
                if (!empty($session['_google_pending_link']) && (int) ($session['_google_pending_link']['expires_at'] ?? 0) > $currentTime) {
                    return [
                        'outcome' => 'idempotent_pending_link',
                        'redirect' => 'auth/google/link',
                        'flash_type' => 'info',
                        'flash_message' => 'An account with this email already exists. Log in to connect Google.',
                        'retry_google' => false,
                        'login_user' => null,
                        'session_version' => null,
                        'ref_id' => null,
                    ];
                }
            }
        }

        try {
            $db = $this->getDb();
            $limiter = new RateLimiter($db);
            $rateKey = 'google:cb:ip:' . $clientIp;
            if ($limiter->tooMany($rateKey, self::CALLBACK_RATE_MAX, self::CALLBACK_RATE_WINDOW, $currentTime)) {
                return [
                    'outcome' => 'rate_limited',
                    'redirect' => 'login',
                    'flash_type' => 'error',
                    'flash_message' => 'Too many Google sign-in attempts. Please wait a minute and try again.',
                    'retry_google' => true,
                    'login_user' => null,
                    'session_version' => null,
                    'ref_id' => null,
                ];
            }
            $limiter->hit($rateKey, $currentTime);

            $claims = $this->oauth->handleCallback($query, $session, $currentTime);
            $extra = is_array($claims['extra'] ?? null) ? $claims['extra'] : [];
            $next = $this->sanitizeNextPath((string) ($extra['next'] ?? ''));

            if (!empty($query['state'])) {
                $session['_google_last_completed_state'] = hash('sha256', (string) $query['state']);
                $session['_google_last_completed_next'] = $next;
            }

            $identityModel = new UserIdentity($db);
            $userModel = new User($db);

            // Profile-initiated link intent for an already logged-in user
            if (($extra['intent'] ?? '') === 'link') {
                return $this->handleProfileLinkIntent($claims, $extra, $session, $identityModel, $db, $currentTime);
            }

            $identity = $identityModel->findByProvider('google', (string) $claims['sub']);

            // Outcome a: Identity already linked
            if ($identity !== null) {
                $user = $userModel->findById((int) $identity['user_id']);
                if (!$user) {
                    $refId = $this->logError($clientIp, 'missing_user', 'Linked user record not found');
                    return [
                        'outcome' => 'error',
                        'redirect' => 'login',
                        'flash_type' => 'error',
                        'flash_message' => "Unable to sign in with Google. Please try again. (Reference: {$refId})",
                        'retry_google' => true,
                        'login_user' => null,
                        'session_version' => null,
                        'ref_id' => $refId,
                    ];
                }

                if (($user['status'] ?? '') !== 'active') {
                    return [
                        'outcome' => 'suspended',
                        'redirect' => 'login',
                        'flash_type' => 'error',
                        'flash_message' => 'Your account has been suspended. Please contact an administrator.',
                        'retry_google' => false,
                        'login_user' => null,
                        'session_version' => null,
                        'ref_id' => null,
                    ];
                }

                $identityModel->touchLogin((int) $identity['id']);

                try {
                    (new AuditLog($db))->log(
                        (int) $user['id'],
                        'google_login',
                        'user',
                        (int) $user['id'],
                        'Signed in with Google'
                    );
                } catch (Throwable $e) {
                    // Audit log failure must not block login.
                }

                $sessionVersion = $userModel->getSessionVersion((int) $user['id']);
                $redirect = $next !== '' ? ltrim($next, '/') : $this->dashboardPathForRole((string) $user['role']);

                return [
                    'outcome' => 'login',
                    'redirect' => $redirect,
                    'flash_type' => null,
                    'flash_message' => null,
                    'retry_google' => false,
                    'login_user' => $user,
                    'session_version' => $sessionVersion,
                    'ref_id' => null,
                ];
            }

            // No identity yet: check if local account with that email exists
            $existingUser = $userModel->findByEmail((string) $claims['email']);
            if ($existingUser !== null) {
                if (($existingUser['status'] ?? '') !== 'active') {
                    return [
                        'outcome' => 'suspended',
                        'redirect' => 'login',
                        'flash_type' => 'error',
                        'flash_message' => 'Your account has been suspended. Please contact an administrator.',
                        'retry_google' => false,
                        'login_user' => null,
                        'session_version' => null,
                        'ref_id' => null,
                    ];
                }

                // Outcome c: Local account exists -> redirect to /auth/google/link
                unset($session['_google_pending_signup']);
                $session['_google_pending_link'] = [
                    'sub' => (string) $claims['sub'],
                    'email' => (string) $claims['email'],
                    'name' => (string) ($claims['name'] ?? ''),
                    'target_user_id' => (int) $existingUser['id'],
                    'next' => $next,
                    'expires_at' => $currentTime + self::PENDING_TTL_SECONDS,
                ];

                return [
                    'outcome' => 'pending_link',
                    'redirect' => 'auth/google/link',
                    'flash_type' => 'info',
                    'flash_message' => 'An account with this email already exists. Log in to connect Google.',
                    'retry_google' => false,
                    'login_user' => null,
                    'session_version' => null,
                    'ref_id' => null,
                ];
            }

            // Outcome b: No identity, no local account -> store verified claims for 15 minutes -> /auth/google/complete
            unset($session['_google_pending_link']);
            $session['_google_pending_signup'] = [
                'sub' => (string) $claims['sub'],
                'email' => (string) $claims['email'],
                'name' => (string) ($claims['name'] ?? ''),
                'next' => $next,
                'expires_at' => $currentTime + self::PENDING_TTL_SECONDS,
            ];

            return [
                'outcome' => 'pending_signup',
                'redirect' => 'auth/google/complete',
                'flash_type' => null,
                'flash_message' => null,
                'retry_google' => false,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => null,
            ];
        } catch (GoogleOAuthException $e) {
            // Outcome d: User cancelled
            if ($e->getErrorCode() === 'access_denied') {
                return [
                    'outcome' => 'cancelled',
                    'redirect' => !empty($session['user']['id']) && !empty($session['_google_link_intent']) ? 'profile' : 'login',
                    'flash_type' => 'info',
                    'flash_message' => 'Google sign-in was cancelled',
                    'retry_google' => false,
                    'login_user' => null,
                    'session_version' => null,
                    'ref_id' => null,
                ];
            }

            // Outcome e: Any other OAuth error
            $refId = $this->logError($clientIp, $e->getErrorCode(), $e->getMessage());
            $friendly = $this->friendlyMessageForCode($e->getErrorCode());

            return [
                'outcome' => 'error',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => "{$friendly} (Reference: {$refId})",
                'retry_google' => true,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => $refId,
            ];
        } catch (Throwable $e) {
            $refId = $this->logError($clientIp, 'unexpected_error', $e->getMessage());
            return [
                'outcome' => 'error',
                'redirect' => 'login',
                'flash_type' => 'error',
                'flash_message' => "Something went wrong during Google sign-in. Please try again. (Reference: {$refId})",
                'retry_google' => true,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => $refId,
            ];
        }
    }

    private function handleProfileLinkIntent(
        array $claims,
        array $extra,
        array &$session,
        UserIdentity $identityModel,
        PDO $db,
        int $currentTime
    ): array {
        $intentData = $session['_google_link_intent'] ?? null;
        unset($session['_google_link_intent']);

        $sessionUserId = (int) ($session['user']['id'] ?? 0);
        $stateUserId = (int) ($extra['link_user_id'] ?? 0);
        $intentUserId = (int) ($intentData['user_id'] ?? 0);
        $intentExpires = (int) ($intentData['expires_at'] ?? 0);

        if (
            $sessionUserId <= 0
            || $stateUserId !== $sessionUserId
            || $intentUserId !== $sessionUserId
            || $intentExpires <= $currentTime
        ) {
            return [
                'outcome' => 'profile_link_invalid',
                'redirect' => $sessionUserId > 0 ? 'profile' : 'login',
                'flash_type' => 'error',
                'flash_message' => 'Could not verify your Google link request. Please try again.',
                'retry_google' => false,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => null,
            ];
        }

        $existingIdentity = $identityModel->findByProvider('google', (string) $claims['sub']);
        if ($existingIdentity !== null && (int) $existingIdentity['user_id'] !== $sessionUserId) {
            return [
                'outcome' => 'profile_link_conflict',
                'redirect' => 'profile',
                'flash_type' => 'error',
                'flash_message' => 'This Google account is already linked to a different TutorConnect account.',
                'retry_google' => false,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => null,
            ];
        }

        if ($existingIdentity !== null) {
            $identityModel->touchLogin((int) $existingIdentity['id']);
            return [
                'outcome' => 'profile_link_already',
                'redirect' => 'profile',
                'flash_type' => 'info',
                'flash_message' => 'This Google account is already connected to your profile.',
                'retry_google' => false,
                'login_user' => null,
                'session_version' => null,
                'ref_id' => null,
            ];
        }

        $identityModel->create($sessionUserId, 'google', (string) $claims['sub'], (string) $claims['email']);

        try {
            (new Notifier($db))->notify(
                $sessionUserId,
                'Your Google account has been connected to your TutorConnect profile.'
            );
        } catch (Throwable $e) {
            // Non-fatal
        }

        try {
            (new AuditLog($db))->log(
                $sessionUserId,
                'google_link',
                'user',
                $sessionUserId,
                'Linked Google account from profile'
            );
        } catch (Throwable $e) {
            // Non-fatal
        }

        return [
            'outcome' => 'profile_linked',
            'redirect' => 'profile',
            'flash_type' => 'success',
            'flash_message' => 'Google account connected to your profile.',
            'retry_google' => false,
            'login_user' => null,
            'session_version' => null,
            'ref_id' => null,
        ];
    }

    private function getValidPendingSignup(array $session, ?int $now = null): ?array
    {
        $pending = $session['_google_pending_signup'] ?? null;
        if (!is_array($pending)) {
            return null;
        }
        $currentTime = $now ?? time();
        if (empty($pending['sub']) || empty($pending['email']) || (int) ($pending['expires_at'] ?? 0) <= $currentTime) {
            return null;
        }
        return $pending;
    }

    private function getValidPendingLink(array $session, ?int $now = null): ?array
    {
        $pending = $session['_google_pending_link'] ?? null;
        if (!is_array($pending)) {
            return null;
        }
        $currentTime = $now ?? time();
        if (
            empty($pending['sub'])
            || empty($pending['email'])
            || empty($pending['target_user_id'])
            || (int) ($pending['expires_at'] ?? 0) <= $currentTime
        ) {
            return null;
        }
        return $pending;
    }

    public function sanitizeNextPath(string $next): string
    {
        $next = trim($next);
        if ($next === '' || $next[0] !== '/') {
            return '';
        }
        if (str_starts_with($next, '//') || str_contains($next, "\r") || str_contains($next, "\n")) {
            return '';
        }
        return $next;
    }

    private function dashboardPathForRole(string $role): string
    {
        return match ($role) {
            'admin' => 'admin/dashboard',
            'tutor' => 'tutor/dashboard',
            default => 'student/dashboard',
        };
    }

    private function friendlyMessageForCode(string $code): string
    {
        return match ($code) {
            'state_expired' => 'Your Google sign-in session expired. Please try again.',
            'state_invalid' => 'Google sign-in could not be verified. Please try again.',
            'email_unverified' => 'Your Google account email is not verified.',
            'not_configured' => 'Google sign-in is currently unavailable.',
            'timeout', 'ssl_error', 'token_exchange_failed' => 'Could not reach Google to complete sign-in. Please try again.',
            default => 'Could not complete Google sign-in. Please try again.',
        };
    }

    private function logError(string $clientIp, string $code, string $message): string
    {
        $refId = bin2hex(random_bytes(4));
        $logDir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $logFile = $logDir . '/app.log';
        $safeMsg = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $message) ?? '';
        $line = sprintf(
            "[%s] [GoogleAuth] ref=%s code=%s ip=%s msg=%s\n",
            gmdate('c'),
            $refId,
            $code,
            $clientIp,
            substr($safeMsg, 0, 300)
        );
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        return $refId;
    }

    private function getDb(): PDO
    {
        if ($this->db === null) {
            $this->db = Database::getConnection();
        }
        return $this->db;
    }

    private function abortIfDisabled(bool $isJson = false): void
    {
        if ($this->oauth->isEnabled()) {
            return;
        }
        if ($isJson) {
            $this->json(false, 'Not found.', ['error_code' => 'not_found'], 404);
        }
        http_response_code(404);
        $this->render('errors/404', ['pageTitle' => 'Page Not Found']);
        exit;
    }
}
