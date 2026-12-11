<?php
/**
 * Link Google to Existing Local Account view.
 * Expects: $pending (array), $hasPassword (bool), $errors (array)
 */
$pending = $pending ?? [];
$hasPassword = !empty($hasPassword);
$errors = $errors ?? [];
?>

<section class="tc-auth-page py-4 py-md-5">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-8 col-lg-5 col-xl-4">
            <div class="card tc-auth-card">
                <div class="card-body p-4 p-md-5">
                    <div class="text-center mb-4">
                        <span class="tc-auth-badge" aria-hidden="true">
                            <i class="bi bi-link-45deg"></i>
                        </span>
                        <h1 class="h3 tc-serif fw-bold mt-3 mb-1">Connect Google account</h1>
                        <p class="text-muted small mb-0">
                            An account with <strong><?= e((string) ($pending['email'] ?? '')) ?></strong> already exists.
                        </p>
                    </div>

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

                    <?php if ($hasPassword): ?>
                        <p class="small text-muted mb-3">
                            Enter your existing TutorConnect password once to confirm and connect Google sign-in.
                        </p>

                        <form action="<?= e(url('auth/google/link')) ?>" method="post" novalidate>
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label for="linkEmail" class="form-label fw-medium">Email address</label>
                                <div class="input-group tc-input-group">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-envelope"></i>
                                    </span>
                                    <input
                                        type="email"
                                        class="form-control"
                                        id="linkEmail"
                                        value="<?= e((string) ($pending['email'] ?? '')) ?>"
                                        readonly
                                        aria-readonly="true"
                                    >
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="linkPassword" class="form-label fw-medium mb-0">Password</label>
                                    <a href="<?= e(url('forgot-password')) ?>" class="small text-decoration-none">Forgot password?</a>
                                </div>
                                <div class="input-group tc-input-group<?= isset($errors['password']) ? ' tc-input-group-invalid' : '' ?>">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input
                                        type="password"
                                        class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                                        id="linkPassword"
                                        name="password"
                                        required
                                        autocomplete="current-password"
                                        placeholder="Enter your password"
                                        aria-describedby="linkPasswordError"
                                    >
                                </div>
                                <div class="invalid-feedback tc-field-error" id="linkPasswordError"><?= e((string) ($errors['password'] ?? '')) ?></div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 tc-touch-target">
                                Log in &amp; Connect Google
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="alert tc-alert tc-alert-warning mb-4" role="alert">
                            <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body small">
                                Use the sign-in method you used before
                            </div>
                        </div>
                        <a href="<?= e(url('login')) ?>" class="btn btn-primary w-100 tc-touch-target">
                            Back to log in
                        </a>
                    <?php endif; ?>

                    <hr class="tc-divider my-4">

                    <p class="small text-muted text-center mb-0">
                        <a href="<?= e(url('login')) ?>" class="fw-semibold text-decoration-none">Cancel and return to log in</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>
