<?php
/**
 * CLI test suite for Google OAuth login & callback flow (GoogleAuthController).
 * Uses an injectable transport stub on GoogleOAuth; never calls real Google.
 *
 * Run: php tutorconnect/tests/google_flow_test.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $file = dirname(__DIR__) . '/app/' . $rel;
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Controllers\GoogleAuthController;
use App\Core\Database;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\GoogleOAuth;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function makeFakeIdToken(array $claims): string
{
    $b64 = static fn(array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
    return $b64(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $b64($claims) . '.fakesig';
}

$db = Database::getConnection();
$testIp = '198.51.100.77';
$now = time();
$suffix = bin2hex(random_bytes(4));
$linkedEmail = "gflow_linked_{$suffix}@example.test";
$localEmail = "gflow_local_{$suffix}@example.test";
$newEmail = "gflow_new_{$suffix}@example.test";
$linkedSub = "sub_linked_{$suffix}";
$localSub = "sub_local_{$suffix}";
$newSub = "sub_new_{$suffix}";

$createdUserIds = [];

$makeOAuth = static function (array $claimsOverride = [], ?callable $transportOverride = null): GoogleOAuth {
    $transport = $transportOverride ?? static function (string $url, array $postFields, int $timeout) use ($claimsOverride): array {
        return [
            'status' => 200,
            'body' => json_encode([
                'access_token' => 'ya29.fake-access-token',
                'id_token' => makeFakeIdToken($claimsOverride),
                'token_type' => 'Bearer',
            ]),
            'error' => '',
            'errno' => 0,
        ];
    };

    return new GoogleOAuth([
        'enabled' => true,
        'client_id' => 'test-client-id.apps.googleusercontent.com',
        'client_secret' => 'super-secret-do-not-log',
        'redirect_uri' => 'http://localhost:8000/auth/google/callback',
        'timeout' => 5,
    ], $transport);
};

try {
    $db->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute(['google:cb:ip:' . $testIp]);

    $userModel = new User($db);
    $identityModel = new UserIdentity($db);

    $linkedUserId = $userModel->create('Linked Student', $linkedEmail, password_hash('Pass1234!', PASSWORD_DEFAULT), 'student');
    $createdUserIds[] = $linkedUserId;
    $identityId = $identityModel->create($linkedUserId, 'google', $linkedSub, $linkedEmail);

    $localUserId = $userModel->create('Local Student', $localEmail, password_hash('Pass1234!', PASSWORD_DEFAULT), 'student');
    $createdUserIds[] = $localUserId;

    // 1. sanitizeNextPath checks
    $ctrlBase = new GoogleAuthController($makeOAuth(), $db);
    assertTrue($ctrlBase->sanitizeNextPath('/tutors/12') === '/tutors/12', 'sanitizeNextPath accepts relative path');
    assertTrue($ctrlBase->sanitizeNextPath('//evil.com/phish') === '', 'sanitizeNextPath rejects protocol-relative //');
    assertTrue($ctrlBase->sanitizeNextPath('https://evil.com') === '', 'sanitizeNextPath rejects absolute URL');
    assertTrue($ctrlBase->sanitizeNextPath("/ok\r\nLocation: /bad") === '', 'sanitizeNextPath rejects CRLF');

    // 2. Outcome a: already linked active user -> login + touchLogin + audit log + relative next
    $session = [];
    $oauthA = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'sub' => $linkedSub,
        'email' => $linkedEmail,
        'email_verified' => true,
        'name' => 'Linked Student',
    ]);
    $authUrl = $oauthA->buildAuthUrl($session, ['next' => '/tutors/5'], $now);
    parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $qParams);
    // Inject matching nonce into transport claims
    $nonce = $session['_google_oauth']['nonce'];
    $oauthA = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $nonce,
        'sub' => $linkedSub,
        'email' => $linkedEmail,
        'email_verified' => true,
        'name' => 'Linked Student',
    ]);
    $ctrlA = new GoogleAuthController($oauthA, $db);
    $resA = $ctrlA->processCallback(['state' => $qParams['state'], 'code' => 'code-a'], $session, $testIp, $now);
    assertTrue($resA['outcome'] === 'login', 'Outcome a: linked user logs in');
    assertTrue((int) ($resA['login_user']['id'] ?? 0) === $linkedUserId, 'Outcome a: login_user matches linked user');
    assertTrue($resA['redirect'] === 'tutors/5', 'Outcome a: redirects to sanitized relative next');

    $touched = $identityModel->findByProvider('google', $linkedSub);
    assertTrue(!empty($touched['last_login_at']), 'Outcome a: touchLogin sets last_login_at');

    $auditStmt = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE admin_id = ? AND action = 'google_login'");
    $auditStmt->execute([$linkedUserId]);
    assertTrue((int) $auditStmt->fetchColumn() >= 1, 'Outcome a: audit_logs records google_login');

    // 2b. Idempotent browser back/refresh after login
    $session['user'] = $resA['login_user'];
    $resRefresh = $ctrlA->processCallback(['state' => $qParams['state'], 'code' => 'code-a'], $session, $testIp, $now + 1);
    assertTrue($resRefresh['outcome'] === 'idempotent_refresh', 'Idempotent refresh after login does not fail');

    // 3. Outcome a suspended user -> blocked
    $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$linkedUserId]);
    $sessionSusp = [];
    $authUrlSusp = $oauthA->buildAuthUrl($sessionSusp, [], $now);
    parse_str((string) parse_url($authUrlSusp, PHP_URL_QUERY), $qSusp);
    $oauthSusp = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $sessionSusp['_google_oauth']['nonce'],
        'sub' => $linkedSub,
        'email' => $linkedEmail,
        'email_verified' => true,
        'name' => 'Linked Student',
    ]);
    $resSusp = (new GoogleAuthController($oauthSusp, $db))->processCallback(['state' => $qSusp['state'], 'code' => 'code-s'], $sessionSusp, $testIp, $now);
    assertTrue($resSusp['outcome'] === 'suspended' && $resSusp['login_user'] === null, 'Suspended linked user is blocked');
    $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$linkedUserId]);

    // 4. Outcome b: no identity, no local account -> pending_signup in session, no user created
    $sessionB = [];
    $authUrlB = $oauthA->buildAuthUrl($sessionB, [], $now);
    parse_str((string) parse_url($authUrlB, PHP_URL_QUERY), $qB);
    $oauthB = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $sessionB['_google_oauth']['nonce'],
        'sub' => $newSub,
        'email' => $newEmail,
        'email_verified' => true,
        'name' => 'New Google User',
    ]);
    $resB = (new GoogleAuthController($oauthB, $db))->processCallback(['state' => $qB['state'], 'code' => 'code-b'], $sessionB, $testIp, $now);
    assertTrue($resB['outcome'] === 'pending_signup' && $resB['redirect'] === 'auth/google/complete', 'Outcome b: redirects to /auth/google/complete');
    assertTrue(($sessionB['_google_pending_signup']['sub'] ?? '') === $newSub, 'Outcome b: stores verified claims in session');
    assertTrue((($sessionB['_google_pending_signup']['expires_at'] ?? 0) - $now) === 900, 'Outcome b: 15-minute TTL');
    assertTrue($userModel->findByEmail($newEmail) === null, 'Outcome b: does NOT create user yet');

    // Idempotent refresh on pending_signup
    $resBRefresh = (new GoogleAuthController($oauthB, $db))->processCallback(['state' => $qB['state'], 'code' => 'code-b'], $sessionB, $testIp, $now + 2);
    assertTrue($resBRefresh['outcome'] === 'idempotent_pending_signup', 'Idempotent refresh on pending_signup redirects cleanly');

    // 5. Outcome c: no identity, local account exists -> pending_link
    $sessionC = [];
    $authUrlC = $oauthA->buildAuthUrl($sessionC, [], $now);
    parse_str((string) parse_url($authUrlC, PHP_URL_QUERY), $qC);
    $oauthC = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $sessionC['_google_oauth']['nonce'],
        'sub' => $localSub,
        'email' => $localEmail,
        'email_verified' => true,
        'name' => 'Local Student',
    ]);
    $resC = (new GoogleAuthController($oauthC, $db))->processCallback(['state' => $qC['state'], 'code' => 'code-c'], $sessionC, $testIp, $now);
    assertTrue($resC['outcome'] === 'pending_link' && $resC['redirect'] === 'auth/google/link', 'Outcome c: redirects to /auth/google/link');
    assertTrue(str_contains((string) $resC['flash_message'], 'An account with this email already exists'), 'Outcome c: shows existing-account link message');
    assertTrue((int) ($sessionC['_google_pending_link']['target_user_id'] ?? 0) === $localUserId, 'Outcome c: stores target_user_id in session');

    // 6. Outcome d: access_denied -> neutral message, no retry box
    $sessionD = [];
    $authUrlD = $oauthA->buildAuthUrl($sessionD, [], $now);
    parse_str((string) parse_url($authUrlD, PHP_URL_QUERY), $qD);
    $resD = (new GoogleAuthController($oauthA, $db))->processCallback(['state' => $qD['state'], 'error' => 'access_denied'], $sessionD, $testIp, $now);
    assertTrue($resD['outcome'] === 'cancelled' && $resD['redirect'] === 'login', 'Outcome d: access_denied returns to login');
    assertTrue($resD['flash_message'] === 'Google sign-in was cancelled' && $resD['retry_google'] === false, 'Outcome d: neutral cancelled message');

    // 7. Outcome e: error -> friendly message + retry_google + ref logged to app.log without secrets
    $logFile = (defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__) . '/storage') . '/logs/app.log';
    $beforeSize = is_file($logFile) ? filesize($logFile) : 0;
    $sessionE = [];
    $authUrlE = $oauthA->buildAuthUrl($sessionE, [], $now);
    parse_str((string) parse_url($authUrlE, PHP_URL_QUERY), $qE);
    $oauthErr = $makeOAuth([], static fn(): array => ['status' => 500, 'body' => 'bad', 'error' => '', 'errno' => 0]);
    $resE = (new GoogleAuthController($oauthErr, $db))->processCallback(['state' => $qE['state'], 'code' => 'secret-auth-code-xyz'], $sessionE, $testIp, $now);
    assertTrue($resE['outcome'] === 'error' && $resE['retry_google'] === true && !empty($resE['ref_id']), 'Outcome e: error returns retry_google and ref_id');
    $logChunk = is_file($logFile) ? (string) file_get_contents($logFile, false, null, (int) $beforeSize) : '';
    assertTrue(str_contains($logChunk, 'ref=' . $resE['ref_id']), 'Outcome e: app.log records reference id');
    assertTrue(!str_contains($logChunk, 'super-secret-do-not-log') && !str_contains($logChunk, 'secret-auth-code-xyz'), 'Outcome e: app.log never logs secret or auth code');

    // 8. Rate limit: 10/min per IP (we already did 6 hits above; hit 4 more to reach 10, then 11th must be rate_limited)
    for ($i = 0; $i < 4; $i++) {
        $s = [];
        $ctrlBase->processCallback(['error' => 'access_denied'], $s, $testIp, $now);
    }
    $sLimit = [];
    $resLimit = $ctrlBase->processCallback(['error' => 'access_denied'], $sLimit, $testIp, $now);
    assertTrue($resLimit['outcome'] === 'rate_limited' && $resLimit['redirect'] === 'login', 'Rate limit blocks >10 callbacks/min per IP');
} finally {
    $db->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute(['google:cb:ip:' . $testIp]);
    foreach ($createdUserIds as $uid) {
        $db->prepare('DELETE FROM audit_logs WHERE admin_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM user_identities WHERE user_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
