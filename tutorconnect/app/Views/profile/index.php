<?php
$errors = $errors ?? [];
$passwordErrors = $passwordErrors ?? [];
$avatarErrors = $avatarErrors ?? [];
$oldName = old('name', $user['name'] ?? '');
$oldEmail = old('email', $user['email'] ?? '');
$dashboardPath = match ($user['role'] ?? '') {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    default => 'student/dashboard',
};
$initial = strtoupper(mb_substr((string) ($user['name'] ?? '?'), 0, 1));
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-9">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
            <div>
                <h1 class="h3 fw-bold mb-1">My Profile</h1>
                <p class="text-muted small mb-0">Update your photo, account details, and password.</p>
            </div>
            <a href="<?= e(url($dashboardPath)) ?>" class="btn btn-outline-secondary btn-sm align-self-start align-self-sm-center">Back to Dashboard</a>
        </div>

        <!-- Avatar Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                    <?php if (!empty($user['avatar'])): ?>
                        <img src="<?= e(upload_url($user['avatar'])) ?>" alt="<?= e($user['name']) ?>" class="tc-avatar-lg rounded-circle object-fit-cover border">
                    <?php else: ?>
                        <div class="tc-avatar-lg-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center fs-3">
                            <?= e($initial) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(url('profile/avatar')) ?>" enctype="multipart/form-data" id="avatarForm" class="flex-grow-1" novalidate>
                        <?= csrf_field() ?>
                        <label for="profileAvatar" class="form-label fw-semibold mb-1">Profile Photo</label>
                        <div class="d-flex flex-column flex-sm-row gap-2">
                            <div class="flex-grow-1">
                                <input
                                    type="file"
                                    class="form-control <?= isset($avatarErrors['avatar']) ? 'is-invalid' : '' ?>"
                                    id="profileAvatar"
                                    name="avatar"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                >
                                <div class="invalid-feedback" id="profileAvatarError"><?= e($avatarErrors['avatar'] ?? '') ?></div>
                            </div>
                            <button type="submit" class="btn btn-primary flex-shrink-0 align-self-stretch align-self-sm-start">Upload</button>
                        </div>
                        <div class="form-text">JPG, PNG, or WEBP only. Maximum size 2 MB.</div>
                    </form>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Account Info Form -->
            <div class="col-12 col-md-6">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h2 class="h5 fw-bold mb-0">Account Details</h2>
                            <div class="d-flex gap-1">
                                <span class="badge bg-primary-subtle text-primary text-capitalize"><?= e($user['role'] ?? 'user') ?></span>
                                <span class="badge bg-success-subtle text-success text-capitalize"><?= e($user['status'] ?? 'active') ?></span>
                            </div>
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

            <!-- Change Password Form -->
            <div class="col-12 col-md-6">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Change Password</h2>

                        <form method="POST" action="<?= e(url('profile/password')) ?>" id="changePasswordForm" novalidate>
                            <?= csrf_field() ?>

                            <div class="mb-3">
                                <label for="currentPassword" class="form-label">Current Password</label>
                                <input
                                    type="password"
                                    class="form-control <?= isset($passwordErrors['current_password']) ? 'is-invalid' : '' ?>"
                                    id="currentPassword"
                                    name="current_password"
                                    required
                                >
                                <div class="invalid-feedback" id="currentPasswordError"><?= e($passwordErrors['current_password'] ?? '') ?></div>
                            </div>

                            <div class="mb-3">
                                <label for="newPassword" class="form-label">New Password</label>
                                <input
                                    type="password"
                                    class="form-control <?= isset($passwordErrors['new_password']) ? 'is-invalid' : '' ?>"
                                    id="newPassword"
                                    name="new_password"
                                    required
                                    minlength="8"
                                    placeholder="At least 8 characters"
                                >
                                <div class="invalid-feedback" id="newPasswordError"><?= e($passwordErrors['new_password'] ?? '') ?></div>
                            </div>

                            <div class="mb-4">
                                <label for="newPasswordConfirm" class="form-label">Confirm New Password</label>
                                <input
                                    type="password"
                                    class="form-control <?= isset($passwordErrors['new_password_confirm']) ? 'is-invalid' : '' ?>"
                                    id="newPasswordConfirm"
                                    name="new_password_confirm"
                                    required
                                    minlength="8"
                                    placeholder="Re-enter new password"
                                >
                                <div class="invalid-feedback" id="newPasswordConfirmError"><?= e($passwordErrors['new_password_confirm'] ?? '') ?></div>
                            </div>

                            <button type="submit" class="btn btn-outline-primary w-100">Update Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/profile.js')) ?>"></script>
