<?php
$errors = $errors ?? [];
$typeErrors = $typeErrors ?? [];
$institutions = $institutions ?? [];
$badges = $badges ?? [];
$oldBio = old('bio', (string) ($profile['bio'] ?? ''));
$oldRate = old('hourly_rate', (string) ($profile['hourly_rate'] ?? '500'));
$oldMode = old('mode', (string) ($profile['mode'] ?? 'online'));
$oldEducation = old('education', (string) ($profile['education'] ?? ''));
$oldExperience = old('experience_years', (string) ($profile['experience_years'] ?? '0'));
$oldCustomSubjects = old('custom_subjects', '');
$selectedSubjectIds = $selectedSubjectIds ?? [];
$pendingSubjects = $pendingSubjects ?? [];
$isVerified = (int) ($profile['verified'] ?? 0) === 1;
$verificationStatus = (string) ($profile['verification_status'] ?? ($isVerified ? 'verified' : 'unverified'));

$storedTutorType = (string) ($profile['tutor_type'] ?? '');
$oldTutorType = old('tutor_type', $storedTutorType);
$storedInstId = !empty($profile['institution_id']) ? (string) (int) $profile['institution_id'] : '';
$storedInstOther = (string) ($profile['institution_other'] ?? '');
$defaultInstChoice = $storedInstId !== '' ? $storedInstId : ($storedInstOther !== '' ? 'other' : '');
$oldInstChoice = old('institution_choice', $defaultInstChoice);
$oldInstOther = old('institution_other', $storedInstOther);
$oldStudentValidUntil = old('student_valid_until', (string) ($profile['student_valid_until'] ?? ''));
$oldAdultConfirmed = old('is_adult_confirmed', !empty($profile['is_adult_confirmed']) ? '1' : '0') === '1';

$headlinePreview = trim((string) ($badges['headline'] ?? ''));
$minFutureDate = date('Y-m-d', strtotime('+1 day'));
$maxYears = defined('STUDENT_MAX_YEARS') ? (int) STUDENT_MAX_YEARS : 6;
$maxFutureDate = date('Y-m-d', strtotime("+{$maxYears} years"));

$headerEyebrow = 'Tutor settings';
$headerTitle = 'Tutor profile';
$headerSubtitle = 'Keep your identity, bio, teaching details, subjects, and optional 1-hour trial rate up to date for students.';
$headerActionLabel = 'Back to dashboard';
$headerActionUrl = url('tutor/dashboard');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-arrow-left';
require dirname(__DIR__) . '/partials/page-header.php';

// Top setup stepper: Profile > Verification > Teaching areas > Submit
$stepperCurrent = 'profile';
$stepperDone = is_array($stepperDone ?? null) ? $stepperDone : [];
require dirname(__DIR__) . '/partials/tutor_setup_stepper.php';

$fieldTargets = [
    'tutor_type' => 'tutorTypeTeacher',
    'institution_choice' => 'tutorInstitutionSelect',
    'institution_other' => 'tutorInstitutionOther',
    'student_valid_until' => 'studentValidUntil',
    'is_adult_confirmed' => 'tutorAdultConfirm',
    'bio' => 'tutorBio',
    'education' => 'tutorEducation',
    'mode' => 'tutorMode',
    'experience_years' => 'tutorExperience',
    'subject_ids' => 'tutorSubjectsGroup',
    'custom_subjects' => 'customSubjectsInput',
    'hourly_rate' => 'tutorRate',
    'venues' => 'tutorVenuesChipsWrap',
    'location_ids' => 'locQuickSearchInput',
];
$bannerErrors = [];
foreach ($errors as $errKey => $errMsg) {
    if ($errKey === 'general' || trim((string) $errMsg) === '') {
        continue;
    }
    $bannerErrors[] = [
        'field' => (string) $errKey,
        'target' => $fieldTargets[$errKey] ?? 'tutorProfileFormPage',
        'message' => (string) $errMsg,
    ];
}
$hasServerErrors = !empty($bannerErrors);
$gateNotice = is_string($gateNotice ?? null) ? $gateNotice : null;
?>

