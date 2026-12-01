<?php
/**
 * Tutor Verification Page (GET /tutor/verification).
 * Currently includes the Email verification card (expanded in subsequent steps).
 */

$user = $user ?? auth();
$details = $details ?? [];
$badges = $badges ?? [];

$instDomain = trim((string) ($details['institution_domain'] ?? ''));
$instName = trim((string) ($details['institution_name'] ?? ($details['institution_other'] ?? '')));
$emailVerified = !empty($badges['email_verified']);
$phoneVerified = !empty($badges['phone_verified']);
$instEmailVerified = !empty($details['institution_email_verified_at']);
$storedPhone = trim((string) ($details['phone'] ?? ''));

$defaultEmail = $instDomain !== ''
    ? (string) ($details['institution_email'] ?? '')
    : (string) ($user['email'] ?? '');

$headerEyebrow = 'Tutor trust & verification';
$headerTitle = 'Tutor verification';
$headerSubtitle = 'Verify your email, phone, and institution affiliation to earn your Verified badge.';
$headerActionLabel = 'Edit tutor profile';
$headerActionUrl = url('tutor/profile');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-person-badge';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="row g-4 align-items-start">
    <div class="col-12 col-lg-8 vstack gap-4">
        <!-- Email Verification Card -->
        <section class="card tc-card" id="emailVerifyCard" aria-labelledby="emailVerifyHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 1</span>
                        <h2 id="emailVerifyHeading" class="tc-section-serif h4 mb-0">Email verification</h2>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <?php if ($instEmailVerified): ?>
                            <span class="tc-badge tc-badge-confirmed">
                                <i class="bi bi-patch-check-fill me-1" aria-hidden="true"></i>Institution email verified
                            </span>
                        <?php elseif ($emailVerified): ?>
                            <span class="tc-badge tc-badge-confirmed">
                                <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Email verified
                            </span>
                        <?php else: ?>
                            <span class="tc-badge tc-badge-pending">
                                <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Not verified
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($instDomain !== ''): ?>
                    <p class="small text-body-secondary mb-3">
                        Because you selected <strong><?= e($instName) ?></strong>, enter your institutional email ending in
                        <code>@<?= e($instDomain) ?></code> (or a subdomain). Confirming this link automatically accepts your institution proof (Path A).
                    </p>
                <?php else: ?>
                    <p class="small text-body-secondary mb-3">
                        Confirm your email address using a one-time verification link (valid for 24 hours).
                    </p>
                <?php endif; ?>

                <form id="verifyEmailForm" novalidate>
                    <div class="row g-2 align-items-start">
                        <div class="col-12 col-sm">
                            <label for="verifyEmailInput" class="visually-hidden">Email address</label>
                            <input
                                type="email"
                                id="verifyEmailInput"
                                name="email"
                                class="form-control"
                                maxlength="150"
                                value="<?= e($defaultEmail) ?>"
                                placeholder="<?= $instDomain !== '' ? 'your.name@' . e($instDomain) : 'you@example.com' ?>"
                                required
                            >
                            <div class="invalid-feedback" id="verifyEmailError">Please enter a valid email address.</div>
                        </div>
                        <div class="col-12 col-sm-auto">
                            <button type="submit" id="sendEmailVerifyBtn" class="btn btn-primary w-100">
                                <i class="bi bi-envelope-check me-1" aria-hidden="true"></i>Send link
                            </button>
                        </div>
                    </div>
                </form>

                <div id="emailSentFeedback" class="small text-body-secondary mt-3 d-none" aria-live="polite"></div>

                <?php if (isDev()): ?>
                    <div class="alert tc-alert tc-alert-info py-2 px-3 small mt-3 mb-0" role="note">
                        <i class="bi bi-terminal tc-alert-icon" aria-hidden="true"></i>
                        <div class="tc-alert-body">
                            <strong>Development mode:</strong> Outgoing emails are simulated and appended to
                            <code>storage/logs/mail.log</code>.
                            <div id="devEmailLinkWrap" class="mt-2 d-none">
                                <a href="#" id="devEmailLinkAnchor" class="fw-semibold text-decoration-none">
                                    Open simulated verification link &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Phone Verification (OTP) Card -->
        <section class="card tc-card" id="phoneVerifyCard" aria-labelledby="phoneVerifyHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 2</span>
                        <h2 id="phoneVerifyHeading" class="tc-section-serif h4 mb-0">Phone verification (OTP)</h2>
                    </div>

                    <span id="phoneVerifyStatusChip" class="tc-badge <?= $phoneVerified ? 'tc-badge-confirmed' : 'tc-badge-pending' ?>">
                        <i class="bi <?= $phoneVerified ? 'bi-check-circle-fill' : 'bi-hourglass-split' ?> me-1" aria-hidden="true"></i>
                        <span id="phoneVerifyStatusText"><?= $phoneVerified ? 'Verified' : 'Not verified' ?></span>
                    </span>
                </div>

                <p class="small text-body-secondary mb-3">
                    Enter your Bangladesh mobile number (<code>01XXXXXXXXX</code> or <code>+8801XXXXXXXXX</code>) to receive a 6-digit one-time verification code (valid for 5 minutes).
                </p>

                <form id="sendPhoneOtpForm" novalidate>
                    <div class="row g-2 align-items-start">
                        <div class="col-12 col-sm">
                            <label for="verifyPhoneInput" class="visually-hidden">Bangladesh mobile number</label>
                            <input
                                type="tel"
                                id="verifyPhoneInput"
                                name="phone"
                                class="form-control"
                                maxlength="20"
                                value="<?= e($storedPhone) ?>"
                                placeholder="017XXXXXXXX"
                                required
                            >
                            <div class="invalid-feedback" id="verifyPhoneError">Please enter a valid Bangladesh mobile number.</div>
                        </div>
                        <div class="col-12 col-sm-auto">
                            <button type="submit" id="sendPhoneOtpBtn" class="btn btn-primary w-100">
                                <i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Send code
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Dev-only OTP display (populated ONLY when backend returns dev_code in development) -->
                <div id="devOtpBox" class="alert tc-alert tc-alert-info py-2 px-3 small mt-3 mb-0 d-none" role="note" aria-live="polite">
                    <i class="bi bi-terminal tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body" id="devOtpText"></div>
                </div>

                <!-- 6-Box OTP Code Input -->
                <form id="confirmPhoneOtpForm" class="mt-3 pt-3 border-top d-none" novalidate>
                    <label class="form-label small fw-semibold d-block mb-2" for="otpDigit0">
                        Enter the 6-digit verification code
                    </label>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="otpBoxesWrap">
                        <?php for ($d = 0; $d < 6; $d++): ?>
                            <input
                                type="text"
                                id="otpDigit<?= $d ?>"
                                class="form-control text-center fw-bold tc-otp-digit"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                maxlength="1"
                                autocomplete="<?= $d === 0 ? 'one-time-code' : 'off' ?>"
                                aria-label="Digit <?= $d + 1 ?> of 6"
                            >
                        <?php endfor; ?>
                    </div>
                    <div id="otpConfirmError" class="small text-danger mb-2 d-none" role="alert"></div>
                    <button type="submit" id="confirmPhoneOtpBtn" class="btn btn-primary">
                        <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Verify code
                    </button>
                </form>

                <?php if (isDev()): ?>
                    <div class="small text-body-secondary mt-3">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Development mode: OTP codes are simulated and logged to <code>storage/logs/otp.log</code>.
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-12 col-lg-4">
        <aside class="card tc-card p-4">
            <span class="tc-eyebrow mb-1">Summary</span>
            <h2 class="tc-section-serif h5 mb-3">Verification checklist</h2>
            <ul class="list-unstyled small mb-0 d-flex flex-column gap-2">
                <li class="d-flex align-items-center gap-2">
                    <i class="bi <?= $emailVerified ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>Email verified</span>
                </li>
                <li class="d-flex align-items-center gap-2" id="checklistPhoneItem">
                    <i id="checklistPhoneIcon" class="bi <?= $phoneVerified ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>Phone verification (OTP)</span>
                </li>
                <li class="d-flex align-items-center gap-2">
                    <i class="bi <?= !empty($badges['institution_verified']) ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>Institution proof accepted</span>
                </li>
            </ul>
        </aside>
    </div>
</div>

<script src="<?= e(asset('js/tutor-verification.js')) ?>" defer></script>
