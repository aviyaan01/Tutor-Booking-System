<?php
$errors = $errors ?? [];
$oldName = old('name');
$oldEmail = old('email');
$oldRole = old('role', 'student');
if (!in_array($oldRole, ['student', 'tutor'], true)) {
    $oldRole = 'student';
}
?>
<section class="tc-auth-shell" aria-labelledby="signupHeading">
    <div class="row g-4 g-lg-5 align-items-stretch tc-auth-grid">
        <!-- Desktop left solid teal brand & benefits panel -->
        <div class="col-12 col-lg-5 d-none d-lg-flex">
            <div class="tc-auth-panel w-100">
                <a href="<?= e(url()) ?>" class="tc-auth-panel-brand">
                    <span class="tc-auth-panel-mark" aria-hidden="true">T</span>
                    <span class="tc-auth-panel-wordmark"><?= e(APP_NAME) ?></span>
                </a>

                <div class="my-auto py-4">
                    <h2 class="tc-auth-panel-title mb-3">Start learning today</h2>
                    <p class="tc-auth-panel-subtitle mb-4">
                        Create a free account to book verified university tutors or share your expertise on your own schedule.
                    </p>

                    <ul class="list-unstyled tc-auth-benefits mb-0">
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Every tutor is verified before appearing in search</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Real-time open slots with zero double-booking</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Flexible online Jitsi or in-person sessions</span>
                        </li>
                    </ul>
                </div>

                <div class="tc-auth-panel-foot">
                    Free to join for students and tutors
                </div>
            </div>
        </div>

        <!-- Right centered white form card on sand -->
        <div class="col-12 col-lg-7 d-flex align-items-center justify-content-center">
            <div class="card tc-auth-card tc-auth-card-wide w-100">
                <div class="card-body p-4 p-sm-5">
                    <!-- Mobile-only compact brand header -->
                    <div class="d-flex d-lg-none align-items-center gap-2 mb-4">
                        <span class="tc-brand-mark" aria-hidden="true">T</span>
                        <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                    </div>

                    <div class="mb-4">
                        <h1 id="signupHeading" class="tc-auth-title mb-1">Create your account</h1>
                        <p class="text-muted small mb-0">Join <?= e(APP_NAME) ?> as a student or a tutor.</p>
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

                    <?php $googleShowDivider = true; require dirname(__DIR__) . '/partials/google_button.php'; ?>

                    <form method="POST" action="<?= e(url('signup')) ?>" id="signupForm" novalidate>
                        <?= csrf_field() ?>

                        <!-- Selectable role cards backed by visually hidden radios -->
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
                            <div class="invalid-feedback tc-field-error" id="signupRoleError"><?= e($errors['role'] ?? '') ?></div>
                            <div class="form-text">New tutor profiles require admin verification before appearing in public search.</div>
                        </fieldset>

                        <div class="mb-3">
                            <label for="signupName" class="form-label fw-medium">Full name</label>
                            <div class="input-group tc-input-group<?= isset($errors['name']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-person"></i>
                                </span>
                                <input
                                    type="text"
                                    class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>"
                                    id="signupName"
                                    name="name"
                                    value="<?= e($oldName) ?>"
                                    required
                                    minlength="2"
                                    maxlength="100"
                                    autocomplete="name"
                                    placeholder="Your full name"
                                    aria-describedby="signupNameError"
                                >
                            </div>
                            <div class="invalid-feedback tc-field-error" id="signupNameError"><?= e($errors['name'] ?? '') ?></div>
                        </div>

                        <div class="mb-3">
                            <label for="signupEmail" class="form-label fw-medium">Email address</label>
                            <div class="input-group tc-input-group<?= isset($errors['email']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input
                                    type="email"
                                    class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                                    id="signupEmail"
                                    name="email"
                                    value="<?= e($oldEmail) ?>"
                                    required
                                    maxlength="150"
                                    autocomplete="email"
                                    placeholder="name@gmail.com"
                                    aria-describedby="signupEmailError"
                                >
                            </div>
                            <div class="invalid-feedback tc-field-error" id="signupEmailError"><?= e($errors['email'] ?? '') ?></div>
                        </div>

                        <div class="mb-3">
                            <label for="signupPassword" class="form-label fw-medium">Password</label>
                            <div class="input-group tc-input-group<?= isset($errors['password']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-lock"></i>
                                </span>
                                <input
                                    type="password"
                                    class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                                    id="signupPassword"
                                    name="password"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="At least 8 characters"
                                    aria-describedby="signupPasswordError passwordStrengthHint"
                                >
                                <button
                                    type="button"
                                    class="btn tc-pw-toggle"
                                    data-password-toggle="signupPassword"
                                    aria-label="Show password"
                                    aria-pressed="false"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="invalid-feedback tc-field-error" id="signupPasswordError"><?= e($errors['password'] ?? '') ?></div>

                            <!-- Client-side password strength hint -->
                            <div id="passwordStrengthHint" class="tc-pw-strength mt-2" aria-live="polite">
                                <div class="tc-pw-strength-bars" aria-hidden="true">
                                    <span class="tc-pw-bar" data-bar="1"></span>
                                    <span class="tc-pw-bar" data-bar="2"></span>
                                    <span class="tc-pw-bar" data-bar="3"></span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-1 small">
                                    <span class="text-muted">Use 8+ chars with letters, numbers, or symbols.</span>
                                    <span id="passwordStrengthLabel" class="tc-pw-strength-label fw-semibold"></span>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="signupPasswordConfirm" class="form-label fw-medium">Confirm password</label>
                            <div class="input-group tc-input-group<?= isset($errors['password_confirm']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-lock"></i>
                                </span>
                                <input
                                    type="password"
                                    class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                                    id="signupPasswordConfirm"
                                    name="password_confirm"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Re-enter your password"
                                    aria-describedby="signupPasswordConfirmError"
                                >
                                <button
                                    type="button"
                                    class="btn tc-pw-toggle"
                                    data-password-toggle="signupPasswordConfirm"
                                    aria-label="Show password"
                                    aria-pressed="false"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="invalid-feedback tc-field-error" id="signupPasswordConfirmError"><?= e($errors['password_confirm'] ?? '') ?></div>
                        </div>

                        <!-- 18+ confirmation required when registering as a Tutor -->
                        <div class="mb-4<?= $oldRole === 'tutor' ? '' : ' d-none' ?>" id="signupAdultConfirmWrap">
                            <div class="form-check">
                                <input
                                    class="form-check-input<?= isset($errors['is_adult_confirmed']) ? ' is-invalid' : '' ?>"
                                    type="checkbox"
                                    value="1"
                                    id="signupAdultConfirm"
                                    name="is_adult_confirmed"
                                    <?= old('is_adult_confirmed') === '1' ? 'checked' : '' ?>
                                >
                                <label class="form-check-label small" for="signupAdultConfirm">
                                    I confirm that I am <strong>18 years or older</strong> (required for tutors).
                                </label>
                                <div class="invalid-feedback" id="signupAdultConfirmError">
                                    <?= e((string) ($errors['is_adult_confirmed'] ?? 'You must confirm that you are 18 years or older to register as a tutor.')) ?>
                                </div>
                            </div>
                        </div>

                        <button
                            type="submit"
                            id="signupSubmitBtn"
                            class="btn btn-primary w-100 tc-submit-btn"
                            data-loading-text="Creating account..."
                        >
                            <span class="spinner-border spinner-border-sm d-none tc-btn-spinner" role="status" aria-hidden="true"></span>
                            <span class="tc-btn-label">Create account</span>
                        </button>
                    </form>

                    <hr class="tc-divider my-4">

                    <p class="small text-muted text-center mb-0">
                        Already have an account?
                        <a href="<?= e(url('login')) ?>" class="fw-semibold text-decoration-none">Log in</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