<!-- Profile Header Identity Preview -->
<div class="d-flex flex-wrap align-items-center gap-2 mb-4" id="tutorProfileIdentityPreviewWrap">
    <span class="small text-body-secondary">Public identity preview:</span>
    <span id="tutorProfileIdentityPreview" class="tc-chip tc-chip-teal">
        <i class="bi bi-mortarboard me-1" aria-hidden="true"></i>
        <span id="tutorProfileHeadlineText"><?= e($headlinePreview !== '' ? $headlinePreview : 'Not set yet — complete "Who are you?" below') ?></span>
    </span>
</div>

<div class="tc-tutor-profile-page">
    <div class="row g-4 align-items-start">
        <!-- Left: Unified Tutor Setup Form -->
        <div class="col-12 col-lg-8">
            <form
                method="POST"
                action="<?= e(url('tutor/profile')) ?>"
                id="tutorProfileFormPage"
                class="vstack gap-4"
                data-was-verified="<?= $isVerified ? '1' : '0' ?>"
                data-orig-type="<?= e($storedTutorType) ?>"
                data-orig-institution="<?= e($defaultInstChoice) ?>"
                data-orig-other="<?= e($storedInstOther) ?>"
                novalidate
            >
                <?= csrf_field() ?>

                <!-- Top Red Validation Alert Banner (works with JS & no-JS server fallback) -->
                <div
                    id="profileValidationBanner"
                    class="alert tc-alert tc-alert-danger mb-0<?= $hasServerErrors ? '' : ' d-none' ?>"
                    role="alert"
                    tabindex="-1"
                >
                    <i class="bi bi-exclamation-octagon-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">
                        <strong id="profileValidationBannerTitle">
                            <?php if ($hasServerErrors): ?>
                                <?php $errCount = count($bannerErrors); ?>
                                <?= e($gateNotice !== null ? $gateNotice : "Please complete {$errCount} required " . ($errCount === 1 ? 'item' : 'items') . ' before continuing') ?>
                            <?php endif; ?>
                        </strong>
                        <ul class="tc-validation-summary-list small" id="profileValidationBannerList">
                            <?php foreach ($bannerErrors as $item): ?>
                                <li>
                                    <a
                                        href="#<?= e($item['target']) ?>"
                                        class="tc-validation-jump-link js-validation-jump"
                                        data-target-id="<?= e($item['target']) ?>"
                                    ><?= e($item['message']) ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Section 0: Who are you? (Tutor type, institution, student expiry, 18+ confirmation) -->
                <section class="card" aria-labelledby="tpWhoAreYouHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Identity &amp; eligibility</span>
                        <h2 id="tpWhoAreYouHeading" class="tc-section-serif h4 mb-1">Who are you?</h2>
                        <p class="small text-muted mb-3">
                            Your tutor type and institution appear on your public profile so students know your academic background.
                        </p>

                        <!-- Two selectable cards backed by visually hidden radios -->
                        <fieldset class="mb-3" id="tutorTypeFieldset">
                            <legend class="form-label small fw-semibold mb-2">Select your tutor type <span class="text-danger" aria-hidden="true">*</span></legend>
                            <div class="row g-2 rounded-3 p-1<?= isset($errors['tutor_type']) ? ' tc-field-group-invalid border' : '' ?>" id="tutorTypeGroup">
                                <div class="col-12 col-sm-6">
                                    <input
                                        type="radio"
                                        class="visually-hidden tc-role-radio"
                                        name="tutor_type"
                                        id="tutorTypeTeacher"
                                        value="teacher"
                                        <?= $oldTutorType === 'teacher' ? 'checked' : '' ?>
                                        <?= isset($errors['tutor_type']) ? 'aria-invalid="true"' : '' ?>
                                        required
                                    >
                                    <label for="tutorTypeTeacher" class="tc-role-card">
                                        <span class="tc-role-card-top">
                                            <span class="tc-role-card-icon" aria-hidden="true">
                                                <i class="bi bi-briefcase"></i>
                                            </span>
                                            <i class="bi bi-check-circle-fill tc-role-card-check" aria-hidden="true"></i>
                                        </span>
                                        <span class="tc-role-card-title">Teacher</span>
                                        <span class="tc-role-card-desc">Faculty or educator working at an institution</span>
                                    </label>
                                </div>

                                <div class="col-12 col-sm-6">
                                    <input
                                        type="radio"
                                        class="visually-hidden tc-role-radio"
                                        name="tutor_type"
                                        id="tutorTypeStudent"
                                        value="student"
                                        <?= $oldTutorType === 'student' ? 'checked' : '' ?>
                                        <?= isset($errors['tutor_type']) ? 'aria-invalid="true"' : '' ?>
                                        required
                                    >
                                    <label for="tutorTypeStudent" class="tc-role-card">
                                        <span class="tc-role-card-top">
                                            <span class="tc-role-card-icon" aria-hidden="true">
                                                <i class="bi bi-mortarboard"></i>
                                            </span>
                                            <i class="bi bi-check-circle-fill tc-role-card-check" aria-hidden="true"></i>
                                        </span>
                                        <span class="tc-role-card-title">Student tutor</span>
                                        <span class="tc-role-card-desc">University or college student who tutors</span>
                                    </label>
                                </div>
                            </div>
                            <div class="invalid-feedback d-block<?= isset($errors['tutor_type']) ? '' : ' d-none' ?>" id="tutorTypeError">
                                <?= e((string) ($errors['tutor_type'] ?? '')) ?>
                            </div>
                        </fieldset>

                        <!-- Institution Select + Other -->
                        <div class="mb-3">
                            <label for="tutorInstitutionSelect" class="form-label small fw-semibold">
                                Institution <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                class="form-select<?= isset($errors['institution_choice']) ? ' is-invalid' : '' ?>"
                                id="tutorInstitutionSelect"
                                name="institution_choice"
                                <?= isset($errors['institution_choice']) ? 'aria-invalid="true"' : '' ?>
                                required
                            >
                                <option value="">Select your institution...</option>
                                <?php foreach ($institutions as $inst): ?>
                                    <?php $iid = (string) (int) $inst['id']; ?>
                                    <option value="<?= e($iid) ?>" <?= $oldInstChoice === $iid ? 'selected' : '' ?>>
                                        <?= e((string) $inst['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="other" <?= $oldInstChoice === 'other' ? 'selected' : '' ?>>Other (enter manually)</option>
                            </select>
                            <div class="invalid-feedback" id="tutorInstitutionError"><?= e((string) ($errors['institution_choice'] ?? '')) ?></div>
                        </div>

                        <div class="mb-3<?= $oldInstChoice === 'other' ? '' : ' d-none' ?>" id="tutorInstitutionOtherWrap">
                            <label for="tutorInstitutionOther" class="form-label small fw-semibold">
                                Institution name <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control<?= isset($errors['institution_other']) ? ' is-invalid' : '' ?>"
                                id="tutorInstitutionOther"
                                name="institution_other"
                                maxlength="150"
                                value="<?= e($oldInstOther) ?>"
                                <?= isset($errors['institution_other']) ? 'aria-invalid="true"' : '' ?>
                                placeholder="e.g. Chittagong College"
                            >
                            <div class="invalid-feedback" id="tutorInstitutionOtherError"><?= e((string) ($errors['institution_other'] ?? '')) ?></div>
                            <div class="form-text">Institutions entered manually are reviewed by an administrator.</div>
                        </div>

                        <!-- Student status valid until (Student tutor only) -->
                        <div class="mb-3<?= $oldTutorType === 'student' ? '' : ' d-none' ?>" id="studentValidUntilWrap">
                            <label for="studentValidUntil" class="form-label small fw-semibold">
                                Student status valid until <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="date"
                                class="form-control<?= isset($errors['student_valid_until']) ? ' is-invalid' : '' ?>"
                                id="studentValidUntil"
                                name="student_valid_until"
                                min="<?= e($minFutureDate) ?>"
                                max="<?= e($maxFutureDate) ?>"
                                value="<?= e($oldStudentValidUntil) ?>"
                                <?= isset($errors['student_valid_until']) ? 'aria-invalid="true"' : '' ?>
                            >
                            <div class="invalid-feedback" id="studentValidUntilError"><?= e((string) ($errors['student_valid_until'] ?? '')) ?></div>
                            <div class="form-text">Must be a future date (up to <?= $maxYears ?> years ahead). Student verification expires after this date.</div>
                        </div>

                        <!-- 18+ Confirmation -->
                        <div class="form-check mb-0">
                            <input
                                class="form-check-input<?= isset($errors['is_adult_confirmed']) ? ' is-invalid' : '' ?>"
                                type="checkbox"
                                value="1"
                                id="tutorAdultConfirm"
                                name="is_adult_confirmed"
                                <?= $oldAdultConfirmed ? 'checked' : '' ?>
                                <?= isset($errors['is_adult_confirmed']) ? 'aria-invalid="true"' : '' ?>
                                required
                            >
                            <label class="form-check-label small" for="tutorAdultConfirm">
                                I confirm that I am <strong>18 years or older</strong>. <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <div class="invalid-feedback" id="tutorAdultConfirmError">
                                <?= e((string) ($errors['is_adult_confirmed'] ?? 'You must confirm that you are 18 years or older.')) ?>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Section 1: Basic Info -->
                <section class="card" aria-labelledby="tpBasicHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 1</span>
                        <h2 id="tpBasicHeading" class="tc-section-serif h4 mb-3">Basic info</h2>

                        <div class="mb-3">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                <label for="tutorBio" class="form-label small fw-semibold mb-0">Teaching bio</label>
                                <button
                                    type="button"
                                    id="improveBioAiBtn"
                                    class="btn btn-outline-primary btn-sm js-ai-improve-btn"
                                    data-ai-improve-field="bio"
                                    data-target-input="#tutorBio"
                                    data-panel="#aiImproveBioPanel"
                                >
                                    <i class="bi bi-stars me-1" aria-hidden="true"></i>Improve with AI
                                </button>
                            </div>
                            <textarea
                                class="form-control<?= isset($errors['bio']) ? ' is-invalid' : '' ?>"
                                id="tutorBio"
                                name="bio"
                                rows="4"
                                required
                                minlength="10"
                                maxlength="2000"
                                placeholder="Describe your teaching approach, background, and topics covered..."
                            ><?= e($oldBio) ?></textarea>
                            <div class="invalid-feedback" id="tutorBioError"><?= e($errors['bio'] ?? '') ?></div>
                            <div class="form-text">At least 10 characters. Shown on your public tutor card and profile. Enter rough bullet points (up to 500 chars) and click Improve with AI if you want help polishing it.</div>
                            <?php
                            $aiPanelId = 'aiImproveBioPanel';
                            $aiImproveField = 'bio';
                            require dirname(__DIR__) . '/partials/ai-improve-panel.php';
                            ?>
                        </div>

                        <div class="mb-0">
                            <label for="tutorEducation" class="form-label small fw-semibold">Education / Qualifications</label>
                            <input
                                type="text"
                                class="form-control<?= isset($errors['education']) ? ' is-invalid' : '' ?>"
                                id="tutorEducation"
                                name="education"
                                value="<?= e($oldEducation) ?>"
                                required
                                minlength="2"
                                maxlength="200"
                                placeholder="e.g. MSc in Computer Science"
                            >
                            <div class="invalid-feedback" id="tutorEducationError"><?= e($errors['education'] ?? '') ?></div>
                        </div>
                    </div>
                </section>

                <!-- Section 2: Teaching -->
                <section class="card" aria-labelledby="tpTeachingHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 2</span>
                        <h2 id="tpTeachingHeading" class="tc-section-serif h4 mb-3">Teaching</h2>

                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label for="tutorMode" class="form-label small fw-semibold">Teaching mode</label>
                                <select
                                    class="form-select<?= isset($errors['mode']) ? ' is-invalid' : '' ?>"
                                    id="tutorMode"
                                    name="mode"
                                    required
                                >
                                    <option value="online" <?= $oldMode === 'online' ? 'selected' : '' ?>>Online</option>
                                    <option value="offline" <?= $oldMode === 'offline' ? 'selected' : '' ?>>In-person (Offline)</option>
                                    <option value="both" <?= $oldMode === 'both' ? 'selected' : '' ?>>Online &amp; in-person</option>
                                </select>
                                <div class="invalid-feedback" id="tutorModeError"><?= e($errors['mode'] ?? '') ?></div>
                                <div class="form-text">Online sessions automatically generate a Jitsi link on confirmation.</div>
                            </div>

                            <div class="col-12 col-sm-6">
                                <label for="tutorExperience" class="form-label small fw-semibold">Experience (years)</label>
                                <input
                                    type="number"
                                    class="form-control<?= isset($errors['experience_years']) ? ' is-invalid' : '' ?>"
                                    id="tutorExperience"
                                    name="experience_years"
                                    value="<?= e($oldExperience) ?>"
                                    min="0"
                                    max="60"
                                    step="1"
                                    required
                                >
                                <div class="invalid-feedback" id="tutorExperienceError"><?= e($errors['experience_years'] ?? '') ?></div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Section 3: Subjects as Selectable Chips with Check Icon -->
                <section class="card" aria-labelledby="tpSubjectsHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 3</span>
                        <h2 id="tpSubjectsHeading" class="tc-section-serif h4 mb-1">Subjects</h2>
                        <p class="small text-muted mb-3">Select one or more subjects you teach, or click <strong>+ Other</strong> to request a custom subject.</p>

                        <?php
                        $hasCustomOpen = $oldCustomSubjects !== '' || isset($errors['custom_subjects']);
                        ?>
                        <div
                            class="tc-subject-chips-wrap<?= (isset($errors['subject_ids']) || isset($errors['custom_subjects'])) ? ' border-danger' : '' ?>"
                            id="tutorSubjectsGroup"
                        >
                            <?php foreach ($subjects as $subject): ?>
                                <?php
                                $subId = (int) $subject['id'];
                                $isChecked = in_array($subId, $selectedSubjectIds, true);
                                ?>
                                <div class="tc-subject-chip-item">
                                    <input
                                        class="visually-hidden tc-subject-chip-input js-tutor-subject-cb"
                                        type="checkbox"
                                        name="subject_ids[]"
                                        value="<?= $subId ?>"
                                        id="tutorSubj_<?= $subId ?>"
                                        <?= $isChecked ? 'checked' : '' ?>
                                    >
                                    <label class="tc-subject-chip" for="tutorSubj_<?= $subId ?>">
                                        <i class="bi bi-check-lg tc-subject-chip-check" aria-hidden="true"></i>
                                        <span><?= e((string) $subject['name']) ?></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>

                            <!-- "+ Other" toggle chip -->
                            <div class="tc-subject-chip-item">
                                <button
                                    type="button"
                                    id="toggleOtherSubjectsBtn"
                                    class="tc-subject-chip tc-subject-chip-other<?= $hasCustomOpen ? ' is-open' : '' ?>"
                                    aria-expanded="<?= $hasCustomOpen ? 'true' : 'false' ?>"
                                    aria-controls="customSubjectsWrap"
                                >
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                    <span>Other</span>
                                </button>
                            </div>
                        </div>

                        <?php if (!empty($pendingSubjects)): ?>
                            <div class="mt-3" id="pendingCustomSubjectsSection">
                                <div class="small fw-semibold text-muted mb-2">Your custom subjects awaiting review</div>
                                <div class="d-flex flex-wrap gap-2" id="pendingCustomSubjectsList">
                                    <?php foreach ($pendingSubjects as $pSub): ?>
                                        <?php $pId = (int) $pSub['id']; ?>
                                        <span class="tc-subject-chip tc-subject-chip-pending js-pending-subject-chip" data-pending-subject-id="<?= $pId ?>">
                                            <input type="hidden" name="keep_pending_subject_ids[]" value="<?= $pId ?>">
                                            <span><?= e((string) $pSub['name']) ?></span>
                                            <span class="tc-pending-chip-badge">Pending review</span>
                                            <button
                                                type="button"
                                                class="tc-chip-remove-btn js-remove-pending-subject"
                                                aria-label="Remove <?= e((string) $pSub['name']) ?>"
                                                title="Remove custom subject"
                                            >
                                                <i class="bi bi-x" aria-hidden="true"></i>
                                            </button>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Custom ("Other") Subjects Drawer -->
                        <div class="tc-custom-subjects-box mt-3<?= $hasCustomOpen ? '' : ' d-none' ?>" id="customSubjectsWrap">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <label for="customSubjectsInput" class="form-label small fw-semibold mb-0">
                                    Custom subjects (comma separated)
                                </label>
                                <span class="small text-muted" id="customSubjectsCounter">0 of 3</span>
                            </div>
                            <input
                                type="text"
                                class="form-control<?= isset($errors['custom_subjects']) ? ' is-invalid' : '' ?>"
                                id="customSubjectsInput"
                                name="custom_subjects"
                                value="<?= e($oldCustomSubjects) ?>"
                                maxlength="150"
                                placeholder="e.g. Robotics, IELTS Speaking, Linear Algebra"
                                aria-describedby="customSubjectsHelp customSubjectsError"
                            >
                            <div class="invalid-feedback" id="customSubjectsError"><?= e($errors['custom_subjects'] ?? '') ?></div>
                            <div class="d-flex flex-wrap gap-2 mt-2 d-none" id="customSubjectsPreview" aria-live="polite"></div>
                            <div class="form-text mt-2" id="customSubjectsHelp">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                These will be reviewed by an admin before they appear publicly. Up to 3 custom subjects (2–40 characters each; letters, numbers, spaces, &amp;, -, and parentheses).
                            </div>
                        </div>

                        <div
                            class="invalid-feedback d-block mt-2 <?= isset($errors['subject_ids']) ? '' : 'd-none' ?>"
                            id="tutorSubjectsError"
                        ><?= e($errors['subject_ids'] ?? '') ?></div>
                    </div>
                </section>

                <!-- Section 4: Pricing -->
                <section class="card" aria-labelledby="tpPricingHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 4</span>
                        <h2 id="tpPricingHeading" class="tc-section-serif h4 mb-3">Pricing</h2>

                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-sm-6">
                                <?php
                                $currSym = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳';
                                $minRate = defined('MIN_HOURLY_RATE') ? (int) MIN_HOURLY_RATE : 100;
                                $maxRate = defined('MAX_HOURLY_RATE') ? (int) MAX_HOURLY_RATE : 20000;
                                ?>
                                <label for="tutorRate" class="form-label small fw-semibold">Optional 1-hour trial rate (<?= e($currSym) ?>)</label>
                                <div class="input-group tc-input-group">
                                    <span class="input-group-text tc-input-icon tc-currency" aria-hidden="true"><?= e($currSym) ?></span>
                                    <input
                                        type="number"
                                        class="form-control<?= isset($errors['hourly_rate']) ? ' is-invalid' : '' ?>"
                                        id="tutorRate"
                                        name="hourly_rate"
                                        value="<?= e($oldRate) ?>"
                                        min="<?= $minRate ?>"
                                        max="<?= $maxRate ?>"
                                        step="50"
                                        placeholder="e.g. 500"
                                        required
                                    >
                                </div>
                                <div class="invalid-feedback tc-field-error" id="tutorRateError"><?= e($errors['hourly_rate'] ?? '') ?></div>
                                <div class="form-text">Between <?= money_html($minRate) ?> and <?= money_html($maxRate) ?> for an optional 1-hour trial session. Manage 12 &amp; 15 class monthly pricing on <a href="<?= e(url('tutor/plans')) ?>">Monthly Plans</a>.</div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Section 5: Teaching Areas & Venues (for offline/both tutors) -->
                <section class="card" id="tutorTeachingAreasCard" aria-labelledby="tpTeachingAreasHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 5 &middot; In-person coverage</span>
                        <h2 id="tpTeachingAreasHeading" class="tc-section-serif h4 mb-1">Teaching areas &amp; venues</h2>
                        <p class="small text-muted mb-3">
                            Choose where you can meet students for in-person sessions (1 to <?= defined('MAX_TUTOR_AREAS') ? (int) MAX_TUTOR_AREAS : 5 ?> areas).
                        </p>
                        <?php
                        $pickerMode = (string) $oldMode;
                        $pickerSavedAreas = $savedAreas ?? [];
                        $rawVenuesStr = (string) ($profile['teaching_venues'] ?? '');
                        $pickerSavedVenues = is_array($oldVenues ?? null)
                            ? $oldVenues
                            : ($rawVenuesStr !== '' ? array_filter(array_map('trim', explode(',', $rawVenuesStr))) : []);
                        $pickerWatchModeSelect = true;
                        $pickerEmbeddedInForm = true;
                        $pickerErrors = $errors;
                        require dirname(__DIR__) . '/partials/tutor_locations_picker.php';
                        ?>
                    </div>
                </section>

                <!-- Desktop Save Bar -->
                <div class="d-none d-lg-flex justify-content-end gap-2">
                    <a href="<?= e(url('tutor/dashboard')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" id="saveAndContinueBtn" class="btn btn-primary px-4">
                        <span>Save and continue</span>
                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </button>
                </div>
            </form>
        </div>

        <!-- Right: Verification Status Card -->
        <div class="col-12 col-lg-4">
            <aside class="card tc-booking-sticky" aria-labelledby="verificationStatusHeading">
                <div class="card-body p-4">
                    <?php
                    $statusLabel = match ($verificationStatus) {
                        'verified' => 'Verified',
                        'pending' => 'Pending review',
                        'rejected' => 'Rejected',
                        'expired' => 'Expired',
                        default => 'Unverified',
                    };
                    $statusBadgeClass = $verificationStatus === 'verified'
                        ? 'tc-badge-completed'
                        : (in_array($verificationStatus, ['rejected', 'expired'], true) ? 'tc-badge-cancelled' : 'tc-badge-pending');
                    ?>
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <span class="tc-eyebrow">Verification</span>
                        <span class="badge <?= e($statusBadgeClass) ?>"><?= e($statusLabel) ?></span>
                    </div>

                    <?php if ($isVerified): ?>
                        <div class="tc-state-icon mb-3">
                            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                        </div>
                        <h2 id="verificationStatusHeading" class="tc-section-serif h4 mb-2">Profile verified</h2>
                        <p class="small text-muted mb-3">
                            Your profile is live in the public tutor directory and students can book your open slots.
                        </p>
                        <div class="mb-3">
                            <?php
                            $verificationBadges = $badges;
                            $badgeMode = 'full';
                            require dirname(__DIR__) . '/partials/verification_badges.php';
                            ?>
                        </div>
                        <div class="d-grid gap-2">
                            <a href="<?= e(url('tutor/verification')) ?>" class="btn btn-outline-primary w-100">
                                <i class="bi bi-shield-check" aria-hidden="true"></i>
                                <span>Open Verification Center</span>
                            </a>
                            <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                <span>Manage availability</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="tc-state-icon tc-state-icon-warn mb-3">
                            <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                        </div>
                        <h2 id="verificationStatusHeading" class="tc-section-serif h4 mb-2"><?= e($statusLabel) ?></h2>
                        <p class="small text-muted mb-3">
                            Complete your profile details, verify your email and phone (OTP), and submit your institution proof in the Verification Center to appear in public search.
                        </p>
                        <div class="d-grid gap-2">
                            <a href="<?= e(url('tutor/verification')) ?>" class="btn btn-primary w-100">
                                <i class="bi bi-patch-check" aria-hidden="true"></i>
                                <span>Open Verification Center</span>
                            </a>
                            <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                <span>Set up slots early</span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </div>
</div>

<!-- Sticky Save Bar on Mobile (< 992px) -->
<div class="tc-mobile-book-bar d-lg-none">
    <div class="container tc-container d-flex align-items-center justify-content-between gap-3">
        <span class="small text-muted">Ready for verification?</span>
        <button type="submit" form="tutorProfileFormPage" id="mobileSaveAndContinueBtn" class="btn btn-primary">
            <span>Save and continue</span>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </button>
    </div>
</div>

<!-- Verification Reset Warning Modal -->
<div class="modal fade" id="resetVerificationModal" tabindex="-1" aria-labelledby="resetVerificationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header border-bottom-0 pb-0">
                <h2 class="modal-title h5 tc-serif-title" id="resetVerificationModalLabel">Reset verification status?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Changing your <strong>tutor type</strong> or <strong>institution</strong> after verification will reset your verification status to <strong>Unverified</strong>.
                </p>
                <p class="small text-body-secondary mb-0">
                    Your profile will be hidden from public search until you complete institution verification again. Do you want to continue?
                </p>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmResetVerificationBtn">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Continue &amp; reset
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/tutor-profile.js')) ?>" defer></script>
<script src="<?= e(asset('js/tutor-locations.js')) ?>" defer></script>
<script src="<?= e(asset('js/ai-improve.js')) ?>" defer></script>
