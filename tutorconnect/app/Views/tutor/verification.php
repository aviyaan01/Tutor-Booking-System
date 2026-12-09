<?php
/**
 * Tutor Verification Center (GET /tutor/verification).
 * Progress header, 5 checklist cards (Profile, Email, Phone OTP, Institution proof Path A/B tabs,
 * Teaching areas placeholder), and Submit for review area.
 */

$user = $user ?? auth();
$profile = $profile ?? [];
$details = $details ?? [];
$badges = $badges ?? [];
$documents = $documents ?? [];
$checklist = $checklist ?? [];

$steps = $checklist['steps'] ?? [
    'profile' => 'todo',
    'email' => 'todo',
    'phone' => 'todo',
    'proof' => 'todo',
    'areas' => 'todo',
];
$doneCount = (int) ($checklist['done_count'] ?? 0);
$totalSteps = (int) ($checklist['total_steps'] ?? 5);
$progressPct = $totalSteps > 0 ? (int) round(($doneCount / $totalSteps) * 100) : 0;
$missingItems = is_array($checklist['missing'] ?? null) ? $checklist['missing'] : [];
$step1Missing = is_array($checklist['step1_missing'] ?? null) ? $checklist['step1_missing'] : [];
$canSubmit = !empty($checklist['can_submit']);
$hasPathA = !empty($checklist['has_path_a']);
$hasPathAPending = !empty($checklist['has_path_a_pending']);
$registeredDomains = is_array($checklist['registered_domains'] ?? null) ? $checklist['registered_domains'] : [];
$maskedPhone = (string) ($checklist['masked_phone'] ?? '');
$maskedAccountEmail = (string) ($checklist['masked_email'] ?? (!empty($user['email']) ? maskEmail((string) $user['email']) : ''));
$rejectReason = $checklist['reject_reason'] ?? null;
$verificationStatus = (string) ($checklist['verification_status'] ?? ($details['verification_status'] ?? 'unverified'));
$mode = (string) ($checklist['mode'] ?? ($profile['mode'] ?? 'online'));
$savedAreasCount = (int) ($checklist['saved_areas_count'] ?? 0);

$instDomain = !empty($registeredDomains) ? (string) $registeredDomains[0] : trim((string) ($details['institution_domain'] ?? ''));
$instName = trim((string) ($details['institution_name'] ?? ($details['institution_other'] ?? '')));
$tutorType = strtolower(trim((string) ($details['tutor_type'] ?? '')));
$emailVerified = !empty($badges['email_verified']);
$phoneVerified = !empty($badges['phone_verified']);
$instEmailVerified = !empty($details['institution_email_verified_at']);
$storedPhone = trim((string) ($details['phone'] ?? ''));

$defaultEmail = !empty($registeredDomains)
    ? (string) ($details['institution_email'] ?? '')
    : (string) ($user['email'] ?? '');

$docTypeLabels = [
    'teacher_id' => 'Teacher ID card',
    'student_id' => 'Student ID card',
    'selfie' => 'Selfie with ID',
    'certificate' => 'Institution certificate / appointment letter',
];

$availableDocTypes = [];
if ($tutorType === 'teacher') {
    $availableDocTypes['teacher_id'] = 'Teacher ID card (required for Path B)';
} elseif ($tutorType === 'student') {
    $availableDocTypes['student_id'] = 'Student ID card (required for Path B)';
}
$availableDocTypes['selfie'] = 'Selfie with ID (optional)';
$availableDocTypes['certificate'] = 'Institution certificate / appointment letter (optional)';

$renderStepChip = static function (string $state, string $id = ''): string {
    $idAttr = $id !== '' ? ' id="' . e($id) . '"' : '';
    return match ($state) {
        'done' => '<span' . $idAttr . ' class="tc-status-chip tc-status-chip-done"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Done</span></span>',
        'pending' => '<span' . $idAttr . ' class="tc-status-chip tc-status-chip-pending"><i class="bi bi-hourglass-split" aria-hidden="true"></i><span>Pending</span></span>',
        'required' => '<span' . $idAttr . ' class="tc-status-chip tc-status-chip-required"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span>Required</span></span>',
        'rejected' => '<span' . $idAttr . ' class="tc-status-chip tc-status-chip-rejected"><i class="bi bi-x-circle-fill" aria-hidden="true"></i><span>Rejected</span></span>',
        default => '<span' . $idAttr . ' class="tc-status-chip tc-status-chip-todo"><i class="bi bi-circle" aria-hidden="true"></i><span>To do</span></span>',
    };
};

