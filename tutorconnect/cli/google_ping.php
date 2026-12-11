<?php
/**
 * CLI diagnostic tool for Google OAuth 2.0 / OIDC settings & SSL readiness.
 * Run: php cli/google_ping.php
 * Never prints GOOGLE_CLIENT_SECRET.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Exceptions/GoogleOAuthException.php';
require_once __DIR__ . '/../app/Services/GoogleOAuth.php';

use App\Services\GoogleOAuth;

$enabled = defined('GOOGLE_AUTH_ENABLED') ? (bool) GOOGLE_AUTH_ENABLED : false;
$clientId = defined('GOOGLE_CLIENT_ID') ? trim((string) GOOGLE_CLIENT_ID) : '';
$clientSecret = defined('GOOGLE_CLIENT_SECRET') ? trim((string) GOOGLE_CLIENT_SECRET) : '';
$redirectUri = defined('GOOGLE_REDIRECT_URI') ? trim((string) GOOGLE_REDIRECT_URI) : '';

$curlLoaded = extension_loaded('curl') && function_exists('curl_init');
$cainfo = trim((string) ini_get('curl.cainfo'));
$cafile = trim((string) ini_get('openssl.cafile'));
$caPath = $cainfo !== '' ? $cainfo : $cafile;
$caExists = $caPath !== '' && is_file($caPath);

$oauth = new GoogleOAuth();
$ready = $oauth->isEnabled() && $curlLoaded && $caExists;

echo "=== TutorConnect Google OAuth Ping ===\n";
echo 'GOOGLE_AUTH_ENABLED  : ' . ($enabled ? 'yes' : 'no') . "\n";
echo 'GOOGLE_CLIENT_ID     : ' . ($clientId !== '' ? 'set, ' . strlen($clientId) . ' chars' : '(not set)') . "\n";
echo 'GOOGLE_CLIENT_SECRET : ' . ($clientSecret !== '' ? 'set, ' . strlen($clientSecret) . ' chars' : '(not set)') . "\n";
echo 'GOOGLE_REDIRECT_URI  : ' . ($redirectUri !== '' ? $redirectUri : '(not set)') . "\n";
echo 'cURL extension       : ' . ($curlLoaded ? 'loaded' : 'MISSING') . "\n";
echo 'curl.cainfo          : ' . ($cainfo !== '' ? $cainfo : '(empty)') . "\n";
echo 'openssl.cafile       : ' . ($cafile !== '' ? $cafile : '(empty)') . "\n";
echo 'CA bundle valid      : ' . ($caExists ? 'yes' : 'no') . "\n";
echo 'Status               : ' . ($ready ? 'READY' : 'NOT READY') . "\n";

if (!$enabled) {
    echo "Next step            : Set GOOGLE_AUTH_ENABLED=true in tutorconnect/.env.\n";
} elseif ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
    echo "Next step            : Set GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, and GOOGLE_REDIRECT_URI in tutorconnect/.env.\n";
} elseif (!$curlLoaded) {
    echo "Next step            : Enable extension=curl in php.ini and restart Apache/PHP.\n";
} elseif (!$caExists) {
    echo "Next step            : Set curl.cainfo and openssl.cafile in php.ini to a valid CA bundle.\n";
} else {
    echo "Next step            : Configuration looks valid; register {$redirectUri} as an Authorized redirect URI in Google Cloud Console.\n";
}

exit($ready ? 0 : 1);
