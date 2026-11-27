<?php
use App\Core\Csrf;
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">Create Your Account</h1>
                <form method="POST" action="<?= e(url('register')) ?>" id="registerForm" class="needs-validation" novalidate>
                    <?= Csrf::field() ?>
                    <div class="mb-3">
                        <label for="regName" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="regName" name="name" required minlength="2" maxlength="100">
                        <div class="invalid-feedback">Please enter your full name (at least 2 characters).</div>
                    </div>

                    <div class="mb-3">
                        <label for="regEmail" class="form-label">Email Address</label>
                        <input type="email" class="form-control" id="regEmail" name="email" required maxlength="150">
                        <div class="invalid-feedback">Please enter a valid email address.</div>
                    </div>

                    <div class="mb-3">
                        <label for="regRole" class="form-label">I want to join as</label>
                        <select class="form-select" id="regRole" name="role" required>
                            <option value="student">Student (search &amp; book tutors)</option>
                            <option value="tutor">Tutor (teach subjects &amp; manage availability)</option>
                        </select>
                        <div class="form-text">New tutor accounts require admin verification before appearing in public search.</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="regPassword" class="form-label">Password</label>
                            <input type="password" class="form-control" id="regPassword" name="password" required minlength="8">
                            <div class="invalid-feedback">Password must be at least 8 characters.</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="regPasswordConfirm" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" id="regPasswordConfirm" name="password_confirm" required minlength="8">
                            <div class="invalid-feedback">Passwords must match.</div>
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
