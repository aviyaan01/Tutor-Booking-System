<?php
$errors = $errors ?? [];
$oldBio = old('bio', (string) ($profile['bio'] ?? ''));
$oldRate = old('hourly_rate', (string) ($profile['hourly_rate'] ?? '25.00'));
$oldMode = old('mode', (string) ($profile['mode'] ?? 'online'));
$oldEducation = old('education', (string) ($profile['education'] ?? ''));
$oldExperience = old('experience_years', (string) ($profile['experience_years'] ?? '0'));
$selectedSubjectIds = $selectedSubjectIds ?? [];
$isVerified = (int) ($profile['verified'] ?? 0) === 1;
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
            <div>
                <h1 class="h3 fw-bold mb-1">Tutor Profile Setup</h1>
                <p class="text-muted small mb-0">Complete your teaching details and subjects so students can find and book you.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($isVerified): ?>
                    <span class="badge bg-success fs-6"><i class="bi bi-patch-check-fill me-1"></i>Verified Tutor</span>
                <?php else: ?>
                    <span class="badge bg-warning text-dark fs-6"><i class="bi bi-hourglass-split me-1"></i>Pending verification</span>
                <?php endif; ?>
                <a href="<?= e(url('tutor/dashboard')) ?>" class="btn btn-outline-secondary btn-sm">Dashboard</a>
            </div>
        </div>

        <?php if (!$isVerified): ?>
            <div class="alert alert-warning small">
                <i class="bi bi-info-circle me-1"></i>
                Your profile has a <strong>Pending verification</strong> status. An admin must verify your account before you appear in public tutor search results.
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST" action="<?= e(url('tutor/profile')) ?>" id="tutorProfileFormPage" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="tutorBio" class="form-label fw-semibold">Teaching Bio</label>
                        <textarea
                            class="form-control <?= isset($errors['bio']) ? 'is-invalid' : '' ?>"
                            id="tutorBio"
                            name="bio"
                            rows="4"
                            required
                            minlength="10"
                            maxlength="2000"
                            placeholder="Describe your teaching approach, background, and topics covered..."
                        ><?= e($oldBio) ?></textarea>
                        <div class="invalid-feedback" id="tutorBioError"><?= e($errors['bio'] ?? '') ?></div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-4">
                            <label for="tutorRate" class="form-label fw-semibold">Hourly Rate (&#2547;)</label>
                            <input
                                type="number"
                                class="form-control <?= isset($errors['hourly_rate']) ? 'is-invalid' : '' ?>"
                                id="tutorRate"
                                name="hourly_rate"
                                value="<?= e($oldRate) ?>"
                                min="0.01"
                                max="1000"
                                step="0.01"
                                required
                            >
                            <div class="invalid-feedback" id="tutorRateError"><?= e($errors['hourly_rate'] ?? '') ?></div>
                        </div>

                        <div class="col-12 col-sm-4">
                            <label for="tutorMode" class="form-label fw-semibold">Teaching Mode</label>
                            <select
                                class="form-select <?= isset($errors['mode']) ? 'is-invalid' : '' ?>"
                                id="tutorMode"
                                name="mode"
                                required
                            >
                                <option value="online" <?= $oldMode === 'online' ? 'selected' : '' ?>>Online</option>
                                <option value="offline" <?= $oldMode === 'offline' ? 'selected' : '' ?>>Offline (In-Person)</option>
                                <option value="both" <?= $oldMode === 'both' ? 'selected' : '' ?>>Both</option>
                            </select>
                            <div class="invalid-feedback" id="tutorModeError"><?= e($errors['mode'] ?? '') ?></div>
                        </div>

                        <div class="col-12 col-sm-4">
                            <label for="tutorExperience" class="form-label fw-semibold">Experience (Years)</label>
                            <input
                                type="number"
                                class="form-control <?= isset($errors['experience_years']) ? 'is-invalid' : '' ?>"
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

                    <div class="mb-3">
                        <label for="tutorEducation" class="form-label fw-semibold">Education / Qualifications</label>
                        <input
                            type="text"
                            class="form-control <?= isset($errors['education']) ? 'is-invalid' : '' ?>"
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

                    <div class="mb-4">
                        <label class="form-label fw-semibold">Subjects You Teach</label>
                        <?php if (empty($subjects)): ?>
                            <p class="small text-muted mb-0">No active subjects found.</p>
                        <?php else: ?>
                            <div class="row g-2 p-3 border rounded bg-body-tertiary <?= isset($errors['subject_ids']) ? 'border-danger' : '' ?>" id="tutorSubjectsGroup">
                                <?php foreach ($subjects as $subject): ?>
                                    <?php $isChecked = in_array((int) $subject['id'], $selectedSubjectIds, true); ?>
                                    <div class="col-12 col-sm-6 col-md-4">
                                        <div class="form-check">
                                            <input
                                                class="form-check-input js-tutor-subject-cb"
                                                type="checkbox"
                                                name="subject_ids[]"
                                                value="<?= (int) $subject['id'] ?>"
                                                id="tutorSubj_<?= (int) $subject['id'] ?>"
                                                <?= $isChecked ? 'checked' : '' ?>
                                            >
                                            <label class="form-check-label small" for="tutorSubj_<?= (int) $subject['id'] ?>">
                                                <?= e($subject['name']) ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="invalid-feedback d-block <?= isset($errors['subject_ids']) ? '' : 'd-none' ?>" id="tutorSubjectsError">
                            <?= e($errors['subject_ids'] ?? '') ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Save Tutor Profile</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/tutor.js')) ?>"></script>
