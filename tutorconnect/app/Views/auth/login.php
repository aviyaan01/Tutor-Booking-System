<?php
$errors = $errors ?? [];
$oldEmail = old('email');
$next = (string) ($next ?? '');
?>
<section class="tc-auth-shell" aria-labelledby="loginHeading">
    <div class="row g-4 g-lg-5 align-items-stretch tc-auth-grid">
        <!-- Desktop left solid teal brand & benefits panel -->
        <div class="col-12 col-lg-5 d-none d-lg-flex">
            <div class="tc-auth-panel w-100">
                <a href="<?= e(url()) ?>" class="tc-auth-panel-brand">
                    <span class="tc-auth-panel-mark" aria-hidden="true">T</span>
                    <span class="tc-auth-panel-wordmark"><?= e(APP_NAME) ?></span>
                </a>

                <div class="my-auto py-4">
                    <h2 class="tc-auth-panel-title mb-3">Welcome back</h2>
                    <p class="tc-auth-panel-subtitle mb-4">
                        Pick up right where you left off with your scheduled classes, open slots, and verified tutors.
                    </p>

                    <ul class="list-unstyled tc-auth-benefits mb-0">
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Join confirmed online sessions with one click</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Manage bookings and availability in real time</span>
                        </li>
                        <li>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Instant notifications when slots are confirmed</span>
                        </li>
                    </ul>
                </div>

                <div class="tc-auth-panel-foot">
                    Conflict-free 1-on-1 university tutoring
                </div>
            </div>
        </div>

        <!-- Right centered white form card on sand -->
        <div class="col-12 col-lg-7 d-flex align-items-center justify-content-center">
            <div class="card tc-auth-card w-100">
                <div class="card-body p-4 p-sm-5">
                    <!-- Mobile-only compact brand header -->
                    <div class="d-flex d-lg-none align-items-center gap-2 mb-4">
                        <span class="tc-brand-mark" aria-hidden="true">T</span>
                        <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <h1 id="loginHeading" class="tc-auth-title mb-1">Log in to your account</h1>
                                <p class="text-muted small mb-0">Access your student, tutor, or admin workspace.</p>
                            </div>
                            <?php if (function_exists('isDemoMode') && isDemoMode()): ?>
                                <div class="dropdown" id="demoLoginDropdown">
                                    <button
                                        type="button"
                                        class="btn btn-outline-primary btn-sm dropdown-toggle tc-touch-btn"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        id="demoLoginDropdownBtn"
                                    >
                                        <i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Demo logins
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="demoLoginDropdownBtn">
                                        <li><h6 class="dropdown-header">One-click fill (Password123)</h6></li>
                                        <li>
                                            <button type="button" class="dropdown-item js-demo-login-fill" data-demo-email="admin@tutorconnect.local" data-demo-password="Password123">
                                                <i class="bi bi-shield-lock me-2 text-primary" aria-hidden="true"></i>Admin &mdash; admin@tutorconnect.local
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item js-demo-login-fill" data-demo-email="maya@tutorconnect.local" data-demo-password="Password123">
                                                <i class="bi bi-mortarboard me-2 text-primary" aria-hidden="true"></i>Tutor &mdash; maya@tutorconnect.local
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item js-demo-login-fill" data-demo-email="noyon@tutorconnect.local" data-demo-password="Password123">
                                                <i class="bi bi-person me-2 text-primary" aria-hidden="true"></i>Student &mdash; noyon@tutorconnect.local
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>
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

                    <form method="POST" action="<?= e(url('login')) ?>" id="loginForm" novalidate>
                        <?= csrf_field() ?>
                        <?php if ($next !== ''): ?>
                            <input type="hidden" name="next" value="<?= e($next) ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="loginEmail" class="form-label fw-medium">Email address</label>
                            <div class="input-group tc-input-group<?= isset($errors['email']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input
                                    type="email"
                                    class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                                    id="loginEmail"
                                    name="email"
                                    value="<?= e($oldEmail) ?>"
                                    required
                                    maxlength="150"
                                    autocomplete="email"
                                    placeholder="you@example.com"
                                    aria-describedby="loginEmailError"
                                >
                            </div>
                            <div class="invalid-feedback tc-field-error" id="loginEmailError"><?= e($errors['email'] ?? '') ?></div>
                        </div>

                        <div class="mb-4">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <label for="loginPassword" class="form-label fw-medium mb-0">Password</label>
                                <a href="<?= e(url('forgot-password')) ?>" class="small fw-semibold text-decoration-none">Forgot password?</a>
                            </div>
                            <div class="input-group tc-input-group<?= isset($errors['password']) ? ' tc-input-group-invalid' : '' ?>">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-lock"></i>
                                </span>
                                <input
                                    type="password"
                                    class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                                    id="loginPassword"
                                    name="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    aria-describedby="loginPasswordError"
                                >
                                <button
                                    type="button"
                                    class="btn tc-pw-toggle"
                                    data-password-toggle="loginPassword"
                                    aria-label="Show password"
                                    aria-pressed="false"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="invalid-feedback tc-field-error" id="loginPasswordError"><?= e($errors['password'] ?? '') ?></div>
                            <div class="form-text">Use the email and password you registered with.</div>
                        </div>

                        <button
                            type="submit"
                            id="loginSubmitBtn"
                            class="btn btn-primary w-100 tc-submit-btn"
                            data-loading-text="Logging in..."
                        >
                            <span class="spinner-border spinner-border-sm d-none tc-btn-spinner" role="status" aria-hidden="true"></span>
                            <span class="tc-btn-label">Log in</span>
                        </button>
                    </form>

                    <hr class="tc-divider my-4">

                    <p class="small text-muted text-center mb-4">
                        New to <?= e(APP_NAME) ?>?
                        <a href="<?= e(url('signup')) ?>" class="fw-semibold text-decoration-none">Create an account</a>
                    </p>

                    <div class="tc-demo-box small">
                        <div class="fw-semibold mb-1">Seeded demo accounts (Password: <code>Password123</code>)</div>
                        <div class="text-muted">Student: <code>noyon@tutorconnect.local</code></div>
                        <div class="text-muted">Tutor: <code>maya@tutorconnect.local</code></div>
                        <div class="text-muted">Admin: <code>admin@tutorconnect.local</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
