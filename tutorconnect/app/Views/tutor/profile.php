<?php
$errors = $errors ?? [];
$oldBio = old('bio', (string) ($profile['bio'] ?? ''));
$oldRate = old('hourly_rate', (string) ($profile['hourly_rate'] ?? '25.00'));
$oldMode = old('mode', (string) ($profile['mode'] ?? 'online'));
$oldEducation = old('education', (string) ($profile['education'] ?? ''));
$oldExperience = old('experience_years', (string) ($profile['experience_years'] ?? '0'));
$selectedSubjectIds = $selectedSubjectIds ?? [];
$isVerified = (int) ($profile['verified'] ?? 0) === 1;

$headerEyebrow = 'Tutor settings';
$headerTitle = 'Tutor profile';
$headerSubtitle = 'Keep your bio, teaching details, subjects, and hourly rate up to date for students.';
$headerActionLabel = 'Back to dashboard';
$headerActionUrl = url('tutor/dashboard');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-arrow-left';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="tc-tutor-profile-page">
    <div class="row g-4 align-items-start">
        <!-- Left: Sectioned Cards inside Single Form -->
        <div class="col-12 col-lg-8">
            <form method="POST" action="<?= e(url('tutor/profile')) ?>" id="tutorProfileFormPage" class="vstack gap-4" novalidate>
                <?= csrf_field() ?>

                <!-- Section 1: Basic Info -->
                <section class="card" aria-labelledby="tpBasicHeading">
                    <div class="card-body p-4">
                        <span class="tc-eyebrow mb-1">Step 1</span>
                        <h2 id="tpBasicHeading" class="tc-section-serif h4 mb-3">Basic info</h2>

                        <div class="mb-3">
                            <label for="tutorBio" class="form-label small fw-semibold">Teaching bio</label>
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
                            <div class="form-text">At least 10 characters. Shown on your public tutor card and profile.</div>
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
                        <p class="small text-muted mb-3">Select one or more subjects you teach.</p>

                        <?php if (empty($subjects)): ?>
                            <p class="small text-muted mb-0">No active subjects found.</p>
                        <?php else: ?>
                            <div
                                class="tc-subject-chips-wrap<?= isset($errors['subject_ids']) ? ' border-danger' : '' ?>"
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
                            </div>
                        <?php endif; ?>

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
                                <label for="tutorRate" class="form-label small fw-semibold">Hourly rate ($/hr)</label>
                                <div class="input-group tc-input-group">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">$</span>
                                    <input
                                        type="number"
                                        class="form-control<?= isset($errors['hourly_rate']) ? ' is-invalid' : '' ?>"
                                        id="tutorRate"
                                        name="hourly_rate"
                                        value="<?= e($oldRate) ?>"
                                        min="0.01"
                                        max="1000"
                                        step="0.01"
                                        required
                                    >
                                </div>
                                <div class="invalid-feedback tc-field-error" id="tutorRateError"><?= e($errors['hourly_rate'] ?? '') ?></div>
                                <div class="form-text">Used to calculate session totals based on slot duration.</div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Desktop Save Bar -->
                <div class="d-none d-lg-flex justify-content-end gap-2">
                    <a href="<?= e(url('tutor/dashboard')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check2" aria-hidden="true"></i>
                        <span>Save tutor profile</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Right: Verification Status Card -->
        <div class="col-12 col-lg-4">
            <aside class="card tc-booking-sticky" aria-labelledby="verificationStatusHeading">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <span class="tc-eyebrow">Verification</span>
                        <?php if ($isVerified): ?>
                            <span class="badge tc-badge-completed">Verified</span>
                        <?php else: ?>
                            <span class="badge tc-badge-pending">Pending</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isVerified): ?>
                        <div class="tc-state-icon mb-3">
                            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                        </div>
                        <h2 id="verificationStatusHeading" class="tc-section-serif h4 mb-2">Profile verified</h2>
                        <p class="small text-muted mb-3">
                            Your profile is live in the public tutor directory and students can book your open slots.
                        </p>
                        <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-primary w-100">
                            <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                            <span>Manage availability</span>
                        </a>
                    <?php else: ?>
                        <div class="tc-state-icon tc-state-icon-warn mb-3">
                            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                        </div>
                        <h2 id="verificationStatusHeading" class="tc-section-serif h4 mb-2">Pending verification</h2>
                        <p class="small text-muted mb-3">
                            An administrator reviews every new tutor profile before it appears in public search. Complete all four sections so your account can be approved quickly.
                        </p>
                        <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                            <span>Set up slots early</span>
                        </a>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </div>
</div>

<!-- Sticky Save Bar on Mobile (< 992px) -->
<div class="tc-mobile-book-bar d-lg-none">
    <div class="container tc-container d-flex align-items-center justify-content-between gap-3">
        <span class="small text-muted">Unsaved profile changes?</span>
        <button type="submit" form="tutorProfileFormPage" class="btn btn-primary">
            <i class="bi bi-check2" aria-hidden="true"></i>
            <span>Save profile</span>
        </button>
    </div>
</div>

<script src="<?= e(asset('js/tutor.js')) ?>"></script>
