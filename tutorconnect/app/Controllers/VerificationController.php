<?php
/**
 * VerificationController: tutor verification hub (/tutor/verification) and
 * one-time email verification link send/confirm endpoints (Path A institution email & account email).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\EmailToken;
use App\Models\PhoneOtp;
use App\Models\TutorProfile;
use App\Services\Mailer;
use App\Services\RateLimiter;

class VerificationController extends Controller
{
    public const EMAIL_HOURLY_LIMIT = 3;
    public const EMAIL_COOLDOWN_SECONDS = 60;
    public const PHONE_COOLDOWN_SECONDS = 60;
    public const PHONE_HOURLY_LIMIT = 5;

    /**
     * GET /tutor/verification — tutor verification hub (Email card now; expanded in later steps).
     */
    public function index(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        try {
            $tutorId = (int) $tutor['id'];
            $profileModel = new TutorProfile();
            $details = $profileModel->findVerificationDetails($tutorId);
            $badges = $profileModel->badges($tutorId);

            $this->render('tutor/verification', [
                'pageTitle' => 'Tutor Verification',
                'user' => $tutor,
                'details' => $details,
                'badges' => $badges,
            ]);
        } catch (\Throwable $e) {
            log_error('VerificationController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /api/verify/email/send — tutor-only endpoint to send a 24h single-use verification link.
     */
    public function apiSendEmail(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];
        $email = strtolower(trim((string) ($body['email'] ?? ($_POST['email'] ?? ''))));

        if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(false, 'Please enter a valid email address.', null, 422);
        }

        try {
            $profileModel = new TutorProfile();
            $details = $profileModel->findVerificationDetails($tutorId);

            $instDomain = strtolower(trim((string) ($details['institution_domain'] ?? '')));
            $instName = trim((string) ($details['institution_name'] ?? 'your selected institution'));
            $purpose = 'account_email';

            if ($instDomain !== '') {
                $emailParts = explode('@', $email, 2);
                $emailDomain = strtolower(trim($emailParts[1] ?? ''));
                $isExactMatch = ($emailDomain === $instDomain);
                $isSubdomainMatch = str_ends_with($emailDomain, '.' . $instDomain);

                if (!$isExactMatch && !$isSubdomainMatch) {
                    $this->json(
                        false,
                        "Email domain must match {$instName} (@{$instDomain} or a subdomain of {$instDomain}).",
                        null,
                        422
                    );
                }
                $purpose = 'institution_email';
            }

            // Rate limits: 60s resend cooldown + 3 per hour per user
            $limiter = new RateLimiter();
            $cooldownKey = "verify_email_cd:user:{$tutorId}";
            if ($limiter->tooMany($cooldownKey, 1, self::EMAIL_COOLDOWN_SECONDS)) {
                $wait = $limiter->remainingSeconds($cooldownKey, 1, self::EMAIL_COOLDOWN_SECONDS);
                $this->json(
                    false,
                    "Please wait {$wait} seconds before requesting another verification link.",
                    ['retry_after' => $wait],
                    429
                );
            }

            $hourlyKey = "verify_email:user:{$tutorId}";
            if ($limiter->tooMany($hourlyKey, self::EMAIL_HOURLY_LIMIT, 3600)) {
                $waitMin = (int) ceil($limiter->remainingSeconds($hourlyKey, self::EMAIL_HOURLY_LIMIT, 3600) / 60);
                $this->json(
                    false,
                    "Too many verification emails sent. Please try again in {$waitMin} minute(s).",
                    null,
                    429
                );
            }

            // Generate 32-byte random token; store only SHA-256 hash
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $ttlHours = defined('EMAIL_TOKEN_TTL_HOURS') ? (int) EMAIL_TOKEN_TTL_HOURS : 24;

            (new EmailToken())->create($tutorId, $email, $tokenHash, $purpose, $ttlHours);

            $limiter->hit($cooldownKey);
            $limiter->hit($hourlyKey);

            $relativeLink = url('verify/email/' . $rawToken);
            $fullLink = $this->absoluteUrl($relativeLink);

            $subject = $purpose === 'institution_email'
                ? 'Verify your institution email — ' . APP_NAME
                : 'Verify your email address — ' . APP_NAME;

            $mailBody = "Hello {$tutor['name']},\n\n"
                . "Please confirm your email address by opening this one-time link (valid for {$ttlHours} hours):\n"
                . "{$fullLink}\n\n"
                . "If you did not request this, you can safely ignore this message.\n";

            (new Mailer())->send($email, $subject, $mailBody);

            $this->json(true, 'Verification link sent to ' . maskEmail($email) . '.', [
                'masked_email' => maskEmail($email),
                'purpose' => $purpose,
                'cooldown_seconds' => self::EMAIL_COOLDOWN_SECONDS,
                'dev_verify_url' => isDev() ? $relativeLink : null,
            ], 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiSendEmail failed', $e);
            $this->json(false, 'Could not send verification email. Please try again.', null, 500);
        }
    }

    /**
     * GET /verify/email/{token} — consume a single-use verification link, update timestamps & badges.
     */
    public function confirmEmail(string $token): void
    {
        $cleanToken = trim($token);
        if ($cleanToken === '' || !ctype_xdigit($cleanToken) || strlen($cleanToken) !== 64) {
            $this->renderResult(false, 'This verification link is invalid or malformed.');
            return;
        }

        try {
            $tokenHash = hash('sha256', $cleanToken);
            $pdo = Database::getConnection();
            $tokenModel = new EmailToken($pdo);
            $record = $tokenModel->findValidByHash($tokenHash);

            if (!$record || !hash_equals((string) $record['token_hash'], $tokenHash)) {
                $this->renderResult(false, 'This verification link has expired or has already been used. Please request a new link.');
                return;
            }

            $userId = (int) $record['user_id'];
            $verifiedEmail = (string) $record['email'];
            $purpose = (string) $record['purpose'];
            $nowUtc = gmdate('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                if (!$tokenModel->markUsed((int) $record['id'])) {
                    $pdo->rollBack();
                    $this->renderResult(false, 'This verification link has already been used.');
                    return;
                }

                // Always mark account email_verified_at
                $uStmt = $pdo->prepare('UPDATE users SET email_verified_at = ? WHERE id = ?');
                $uStmt->execute([$nowUtc, $userId]);

                // Path A auto-accept: when institution_email is confirmed, record institution proof
                if ($purpose === 'institution_email') {
                    $tpStmt = $pdo->prepare(
                        'UPDATE tutor_profiles
                         SET institution_email = ?, institution_email_verified_at = ?
                         WHERE user_id = ?'
                    );
                    $tpStmt->execute([$verifiedEmail, $nowUtc, $userId]);
                }

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            // Recompute badges (does NOT auto-set final verification_status to 'verified'; handled in Step 8)
            $badges = (new TutorProfile($pdo))->badges($userId);

            $message = $purpose === 'institution_email'
                ? 'Your institution email (' . maskEmail($verifiedEmail) . ') is verified! Institution proof has been accepted automatically.'
                : 'Your email address (' . maskEmail($verifiedEmail) . ') has been verified.';

            $this->renderResult(true, $message, $badges);
        } catch (\Throwable $e) {
            log_error('VerificationController::confirmEmail failed', $e);
            $this->renderResult(false, 'Something went wrong while verifying your email. Please try again.');
        }
    }

    private function renderResult(bool $ok, string $message, array $badges = []): void
    {
        if (!$ok) {
            http_response_code(400);
        }
        $this->render('tutor/verify_email_result', [
            'pageTitle' => $ok ? 'Email Verified' : 'Verification Link Invalid',
            'ok' => $ok,
            'message' => $message,
            'badges' => $badges,
        ]);
    }

    private function absoluteUrl(string $relativePath): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return $relativePath;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        return $scheme . '://' . $host . '/' . ltrim($relativePath, '/');
    }

    /**
     * POST /api/verify/phone/send — tutor-only simulated 6-digit OTP delivery (Phone verification (OTP)).
     */
    public function apiSendPhoneOtp(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];
        $rawPhone = (string) ($body['phone'] ?? ($_POST['phone'] ?? ''));
        $phone = normalizePhone($rawPhone);

        if ($phone === null) {
            $this->json(
                false,
                'Please enter a valid Bangladesh mobile number (e.g. 017XXXXXXXX or +88017XXXXXXXX).',
                null,
                422
            );
        }

        try {
            $pdo = Database::getConnection();

            // Uniqueness among verified accounts (no UNIQUE index on users.phone)
            $dupStmt = $pdo->prepare(
                'SELECT 1
                 FROM users
                 WHERE phone = ? AND phone_verified_at IS NOT NULL AND id <> ?
                 LIMIT 1'
            );
            $dupStmt->execute([$phone, $tutorId]);
            if ($dupStmt->fetchColumn()) {
                $this->json(false, 'This phone number is already verified on another account.', null, 422);
            }

            // Rate limit: 1 per 60 seconds and 5 per hour per user
            $limiter = new RateLimiter($pdo);
            $cdKey = "verify_phone_cd:user:{$tutorId}";
            if ($limiter->tooMany($cdKey, 1, self::PHONE_COOLDOWN_SECONDS)) {
                $wait = $limiter->remainingSeconds($cdKey, 1, self::PHONE_COOLDOWN_SECONDS);
                $this->json(
                    false,
                    "Please wait {$wait} seconds before requesting another OTP code.",
                    ['retry_after' => $wait],
                    429
                );
            }

            $hrKey = "verify_phone_hr:user:{$tutorId}";
            if ($limiter->tooMany($hrKey, self::PHONE_HOURLY_LIMIT, 3600)) {
                $waitMin = (int) ceil($limiter->remainingSeconds($hrKey, self::PHONE_HOURLY_LIMIT, 3600) / 60);
                $this->json(
                    false,
                    "Too many OTP requests. Please try again in {$waitMin} minute(s).",
                    null,
                    429
                );
            }

            $code = sprintf('%06d', random_int(0, 999999));
            $codeHash = hash('sha256', $code);
            $ttl = defined('OTP_TTL_SECONDS') ? (int) OTP_TTL_SECONDS : 300;

            $otpModel = new PhoneOtp($pdo);
            $otpModel->deleteForUser($tutorId);
            $otpModel->create($tutorId, $phone, $codeHash, $ttl);

            $limiter->hit($cdKey);
            $limiter->hit($hrKey);

            // Simulated delivery: append to storage/logs/otp.log
            $otpLogPath = dirname(__DIR__, 2) . '/storage/logs/otp.log';
            $logDir = dirname($otpLogPath);
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }
            $logLine = sprintf(
                "[%s UTC] USER_ID: %d | PHONE: %s | OTP: %s | TTL: %ds%s",
                gmdate('Y-m-d H:i:s'),
                $tutorId,
                $phone,
                $code,
                $ttl,
                PHP_EOL
            );
            @file_put_contents($otpLogPath, $logLine, FILE_APPEND | LOCK_EX);

            $payload = [
                'phone' => $phone,
                'cooldown_seconds' => self::PHONE_COOLDOWN_SECONDS,
                'expires_in' => $ttl,
            ];
            if (isDev()) {
                $payload['dev_code'] = $code;
            }

            $this->json(true, "Verification code sent to {$phone}.", $payload, 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiSendPhoneOtp failed', $e);
            $this->json(false, 'Could not send verification code. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/verify/phone/confirm — confirm 6-digit OTP, enforce 5-min expiry and 3-attempt lock.
     */
    public function apiConfirmPhoneOtp(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];
        $code = trim((string) ($body['code'] ?? ($_POST['code'] ?? '')));

        if (!preg_match('/^\d{6}$/', $code)) {
            $this->json(false, 'Please enter a valid 6-digit verification code.', null, 422);
        }

        try {
            $pdo = Database::getConnection();
            $otpModel = new PhoneOtp($pdo);
            $otp = $otpModel->latestForUser($tutorId);

            if (!$otp) {
                $this->json(false, 'No active verification code found. Please request a new code.', null, 422);
            }

            $maxAttempts = defined('OTP_MAX_ATTEMPTS') ? (int) OTP_MAX_ATTEMPTS : 3;
            $expiresTs = strtotime((string) $otp['expires_at'] . ' UTC');

            if ($expiresTs === false || $expiresTs <= time()) {
                $otpModel->delete((int) $otp['id']);
                $this->json(false, 'This verification code has expired. Please request a new code.', null, 422);
            }

            if ((int) $otp['attempts'] >= $maxAttempts) {
                $otpModel->delete((int) $otp['id']);
                $this->json(false, 'Too many wrong attempts. This code is locked — please request a new code.', null, 422);
            }

            $candidateHash = hash('sha256', $code);
            if (!hash_equals((string) $otp['code_hash'], $candidateHash)) {
                $attempts = $otpModel->incrementAttempts((int) $otp['id']);
                if ($attempts >= $maxAttempts) {
                    $otpModel->delete((int) $otp['id']);
                    $this->json(false, 'Too many wrong attempts. This code is locked — please request a new code.', null, 422);
                }
                $left = $maxAttempts - $attempts;
                $this->json(false, "Incorrect verification code. {$left} attempt(s) remaining.", null, 422);
            }

            // Re-verify uniqueness before persisting
            $verifiedPhone = (string) $otp['phone'];
            $dupStmt = $pdo->prepare(
                'SELECT 1
                 FROM users
                 WHERE phone = ? AND phone_verified_at IS NOT NULL AND id <> ?
                 LIMIT 1'
            );
            $dupStmt->execute([$verifiedPhone, $tutorId]);
            if ($dupStmt->fetchColumn()) {
                $otpModel->deleteForUser($tutorId);
                $this->json(false, 'This phone number is already verified on another account.', null, 422);
            }

            $updStmt = $pdo->prepare(
                'UPDATE users
                 SET phone = ?, phone_verified_at = ?
                 WHERE id = ?'
            );
            $updStmt->execute([$verifiedPhone, gmdate('Y-m-d H:i:s'), $tutorId]);
            $otpModel->deleteForUser($tutorId);

            $badges = (new TutorProfile($pdo))->badges($tutorId);

            $this->json(true, 'Phone number verified!', [
                'phone' => $verifiedPhone,
                'phone_verified' => true,
                'badges' => $badges,
            ], 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiConfirmPhoneOtp failed', $e);
            $this->json(false, 'Could not verify code. Please try again.', null, 500);
        }
    }
}