$statusMeta = match ($verificationStatus) {
    'verified' => [
        'label' => 'Verified',
        'badge' => 'tc-status-chip-done',
        'icon' => 'bi-patch-check-fill',
        'desc' => 'Your tutor profile is verified and live in public search. Students can discover and book your open slots.',
    ],
    'pending' => [
        'label' => 'Pending review',
        'badge' => 'tc-status-chip-pending',
        'icon' => 'bi-hourglass-split',
        'desc' => 'Your verification submission is in the administrator review queue. You will be notified as soon as a decision is made.',
    ],
    'rejected' => [
        'label' => 'Rejected',
        'badge' => 'tc-status-chip-rejected',
        'icon' => 'bi-exclamation-octagon-fill',
        'desc' => 'Your previous verification submission was declined. Review the reason below, update your details or re-upload your ID, and submit again.',
    ],
    'expired' => [
        'label' => 'Expired',
        'badge' => 'tc-status-chip-required',
        'icon' => 'bi-calendar-x-fill',
        'desc' => 'Your student tutor verification has expired. Update your student validity date and submit fresh proof to become visible again.',
    ],
    default => [
        'label' => 'Unverified',
        'badge' => 'tc-status-chip-todo',
        'icon' => 'bi-shield-exclamation',
        'desc' => 'Complete the steps below and submit for review to earn your Verified badge and appear in student search.',
    ],
};

// Pick default tab for Step 4 (Institution proof): Path B only if documents already uploaded and no Path A verified yet
$defaultPathB = !empty($documents) && !$instEmailVerified;

$headerEyebrow = 'Tutor trust & verification';
$headerTitle = 'Verification center';
$headerSubtitle = 'Complete every step below to verify your identity, earn trust badges, and appear in student search.';
$headerActionLabel = 'Edit tutor profile';
$headerActionUrl = url('tutor/profile');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-person-badge';
require dirname(__DIR__) . '/partials/page-header.php';

// Top setup stepper: Profile > Verification > Teaching areas > Submit
$stepperDone = is_array($stepperDone ?? null) ? $stepperDone : [
    'profile' => ($steps['profile'] ?? 'todo') === 'done',
    'verification' => ($steps['email'] ?? 'todo') === 'done'
        && ($steps['phone'] ?? 'todo') === 'done'
        && in_array($steps['proof'] ?? 'todo', ['done', 'pending'], true),
    'areas' => ($steps['areas'] ?? 'todo') === 'done',
    'submit' => in_array($verificationStatus, ['pending', 'verified'], true),
];
if (!$stepperDone['verification']) {
    $stepperCurrent = 'verification';
} elseif (!$stepperDone['areas']) {
    $stepperCurrent = 'areas';
} else {
    $stepperCurrent = 'submit';
}
require dirname(__DIR__) . '/partials/tutor_setup_stepper.php';

$incompleteSteps = is_array($checklist['incomplete_steps'] ?? null) ? $checklist['incomplete_steps'] : [];
$incompleteStepsJson = json_encode($incompleteSteps) ?: '[]';
$isAlreadySubmittedOrVerified = $verificationStatus === 'verified'
    || ($verificationStatus === 'pending' && !$hasPathA);
?>

<!-- Red Incomplete-Steps Alert Banner (shown when tutor clicks Submit with unfinished steps) -->
<div
    id="verifyIncompleteBanner"
    class="alert tc-alert tc-alert-danger mb-4 d-none"
    role="alert"
    tabindex="-1"
>
    <i class="bi bi-exclamation-octagon-fill tc-alert-icon" aria-hidden="true"></i>
    <div class="tc-alert-body">
        <strong id="verifyIncompleteBannerTitle">Complete all required steps before submitting for review</strong>
        <ul class="tc-validation-summary-list small" id="verifyIncompleteBannerList"></ul>
    </div>
</div>

