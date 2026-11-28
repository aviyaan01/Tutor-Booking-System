<?php
$errors = $errors ?? [];
$oldEmail = old('email');
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-7 col-lg-5">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Log In to TutorConnect</h1>
                <p class="small text-muted mb-4">Access your student, tutor, or admin account.</p>

                <form method="POST" action="<?= e(url('login')) ?>" id="loginForm" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="loginEmail" class="form-label">Email address</label>
                        <input
                            type="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            id="loginEmail"
                            name="email"
                            value="<?= e($oldEmail) ?>"
                            required
                            maxlength="150"
                            placeholder="you@example.com"
                        >
                        <div class="invalid-feedback" id="loginEmailError"><?= e($errors['email'] ?? '') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="loginPassword" class="form-label">Password</label>
                        <input
                            type="password"
                            class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            id="loginPassword"
                            name="password"
                            required
                        >
                        <div class="invalid-feedback" id="loginPasswordError"><?= e($errors['password'] ?? '') ?></div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Log In</button>
                </form>

                <hr class="my-4">
                <p class="small text-muted mb-2">New to TutorConnect? <a href="<?= e(url('signup')) ?>">Create an account</a></p>

                <div class="bg-body-tertiary border rounded p-3 small">
                    <div class="fw-semibold mb-1">Seeded Demo Accounts (Password: <code>Password123</code>)</div>
                    <div>Student: <code>sara@tutorconnect.local</code></div>
                    <div>Tutor: <code>maya@tutorconnect.local</code></div>
                    <div>Admin: <code>admin@tutorconnect.local</code></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
