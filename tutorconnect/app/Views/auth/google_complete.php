<?php
/**
 * Complete Google Sign-Up view (first-time Google users).
 * Expects: $pending (array), $errors (array), $oldName (string), $oldRole (string), $oldAdult (bool), $oldTerms (bool)
 */
$pending = $pending ?? [];
$errors = $errors ?? [];
$oldName = $oldName ?? (string) ($pending['name'] ?? '');
$oldRole = $oldRole ?? 'student';
$oldAdult = !empty($oldAdult);
$oldTerms = !empty($oldTerms);
?>

<section class="tc-auth-page py-4 py-md-5">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-5">
            <div class="card tc-auth-card">
                <div class="card-body p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="tc-auth-badge" aria-hidden="true">
                            <i class="bi bi-google"></i>
                        </span>
                        <h1 class="h3 tc-serif fw-bold mt-3 mb-1">Complete your account</h1>
                        <p class="text-muted small mb-0">Choose your role and confirm your details to finish signing up with Google.</p>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert tc-alert tc-alert-danger mb-4" role="alert">
                            <i class="bi bi-exclamation-circle-fill tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <div class="fw-semibold mb-1">Please fix the following before continuing:</div>
                                <ul class="mb-0 ps-3 small">
                                    <?php foreach ($errors as $fieldErr): ?>
                                        <li><?= e((string) $fieldErr) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form id="googleCompleteForm" action="<?= e(url('auth/google/complete')) ?>" method="post" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="googleEmail" class="form-label fw-medium">Google email</label>
                            <div class="input-group tc-input-group">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-envelope-check"></i>
                                </span>
                                <input
                                    type="email"
                                    class="form-control"
                                    id="googleEmail"
                                    value="<?= e((string) ($pending['email'] ?? '')) ?>"
                                    readonly
                                    aria-readonly="true"
                                >
                            </div>
                            <div class="form-text">Verified by Google and locked to this sign-up.</div>
                        </div>

                        <div class="mb-3">
                            <label for="googleName" class="form-label fw-medium">Full name</label>
                            <div class="input-group tc-input-group<?= isset($errors['name']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-person"></i>
                                </span>
                                <input
                                    type="text"
                                    class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>"
                                    id="googleName"
                                    name="name"
                                    value="<?= e($oldName) ?>"
                                    required
                                    minlength="2"
                                    maxlength="100"
                                    autocomplete="name"
                                    placeholder="Your full name"
                                    aria-describedby="googleNameError"
                                >
                            </div>
                            <div class="invalid-feedback tc-field-error" id="googleNameError"><?= e((string) ($errors['name'] ?? '')) ?></div>
                        </div>

                        <fieldset class="mb-3" id="signupRoleGroup">
                            <legend class="form-label fw-medium mb-2">Choose your account type</legend>
                            <div class="row g-2">
                                <div class="col-6">
                                    <input
                                        type="radio"
                                        class="visually-hidden tc-role-radio"
                                        name="role"
                                        id="signupRoleStudent"
                                        value="student"
                                        <?= $oldRole === 'student' ? 'checked' : '' ?>
                                        required
                                    >
                                    <label for="signupRoleStudent" class="tc-role-card">
                                        <span class="tc-role-card-top">
                                            <span class="tc-role-card-icon" aria-hidden="true">
                                                <i class="bi bi-book"></i>
                                            </span>
                                            <i class="bi bi-check-circle-fill tc-role-card-check" aria-hidden="true"></i>
                                        </span>
                                        <span class="tc-role-card-title">I'm a student</span>
                                        <span class="tc-role-card-desc">Find &amp; book tutors</span>
                                    </label>
                                </div>

                                <div class="col-6">
                                    <input
                                        type="radio"
                                        class="visually-hidden tc-role-radio"
                                        name="role"
                                        id="signupRoleTutor"
                                        value="tutor"
                                        <?= $oldRole === 'tutor' ? 'checked' : '' ?>
                                        required
                                    >
                                    <label for="signupRoleTutor" class="tc-role-card">
                                        <span class="tc-role-card-top">
                                            <span class="tc-role-card-icon" aria-hidden="true">
                                                <i class="bi bi-mortarboard"></i>
                                            </span>
                                            <i class="bi bi-check-circle-fill tc-role-card-check" aria-hidden="true"></i>
                                        </span>
                                        <span class="tc-role-card-title">I'm a tutor</span>
                                        <span class="tc-role-card-desc">Teach &amp; set slots</span>
                                    </label>
                                </div>
                            </div>
                            <div class="invalid-feedback tc-field-error" id="signupRoleError"><?= e((string) ($errors['role'] ?? '')) ?></div>
                            <div class="form-text">New tutor profiles require admin verification before appearing in public search.</div>
                        </fieldset>

                        <div class="mb-3">
                            <div class="form-check">
                                <input
                                    class="form-check-input<?= isset($errors['is_adult_confirmed']) ? ' is-invalid' : '' ?>"
                                    type="checkbox"
                                    value="1"
                                    id="googleAdultConfirm"
                                    name="is_adult_confirmed"
                                    <?= $oldAdult ? 'checked' : '' ?>
                                >
                                <label class="form-check-label small" for="googleAdultConfirm">
                                    I confirm that I am <strong>18 years or older</strong> (required for tutors).
                                </label>
                                <div class="invalid-feedback" id="googleAdultConfirmError">
                                    <?= e((string) ($errors['is_adult_confirmed'] ?? 'You must confirm that you are 18 years or older to register as a tutor.')) ?>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="form-check">
                                <input
                                    class="form-check-input<?= isset($errors['accept_terms']) ? ' is-invalid' : '' ?>"
                                    type="checkbox"
                                    value="1"
                                    id="googleAcceptTerms"
                                    name="accept_terms"
                                    required
                                    <?= $oldTerms ? 'checked' : '' ?>
                                >
                                <label class="form-check-label small" for="googleAcceptTerms">
                                    I agree to the
                                    <a href="<?= e(url('terms')) ?>" class="text-decoration-none" target="_blank" rel="noopener">Terms of Service</a>
                                    and
                                    <a href="<?= e(url('privacy')) ?>" class="text-decoration-none" target="_blank" rel="noopener">Privacy Policy</a>.
                                </label>
                                <div class="invalid-feedback" id="googleAcceptTermsError">
                                    <?= e((string) ($errors['accept_terms'] ?? 'You must agree to the Terms of Service and Privacy Policy.')) ?>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 tc-touch-target">
                            Create account with Google
                        </button>
                    </form>

                    <hr class="tc-divider my-4">

                    <p class="small text-muted text-center mb-0">
                        Changed your mind?
                        <a href="<?= e(url('login')) ?>" class="fw-semibold text-decoration-none">Back to log in</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>
