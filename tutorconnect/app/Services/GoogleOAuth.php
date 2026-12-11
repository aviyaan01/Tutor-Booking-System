<?php
/**
 * GoogleOAuth: Server-side OAuth 2.0 / OpenID Connect Authorization Code + PKCE (S256) client.
 *
 * Uses PHP cURL directly (zero Composer dependencies). Never logs authorization codes,
 * tokens, or client_secret.
 */

namespace App\Services;

use App\Exceptions\GoogleOAuthException;

class GoogleOAuth
{
    // From Google OpenID Connect Discovery (https://accounts.google.com/.well-known/openid-configuration)
    public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    public const SCOPES = 'openid email profile';
    public const STATE_TTL_SECONDS = 600; // 10 minutes
    public const SESSION_KEY = '_google_oauth';

    private bool $enabled;
    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;
    private int $timeout;
    /** @var callable|null */
    private $transport;

    public function __construct(array $config = [], ?callable $transport = null)
    {
        $this->enabled = array_key_exists('enabled', $config)
            ? (bool) $config['enabled']
            : (defined('GOOGLE_AUTH_ENABLED') ? (bool) GOOGLE_AUTH_ENABLED : false);

        $this->clientId = trim((string) ($config['client_id'] ?? (defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '')));
        $this->clientSecret = trim((string) ($config['client_secret'] ?? (defined('GOOGLE_CLIENT_SECRET') ? GOOGLE_CLIENT_SECRET : '')));
        $this->redirectUri = trim((string) ($config['redirect_uri'] ?? (defined('GOOGLE_REDIRECT_URI') ? GOOGLE_REDIRECT_URI : '')));
        $this->timeout = max(3, (int) ($config['timeout'] ?? 15));
        $this->transport = $transport;
    }

    /**
     * Whether Google OAuth is enabled and all required settings are configured.
     */
    public function isEnabled(): bool
    {
        if (!$this->enabled || $this->clientId === '' || $this->clientSecret === '' || $this->redirectUri === '') {
            return false;
        }
        if ($this->transport === null && !function_exists('curl_init')) {
            return false;
        }
        return true;
    }

