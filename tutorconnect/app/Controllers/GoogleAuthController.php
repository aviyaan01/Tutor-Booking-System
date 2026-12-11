<?php
/**
 * Google OAuth 2.0 / OpenID Connect login start and callback controller.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Exceptions\GoogleOAuthException;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\AuditLog;
use App\Services\GoogleOAuth;
use App\Services\RateLimiter;
use PDO;
use Throwable;

class GoogleAuthController extends Controller
{
    private const PENDING_TTL_SECONDS = 900; // 15 minutes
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

        if (!$this->oauth->isEnabled()) {
            Session::flash('info', 'Google sign-in is currently unavailable.');
            $this->redirect('login');
        }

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
     * GET /auth/google/callback — Handle Google OAuth redirect callback.
     */
    public function callback(): void
    {
        Session::start();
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
            $next = $this->sanitizeNextPath((string) ($claims['extra']['next'] ?? ''));

            if (!empty($query['state'])) {
                $session['_google_last_completed_state'] = hash('sha256', (string) $query['state']);
                $session['_google_last_completed_next'] = $next;
            }

            $identityModel = new UserIdentity($db);
            $userModel = new User($db);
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
                    'redirect' => 'login',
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
}
