<?php
use App\Core\Csrf;
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-7 col-lg-5">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">Log In to TutorConnect</h1>
                <form method="POST" action="<?= e(url('login')) ?>" class="needs-validation" novalidate>
                    <?= Csrf::field() ?>
                    <div class="mb-3">
                        <label for="loginEmail" class="form-label">Email address</label>
                        <input type="email" class="form-control" id="loginEmail" name="email" required maxlength="150" placeholder="you@example.com">
                        <div class="invalid-feedback">Please enter a valid email address.</div>
                    </div>
                    <div class="mb-3">
                        <label for="loginPassword" class="form-label">Password</label>
                        <input type="password" class="form-control" id="loginPassword" name="password" required minlength="6">
                        <div class="invalid-feedback">Please enter your password.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Log In</button>
                </form>

                <hr class="my-4">
                <p class="small text-muted mb-2">New to TutorConnect? <a href="<?= e(url('register')) ?>">Create an account</a></p>

                <div class="bg-light border rounded p-3 small">
                    <div class="fw-semibold mb-1">Seeded Demo Accounts (Password: <code>Password123!</code>)</div>
                    <div>Student: <code>sara@tutorconnect.local</code></div>
                    <div>Tutor: <code>maya@tutorconnect.local</code></div>
                    <div>Admin: <code>admin@tutorconnect.local</code></div>
                </div>
            </div>
        </div>
    </div>
</div>
