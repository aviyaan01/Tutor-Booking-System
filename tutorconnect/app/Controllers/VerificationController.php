<?php
/**
 * VerificationController: tutor verification hub (/tutor/verification) and
 * one-time email verification link send/confirm endpoints (Path A institution email & account email).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\EmailToken;
use App\Models\Institution;
use App\Models\PhoneOtp;
use App\Models\TutorLocation;
use App\Models\TutorProfile;
use App\Models\VerificationDocument;
use App\Services\Mailer;
use App\Services\Notifier;
use App\Services\RateLimiter;
use App\Services\VerificationStatus;
use App\Services\VerificationUploader;

class VerificationController extends Controller
{
    public const EMAIL_HOURLY_LIMIT = 3;
    public const EMAIL_COOLDOWN_SECONDS = 60;
    public const PHONE_COOLDOWN_SECONDS = 60;
    public const PHONE_HOURLY_LIMIT = 5;
    public const MAX_PENDING_PER_TYPE = 3;

    /**
     * GET /tutor/verification — tutor Verification Center.
     */
    public function index(): void
    {
        $tutor = $this->requireRole(['tutor'], false);

        try {
            $tutorId = (int) $tutor['id'];
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $completeness = $profileModel->evaluateSetupCompleteness($tutorId);

            if (!$completeness['complete']) {
                $missingErrors = [];
                foreach ($completeness['missing'] as $field => $info) {
                    $missingErrors[$field] = (string) ($info['message'] ?? 'This field is required.');
                }
                $cnt = count($missingErrors);
                \App\Core\Session::set('_tutor_profile_errors', $missingErrors);
                \App\Core\Session::set(
                    '_tutor_profile_gate_notice',
                    "Complete {$cnt} required profile " . ($cnt === 1 ? 'item' : 'items') . ' before continuing to verification'
                );
                $this->redirect('tutor/profile');
            }

            $eval = $this->evaluateChecklist($tutorId, $pdo);

            $this->render('tutor/verification', [
                'pageTitle' => 'Verification Center',
                'user' => $tutor,
                'profile' => $eval['profile'],
                'details' => $eval['details'],
                'badges' => $eval['badges'],
                'documents' => array_map([$this, 'serializeDocumentForTutor'], $eval['documents']),
                'checklist' => $eval,
                'stepperDone' => $completeness['stepper_done'],
            ]);
        } catch (\Throwable $e) {
            log_error('VerificationController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /api/verify/status — tutor-only live verification status snapshot (polled every 5s while visible).
     */
    public function apiStatus(): void
    {
        $tutor = $this->requireRole(['tutor'], true);

        try {
            $tutorId = (int) $tutor['id'];
            $pdo = Database::getConnection();
            $eval = $this->evaluateChecklist($tutorId, $pdo);
            $this->json(true, 'Status loaded.', $this->buildStatusPayload($eval), 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiStatus failed', $e);
            $this->json(false, 'Could not load verification status.', null, 500);
        }
    }

    /**
     * POST /api/verify/email/send — tutor-only endpoint to send a 24h single-use verification link.
     * Supports multi-domain institution matching (Path A), student/teacher emails, and academic fallback
     * (.ac.bd / .edu.bd / .edu -> admin review) when the institution has no registered domain.
     */
    public function apiSendEmail(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];
        $email = strtolower(trim((string) ($body['email'] ?? ($_POST['email'] ?? ''))));
        $scope = strtolower(trim((string) ($body['scope'] ?? ($_POST['scope'] ?? 'auto'))));

        if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(false, 'Please enter a valid email address.', null, 422);
        }

        try {
            $pdo = Database::getConnection();
            $profileModel = new TutorProfile($pdo);
            $details = $profileModel->findVerificationDetails($tutorId);

            $instId = (int) ($details['institution_id'] ?? 0);
            $registeredDomains = $instId > 0 ? (new Institution($pdo))->domainsFor($instId) : [];
            $instName = trim((string) ($details['institution_name'] ?? ($details['institution_other'] ?? 'your selected institution')));

            $emailParts = explode('@', $email, 2);
            $emailDomain = strtolower(trim($emailParts[1] ?? ''));
            $purpose = 'account_email';
            $requiresAdminReview = false;

            if (!empty($registeredDomains)) {
                if (!$this->matchesRegisteredDomains($emailDomain, $registeredDomains)) {
                    $domainLabels = implode(', ', array_map(static fn(string $d): string => '@' . $d, $registeredDomains));
                    $this->json(
                        false,
                        "Email domain must match {$instName} ({$domainLabels} or a subdomain). Please use your institution or student email, or upload your ID card (Path B).",
                        null,
                        422
                    );
                }
                $purpose = 'institution_email';
            } elseif ($scope === 'institution') {
                // Institution has no registered domain: accept academic emails (.ac.bd, .edu.bd, .edu) for admin review
                if ($this->isAcademicDomain($emailDomain)) {
                    $purpose = 'institution_email_pending';
                    $requiresAdminReview = true;
                } else {
                    $this->json(
                        false,
                        'Please use your institution or student email, or upload your ID card (Path B)',
                        null,
                        422
                    );
                }
            } else {
                // Account email card when institution has no registered domain:
                // academic emails also count as institution_email_pending; any valid email verifies account email
                if ($this->isAcademicDomain($emailDomain)) {
                    $purpose = 'institution_email_pending';
                    $requiresAdminReview = true;
                } else {
                    $purpose = 'account_email';
                }
            }

            // Rate limits: 60s resend cooldown + 3 per hour per user
            $limiter = new RateLimiter($pdo);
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

            (new EmailToken($pdo))->create($tutorId, $email, $tokenHash, $purpose, $ttlHours);

            $limiter->hit($cooldownKey);
            $limiter->hit($hourlyKey);

            $relativeLink = url('verify/email/' . $rawToken);
            $fullLink = $this->absoluteUrl($relativeLink);

            $subject = in_array($purpose, ['institution_email', 'institution_email_pending'], true)
                ? 'Verify your institution email — ' . APP_NAME
                : 'Verify your email address — ' . APP_NAME;

            $mailBody = "Hello {$tutor['name']},\n\n"
                . "Please confirm your email address by opening this one-time link (valid for {$ttlHours} hours):\n"
                . "{$fullLink}\n\n"
                . "If you did not request this, you can safely ignore this message.\n";

            (new Mailer())->sendTemplate(
                $email,
                $subject,
                'Verify your email address',
                $mailBody,
                'Verify email',
                $fullLink
            );

            $msg = $requiresAdminReview
                ? 'Verification link sent to ' . maskEmail($email) . '. Your institution has no registered email domain, so an admin will review this after confirmation.'
                : 'Verification link sent to ' . maskEmail($email) . '.';

            $resPayload = [
                'masked_email' => maskEmail($email),
                'purpose' => $purpose,
                'requires_admin_review' => $requiresAdminReview,
                'cooldown_seconds' => self::EMAIL_COOLDOWN_SECONDS,
            ];
            if (isDev() && !isProduction()) {
                $resPayload['dev_verify_url'] = $relativeLink;
            }

            $this->json(true, $msg, $resPayload, 200);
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
            $this->renderResult(false, 'This verification link is invalid or malformed.', [], 'invalid');
            return;
        }

        try {
            $tokenHash = hash('sha256', $cleanToken);
            $pdo = Database::getConnection();
            $tokenModel = new EmailToken($pdo);
            $rawRecord = $tokenModel->findByHash($tokenHash);

            if (!$rawRecord || !hash_equals((string) $rawRecord['token_hash'], $tokenHash)) {
                $this->renderResult(false, 'This verification link is invalid or no longer exists. Please request a new link.', [], 'invalid');
                return;
            }

            if (!empty($rawRecord['used_at'])) {
                $this->renderResult(false, 'This verification link has already been used. If you still need to verify, send a new link.', [], 'used');
                return;
            }

            $expiresTs = strtotime((string) $rawRecord['expires_at'] . ' UTC');
            if ($expiresTs === false || $expiresTs <= time()) {
                $this->renderResult(false, 'This verification link has expired. Please request a new verification link.', [], 'expired');
                return;
            }

            $userId = (int) $rawRecord['user_id'];
            $verifiedEmail = (string) $rawRecord['email'];
            $purpose = (string) $rawRecord['purpose'];
            $nowUtc = gmdate('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                if (!$tokenModel->markUsed((int) $rawRecord['id'])) {
                    $pdo->rollBack();
                    $this->renderResult(false, 'This verification link has already been used.', [], 'used');
                    return;
                }

                // Always mark account email_verified_at
                $uStmt = $pdo->prepare('UPDATE users SET email_verified_at = ? WHERE id = ?');
                $uStmt->execute([$nowUtc, $userId]);

                // Record institution email proof for Path A (auto or academic admin-review fallback)
                if (in_array($purpose, ['institution_email', 'institution_email_pending'], true)) {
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

            $badges = (new TutorProfile($pdo))->badges($userId);

            if ($purpose === 'institution_email') {
                $message = 'Your institution email (' . maskEmail($verifiedEmail) . ') is verified! Institution proof has been accepted automatically.';
            } elseif ($purpose === 'institution_email_pending') {
                $message = 'Your academic email (' . maskEmail($verifiedEmail) . ') is confirmed! Your institution has no registered email domain, so an admin will review this when you submit.';
            } else {
                $message = 'Your email address (' . maskEmail($verifiedEmail) . ') has been verified.';
            }

            flash('success', $message);
            $this->renderResult(true, $message, $badges, 'ok');
        } catch (\Throwable $e) {
            log_error('VerificationController::confirmEmail failed', $e);
            $this->renderResult(false, 'Something went wrong while verifying your email. Please try again.', [], 'error');
        }
    }

    private function renderResult(bool $ok, string $message, array $badges = [], string $reason = ''): void
    {
        if (!$ok) {
            http_response_code(400);
        }
        $this->render('tutor/verify_email_result', [
            'pageTitle' => $ok ? 'Email Verified' : 'Verification Link Invalid',
            'ok' => $ok,
            'message' => $message,
            'badges' => $badges,
            'reason' => $reason,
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
     * POST /api/verify/phone/send — tutor-only 6-digit OTP delivery (Phone verification (OTP)).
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

            // Append OTP delivery record to storage/logs/otp.log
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
            if (isDev() && !isProduction()) {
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
                    $this->json(
                        false,
                        'Too many wrong attempts. This code is locked — please request a new code.',
                        ['remaining_attempts' => 0, 'locked' => true],
                        422
                    );
                }
                $left = $maxAttempts - $attempts;
                $this->json(
                    false,
                    "Incorrect verification code. {$left} " . ($left === 1 ? 'attempt' : 'attempts') . ' remaining.',
                    ['remaining_attempts' => $left, 'locked' => false],
                    422
                );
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

            $eval = $this->evaluateChecklist($tutorId, $pdo);

            $this->json(true, 'Phone number verified!', [
                'phone' => $verifiedPhone,
                'masked_phone' => self::maskPhone($verifiedPhone),
                'phone_verified' => true,
                'badges' => $eval['badges'],
                'status' => $this->buildStatusPayload($eval),
            ], 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiConfirmPhoneOtp failed', $e);
            $this->json(false, 'Could not verify code. Please try again.', null, 500);
        }
    }

    /**
     * GET /api/verify/documents — list the authenticated tutor's own documents (never exposes file_path or id_hash).
     */
    public function apiListDocuments(): void
    {
        $tutor = $this->requireRole(['tutor'], true);

        try {
            $docs = (new VerificationDocument())->forUser((int) $tutor['id']);
            $serialized = array_map([$this, 'serializeDocumentForTutor'], $docs);

            $this->json(true, 'OK', [
                'documents' => $serialized,
            ], 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiListDocuments failed', $e);
            $this->json(false, 'Could not load your uploaded documents.', null, 500);
        }
    }

    /**
     * POST /api/verify/documents — multipart upload of an identity document (tutor-only, CSRF).
     * Replaces any previous pending upload of the same doc_type (deleting the old file).
     */
    public function apiUploadDocument(): void
    {
        $tutor = $this->requireRole(['tutor'], true);

        // Guard against oversized multipart payloads that PHP empties before CSRF/input parsing
        if ($this->exceededPostMaxSize()) {
            $maxMb = (int) round((defined('MAX_VERIFICATION_BYTES') ? MAX_VERIFICATION_BYTES : 5 * 1024 * 1024) / (1024 * 1024));
            $this->json(false, "Uploaded file exceeds the maximum allowed size of {$maxMb} MB.", null, 413);
        }

        $this->requireCsrf(true);

        $tutorId = (int) $tutor['id'];
        $docType = strtolower(trim((string) ($_POST['doc_type'] ?? '')));
        if (!in_array($docType, VerificationDocument::VALID_DOC_TYPES, true)) {
            $this->json(false, 'Please select a valid document type.', null, 422);
        }

        $consentRaw = strtolower(trim((string) ($_POST['consent'] ?? '')));
        if (!in_array($consentRaw, ['1', 'true', 'on', 'yes'], true)) {
            $this->json(false, 'Please confirm consent before uploading verification documents.', null, 422);
        }

        // Compute salted SHA-256 hash + last 4 characters of optional ID number, then discard raw input immediately
        $idHash = null;
        $idLast4 = null;
        $rawIdNumber = (string) ($_POST['id_number'] ?? '');
        $normalizedId = strtoupper((string) preg_replace('/[\s\-]+/', '', trim($rawIdNumber)));
        unset($rawIdNumber);

        if ($normalizedId !== '') {
            if (!preg_match('/^[A-Z0-9\/._]{4,64}$/', $normalizedId)) {
                unset($normalizedId);
                $this->json(
                    false,
                    'ID number must be 4 to 64 characters (letters, digits, /, ., or _).',
                    null,
                    422
                );
            }
            $salt = defined('ID_HASH_SALT') ? (string) ID_HASH_SALT : '';
            $idHash = hash('sha256', $salt . $normalizedId);
            $idLast4 = mb_substr($normalizedId, -4);
        }
        unset($normalizedId);

        try {
            $pdo = Database::getConnection();
            $details = (new TutorProfile($pdo))->findVerificationDetails($tutorId);
            $tutorType = strtolower(trim((string) ($details['tutor_type'] ?? '')));

            if ($docType === 'teacher_id' && $tutorType !== 'teacher') {
                $msg = $tutorType === 'student'
                    ? 'Student tutors should upload a Student ID rather than a Teacher ID.'
                    : 'Please select Teacher or Student tutor on your profile before uploading an ID card.';
                $this->json(false, $msg, null, 422);
            }
            if ($docType === 'student_id' && $tutorType !== 'student') {
                $msg = $tutorType === 'teacher'
                    ? 'Teachers should upload a Teacher ID rather than a Student ID.'
                    : 'Please select Teacher or Student tutor on your profile before uploading an ID card.';
                $this->json(false, $msg, null, 422);
            }

            $docModel = new VerificationDocument($pdo);
            $existingPending = $docModel->pendingForUserByType($tutorId, $docType);
            if (count($existingPending) >= self::MAX_PENDING_PER_TYPE) {
                $this->json(
                    false,
                    'You have reached the limit of ' . self::MAX_PENDING_PER_TYPE . ' pending documents for this type.',
                    null,
                    422
                );
            }

            $uploader = new VerificationUploader();
            $file = $_FILES['file'] ?? [];
            $upload = $uploader->upload($tutorId, is_array($file) ? $file : []);
            if (!$upload['ok']) {
                $this->json(false, $upload['message'], null, 422);
            }

            $originalName = null;
            if (is_array($file) && !empty($file['name'])) {
                $safeBase = basename(str_replace('\\', '/', (string) $file['name']));
                $originalName = $safeBase !== '' ? mb_substr($safeBase, 0, 150) : null;
            }

            $oldPaths = [];
            $newDocId = 0;

            $pdo->beginTransaction();
            try {
                // Replace any previous pending document of the same type
                foreach ($existingPending as $prev) {
                    if (!empty($prev['file_path'])) {
                        $oldPaths[] = (string) $prev['file_path'];
                    }
                    $docModel->deletePendingById((int) $prev['id'], $tutorId);
                }

                $newDocId = $docModel->create([
                    'user_id' => $tutorId,
                    'doc_type' => $docType,
                    'file_path' => $upload['path'],
                    'original_name' => $originalName,
                    'id_hash' => $idHash,
                    'id_last4' => $idLast4,
                    'consent_at' => gmdate('Y-m-d H:i:s'),
                    'status' => 'pending',
                ]);

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $uploader->deleteFile($upload['path']);
                throw $txErr;
            }

            // Delete replaced pending file(s) from disk after transaction commit
            foreach ($oldPaths as $oldPath) {
                $uploader->deleteFile($oldPath);
            }

            $allDocs = array_map([$this, 'serializeDocumentForTutor'], $docModel->forUser($tutorId));
            $createdDoc = null;
            foreach ($allDocs as $item) {
                if ((int) $item['id'] === $newDocId) {
                    $createdDoc = $item;
                    break;
                }
            }

            $message = !empty($oldPaths)
                ? 'Previous pending document replaced and uploaded for review.'
                : 'Document uploaded for verification review.';

            $this->json(true, $message, [
                'document' => $createdDoc,
                'documents' => $allDocs,
                'replaced' => !empty($oldPaths),
            ], 201);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiUploadDocument failed', $e);
            $this->json(false, 'Could not upload your document. Please try again.', null, 500);
        }
    }

    /**
     * Strip private fields (file_path, id_hash) so tutors only ever see status metadata.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function serializeDocumentForTutor(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'doc_type' => (string) ($row['doc_type'] ?? ''),
            'status' => (string) ($row['status'] ?? 'pending'),
            'reject_reason' => $row['reject_reason'] ?? null,
            'id_last4' => $row['id_last4'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'reviewed_at' => $row['reviewed_at'] ?? null,
        ];
    }

    /**
     * Detect when a multipart POST exceeds PHP's post_max_size (causing empty $_POST and $_FILES).
     */
    private function exceededPostMaxSize(): bool
    {
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength <= 0 || !empty($_POST) || !empty($_FILES)) {
            return false;
        }
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            return false;
        }
        $postMax = $this->parseIniBytes((string) ini_get('post_max_size'));
        return $postMax > 0 && $contentLength > $postMax;
    }

    private function parseIniBytes(string $val): int
    {
        $trimmed = trim($val);
        if ($trimmed === '') {
            return 0;
        }
        $unit = strtolower(substr($trimmed, -1));
        $num = (float) $trimmed;
        return match ($unit) {
            'g' => (int) ($num * 1024 * 1024 * 1024),
            'm' => (int) ($num * 1024 * 1024),
            'k' => (int) ($num * 1024),
            default => (int) $num,
        };
    }

    /**
     * POST /api/verify/submit — server-authoritative verification submission.
     * Re-checks all master requirements. Path A -> immediate 'verified'; Path B -> 'pending' + notify admins.
     */
    public function apiSubmit(): void
    {
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $tutorId = (int) $tutor['id'];

        try {
            $pdo = Database::getConnection();
            $eval = $this->evaluateChecklist($tutorId, $pdo);
            $currentStatus = (string) $eval['verification_status'];

            if ($currentStatus === VerificationStatus::VERIFIED) {
                $this->json(false, 'Your tutor profile is already verified.', [
                    'verification_status' => $currentStatus,
                    'badges' => $eval['badges'],
                ], 422);
            }

            if (!empty($eval['missing'])) {
                $this->json(
                    false,
                    'Please complete all required steps before submitting: ' . implode(' ', $eval['missing']),
                    ['missing' => $eval['missing']],
                    422
                );
            }

            if ($currentStatus === VerificationStatus::PENDING && !$eval['has_path_a']) {
                $this->json(false, 'Your verification request is already pending administrator review.', [
                    'verification_status' => $currentStatus,
                    'badges' => $eval['badges'],
                ], 422);
            }

            $profileModel = new TutorProfile($pdo);
            $nowUtc = gmdate('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                // Step 1: transition to pending if not already pending
                if ($currentStatus !== VerificationStatus::PENDING) {
                    $profileModel->setVerificationStatus($tutorId, VerificationStatus::PENDING);
                }
                $profileModel->saveVerificationState($tutorId, [
                    'verification_submitted_at' => $nowUtc,
                ]);

                // Step 2: Path A proof present -> transition pending -> verified immediately (verified = 1)
                if ($eval['has_path_a']) {
                    $profileModel->setVerificationStatus($tutorId, VerificationStatus::VERIFIED);
                    $finalStatus = VerificationStatus::VERIFIED;
                    $pathUsed = 'A';
                } else {
                    $finalStatus = VerificationStatus::PENDING;
                    $pathUsed = 'B';
                }

                $pdo->commit();
            } catch (\Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            $notifier = new Notifier($pdo);
            if ($finalStatus === VerificationStatus::VERIFIED) {
                $notifier->tutorVerificationApproved($tutorId);
                $message = 'Your tutor profile is now verified! Students can find and book your open slots.';
            } else {
                $tutorName = trim((string) ($tutor['name'] ?? 'A tutor'));
                $notifier->notifyAdmins("New tutor verification submitted by {$tutorName}. Please review in the admin verification queue.");
                $message = 'Verification submitted! An administrator will review your identity document shortly.';
            }

            $badges = $profileModel->badges($tutorId);

            $this->json(true, $message, [
                'verification_status' => $finalStatus,
                'path' => $pathUsed,
                'submitted_at' => $nowUtc,
                'badges' => $badges,
            ], 200);
        } catch (\Throwable $e) {
            log_error('VerificationController::apiSubmit failed', $e);
            $this->json(false, 'Could not submit verification right now. Please try again.', null, 500);
        }
    }

    /**
     * Evaluate all 5 Verification Center steps and server-authoritative submission requirements.
     *
     * @return array<string, mixed>
     */
    private function evaluateChecklist(int $tutorId, \PDO $pdo): array
    {
        $profileModel = new TutorProfile($pdo);
        $profile = $profileModel->findByUserId($tutorId) ?? [];
        $details = $profileModel->findVerificationDetails($tutorId);
        $badges = $profileModel->badges($tutorId);
        $documents = (new VerificationDocument($pdo))->forUser($tutorId);

        $tutorType = strtolower(trim((string) ($details['tutor_type'] ?? '')));
        $hasInstitution = !empty($details['institution_id']) || trim((string) ($details['institution_other'] ?? '')) !== '';
        $isAdult = !empty($details['is_adult_confirmed']);
        $studentValidOk = true;
        if ($tutorType === 'student') {
            $validUntil = trim((string) ($details['student_valid_until'] ?? ''));
            $studentValidOk = ($validUntil !== '' && strtotime($validUntil) !== false && strtotime($validUntil) > strtotime(date('Y-m-d')));
        }

        $hasBio = mb_strlen(trim((string) ($profile['bio'] ?? ''))) >= 10;
        $hasSubjects = !empty($profile['subject_ids']);
        if (!$hasSubjects) {
            try {
                $hasSubjects = !empty((new \App\Models\Subject($pdo))->pendingForTutor($tutorId));
            } catch (\Throwable $e) {
                $hasSubjects = false;
            }
        }
        $minRate = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 100.0;
        $maxRate = defined('MAX_HOURLY_RATE') ? (float) MAX_HOURLY_RATE : 20000.0;
        $rateVal = (float) ($profile['hourly_rate'] ?? 0);
        $hasRate = $rateVal >= $minRate && $rateVal <= $maxRate;

        $step1Missing = [];
        if (!in_array($tutorType, ['teacher', 'student'], true)) {
            $step1Missing[] = 'Select Teacher or Student tutor on your profile.';
        }
        if (!$hasInstitution) {
            $step1Missing[] = 'Choose your institution on your profile.';
        }
        if ($tutorType === 'student' && !$studentValidOk) {
            $step1Missing[] = 'Set a valid future "Student status valid until" date on your profile.';
        }
        if (!$isAdult) {
            $step1Missing[] = 'Confirm that you are 18 years or older on your profile.';
        }
        if (!$hasBio) {
            $step1Missing[] = 'Add a short bio on your profile.';
        }
        if (!$hasSubjects) {
            $step1Missing[] = 'Select at least one subject you teach on your profile.';
        }
        if (!$hasRate) {
            $step1Missing[] = 'Set your hourly rate (greater than 0) on your profile.';
        }

        $step1Status = empty($step1Missing) ? 'done' : 'todo';

        // Step 2: Email verified
        $emailVerified = !empty($details['email_verified_at']);
        $step2Status = $emailVerified ? 'done' : 'todo';

        // Step 3: Phone verified (OTP)
        $phoneVerified = !empty($details['phone_verified_at']);
        $step3Status = $phoneVerified ? 'done' : 'todo';

        // Step 4: Institution proof (Path A registered domain auto-accept, Path A academic fallback -> pending admin review, or Path B required ID card)
        $instId = (int) ($details['institution_id'] ?? 0);
        $registeredDomains = $instId > 0 ? (new Institution($pdo))->domainsFor($instId) : [];
        $instEmail = strtolower(trim((string) ($details['institution_email'] ?? '')));
        $instEmailVerifiedAt = !empty($details['institution_email_verified_at']);
        $instEmailDomain = '';
        if ($instEmail !== '' && strpos($instEmail, '@') !== false) {
            $instEmailDomain = strtolower(trim(explode('@', $instEmail, 2)[1] ?? ''));
        }

        $hasPathAAuto = $instEmailVerifiedAt
            && !empty($registeredDomains)
            && $this->matchesRegisteredDomains($instEmailDomain, $registeredDomains);
        $hasPathAPending = $instEmailVerifiedAt && !$hasPathAAuto;
        $hasPathA = $hasPathAAuto;

        $requiredDocType = $tutorType === 'student' ? 'student_id' : ($tutorType === 'teacher' ? 'teacher_id' : '');
        $hasApprovedIdDoc = false;
        $hasPendingIdDoc = false;
        $hasRejectedIdDoc = false;
        $latestRejectReason = null;

        foreach ($documents as $doc) {
            $dType = (string) ($doc['doc_type'] ?? '');
            $dStatus = (string) ($doc['status'] ?? '');
            if ($dStatus === 'rejected' && $latestRejectReason === null && !empty($doc['reject_reason'])) {
                $latestRejectReason = (string) $doc['reject_reason'];
            }
            if ($requiredDocType !== '' && $dType === $requiredDocType) {
                if ($dStatus === 'approved') {
                    $hasApprovedIdDoc = true;
                } elseif ($dStatus === 'pending') {
                    $hasPendingIdDoc = true;
                } elseif ($dStatus === 'rejected') {
                    $hasRejectedIdDoc = true;
                }
            }
        }

        $hasPathBDoc = $hasApprovedIdDoc || $hasPendingIdDoc;
        if ($hasPathAAuto || $hasApprovedIdDoc) {
            $step4Status = 'done';
        } elseif ($hasPathAPending || $hasPendingIdDoc) {
            $step4Status = 'pending';
        } elseif ($hasRejectedIdDoc) {
            $step4Status = 'rejected';
        } else {
            $step4Status = 'todo';
        }

        // Step 5: Teaching areas & venues (done for online-only or when >= 1 area and >= 1 venue saved)
        $mode = strtolower(trim((string) ($profile['mode'] ?? 'online')));
        $savedAreas = [];
        try {
            $savedAreas = (new TutorLocation($pdo))->forTutor($tutorId);
        } catch (\Throwable $e) {
            $savedAreas = [];
        }
        $rawVenues = trim((string) ($details['teaching_venues'] ?? ''));
        $savedVenues = $rawVenues !== '' ? array_values(array_filter(array_map('trim', explode(',', $rawVenues)))) : [];
        $step5Status = ($mode === 'online' || (!empty($savedAreas) && !empty($savedVenues))) ? 'done' : 'todo';

        // Missing requirements for server-side submission
        $missing = $step1Missing;
        $incompleteSteps = [];
        if (!empty($step1Missing)) {
            $incompleteSteps[] = [
                'key' => 'profile',
                'card_id' => 'stepProfileCard',
                'chip_id' => 'stepProfileStatusChip',
                'label' => 'Profile details',
                'message' => 'Complete all required profile details (Step 1).',
            ];
        }
        if (!$emailVerified) {
            $msg = 'Verify your email address (Step 2).';
            $missing[] = $msg;
            $incompleteSteps[] = [
                'key' => 'email',
                'card_id' => 'emailVerifyCard',
                'chip_id' => 'stepEmailStatusChip',
                'label' => 'Email verification',
                'message' => $msg,
            ];
        }
        if (!$phoneVerified) {
            $msg = 'Verify your phone number via OTP (Step 3).';
            $missing[] = $msg;
            $incompleteSteps[] = [
                'key' => 'phone',
                'card_id' => 'phoneVerifyCard',
                'chip_id' => 'phoneVerifyStatusChip',
                'label' => 'Phone verification (OTP)',
                'message' => $msg,
            ];
        }
        if (!$hasPathA && !$hasPathAPending && !$hasPathBDoc) {
            $msg = $tutorType === 'student'
                ? 'Provide institution proof: verify your institution email (Path A) or upload your Student ID card (Path B).'
                : 'Provide institution proof: verify your institution email (Path A) or upload your Teacher ID card (Path B).';
            $missing[] = $msg;
            $incompleteSteps[] = [
                'key' => 'proof',
                'card_id' => 'docUploadCard',
                'chip_id' => 'stepProofStatusChip',
                'label' => 'Institution proof',
                'message' => $msg,
            ];
        }
        if ($step5Status !== 'done') {
            $msg = 'Select at least one teaching area and one meeting venue for in-person sessions (Step 5).';
            $missing[] = $msg;
            $incompleteSteps[] = [
                'key' => 'areas',
                'card_id' => 'stepAreasCard',
                'chip_id' => 'stepAreasStatusChip',
                'label' => 'Teaching areas & venues',
                'message' => $msg,
            ];
        }

        // Count completed steps (out of 5)
        $doneCount = 0;
        foreach ([$step1Status, $step2Status, $step3Status, $step4Status, $step5Status] as $st) {
            if ($st === 'done') {
                $doneCount++;
            }
        }

        $verificationStatus = (string) ($details['verification_status'] ?? VerificationStatus::UNVERIFIED);

        // If rejected and no doc reject_reason found, check latest audit_logs reject reason
        if ($verificationStatus === VerificationStatus::REJECTED && $latestRejectReason === null) {
            try {
                $aStmt = $pdo->prepare(
                    'SELECT details FROM audit_logs
                     WHERE target_type = ? AND target_id = ? AND action IN (?, ?)
                     ORDER BY created_at DESC, id DESC
                     LIMIT 1'
                );
                $aStmt->execute(['tutor', $tutorId, 'tutor_reject', 'verification_reject']);
                $aRow = $aStmt->fetch();
                if ($aRow && !empty($aRow['details'])) {
                    $decoded = json_decode((string) $aRow['details'], true);
                    if (is_array($decoded) && !empty($decoded['reason'])) {
                        $latestRejectReason = (string) $decoded['reason'];
                    }
                }
            } catch (\Throwable $e) {
                // Ignore if audit_logs unavailable
            }
        }

        $canSubmit = empty($missing)
            && $verificationStatus !== VerificationStatus::VERIFIED
            && !($verificationStatus === VerificationStatus::PENDING && !$hasPathA);

        return [
            'profile' => $profile,
            'details' => $details,
            'badges' => $badges,
            'documents' => $documents,
            'verification_status' => $verificationStatus,
            'steps' => [
                'profile' => $step1Status,
                'email' => $step2Status,
                'phone' => $step3Status,
                'proof' => $step4Status,
                'areas' => $step5Status,
            ],
            'step1_missing' => $step1Missing,
            'done_count' => $doneCount,
            'total_steps' => 5,
            'missing' => $missing,
            'incomplete_steps' => $incompleteSteps,
            'can_submit' => $canSubmit,
            'has_path_a' => $hasPathA,
            'has_path_a_pending' => $hasPathAPending,
            'has_path_b_doc' => $hasPathBDoc,
            'registered_domains' => $registeredDomains,
            'masked_phone' => !empty($details['phone']) ? self::maskPhone((string) $details['phone']) : '',
            'masked_email' => !empty($profile['email']) ? maskEmail((string) $profile['email']) : '',
            'required_doc_type' => $requiredDocType,
            'reject_reason' => $latestRejectReason,
            'mode' => $mode,
            'saved_areas' => $savedAreas,
            'saved_venues' => $savedVenues,
            'saved_areas_count' => count($savedAreas),
        ];
    }

    private function matchesRegisteredDomains(string $emailDomain, array $registeredDomains): bool
    {
        $clean = strtolower(trim($emailDomain));
        if ($clean === '') {
            return false;
        }
        foreach ($registeredDomains as $dom) {
            $d = strtolower(ltrim(trim((string) $dom), '@'));
            if ($d === '') {
                continue;
            }
            if ($clean === $d || str_ends_with($clean, '.' . $d)) {
                return true;
            }
        }
        return false;
    }

    private function isAcademicDomain(string $emailDomain): bool
    {
        $clean = strtolower(trim($emailDomain));
        if ($clean === '' || strpos($clean, '.') === false) {
            return false;
        }
        return str_ends_with($clean, '.ac.bd')
            || str_ends_with($clean, '.edu.bd')
            || str_ends_with($clean, '.edu');
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            $local = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            $local = $digits;
        } else {
            return $phone;
        }
        return substr($local, 0, 3) . '******' . substr($local, -2);
    }

    /**
     * Build a compact, safe JSON payload for GET /api/verify/status and live client updates.
     */
    private function buildStatusPayload(array $eval): array
    {
        $details = $eval['details'] ?? [];
        $steps = $eval['steps'] ?? [];
        $doneCount = (int) ($eval['done_count'] ?? 0);
        $totalSteps = (int) ($eval['total_steps'] ?? 5);
        $progressPct = $totalSteps > 0 ? (int) round(($doneCount / $totalSteps) * 100) : 0;

        return [
            'verification_status' => (string) ($eval['verification_status'] ?? VerificationStatus::UNVERIFIED),
            'steps' => $steps,
            'done_count' => $doneCount,
            'total_steps' => $totalSteps,
            'progress_pct' => $progressPct,
            'email_verified' => !empty($details['email_verified_at']),
            'masked_email' => (string) ($eval['masked_email'] ?? ''),
            'phone_verified' => !empty($details['phone_verified_at']),
            'masked_phone' => (string) ($eval['masked_phone'] ?? ''),
            'inst_email_verified' => !empty($details['institution_email_verified_at']),
            'inst_email_masked' => !empty($details['institution_email']) ? maskEmail((string) $details['institution_email']) : '',
            'has_path_a' => !empty($eval['has_path_a']),
            'has_path_a_pending' => !empty($eval['has_path_a_pending']),
            'can_submit' => !empty($eval['can_submit']),
            'incomplete_steps' => $eval['incomplete_steps'] ?? [],
        ];
    }
}
