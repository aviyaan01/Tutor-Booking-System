<?php
/**
 * CLI test suite for GoogleOAuth (PKCE S256, state/nonce/claims validation)
 * and UserIdentity model. Uses an injectable transport (no real Google calls).
 * Run: php tests/google_oauth_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Exceptions/GoogleOAuthException.php';
require_once __DIR__ . '/../app/Services/GoogleOAuth.php';
require_once __DIR__ . '/../app/Models/UserIdentity.php';

use App\Core\Database;
use App\Exceptions\GoogleOAuthException;
use App\Models\UserIdentity;
use App\Services\GoogleOAuth;

$passed = 0;
$failed = 0;

function gCheck(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

function makeFakeJwt(array $claims): string
{
    $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $header = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $payload = $b64((string) json_encode($claims));
    $sig = $b64('fake-signature');
    return "{$header}.{$payload}.{$sig}";
}

$clientId = '123456-test.apps.googleusercontent.com';
$clientSecret = 'GOCSPX-fake-secret-never-logged';
$redirectUri = 'http://localhost:8000/auth/google/callback';

$baseCfg = [
    'enabled' => true,
    'client_id' => $clientId,
    'client_secret' => $clientSecret,
    'redirect_uri' => $redirectUri,
];

// 1. Disabled config throws not_configured
$disabledOauth = new GoogleOAuth(['enabled' => false, 'client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri]);
$sess = [];
$errCode = '';
try {
    $disabledOauth->buildAuthUrl($sess);
} catch (GoogleOAuthException $e) {
    $errCode = $e->getErrorCode();
}
gCheck('Disabled config throws not_configured', !$disabledOauth->isEnabled() && $errCode === 'not_configured');

// 2. buildAuthUrl sets S256 PKCE, state, nonce, scopes
$oauth = new GoogleOAuth($baseCfg);
$sess = [];
$now = 1700000000;
$authUrl = $oauth->buildAuthUrl($sess, ['next' => '/student/dashboard'], $now);
parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $authParams);
gCheck(
    'buildAuthUrl produces S256 PKCE, openid email profile scope, state, and nonce',
    str_starts_with($authUrl, GoogleOAuth::AUTH_ENDPOINT)
    && ($authParams['code_challenge_method'] ?? '') === 'S256'
    && ($authParams['scope'] ?? '') === 'openid email profile'
    && !empty($sess[GoogleOAuth::SESSION_KEY]['state'])
    && !empty($sess[GoogleOAuth::SESSION_KEY]['code_verifier'])
    && !empty($sess[GoogleOAuth::SESSION_KEY]['nonce'])
    && (int) ($sess[GoogleOAuth::SESSION_KEY]['expires_at'] ?? 0) === $now + 600
);

// Helper to assert expected GoogleOAuthException error_code
function expectOAuthError(string $label, callable $fn, string $expectedCode): void
{
    $actual = 'none';
    try {
        $fn();
    } catch (GoogleOAuthException $e) {
        $actual = $e->getErrorCode();
    }
    gCheck($label, $actual === $expectedCode, "expected={$expectedCode}, actual={$actual}");
}

// 3. State mismatch
$s = [];
$oauth->buildAuthUrl($s, [], $now);
expectOAuthError('State mismatch throws state_invalid', static function () use ($oauth, &$s, $now): void {
    $oauth->handleCallback(['state' => 'wrong-state', 'code' => 'abc'], $s, $now + 5);
}, 'state_invalid');

// 4. Replay (state already consumed by previous handleCallback)
expectOAuthError('Replayed state throws state_invalid', static function () use ($oauth, &$s, $now): void {
    $oauth->handleCallback(['state' => 'wrong-state', 'code' => 'abc'], $s, $now + 5);
}, 'state_invalid');

// 5. State expired
$s = [];
$oauth->buildAuthUrl($s, [], $now);
$st = $s[GoogleOAuth::SESSION_KEY]['state'];
expectOAuthError('Expired state throws state_expired', static function () use ($oauth, $st, &$s, $now): void {
    $oauth->handleCallback(['state' => $st, 'code' => 'abc'], $s, $now + 601);
}, 'state_expired');

// 6. access_denied
$s = [];
$oauth->buildAuthUrl($s, [], $now);
expectOAuthError('access_denied query throws access_denied', static function () use ($oauth, &$s, $now): void {
    $oauth->handleCallback(['error' => 'access_denied'], $s, $now + 5);
}, 'access_denied');

// Helper for mocked token endpoint tests
$runWithClaims = static function (array $claims, int $httpStatus = 200, string $transportErr = '') use ($baseCfg, $now): array {
    $s = [];
    $capturedPost = null;
    $mock = new GoogleOAuth($baseCfg, static function (string $url, array $postFields) use (&$capturedPost, $claims, $httpStatus, $transportErr): array {
        $capturedPost = $postFields;
        if ($transportErr !== '') {
            return ['error' => $transportErr];
        }
        return [
            'status' => $httpStatus,
            'body' => json_encode(['id_token' => makeFakeJwt($claims)]),
        ];
    });
    $mock->buildAuthUrl($s, [], $now);
    $st = $s[GoogleOAuth::SESSION_KEY]['state'];
    $nonce = $s[GoogleOAuth::SESSION_KEY]['nonce'];
    if (($claims['nonce'] ?? null) === '__USE_VALID_NONCE__') {
        // Rebuild transport with valid nonce
        $claims['nonce'] = $nonce;
        $mock = new GoogleOAuth($baseCfg, static function (string $url, array $postFields) use (&$capturedPost, $claims, $httpStatus, $transportErr): array {
            $capturedPost = $postFields;
            return [
                'status' => $httpStatus,
                'body' => json_encode(['id_token' => makeFakeJwt($claims)]),
            ];
        });
    }
    return [$mock->handleCallback(['state' => $st, 'code' => 'auth-code-123'], $s, $now + 10), $capturedPost, $s];
};

// 7. Nonce mismatch
expectOAuthError('Nonce mismatch throws token_invalid', static function () use ($runWithClaims, $clientId, $now): void {
    $runWithClaims([
        'iss' => 'https://accounts.google.com',
        'aud' => $clientId,
        'exp' => $now + 3600,
        'nonce' => 'wrong-nonce',
        'sub' => 'google-sub-1',
        'email' => 'user@gmail.com',
        'email_verified' => true,
    ]);
}, 'token_invalid');

// 8. Wrong aud
expectOAuthError('Wrong aud throws token_invalid', static function () use ($runWithClaims, $now): void {
    $runWithClaims([
        'iss' => 'https://accounts.google.com',
        'aud' => 'other-client.apps.googleusercontent.com',
        'exp' => $now + 3600,
        'nonce' => '__USE_VALID_NONCE__',
        'sub' => 'google-sub-1',
        'email' => 'user@gmail.com',
        'email_verified' => true,
    ]);
}, 'token_invalid');

// 9. Wrong iss
expectOAuthError('Wrong iss throws token_invalid', static function () use ($runWithClaims, $clientId, $now): void {
    $runWithClaims([
        'iss' => 'https://evil.example',
        'aud' => $clientId,
        'exp' => $now + 3600,
        'nonce' => '__USE_VALID_NONCE__',
        'sub' => 'google-sub-1',
        'email' => 'user@gmail.com',
        'email_verified' => true,
    ]);
}, 'token_invalid');

// 10. Expired token
expectOAuthError('Expired ID token throws token_invalid', static function () use ($runWithClaims, $clientId, $now): void {
    $runWithClaims([
        'iss' => 'accounts.google.com',
        'aud' => $clientId,
        'exp' => $now - 60,
        'nonce' => '__USE_VALID_NONCE__',
        'sub' => 'google-sub-1',
        'email' => 'user@gmail.com',
        'email_verified' => true,
    ]);
}, 'token_invalid');

// 11. Unverified email
expectOAuthError('email_verified !== true throws email_unverified', static function () use ($runWithClaims, $clientId, $now): void {
    $runWithClaims([
        'iss' => 'https://accounts.google.com',
        'aud' => $clientId,
        'exp' => $now + 3600,
        'nonce' => '__USE_VALID_NONCE__',
        'sub' => 'google-sub-1',
        'email' => 'user@gmail.com',
        'email_verified' => false,
    ]);
}, 'email_unverified');

// 12. Missing sub
expectOAuthError('Missing sub throws token_invalid', static function () use ($runWithClaims, $clientId, $now): void {
    $runWithClaims([
        'iss' => 'https://accounts.google.com',
        'aud' => $clientId,
        'exp' => $now + 3600,
        'nonce' => '__USE_VALID_NONCE__',
        'sub' => '',
        'email' => 'user@gmail.com',
        'email_verified' => true,
    ]);
}, 'token_invalid');

// 13. Token endpoint HTTP error
expectOAuthError('Token endpoint 400 throws token_exchange_failed', static function () use ($runWithClaims): void {
    $runWithClaims([], 400);
}, 'token_exchange_failed');

// 14. SSL error & timeout
expectOAuthError('SSL error maps to ssl_error', static function () use ($runWithClaims): void {
    $runWithClaims([], 0, 'ssl_error');
}, 'ssl_error');

expectOAuthError('Timeout maps to timeout', static function () use ($runWithClaims): void {
    $runWithClaims([], 0, 'timeout');
}, 'timeout');

// 15. Valid callback returns verified claims & consumes state (replay fails)
[$validClaims, $sentPost, $afterSession] = $runWithClaims([
    'iss' => 'https://accounts.google.com',
    'aud' => $clientId,
    'exp' => $now + 3600,
    'nonce' => '__USE_VALID_NONCE__',
    'sub' => '109876543210987654321',
    'email' => 'Verified.User@gmail.com',
    'email_verified' => true,
    'name' => 'Verified User',
]);
gCheck(
    'Valid callback returns normalized verified claims and clears single-use session state',
    $validClaims['sub'] === '109876543210987654321'
    && $validClaims['email'] === 'verified.user@gmail.com'
    && $validClaims['email_verified'] === true
    && $validClaims['name'] === 'Verified User'
    && !empty($sentPost['code_verifier'])
    && !isset($afterSession[GoogleOAuth::SESSION_KEY])
);

// 16. UserIdentity CRUD against MySQL
$db = Database::getConnection();
$sampleUser = $db->query('SELECT id FROM users LIMIT 1')->fetch();
if ($sampleUser) {
    $uid = (int) $sampleUser['id'];
    $testSub = 'test_sub_' . bin2hex(random_bytes(6));
    $uiModel = new UserIdentity($db);

    try {
        $newId = $uiModel->create($uid, 'google', $testSub, 'test.identity@gmail.com');
        $foundByProv = $uiModel->findByProvider('google', $testSub);
        $foundByUser = $uiModel->findByUser($uid, 'google');
        $touched = $uiModel->touchLogin($newId);
        $deleted = $uiModel->delete($uid, 'google');

        gCheck(
            'UserIdentity CRUD (create, findByProvider, findByUser, touchLogin, delete) works',
            $newId > 0
            && $foundByProv !== null
            && (int) $foundByProv['user_id'] === $uid
            && count($foundByUser) >= 1
            && $touched === true
            && $deleted === true
            && $uiModel->findByProvider('google', $testSub) === null
        );
    } finally {
        $db->prepare('DELETE FROM user_identities WHERE provider = ? AND provider_user_id = ?')
            ->execute(['google', $testSub]);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
