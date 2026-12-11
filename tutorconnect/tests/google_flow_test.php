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

    // Clear rate limits for remaining flow tests
    $db->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute(['google:cb:ip:' . $testIp]);

    // 9. Complete signup: expired pending claims rejected and deleted
    $sCompExp = [
        '_google_pending_signup' => [
            'sub' => 'sub_exp_' . $suffix,
            'email' => "gflow_exp_{$suffix}@example.test",
            'name' => 'Expired User',
            'next' => '',
            'expires_at' => $now - 1,
        ],
    ];
    $resCompExp = $ctrlBase->processComplete(['name' => 'Expired User', 'role' => 'student', 'accept_terms' => '1'], $sCompExp, $now);
    assertTrue($resCompExp['outcome'] === 'expired' && !isset($sCompExp['_google_pending_signup']), 'Complete signup rejects expired claims and deletes them');

    // 10. Complete signup: validation blocks admin role, missing terms, and tutor without 18+
    $sCompVal = [
        '_google_pending_signup' => [
            'sub' => $newSub,
            'email' => $newEmail,
            'name' => 'New Google User',
            'next' => '',
            'expires_at' => $now + 900,
        ],
    ];
    $resAdminRole = $ctrlBase->processComplete(['name' => 'New Google User', 'role' => 'admin', 'accept_terms' => '1'], $sCompVal, $now);
    assertTrue($resAdminRole['outcome'] === 'validation_failed' && isset($resAdminRole['errors']['role']), 'Complete signup blocks admin role');

    $resTutorNo18 = $ctrlBase->processComplete(['name' => 'New Google User', 'role' => 'tutor', 'accept_terms' => '1'], $sCompVal, $now);
    assertTrue($resTutorNo18['outcome'] === 'validation_failed' && isset($resTutorNo18['errors']['is_adult_confirmed']), 'Complete signup requires 18+ for tutor');

    $resNoTerms = $ctrlBase->processComplete(['name' => 'New Google User', 'role' => 'student'], $sCompVal, $now);
    assertTrue($resNoTerms['outcome'] === 'validation_failed' && isset($resNoTerms['errors']['accept_terms']), 'Complete signup requires Terms/Privacy checkbox');

    // 11. Complete signup: valid student creation (password_hash NULL, auth_source google, email_verified_at set, welcome notification, audit)
    $resCompOk = $ctrlBase->processComplete([
        'name' => 'New Google Student',
        'role' => 'student',
        'accept_terms' => '1',
    ], $sCompVal, $now);
    assertTrue($resCompOk['outcome'] === 'created' && $resCompOk['redirect'] === 'student/dashboard', 'Complete signup creates student and redirects to student/dashboard');
    assertTrue(!isset($sCompVal['_google_pending_signup']), 'Complete signup deletes pending claims after use');
    $newUid = (int) ($resCompOk['login_user']['id'] ?? 0);
    $createdUserIds[] = $newUid;
    $rowStmt = $db->prepare('SELECT password_hash, auth_source, email_verified_at, role FROM users WHERE id = ?');
    $rowStmt->execute([$newUid]);
    $uRow = $rowStmt->fetch();
    assertTrue($uRow && $uRow['password_hash'] === null && $uRow['auth_source'] === 'google' && !empty($uRow['email_verified_at']), 'Google user has NULL password_hash, auth_source=google, email_verified_at set');
    assertTrue($identityModel->findByProvider('google', $newSub) !== null, 'Complete signup creates user_identities row');

    $notifStmt = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ?');
    $notifStmt->execute([$newUid]);
    assertTrue((int) $notifStmt->fetchColumn() >= 1, 'Complete signup sends welcome notification');

    // 12. Complete signup: valid tutor creation sets tutor_profiles.is_adult_confirmed=1 and does NOT auto-verify
    $tutorEmail = "gflow_tutor_{$suffix}@example.test";
    $tutorSub = "sub_tutor_{$suffix}";
    $sCompTut = [
        '_google_pending_signup' => [
            'sub' => $tutorSub,
            'email' => $tutorEmail,
            'name' => 'New Google Tutor',
            'next' => '',
            'expires_at' => $now + 900,
        ],
    ];
    $resCompTut = $ctrlBase->processComplete([
        'name' => 'New Google Tutor',
        'role' => 'tutor',
        'is_adult_confirmed' => '1',
        'accept_terms' => '1',
    ], $sCompTut, $now);
    assertTrue($resCompTut['outcome'] === 'created' && $resCompTut['redirect'] === 'tutor/dashboard', 'Complete signup creates tutor and redirects to tutor/dashboard');
    $newTutId = (int) ($resCompTut['login_user']['id'] ?? 0);
    $createdUserIds[] = $newTutId;
    $tpStmt = $db->prepare('SELECT verified, is_adult_confirmed FROM tutor_profiles WHERE user_id = ?');
    $tpStmt->execute([$newTutId]);
    $tpRow = $tpStmt->fetch();
    assertTrue($tpRow && (int) $tpRow['is_adult_confirmed'] === 1 && (int) $tpRow['verified'] === 0, 'Google tutor has is_adult_confirmed=1 and stays unverified (verified=0)');

    // 13. Link existing local account: no-password account shows exact message
    $sLinkNoPw = [
        '_google_pending_link' => [
            'sub' => 'sub_link_nopw_' . $suffix,
            'email' => $newEmail,
            'name' => 'New Google Student',
            'target_user_id' => $newUid,
            'next' => '',
            'expires_at' => $now + 900,
        ],
    ];
    $resNoPw = $ctrlBase->processLink(['password' => 'anything'], $sLinkNoPw, $testIp, $now);
    assertTrue($resNoPw['outcome'] === 'no_password' && $resNoPw['flash_message'] === 'Use the sign-in method you used before', 'Link rejects account without password with clear message');

    // 14. Link existing local account: wrong password throttled + correct password links & logs in
    $db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$localEmail]);
    $sLinkLocal = [
        '_google_pending_link' => [
            'sub' => $localSub,
            'email' => $localEmail,
            'name' => 'Local Student',
            'target_user_id' => $localUserId,
            'next' => '',
            'expires_at' => $now + 900,
        ],
    ];
    $resWrongPw = $ctrlBase->processLink(['password' => 'WrongPassword!'], $sLinkLocal, $testIp, $now);
    assertTrue($resWrongPw['outcome'] === 'wrong_password', 'Link rejects wrong password');
    for ($i = 0; $i < 4; $i++) {
        $ctrlBase->processLink(['password' => 'WrongPassword!'], $sLinkLocal, $testIp, $now);
    }
    $resThrottled = $ctrlBase->processLink(['password' => 'Pass1234!'], $sLinkLocal, $testIp, $now);
    assertTrue($resThrottled['outcome'] === 'throttled', 'Link enforces LoginThrottle after 5 failures');
    $db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$localEmail]);

    $resLinkOk = $ctrlBase->processLink(['password' => 'Pass1234!'], $sLinkLocal, $testIp, $now);
    assertTrue($resLinkOk['outcome'] === 'linked' && (int) ($resLinkOk['login_user']['id'] ?? 0) === $localUserId, 'Link succeeds with correct password');
    assertTrue(!isset($sLinkLocal['_google_pending_link']), 'Link deletes pending claims after use');
    assertTrue($identityModel->findByProvider('google', $localSub) !== null, 'Link creates user_identities row');

    // 15. Profile-initiated link: links without password, rejects conflict with different user
    $profUserId = $userModel->create('Profile Link User', "gflow_prof_{$suffix}@example.test", password_hash('Pass1234!', PASSWORD_DEFAULT), 'student');
    $createdUserIds[] = $profUserId;
    $profSub = "sub_prof_{$suffix}";

    // 15a. Conflict if sub already belongs to another user ($linkedSub belongs to $linkedUserId)
    $sProfConflict = ['user' => ['id' => $profUserId, 'role' => 'student']];
    $ctrlProfStart = new GoogleAuthController($makeOAuth(), $db);
    $urlConflict = $ctrlProfStart->buildProfileLinkStartData($profUserId, $sProfConflict, $now);
    parse_str((string) parse_url($urlConflict, PHP_URL_QUERY), $qConf);
    $oauthConf = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $sProfConflict['_google_oauth']['nonce'],
        'sub' => $linkedSub,
        'email' => $linkedEmail,
        'email_verified' => true,
        'name' => 'Linked Student',
    ]);
    $resProfConf = (new GoogleAuthController($oauthConf, $db))->processCallback(['state' => $qConf['state'], 'code' => 'c1'], $sProfConflict, $testIp, $now);
    assertTrue($resProfConf['outcome'] === 'profile_link_conflict' && $resProfConf['redirect'] === 'profile', 'Profile link rejects Google account linked to a different user');

    // 15b. Valid profile link without password
    $sProfOk = ['user' => ['id' => $profUserId, 'role' => 'student']];
    $urlProfOk = $ctrlProfStart->buildProfileLinkStartData($profUserId, $sProfOk, $now);
    parse_str((string) parse_url($urlProfOk, PHP_URL_QUERY), $qProfOk);
    $oauthProfOk = $makeOAuth([
        'iss' => 'https://accounts.google.com',
        'aud' => 'test-client-id.apps.googleusercontent.com',
        'exp' => $now + 600,
        'nonce' => $sProfOk['_google_oauth']['nonce'],
        'sub' => $profSub,
        'email' => "gflow_prof_{$suffix}@example.test",
        'email_verified' => true,
        'name' => 'Profile Link User',
    ]);
    $resProfOk = (new GoogleAuthController($oauthProfOk, $db))->processCallback(['state' => $qProfOk['state'], 'code' => 'c2'], $sProfOk, $testIp, $now);
    assertTrue($resProfOk['outcome'] === 'profile_linked' && $resProfOk['redirect'] === 'profile', 'Profile link connects Google without asking password');
    assertTrue($identityModel->findByProvider('google', $profSub) !== null, 'Profile link creates user_identities row');

    // 16. Password-less Google user: cannot disconnect without password; set password requires recent auth (10 min); then disconnect works
    $profCtrl = new \App\Controllers\ProfileController();
    $resDiscNoPw = $profCtrl->processDisconnectGoogle($newUid, $db);
    assertTrue(!$resDiscNoPw['ok'] && $resDiscNoPw['status'] === 422, 'Disconnect blocked when user has no password set');

    $resSetPwStale = $profCtrl->processPasswordUpdate($newUid, [
        'new_password' => 'NewPass123!',
        'new_password_confirm' => 'NewPass123!',
    ], false, $db);
    assertTrue(!$resSetPwStale['ok'] && $resSetPwStale['mode'] === 'set_password', 'Password-less Set password requires recent auth within 10 minutes');

    $resSetPwFresh = $profCtrl->processPasswordUpdate($newUid, [
        'new_password' => 'NewPass123!',
        'new_password_confirm' => 'NewPass123!',
    ], true, $db);
    assertTrue($resSetPwFresh['ok'] && $resSetPwFresh['mode'] === 'set_password', 'Password-less Set password succeeds with recent auth and no current_password');
    assertTrue(password_verify('NewPass123!', (string) $userModel->getPasswordHash($newUid)), 'Set password persists valid password hash');

    $resDiscOk = $profCtrl->processDisconnectGoogle($newUid, $db);
    assertTrue($resDiscOk['ok'] && $resDiscOk['status'] === 200, 'Disconnect succeeds once password is set');
    assertTrue($identityModel->findByProvider('google', $newSub) === null, 'Disconnect removes user_identities row');

    // 17. Google button partial renders only when googleEnabled is true
    $googleEnabled = false;
    ob_start();
    require dirname(__DIR__) . '/app/Views/partials/google_button.php';
    $btnDisabledHtml = (string) ob_get_clean();
    assertTrue(trim($btnDisabledHtml) === '', 'google_button partial renders nothing when disabled');

    $googleEnabled = true;
    ob_start();
    require dirname(__DIR__) . '/app/Views/partials/google_button.php';
    $btnEnabledHtml = (string) ob_get_clean();
    assertTrue(str_contains($btnEnabledHtml, 'Continue with Google') && str_contains($btnEnabledHtml, 'tc-auth-or-divider'), 'google_button partial renders Continue with Google + divider when enabled');

    // 18. Open redirect javascript: scheme rejected
    assertTrue($ctrlBase->sanitizeNextPath('javascript:alert(1)') === '', 'sanitizeNextPath rejects javascript: scheme');

    // 19. CSRF token check rejects missing/invalid token (protects link, unlink, complete)
    assertTrue(!\App\Core\Csrf::verify(null) && !\App\Core\Csrf::verify(''), 'Csrf::verify rejects missing/empty CSRF token');

    // 20. Live HTTP checks on localhost:8000 (404 when GOOGLE_AUTH_ENABLED=false, buttons hidden, CSRF 419)
    $httpReq = static function (string $method, string $path): ?array {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init('http://localhost:8000' . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_HEADER => false,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_errno($ch);
        curl_close($ch);
        if ($err !== 0 || $code === 0) {
            return null;
        }
        return ['status' => $code, 'body' => (string) $body];
    };

    $probeLogin = $httpReq('GET', '/login');
    if ($probeLogin !== null) {
        if (!defined('GOOGLE_AUTH_ENABLED') || !GOOGLE_AUTH_ENABLED) {
            assertTrue(!str_contains($probeLogin['body'], 'Continue with Google'), 'HTTP /login hides Continue with Google when disabled');
            $probeSignup = $httpReq('GET', '/signup');
            assertTrue($probeSignup !== null && !str_contains($probeSignup['body'], 'Continue with Google'), 'HTTP /signup hides Continue with Google when disabled');

            foreach (['/auth/google', '/auth/google/callback', '/auth/google/complete', '/auth/google/link'] as $gPath) {
                $r = $httpReq('GET', $gPath);
                assertTrue($r !== null && $r['status'] === 404, "HTTP GET {$gPath} returns 404 when disabled");
            }
            $cookieFile = tempnam(sys_get_temp_dir(), 'tc_gflow_');
            $chCsrf = curl_init('http://localhost:8000/login');
            curl_setopt_array($chCsrf, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_TIMEOUT => 3,
            ]);
            $loginHtml = (string) curl_exec($chCsrf);
            curl_close($chCsrf);
            unset($chCsrf);
            $csrfToken = '';
            if (preg_match('/<meta name="csrf-token" content="([^"]+)"/', $loginHtml, $m)) {
                $csrfToken = $m[1];
            }
            $chApi = curl_init('http://localhost:8000/api/profile/google/link-start');
            curl_setopt_array($chApi, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '{}',
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrfToken],
                CURLOPT_TIMEOUT => 3,
            ]);
            curl_exec($chApi);
            $linkStartStatus = (int) curl_getinfo($chApi, CURLINFO_HTTP_CODE);
            curl_close($chApi);
            @unlink($cookieFile);
            assertTrue($linkStartStatus === 404, "HTTP POST /api/profile/google/link-start (with CSRF) returns 404 when disabled (got {$linkStartStatus})");
        }
        $rDiscNoCsrf = $httpReq('POST', '/api/profile/google/disconnect');
        assertTrue($rDiscNoCsrf !== null && in_array($rDiscNoCsrf['status'], [401, 419], true), 'HTTP POST /api/profile/google/disconnect without auth/CSRF is blocked (401/419)');
    }

    // 21. Secret must never appear in app.log
    $appLogContent = is_file($logFile) ? (string) file_get_contents($logFile) : '';
    assertTrue(!str_contains($appLogContent, 'super-secret-do-not-log'), 'app.log contains no test client_secret');
    if (defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== '') {
        assertTrue(!str_contains($appLogContent, GOOGLE_CLIENT_SECRET), 'app.log contains no configured GOOGLE_CLIENT_SECRET');
    }
} finally {
    $db->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute(['google:cb:ip:' . $testIp]);
    $db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$localEmail]);
    foreach ($createdUserIds as $uid) {
        $db->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM audit_logs WHERE admin_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM tutor_profiles WHERE user_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM user_identities WHERE user_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
