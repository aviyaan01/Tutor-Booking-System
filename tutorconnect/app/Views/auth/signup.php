<?php
$errors = $errors ?? [];
$oldName = old('name');
$oldEmail = old('email');
$oldRole = old('role', 'student');
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Create Your Account</h1>
                <p class="small text-muted mb-4">Join TutorConnect as a student or a tutor.</p>

                <form method="POST" action="<?= e(url('signup')) ?>" id="signupForm" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="signupName" class="form-label">Full Name</label>
                        <input
                            type="text"
                            class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                            id="signupName"
                            name="name"
                            value="<?= e($oldName) ?>"
                            required
                            minlength="2"
                            maxlength="100"
                            placeholder="e.g. Sara Ahmed"
                        >
                        <div class="invalid-feedback" id="signupNameError"><?= e($errors['name'] ?? '') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="signupEmail" class="form-label">Email Address</label>
                        <input
                            type="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            id="signupEmail"
                            name="email"
                            value="<?= e($oldEmail) ?>"
                            required
                            maxlength="150"
                            placeholder="you@example.com"
                        >
                        <div class="invalid-feedback" id="signupEmailError"><?= e($errors['email'] ?? '') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="signupRole" class="form-label">Account Type</label>
                        <select
                            class="form-select <?= isset($errors['role']) ? 'is-invalid' : '' ?>"
                            id="signupRole"
                            name="role"
                            required
                        >
                            <option value="student" <?= $oldRole === 'student' ? 'selected' : '' ?>>Student (search &amp; book tutors)</option>
                            <option value="tutor" <?= $oldRole === 'tutor' ? 'selected' : '' ?>>Tutor (teach subjects &amp; manage slots)</option>
                        </select>
                        <div class="invalid-feedback" id="signupRoleError"><?= e($errors['role'] ?? '') ?></div>
                        <div class="form-text">New tutor profiles require admin verification before appearing in public search.</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="signupPassword" class="form-label">Password</label>
                            <input
                                type="password"
                                class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                id="signupPassword"
                                name="password"
                                required
                                minlength="8"
                                placeholder="At least 8 characters"
                            >
                            <div class="invalid-feedback" id="signupPasswordError"><?= e($errors['password'] ?? '') ?></div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="signupPasswordConfirm" class="form-label">Confirm Password</label>
                            <input
                                type="password"
                                class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>"
                                id="signupPasswordConfirm"
                                name="password_confirm"
                                required
                                minlength="8"
                                placeholder="Re-enter password"
                            >
                            <div class="invalid-feedback" id="signupPasswordConfirmError"><?= e($errors['password_confirm'] ?? '') ?></div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Create Account</button>
                </form>

                <hr class="my-3">
                <p class="small text-muted mb-0">Already have an account? <a href="<?= e(url('login')) ?>">Log in</a></p>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/auth.js')) ?>"></script>
