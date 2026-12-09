<?php
$errors = $errors ?? [];
$submitted = !empty($submitted);
$genericMessage = (string) ($genericMessage ?? 'If that email exists we sent a link.');
$oldEmail = old('email');
?>
<section class="tc-auth-shell" aria-labelledby="forgotHeading">
    <div class="row g-4 g-lg-5 align-items-stretch tc-auth-grid">
        <!-- Desktop left brand panel -->
        <div class="col-12 col-lg-5 d-none d-lg-flex">
            <div class="tc-auth-panel w-100">
                <a href="<?= e(url()) ?>" class="tc-auth-panel-brand">
                    <span class="tc-auth-panel-mark" aria-hidden="true">T</span>
                    <span class="tc-auth-panel-wordmark"><?= e(APP_NAME) ?></span>
                </a>

                <div class="my-auto py-4">
                    <h2 class="tc-auth-panel-title mb-3">Reset your password</h2>
                    <p class="tc-auth-panel-subtitle mb-4">
                        Enter your account email and we will send a single-use reset link valid for 30 minutes.
                    </p>

                    <ul class="list-unstyled tc-auth-benefits mb-0">
                        <li>
                            <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                            <span>Single-use cryptographic reset links</span>
                        </li>
                        <li>
                            <i class="bi bi-clock-fill" aria-hidden="true"></i>
                            <span>Links automatically expire after 30 minutes</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Other active sessions are signed out on reset</span>
                        </li>
                    </ul>
                </div>

                <div class="tc-auth-panel-foot">
                    Account security powered by <?= e(APP_NAME) ?>
                </div>
            </div>
        </div>

        <!-- Right form card -->
        <div class="col-12 col-lg-7 d-flex align-items-center justify-content-center">
            <div class="card tc-auth-card w-100">
                <div class="card-body p-4 p-sm-5">
                    <div class="d-flex d-lg-none align-items-center gap-2 mb-4">
                        <span class="tc-brand-mark" aria-hidden="true">T</span>
                        <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                    </div>

                    <div class="mb-4">
                        <h1 id="forgotHeading" class="tc-auth-title mb-1">Forgot your password?</h1>
                        <p class="text-muted small mb-0">
                            Enter the email address associated with your account and we will send you a password reset link.
                        </p>
                    </div>

                    <?php if ($submitted): ?>
                        <div class="alert tc-alert tc-alert-success mb-4" role="status" aria-live="polite" id="forgotGenericNotice">
                            <i class="bi bi-envelope-check-fill tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <div class="fw-semibold mb-1">Check your inbox</div>
                                <div class="small"><?= e($genericMessage) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert tc-alert tc-alert-danger mb-4" role="alert">
                            <i class="bi bi-exclamation-circle-fill tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <ul class="mb-0 ps-3 small">
                                    <?php foreach ($errors as $fieldErr): ?>
                                        <li><?= e((string) $fieldErr) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(url('forgot-password')) ?>" id="forgotPasswordForm" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-4">
                            <label for="forgotEmail" class="form-label fw-medium">Email address</label>
                            <div class="input-group tc-input-group<?= isset($errors['email']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input
                                    type="email"
                                    class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                                    id="forgotEmail"
                                    name="email"
                                    value="<?= e($oldEmail) ?>"
                                    required
                                    maxlength="150"
                                    autocomplete="email"
                                    placeholder="you@example.com"
                                    aria-describedby="forgotEmailError"
                                >
                            </div>
                            <div class="invalid-feedback tc-field-error" id="forgotEmailError"><?= e($errors['email'] ?? '') ?></div>
                        </div>

                        <button
                            type="submit"
                            id="forgotSubmitBtn"
                            class="btn btn-primary w-100 tc-submit-btn"
                            data-loading-text="Sending reset link..."
                        >
                            <span class="spinner-border spinner-border-sm d-none tc-btn-spinner" role="status" aria-hidden="true"></span>
                            <span class="tc-btn-label">Send reset link</span>
                        </button>
                    </form>

                    <hr class="tc-divider my-4">

                    <p class="small text-muted text-center mb-0">
                        Remembered your password?
                        <a href="<?= e(url('login')) ?>" class="fw-semibold text-decoration-none">Back to log in</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