    /**
     * Generate per-attempt state, PKCE S256 verifier/challenge, and nonce,
     * store them in $session (10-min expiry, single use), and return Google's auth URL.
     *
     * @param array<string, mixed> $session
     * @param array<string, mixed> $extraState Optional metadata (e.g. next, intent, role)
     */
    public function buildAuthUrl(array &$session, array $extraState = [], ?int $now = null): string
    {
        if (!$this->isEnabled()) {
            throw new GoogleOAuthException('not_configured', 'Google sign-in is not configured.');
        }

        $state = bin2hex(random_bytes(32));
        $codeVerifier = $this->base64UrlEncode(random_bytes(32));
        $codeChallenge = $this->base64UrlEncode(hash('sha256', $codeVerifier, true));
        $nonce = bin2hex(random_bytes(16));
        $currentTime = $now ?? time();

        $session[self::SESSION_KEY] = [
            'state' => $state,
            'code_verifier' => $codeVerifier,
            'nonce' => $nonce,
            'expires_at' => $currentTime + self::STATE_TTL_SECONDS,
            'extra' => $extraState,
        ];

        $params = [
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];

        return self::AUTH_ENDPOINT . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Verify single-use state & expiry, exchange authorization code over HTTPS,
     * and validate ID token claims (iss, aud, exp, nonce, sub, email, email_verified === true).
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $session
     * @return array{sub:string,email:string,email_verified:bool,name:string,extra:array<string,mixed>}
     */
    public function handleCallback(array $query, array &$session, ?int $now = null): array
    {
        if (!$this->isEnabled()) {
            throw new GoogleOAuthException('not_configured', 'Google sign-in is not configured.');
        }

        // Consume stored state immediately so replays always fail
        $stored = $session[self::SESSION_KEY] ?? null;
        unset($session[self::SESSION_KEY]);

        if (!empty($query['error'])) {
            $err = (string) $query['error'];
            if ($err === 'access_denied') {
                throw new GoogleOAuthException('access_denied', 'Google sign-in was cancelled.');
            }
            throw new GoogleOAuthException('token_exchange_failed', 'Google sign-in could not be completed.');
        }

        $submittedState = is_string($query['state'] ?? null) ? (string) $query['state'] : '';
        if (
            !is_array($stored)
            || empty($stored['state'])
            || $submittedState === ''
            || !hash_equals((string) $stored['state'], $submittedState)
        ) {
            throw new GoogleOAuthException('state_invalid', 'Invalid or expired sign-in state. Please try again.');
        }

        $currentTime = $now ?? time();
        if ((int) ($stored['expires_at'] ?? 0) < $currentTime) {
            throw new GoogleOAuthException('state_expired', 'Your Google sign-in attempt expired. Please try again.');
        }

        $code = trim((string) ($query['code'] ?? ''));
        if ($code === '') {
            throw new GoogleOAuthException('token_exchange_failed', 'Authorization code missing from Google callback.');
        }

        $tokenPayload = $this->exchangeCode($code, (string) ($stored['code_verifier'] ?? ''));
        $idToken = (string) ($tokenPayload['id_token'] ?? '');
        if ($idToken === '') {
            throw new GoogleOAuthException('token_invalid', 'Google did not return an ID token.');
        }

        $claims = $this->decodeAndValidateIdToken($idToken, (string) ($stored['nonce'] ?? ''), $currentTime);

        return [
            'sub' => (string) $claims['sub'],
            'email' => strtolower(trim((string) $claims['email'])),
            'email_verified' => true,
            'name' => trim((string) ($claims['name'] ?? '')),
            'extra' => is_array($stored['extra'] ?? null) ? $stored['extra'] : [],
        ];
    }

    /**
     * Exchange authorization code + PKCE code_verifier at Google's token endpoint over TLS.
     *
     * @return array<string, mixed>
     */
    private function exchangeCode(string $code, string $codeVerifier): array
    {
        $postFields = [
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ];

        if ($this->transport !== null) {
            $resp = ($this->transport)(self::TOKEN_ENDPOINT, $postFields, $this->timeout);
            $transportErr = (string) ($resp['error'] ?? '');
            if ($transportErr === 'timeout') {
                throw new GoogleOAuthException('timeout', 'Google authentication timed out. Please try again.');
            }
            if ($transportErr === 'ssl_error') {
                throw new GoogleOAuthException('ssl_error', 'Could not verify Google SSL certificate.');
            }
            $status = (int) ($resp['status'] ?? 0);
            $rawBody = (string) ($resp['body'] ?? '');
        } else {
            $ch = curl_init(self::TOKEN_ENDPOINT);
            if ($ch === false) {
                throw new GoogleOAuthException('not_configured', 'PHP cURL could not initialize.');
            }

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => min(5, $this->timeout),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_POSTFIELDS => http_build_query($postFields, '', '&', PHP_QUERY_RFC3986),
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            ]);

            $rawBody = curl_exec($ch);
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                throw new GoogleOAuthException('timeout', 'Google authentication timed out. Please try again.');
            }
            $sslErrnos = [35, 51, 58, 60, 77, 83, 90, 91];
            if (in_array($errno, $sslErrnos, true)) {
                log_error('GoogleOAuth::exchangeCode SSL error errno ' . $errno);
                throw new GoogleOAuthException('ssl_error', 'Could not verify Google SSL certificate.');
            }
            if ($rawBody === false || $errno !== 0) {
                log_error('GoogleOAuth::exchangeCode cURL error errno ' . $errno);
                throw new GoogleOAuthException('token_exchange_failed', 'Unable to reach Google authentication service.');
            }
        }

        if ($status < 200 || $status >= 300) {
            throw new GoogleOAuthException('token_exchange_failed', 'Google token exchange failed.');
        }

        $decoded = json_decode((string) $rawBody, true);
        if (!is_array($decoded)) {
            throw new GoogleOAuthException('token_exchange_failed', 'Invalid response from Google token endpoint.');
        }

        return $decoded;
    }

    /**
     * Decode JWT payload and validate required OIDC claims.
     *
     * Signature verification may be skipped only because the ID token is obtained
     * directly from Google's token endpoint over HTTPS with TLS verification enabled.
     *
     * @return array<string, mixed>
     */
    private function decodeAndValidateIdToken(string $idToken, string $expectedNonce, int $currentTime): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new GoogleOAuthException('token_invalid', 'Invalid ID token format.');
        }

        $payloadJson = $this->base64UrlDecode($parts[1]);
        $claims = is_string($payloadJson) ? json_decode($payloadJson, true) : null;
        if (!is_array($claims)) {
            throw new GoogleOAuthException('token_invalid', 'Invalid ID token payload.');
        }

        $iss = (string) ($claims['iss'] ?? '');
        if (!in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new GoogleOAuthException('token_invalid', 'Invalid ID token issuer.');
        }

        $aud = $claims['aud'] ?? '';
        if (!is_string($aud) || !hash_equals($this->clientId, $aud)) {
            throw new GoogleOAuthException('token_invalid', 'Invalid ID token audience.');
        }

        $exp = $claims['exp'] ?? null;
        if (!is_numeric($exp) || (int) $exp < $currentTime) {
            throw new GoogleOAuthException('token_invalid', 'ID token has expired.');
        }

        $nonce = $claims['nonce'] ?? null;
        if (!is_string($nonce) || $expectedNonce === '' || !hash_equals($expectedNonce, $nonce)) {
            throw new GoogleOAuthException('token_invalid', 'ID token nonce mismatch.');
        }

        $sub = trim((string) ($claims['sub'] ?? ''));
        if ($sub === '' || strlen($sub) > 64) {
            throw new GoogleOAuthException('token_invalid', 'Missing or invalid Google subject identifier.');
        }

        $email = strtolower(trim((string) ($claims['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new GoogleOAuthException('token_invalid', 'Missing or invalid email in Google ID token.');
        }

        if (($claims['email_verified'] ?? false) !== true) {
            throw new GoogleOAuthException('email_unverified', 'Your Google account email is not verified.');
        }

        return $claims;
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string|false
    {
        $padLen = (4 - (strlen($encoded) % 4)) % 4;
        $padded = $encoded . str_repeat('=', $padLen);
        return base64_decode(strtr($padded, '-_', '+/'), true);
    }
}