<!-- Progress & Current Status Header -->
<section class="card tc-card mb-4" id="verificationProgressHeader" aria-labelledby="verifyProgressHeading">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 id="verifyProgressHeading" class="tc-section-serif h4 mb-0">
                        <span id="verifyStepsDoneText"><?= $doneCount ?> of <?= $totalSteps ?> steps done</span>
                    </h2>
                    <span id="verifyOverallStatusBadge" class="tc-status-chip <?= e($statusMeta['badge']) ?>">
                        <i class="bi <?= e($statusMeta['icon']) ?>" aria-hidden="true"></i>
                        <span><?= e($statusMeta['label']) ?></span>
                    </span>
                </div>
                <p id="verifyOverallStatusDesc" class="small text-body-secondary mb-0">
                    <?= e($statusMeta['desc']) ?>
                </p>
            </div>

            <div class="text-end">
                <span id="verifyProgressPctText" class="small fw-semibold text-primary"><?= $progressPct ?>% complete</span>
            </div>
        </div>

        <div class="progress mb-3" style="height: 10px;" aria-label="Verification progress">
            <div
                id="verifyProgressBar"
                class="progress-bar bg-primary"
                role="progressbar"
                style="width: <?= $progressPct ?>%;"
                aria-valuenow="<?= $progressPct ?>"
                aria-valuemin="0"
                aria-valuemax="100"
            ></div>
        </div>

        <?php if ($verificationStatus === 'rejected' && !empty($rejectReason)): ?>
            <div class="alert tc-alert tc-alert-danger py-2 px-3 small mb-3" role="alert">
                <i class="bi bi-exclamation-octagon-fill tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">
                    <strong>Admin rejection reason:</strong> <?= e((string) $rejectReason) ?>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $verificationBadges = $badges;
        $badgeMode = 'full';
        require dirname(__DIR__) . '/partials/verification_badges.php';
        ?>
    </div>
</section>

