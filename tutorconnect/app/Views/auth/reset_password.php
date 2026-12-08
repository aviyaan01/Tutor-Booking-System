<?php
$token = (string) ($token ?? '');
$tokenState = (string) ($tokenState ?? 'invalid');
$tokenMessage = (string) ($tokenMessage ?? 'This password reset link is invalid.');
$errors = $errors ?? [];
?>
<section class="tc-auth-shell" aria-labelledby="resetHeading">
    <div class="row g-4 g-lg-5 align-items-stretch tc-auth-grid">
        <!-- Desktop left brand panel -->
        <div class="col-12 col-lg-5 d-none d-lg-flex">
            <div class="tc-auth-panel w-100">
                <a href="<?= e(url()) ?>" class="tc-auth-panel-brand">
                    <span class="tc-auth-panel-mark" aria-hidden="true">T</span>
                    <span class="tc-auth-panel-wordmark"><?= e(APP_NAME) ?></span>
                </a>

                <div class="my-auto py-4">
                    <h2 class="tc-auth-panel-title mb-3">Choose a new password</h2>
                    <p class="tc-auth-panel-subtitle mb-4">
                        Pick a strong password you have not used before. Once saved, all other active sessions will be signed out.
                    </p>

                    <ul class="list-unstyled tc-auth-benefits mb-0">
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>At least 8 characters recommended with mixed types</span>
                        </li>
                        <li>
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            <span>Stored securely with modern password hashing</span>
                        </li>
                        <li>
                            <i class="bi bi-bell-fill" aria-hidden="true"></i>
                            <span>Instant confirmation alert on your account</span>
                        </li>
                    </ul>
                </div>

                <div class="tc-auth-panel-foot">
                    Account security powered by <?= e(APP_NAME) ?>
                </div>
            </div>
        </div>

        <!-- Right card -->
        <div class="col-12 col-lg-7 d-flex align-items-center justify-content-center">
            <div class="card tc-auth-card w-100">
                <div class="card-body p-4 p-sm-5">
                    <div class="d-flex d-lg-none align-items-center gap-2 mb-4">
                        <span class="tc-brand-mark" aria-hidden="true">T</span>
                        <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                    </div>

                    <?php if ($tokenState !== 'valid'): ?>
                        <div class="text-center py-3" id="resetInvalidState">
                            <div class="tc-state-icon mx-auto mb-3" aria-hidden="true">
                                <i class="bi <?= $tokenState === 'expired' ? 'bi-clock-history' : 'bi-link-45deg' ?>"></i>
                            </div>
                            <h1 id="resetHeading" class="tc-auth-title h3 mb-2">
                                <?= $tokenState === 'expired'
                                    ? 'Reset link expired'
                                    : ($tokenState === 'used' ? 'Reset link already used' : 'Invalid reset link') ?>
                            </h1>
                            <p class="text-muted small mb-4 mx-auto tc-empty-msg">
                                <?= e($tokenMessage) ?>
                            </p>
                            <div class="d-grid gap-2">
                                <a href="<?= e(url('forgot-password')) ?>" class="btn btn-primary">
                                    Request a new reset link
                                </a>
                                <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary">
                                    Back to log in
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="mb-4">
                            <h1 id="resetHeading" class="tc-auth-title mb-1">Set a new password</h1>
                            <p class="text-muted small mb-0">
                                Enter and confirm your new password below.
                            </p>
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

                        <form method="POST" action="<?= e(url('reset-password/' . rawurlencode($token))) ?>" id="resetPasswordForm" novalidate>
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label for="resetPassword" class="form-label fw-medium">New password</label>
                                <div class="input-group tc-input-group<?= isset($errors['password']) ? ' tc-input-group-invalid' : '' ?>">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input
                                        type="password"
                                        class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                                        id="resetPassword"
                                        name="password"
                                        required
                                        minlength="8"
                                        maxlength="255"
                                        autocomplete="new-password"
                                        placeholder="At least 8 characters"
                                        aria-describedby="resetPasswordError passwordStrengthHint"
                                    >
                                    <button
                                        type="button"
                                        class="btn tc-pw-toggle"
                                        data-password-toggle="resetPassword"
                                        aria-label="Show password"
                                        aria-pressed="false"
                                    >
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback tc-field-error" id="resetPasswordError"><?= e($errors['password'] ?? '') ?></div>

                                <!-- Client-side password strength meter (shared with signup) -->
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
                                <label for="resetPasswordConfirm" class="form-label fw-medium">Confirm new password</label>
                                <div class="input-group tc-input-group<?= isset($errors['password_confirm']) ? ' tc-input-group-invalid' : '' ?>">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-lock-fill"></i>
                                    </span>
                                    <input
                                        type="password"
                                        class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                                        id="resetPasswordConfirm"
                                        name="password_confirm"
                                        required
                                        minlength="8"
                                        maxlength="255"
                                        autocomplete="new-password"
                                        placeholder="Re-enter your new password"
                                        aria-describedby="resetPasswordConfirmError"
                                    >
                                    <button
                                        type="button"
                                        class="btn tc-pw-toggle"
                                        data-password-toggle="resetPasswordConfirm"
                                        aria-label="Show password"
                                        aria-pressed="false"
                                    >
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback tc-field-error" id="resetPasswordConfirmError"><?= e($errors['password_confirm'] ?? '') ?></div>
                            </div>

                            <button
                                type="submit"
                                id="resetSubmitBtn"
                                class="btn btn-primary w-100 tc-submit-btn"
                                data-loading-text="Resetting password..."
                            >
                                <span class="spinner-border spinner-border-sm d-none tc-btn-spinner" role="status" aria-hidden="true"></span>
                                <span class="tc-btn-label">Update password</span>
                            </button>
                        </form>

                        <hr class="tc-divider my-4">

                        <p class="small text-muted text-center mb-0">
                            <a href="<?= e(url('login')) ?>" class="fw-semibold text-decoration-none">Back to log in</a>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
