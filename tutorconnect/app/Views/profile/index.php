<?php
$errors = $errors ?? [];
$oldName = old('name', $user['name'] ?? '');
$oldEmail = old('email', $user['email'] ?? '');
$dashboardPath = match ($user['role'] ?? '') {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    default => 'student/dashboard',
};
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 fw-bold mb-1">My Profile</h1>
                <p class="text-muted small mb-0">Update your account name and email address.</p>
            </div>
            <a href="<?= e(url($dashboardPath)) ?>" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="badge bg-primary-subtle text-primary text-capitalize"><?= e($user['role'] ?? 'user') ?></span>
                    <span class="badge bg-success-subtle text-success text-capitalize"><?= e($user['status'] ?? 'active') ?></span>
                </div>

                <form method="POST" action="<?= e(url('profile')) ?>" id="profileForm" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="profileName" class="form-label">Full Name</label>
                        <input
                            type="text"
                            class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                            id="profileName"
                            name="name"
                            value="<?= e($oldName) ?>"
                            required
                            minlength="2"
                            maxlength="100"
                        >
                        <div class="invalid-feedback" id="profileNameError"><?= e($errors['name'] ?? '') ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="profileEmail" class="form-label">Email Address</label>
                        <input
                            type="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            id="profileEmail"
                            name="email"
                            value="<?= e($oldEmail) ?>"
                            required
                            maxlength="150"
                        >
                        <div class="invalid-feedback" id="profileEmailError"><?= e($errors['email'] ?? '') ?></div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Save Changes</button>
                </form>
            </div>
        </div>
    </div>
</div>