<div class="row g-4 align-items-start">
    <div class="col-12 col-lg-8 vstack gap-4">
        <!-- Step 1: Profile type & institution -->
        <section class="card tc-card" id="stepProfileCard" aria-labelledby="stepProfileHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 1</span>
                        <h2 id="stepProfileHeading" class="tc-section-serif h4 mb-0">Profile type &amp; institution</h2>
                    </div>
                    <?= $renderStepChip((string) ($steps['profile'] ?? 'todo'), 'stepProfileStatusChip') ?>
                </div>

                <?php if (!empty($badges['headline'])): ?>
                    <p class="small mb-2">
                        <strong>Current identity:</strong> <?= e((string) $badges['headline']) ?>
                        <?php if ($tutorType === 'student' && !empty($details['student_valid_until'])): ?>
                            <span class="text-body-secondary">&middot; Student status valid until <?= e((string) $details['student_valid_until']) ?></span>
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <p class="small text-body-secondary mb-2">
                        Choose whether you are a Teacher or Student tutor, select your institution, confirm you are 18+, and complete your bio, subjects, and monthly plans.
                    </p>
                <?php endif; ?>

                <?php if (!empty($step1Missing)): ?>
                    <ul class="small text-danger ps-3 mb-3">
                        <?php foreach ($step1Missing as $m): ?>
                            <li><?= e($m) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
                    <?= $steps['profile'] === 'done' ? 'Review profile details' : 'Complete profile details' ?>
                </a>
            </div>
        </section>

        <!-- Step 2: Email Verification Card -->
        <section class="card tc-card" id="emailVerifyCard" aria-labelledby="emailVerifyHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 2</span>
                        <h2 id="emailVerifyHeading" class="tc-section-serif h4 mb-0">Email verification</h2>
                    </div>
                    <?= $renderStepChip((string) ($steps['email'] ?? 'todo'), 'stepEmailStatusChip') ?>
                </div>

                <div id="emailVerifiedSummary" class="alert tc-alert tc-alert-success py-2 px-3 small mb-0<?= $emailVerified ? '' : ' d-none' ?>" role="status">
                    <i class="bi bi-check-circle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">
                        <strong>Verified:</strong>
                        <span id="emailVerifiedMaskedText"><?= e($instEmailVerified && !empty($details['institution_email']) ? maskEmail((string) $details['institution_email']) : $maskedAccountEmail) ?></span>
                    </div>
                </div>

                <div id="emailVerifyFormWrap" class="<?= $emailVerified ? 'd-none' : '' ?>">
                    <?php if (!empty($registeredDomains)): ?>
                        <p class="small text-body-secondary mb-3">
                            Because you selected <strong><?= e($instName) ?></strong>, enter your institutional or student email matching
                            <?php foreach ($registeredDomains as $dIdx => $rDom): ?>
                                <?= $dIdx > 0 ? ' or ' : '' ?><code>@<?= e($rDom) ?></code>
                            <?php endforeach; ?>
                            (or a subdomain). Confirming this link also accepts your institution proof automatically (Path A).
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
                                    placeholder="<?= $instDomain !== '' ? 'your.name@' . e($instDomain) : 'name@gmail.com' ?>"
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

                    <div id="emailSentFeedback" class="alert tc-alert tc-alert-success py-2 px-3 small mt-3 mb-0 d-none" aria-live="polite"></div>

                    <?php if (isDev() && !isProduction()): ?>
                        <div class="alert tc-alert tc-alert-info py-2 px-3 small mt-3 mb-0" role="note">
                            <i class="bi bi-terminal tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <strong>Local environment:</strong> Outgoing emails are logged to
                                <code>storage/logs/mail.log</code> when SMTP is not configured.
                                <div id="devEmailLinkWrap" class="mt-2 d-none">
                                    <a href="#" id="devEmailLinkAnchor" class="tc-dev-notice-link" target="_blank" rel="noopener">
                                        Open verification link &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Step 3: Phone Verification (OTP) Card -->
        <section class="card tc-card" id="phoneVerifyCard" aria-labelledby="phoneVerifyHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 3</span>
                        <h2 id="phoneVerifyHeading" class="tc-section-serif h4 mb-0">Phone verification (OTP)</h2>
                    </div>

                    <?= $renderStepChip($phoneVerified ? 'done' : 'todo', 'phoneVerifyStatusChip') ?>
                </div>

                <div id="phoneVerifiedSummary" class="alert tc-alert tc-alert-success py-2 px-3 small mb-0<?= $phoneVerified ? '' : ' d-none' ?>" role="status">
                    <i class="bi bi-check-circle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">
                        <strong>Verified:</strong>
                        <span id="phoneVerifiedMaskedText"><?= e($maskedPhone !== '' ? $maskedPhone : $storedPhone) ?></span>
                    </div>
                </div>

                <div id="phoneVerifyFormWrap" class="<?= $phoneVerified ? 'd-none' : '' ?>">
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

                    <?php if (isDev() && !isProduction()): ?>
                        <!-- Local-only OTP display (never rendered when APP_ENV=production) -->
                        <div id="devOtpBox" class="alert tc-alert tc-alert-info py-2 px-3 small mt-3 mb-0 d-none" role="note" aria-live="polite">
                            <i class="bi bi-terminal tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body" id="devOtpText"></div>
                        </div>
                    <?php endif; ?>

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
                        <button type="submit" id="confirmPhoneOtpBtn" class="btn btn-primary" disabled>
                            <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Verify code
                        </button>
                    </form>

                    <?php if (isDev() && !isProduction()): ?>
                        <div class="small text-body-secondary mt-3">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Local environment: OTP codes are logged to <code>storage/logs/otp.log</code>.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Step 4: Institution Proof (Path A & Path B Tabs) -->
        <section class="card tc-card" id="docUploadCard" aria-labelledby="docUploadHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 4</span>
                        <h2 id="docUploadHeading" class="tc-section-serif h4 mb-0">Institution proof</h2>
                    </div>
                    <?= $renderStepChip((string) ($steps['proof'] ?? 'todo'), 'stepProofStatusChip') ?>
                </div>

                <!-- Two tabs: Path A (Institution email) & Path B (ID card) -->
                <ul class="nav nav-pills tc-dash-pills mb-3" id="proofTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link<?= !$defaultPathB ? ' active' : '' ?>"
                            id="proof-path-a-tab"
                            data-bs-toggle="tab"
                            data-bs-target="#proof-path-a-pane"
                            type="button"
                            role="tab"
                            aria-controls="proof-path-a-pane"
                            aria-selected="<?= !$defaultPathB ? 'true' : 'false' ?>"
                        >
                            <i class="bi bi-envelope-at me-1" aria-hidden="true"></i>Institution email (Path A)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link<?= $defaultPathB ? ' active' : '' ?>"
                            id="proof-path-b-tab"
                            data-bs-toggle="tab"
                            data-bs-target="#proof-path-b-pane"
                            type="button"
                            role="tab"
                            aria-controls="proof-path-b-pane"
                            aria-selected="<?= $defaultPathB ? 'true' : 'false' ?>"
                        >
                            <i class="bi bi-card-heading me-1" aria-hidden="true"></i>ID card (Path B)
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="proofTabsContent">
                    <!-- Tab 1: Path A (Institution or student email) -->
                    <div
                        class="tab-pane fade<?= !$defaultPathB ? ' show active' : '' ?>"
                        id="proof-path-a-pane"
                        role="tabpanel"
                        aria-labelledby="proof-path-a-tab"
                    >
                        <div id="pathAVerifiedAutoBox" class="alert tc-alert tc-alert-success py-2 px-3 small mb-0<?= $hasPathA ? '' : ' d-none' ?>" role="status">
                            <i class="bi bi-patch-check-fill tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <strong>Institution email verified!</strong>
                                Your institutional email (<code id="pathAVerifiedEmailAuto"><?= e(maskEmail((string) ($details['institution_email'] ?? ''))) ?></code>) was confirmed.
                                Submitting below will verify your profile immediately without waiting for manual document review.
                            </div>
                        </div>

                        <div id="pathAVerifiedPendingBox" class="alert tc-alert tc-alert-info py-2 px-3 small mb-0<?= $hasPathAPending ? '' : ' d-none' ?>" role="status">
                            <i class="bi bi-hourglass-split tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <strong>Academic email confirmed!</strong>
                                (<code id="pathAVerifiedEmailPending"><?= e(maskEmail((string) ($details['institution_email'] ?? ''))) ?></code>).
                                Your institution has no registered email domain, so an admin will review this when you submit.
                            </div>
                        </div>

                        <div id="pathAFormWrap" class="<?= ($hasPathA || $hasPathAPending) ? 'd-none' : '' ?>">
                            <?php if (!empty($registeredDomains)): ?>
                                <p class="small text-body-secondary mb-3">
                                    <strong><?= e($instName) ?></strong> supports instant institutional &amp; student email verification for
                                    <?php foreach ($registeredDomains as $dIdx => $rDom): ?>
                                        <?= $dIdx > 0 ? ', ' : '' ?><code>@<?= e($rDom) ?></code>
                                    <?php endforeach; ?>
                                    (including subdomains). Both teachers and student tutors can verify here.
                                </p>
                            <?php else: ?>
                                <p class="small text-body-secondary mb-3">
                                    <strong><?= e($instName !== '' ? $instName : 'Your institution') ?></strong> has no registered email domain yet.
                                    You can still verify with an academic address ending in <code>.ac.bd</code>, <code>.edu.bd</code>, or <code>.edu</code> (an admin will review it), or switch to the <strong>ID card (Path B)</strong> tab.
                                </p>
                            <?php endif; ?>

                            <form id="verifyPathAEmailForm" novalidate>
                                <div class="row g-2 align-items-start">
                                    <div class="col-12 col-sm">
                                        <label for="verifyPathAEmailInput" class="visually-hidden">Institution or student email</label>
                                        <input
                                            type="email"
                                            id="verifyPathAEmailInput"
                                            name="email"
                                            class="form-control"
                                            maxlength="150"
                                            value="<?= e((string) ($details['institution_email'] ?? '')) ?>"
                                            placeholder="<?= $instDomain !== '' ? 'your.name@' . e($instDomain) : 'your.name@university.edu.bd' ?>"
                                            required
                                        >
                                        <div class="invalid-feedback" id="verifyPathAEmailError">Please enter a valid institution or student email.</div>
                                    </div>
                                    <div class="col-12 col-sm-auto">
                                        <button type="submit" id="sendPathAEmailBtn" class="btn btn-primary w-100">
                                            <i class="bi bi-envelope-check me-1" aria-hidden="true"></i>Send link
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <div id="pathASentFeedback" class="alert tc-alert tc-alert-success py-2 px-3 small mt-3 mb-0 d-none" aria-live="polite"></div>

                            <?php if (isDev() && !isProduction()): ?>
                                <div id="devPathALinkWrap" class="alert tc-alert tc-alert-info py-2 px-3 small mt-3 mb-0 d-none" role="note">
                                    <i class="bi bi-terminal tc-alert-icon" aria-hidden="true"></i>
                                    <div class="tc-alert-body">
                                        <strong>Local environment:</strong>
                                        <a href="#" id="devPathALinkAnchor" class="tc-dev-notice-link ms-1" target="_blank" rel="noopener">
                                            Open verification link &rarr;
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Tab 2: Path B (ID card upload) -->
                    <div
                        class="tab-pane fade<?= $defaultPathB ? ' show active' : '' ?>"
                        id="proof-path-b-pane"
                        role="tabpanel"
                        aria-labelledby="proof-path-b-tab"
                    >
                        <p class="small text-body-secondary mb-3">
                            Upload a clear photo or PDF of your institutional ID card (JPG, PNG, or PDF, max 5 MB). Uploading a new document of the same type replaces any previous pending upload.
                        </p>

                        <?php if ($tutorType === ''): ?>
                            <div class="alert tc-alert tc-alert-warning py-2 px-3 small mb-3" role="alert">
                                <i class="bi bi-exclamation-triangle tc-alert-icon" aria-hidden="true"></i>
                                <div class="tc-alert-body">
                                    Please select whether you are a <strong>Teacher</strong> or <strong>Student tutor</strong> on your
                                    <a href="<?= e(url('tutor/profile')) ?>" class="fw-semibold">tutor profile</a> first so you can upload your Teacher ID or Student ID.
                                </div>
                            </div>
                        <?php endif; ?>

                        <form
                            id="docUploadForm"
                            data-upload-url="<?= e(url('api/verify/documents')) ?>"
                            novalidate
                        >
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label for="docTypeSelect" class="form-label small fw-semibold">Document type</label>
                                    <select id="docTypeSelect" name="doc_type" class="form-select" required>
                                        <?php foreach ($availableDocTypes as $val => $label): ?>
                                            <option value="<?= e($val) ?>"><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="docIdNumberInput" class="form-label small fw-semibold">
                                        ID number <span class="text-body-secondary fw-normal">(optional)</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="docIdNumberInput"
                                        name="id_number"
                                        class="form-control"
                                        maxlength="64"
                                        autocomplete="off"
                                        placeholder="e.g. CU-2024-1234"
                                    >
                                    <div class="form-text">Only the last 4 characters and a one-way hash are stored; the raw number is discarded immediately.</div>
                                </div>
                            </div>

                            <!-- Drag & Drop File Area -->
                            <div class="mb-3">
                                <label for="docFileInput" class="form-label small fw-semibold">Document file (JPG, PNG, or PDF &mdash; max 5 MB)</label>
                                <div
                                    id="docDropZone"
                                    class="tc-dropzone"
                                    role="button"
                                    tabindex="0"
                                    aria-describedby="docDropZoneHint"
                                >
                                    <input
                                        type="file"
                                        id="docFileInput"
                                        name="file"
                                        class="visually-hidden"
                                        accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                    >
                                    <div id="docDropPrompt" class="text-center py-3">
                                        <i class="bi bi-cloud-arrow-up fs-2 text-primary d-block mb-2" aria-hidden="true"></i>
                                        <div class="fw-semibold">Drag and drop your file here, or <span class="text-primary text-decoration-underline">browse</span></div>
                                        <div id="docDropZoneHint" class="small text-body-secondary mt-1">Accepted formats: JPG, PNG, PDF &middot; Maximum size: 5 MB</div>
                                    </div>

                                    <!-- Client-side Thumbnail Preview -->
                                    <div id="docPreviewWrap" class="tc-doc-preview d-none">
                                        <div class="d-flex align-items-center gap-3">
                                            <img id="docPreviewImg" src="" alt="Selected document preview" class="tc-doc-thumb d-none">
                                            <div id="docPreviewPdfBadge" class="tc-doc-pdf-badge d-none" aria-hidden="true">
                                                <i class="bi bi-file-earmark-pdf-fill fs-3"></i>
                                            </div>
                                            <div class="min-w-0 flex-grow-1 text-start">
                                                <div id="docPreviewName" class="fw-semibold small text-truncate"></div>
                                                <div id="docPreviewMeta" class="small text-body-secondary"></div>
                                            </div>
                                            <button type="button" id="docClearFileBtn" class="btn btn-sm btn-outline-secondary">
                                                Remove
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div id="docFileError" class="small text-danger mt-1 d-none" role="alert"></div>
                            </div>

                            <!-- Consent Checkbox -->
                            <div class="form-check mb-3">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="docConsentCheck"
                                    name="consent"
                                    value="1"
                                    required
                                >
                                <label class="form-check-label small" for="docConsentCheck">
                                    My documents are used only for verification and deleted after review
                                </label>
                                <div id="docConsentError" class="small text-danger mt-1 d-none" role="alert"></div>
                            </div>

                            <!-- XHR Upload Progress Bar -->
                            <div id="docUploadProgressWrap" class="mb-3 d-none" aria-live="polite">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span id="docUploadProgressLabel">Uploading document...</span>
                                    <span id="docUploadProgressPct" class="fw-semibold">0%</span>
                                </div>
                                <div class="progress" style="height: 8px;">
                                    <div
                                        id="docUploadProgressBar"
                                        class="progress-bar progress-bar-striped progress-bar-animated"
                                        role="progressbar"
                                        aria-valuenow="0"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    ></div>
                                </div>
                            </div>

                            <div id="docFormError" class="small text-danger mb-3 d-none" role="alert"></div>

                            <button type="submit" id="docUploadBtn" class="btn btn-primary">
                                <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Upload document
                            </button>
                        </form>

                        <!-- Uploaded Documents List -->
                        <div class="mt-4 pt-3 border-top">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="h6 fw-semibold mb-0">Your uploaded documents</h3>
                                <span class="small text-body-secondary">
                                    <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Files are private and not viewable after upload
                                </span>
                            </div>

                            <div id="docListContainer">
                                <?php if (empty($documents)): ?>
                                    <p class="small text-body-secondary mb-0">No verification documents uploaded yet.</p>
                                <?php else: ?>
                                    <div class="vstack gap-2">
                                        <?php foreach ($documents as $doc): ?>
                                            <?php
                                            $dType = (string) ($doc['doc_type'] ?? '');
                                            $dLabel = $docTypeLabels[$dType] ?? ucfirst(str_replace('_', ' ', $dType));
                                            $dStatus = (string) ($doc['status'] ?? 'pending');
                                            $badgeClass = $dStatus === 'approved'
                                                ? 'tc-status-chip-done'
                                                : ($dStatus === 'rejected' ? 'tc-status-chip-rejected' : 'tc-status-chip-pending');
                                            $dDate = !empty($doc['created_at']) ? date('M j, Y', strtotime((string) $doc['created_at'])) : '';
                                            ?>
                                            <div class="tc-doc-row">
                                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                    <div>
                                                        <div class="fw-semibold small"><?= e($dLabel) ?></div>
                                                        <div class="small text-body-secondary">
                                                            Uploaded <?= e($dDate) ?>
                                                            <?php if (!empty($doc['id_last4'])): ?>
                                                                &middot; ID ending in <code><?= e((string) $doc['id_last4']) ?></code>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span class="tc-status-chip <?= e($badgeClass) ?>"><?= e(ucfirst($dStatus)) ?></span>
                                                        <?php if ($dStatus !== 'approved'): ?>
                                                            <button
                                                                type="button"
                                                                class="btn btn-sm btn-outline-primary tc-doc-reupload-btn"
                                                                data-doc-type="<?= e($dType) ?>"
                                                            >
                                                                Re-upload
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php if ($dStatus === 'rejected' && !empty($doc['reject_reason'])): ?>
                                                    <div class="small text-danger mt-2">
                                                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>
                                                        <strong>Reason:</strong> <?= e((string) $doc['reject_reason']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Step 5: Teaching areas & venues -->
        <section class="card tc-card" id="stepAreasCard" aria-labelledby="stepAreasHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="tc-eyebrow mb-1">Step 5</span>
                        <h2 id="stepAreasHeading" class="tc-section-serif h4 mb-0">Teaching areas &amp; venues</h2>
                    </div>
                    <?= $renderStepChip((string) ($steps['areas'] ?? 'todo'), 'stepAreasStatusChip') ?>
                </div>

                <?php
                $pickerMode = $mode;
                $pickerSavedAreas = is_array($checklist['saved_areas'] ?? null) ? $checklist['saved_areas'] : [];
                $pickerSavedVenues = is_array($checklist['saved_venues'] ?? null) ? $checklist['saved_venues'] : [];
                $pickerWatchModeSelect = false;
                require dirname(__DIR__) . '/partials/tutor_locations_picker.php';
                ?>
            </div>
        </section>
    </div>

    <!-- Right Sidebar: Submit Area & Checklist Summary -->
    <div class="col-12 col-lg-4">
        <aside class="card tc-card tc-booking-sticky p-4" id="verifySubmitCard" aria-labelledby="submitVerifyHeading">
            <span class="tc-eyebrow mb-1">Submit</span>
            <h2 id="submitVerifyHeading" class="tc-section-serif h5 mb-3">Ready for verification?</h2>

            <ul class="list-unstyled small mb-3 d-flex flex-column gap-2">
                <li class="d-flex align-items-center gap-2">
                    <i id="checklistProfileIcon" class="bi <?= $steps['profile'] === 'done' ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>1. Profile type, institution &amp; 18+</span>
                </li>
                <li class="d-flex align-items-center gap-2">
                    <i id="checklistEmailIcon" class="bi <?= $steps['email'] === 'done' ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>2. Email verified</span>
                </li>
                <li class="d-flex align-items-center gap-2" id="checklistPhoneItem">
                    <i id="checklistPhoneIcon" class="bi <?= $phoneVerified ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>3. Phone verification (OTP)</span>
                </li>
                <li class="d-flex align-items-center gap-2">
                    <i id="checklistProofIcon" class="bi <?= in_array($steps['proof'], ['done', 'pending'], true) ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>4. Institution proof (Path A or B)</span>
                </li>
                <li class="d-flex align-items-center gap-2">
                    <i id="checklistAreasIcon" class="bi <?= $steps['areas'] === 'done' ? 'bi-check-circle-fill text-success' : 'bi-circle text-body-secondary' ?>" aria-hidden="true"></i>
                    <span>5. Teaching areas</span>
                </li>
            </ul>

            <?php if (!empty($missingItems)): ?>
                <div class="small text-body-secondary mb-3" id="submitMissingBox">
                    <strong class="d-block text-body mb-1">Still needed before submitting:</strong>
                    <ul class="ps-3 mb-0">
                        <?php foreach ($missingItems as $item): ?>
                            <li><?= e($item) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php elseif ($verificationStatus === 'verified'): ?>
                <div class="alert tc-alert tc-alert-success py-2 px-3 small mb-3" role="status">
                    <i class="bi bi-patch-check-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">Your profile is already verified.</div>
                </div>
            <?php elseif ($verificationStatus === 'pending' && !$hasPathA): ?>
                <div class="alert tc-alert tc-alert-info py-2 px-3 small mb-3" role="status">
                    <i class="bi bi-hourglass-split tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">Submitted and awaiting administrator review.</div>
                </div>
            <?php elseif ($hasPathA): ?>
                <p class="small text-success mb-3">
                    <i class="bi bi-lightning-charge-fill me-1" aria-hidden="true"></i>
                    Path A institution email confirmed — clicking submit will verify your account immediately.
                </p>
            <?php else: ?>
                <p class="small text-body-secondary mb-3">
                    All required steps are ready. Submit now to send your ID document to our administrators for review.
                </p>
            <?php endif; ?>

            <div id="submitVerifyError" class="small text-danger mb-2 d-none" role="alert"></div>

            <button
                type="button"
                id="submitVerificationBtn"
                class="btn w-100 <?= $canSubmit ? 'btn-primary' : ($isAlreadySubmittedOrVerified ? 'btn-secondary' : 'tc-btn-submit-warning') ?>"
                data-submit-url="<?= e(url('api/verify/submit')) ?>"
                data-can-submit="<?= $canSubmit ? '1' : '0' ?>"
                data-incomplete-steps="<?= e($incompleteStepsJson) ?>"
                <?= $isAlreadySubmittedOrVerified ? 'disabled' : '' ?>
            >
                <?php if ($canSubmit): ?>
                    <i class="bi bi-send-check me-1" aria-hidden="true"></i>
                    <?= $hasPathA ? 'Complete instant verification' : 'Submit for review' ?>
                <?php elseif ($isAlreadySubmittedOrVerified): ?>
                    <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
                    <?= $verificationStatus === 'verified' ? 'Already verified' : 'Submitted for review' ?>
                <?php else: ?>
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                    Submit for review (<?= count($incompleteSteps) ?> <?= count($incompleteSteps) === 1 ? 'step' : 'steps' ?> left)
                <?php endif; ?>
            </button>
        </aside>
    </div>
</div>

<script src="<?= e(asset('js/tutor-verification.js')) ?>" defer></script>
<script src="<?= e(asset('js/tutor-locations.js')) ?>" defer></script>
