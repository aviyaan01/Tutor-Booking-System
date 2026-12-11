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

$role = (string) ($user['role'] ?? 'student');
$avatarToneClass = match ($role) {
    'admin' => 'tc-avatar-ink',
    'tutor' => 'tc-avatar-coral',
    default => 'tc-avatar-teal',
};

$initials = '';
foreach (preg_split('/\s+/', trim((string) ($user['name'] ?? ''))) ?: [] as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    if (mb_strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'U';
}
$isDark = !empty($user['dark_mode']);
$googleEnabled = !empty($googleEnabled);
$googleIdentity = $googleIdentity ?? null;
$hasPassword = array_key_exists('hasPassword', get_defined_vars()) ? (bool) $hasPassword : true;
$authSource = (string) ($authSource ?? 'password');
$isPasswordlessGoogle = !empty($isPasswordlessGoogle);
$isRecentAuth = !empty($isRecentAuth);

$headerEyebrow = 'Account settings';
$headerTitle = 'My profile';
$headerSubtitle = 'Manage your profile photo, personal information, password, and display theme.';
$headerActionLabel = 'Back to dashboard';
$headerActionUrl = url($dashboardPath);
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-arrow-left';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-10">
        <!-- 1. Avatar Card with Live Preview before Upload -->
        <section class="card mb-4" aria-labelledby="avatarSectionHeading">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center gap-4">
                    <div class="tc-avatar-preview-wrap flex-shrink-0">
                        <?php if (!empty($user['avatar'])): ?>
                            <img
                                id="avatarPreviewImg"
                                src="<?= e(upload_url($user['avatar'])) ?>"
                                alt="<?= e((string) $user['name']) ?>"
                                class="tc-profile-avatar-88 rounded-circle object-fit-cover border"
                            >
                        <?php else: ?>
                            <img
                                id="avatarPreviewImg"
                                src=""
                                alt="<?= e((string) $user['name']) ?>"
                                class="tc-profile-avatar-88 rounded-circle object-fit-cover border d-none"
                            >
                            <span
                                id="avatarPreviewPlaceholder"
                                class="tc-profile-avatar-88 <?= e($avatarToneClass) ?>"
                                aria-hidden="true"
                            ><?= e($initials) ?></span>
                        <?php endif; ?>
                    </div>

                    <form
                        method="POST"
                        action="<?= e(url('profile/avatar')) ?>"
                        enctype="multipart/form-data"
                        id="avatarForm"
                        class="flex-grow-1 w-100"
                        novalidate
                    >
                        <?= csrf_field() ?>
                        <h2 id="avatarSectionHeading" class="tc-section-serif h4 mb-1">Profile photo</h2>
                        <p class="small text-muted mb-3">Choose a clear headshot. A live preview appears immediately before you upload.</p>

                        <div class="d-flex flex-column flex-sm-row gap-2 align-items-stretch align-items-sm-start">
                            <div class="flex-grow-1">
                                <label for="profileAvatar" class="visually-hidden">Choose profile photo</label>
                                <input
                                    type="file"
                                    class="form-control<?= isset($avatarErrors['avatar']) ? ' is-invalid' : '' ?>"
                                    id="profileAvatar"
                                    name="avatar"
                                    accept="image/jpeg,image/png,image/webp"
                                    required
                                >
                                <div class="invalid-feedback" id="profileAvatarError"><?= e($avatarErrors['avatar'] ?? '') ?></div>
                            </div>
                            <button type="submit" class="btn btn-primary flex-shrink-0">
                                <i class="bi bi-upload" aria-hidden="true"></i>
                                <span>Upload photo</span>
                            </button>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                            <span class="form-text mt-0">Accepted formats: JPG, PNG, or WEBP &middot; Max size 2 MB.</span>
                            <span class="small fw-semibold text-primary d-none" id="avatarPreviewHint">
                                <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview ready — click Upload photo to save
                            </span>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <div class="row g-4">
            <!-- 2. Personal Info Card -->
            <div class="col-12 col-lg-6">
                <section class="card h-100" aria-labelledby="personalInfoHeading">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h2 id="personalInfoHeading" class="tc-section-serif h4 mb-0">Personal info</h2>
                            <div class="d-flex gap-1 flex-wrap">
                                <span class="tc-chip-teal text-capitalize"><?= e($role) ?></span>
                                <?php if ($authSource === 'google' || $googleIdentity !== null): ?>
                                    <span class="badge text-bg-light border">Google</span>
                                <?php endif; ?>
                                <span class="badge tc-badge-completed text-capitalize"><?= e((string) ($user['status'] ?? 'active')) ?></span>
                            </div>
                        </div>

                        <form method="POST" action="<?= e(url('profile')) ?>" id="profileForm" novalidate>
                            <?= csrf_field() ?>
                            <?php if (!empty($next)): ?>
                                <input type="hidden" name="next" value="<?= e((string) $next) ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="profileName" class="form-label small fw-semibold">Full name</label>
                                <div class="input-group tc-input-group<?= isset($errors['name']) ? ' tc-input-group-invalid' : '' ?>">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-person"></i>
                                    </span>
                                    <input
                                        type="text"
                                        class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>"
                                        id="profileName"
                                        name="name"
                                        value="<?= e($oldName) ?>"
                                        required
                                        minlength="2"
                                        maxlength="100"
                                    >
                                </div>
                                <div class="invalid-feedback tc-field-error" id="profileNameError"><?= e($errors['name'] ?? '') ?></div>
                            </div>

                            <div class="mb-4">
                                <label for="profileEmail" class="form-label small fw-semibold">Email address</label>
                                <div class="input-group tc-input-group<?= isset($errors['email']) ? ' tc-input-group-invalid' : '' ?>">
                                    <span class="input-group-text tc-input-icon" aria-hidden="true">
                                        <i class="bi bi-envelope"></i>
                                    </span>
                                    <input
                                        type="email"
                                        class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                                        id="profileEmail"
                                        name="email"
                                        value="<?= e($oldEmail) ?>"
                                        required
                                        maxlength="150"
                                    >
                                </div>
                                <div class="invalid-feedback tc-field-error" id="profileEmailError"><?= e($errors['email'] ?? '') ?></div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">Save changes</button>
                        </form>
                    </div>
                </section>
            </div>

            <!-- 3. Change / Set Password Card -->
            <div class="col-12 col-lg-6">
                <section class="card h-100" id="passwordCard" aria-labelledby="changePasswordHeading">
                    <div class="card-body p-4">
                        <h2 id="changePasswordHeading" class="tc-section-serif h4 mb-3">
                            <?= $isPasswordlessGoogle ? 'Set password' : 'Change password' ?>
                        </h2>

                        <?php if ($isPasswordlessGoogle && !$isRecentAuth): ?>
                            <div class="alert tc-alert tc-alert-info mb-3" role="status">
                                <i class="bi bi-shield-lock tc-alert-icon" aria-hidden="true"></i>
                                <div class="tc-alert-body small">
                                    For your security, please sign in with Google again (within the last 10 minutes) before setting a password.
                                </div>
                            </div>
                            <a href="<?= e(url('auth/google?next=/profile')) ?>" id="reauthGoogleBtn" class="btn btn-outline-primary w-100 tc-touch-target">
                                Re-verify with Google
                            </a>
                        <?php else: ?>
                            <form method="POST" action="<?= e(url('profile/password')) ?>" id="changePasswordForm" novalidate>
                                <?= csrf_field() ?>

                                <?php if (!$isPasswordlessGoogle): ?>
                                    <div class="mb-3">
                                        <label for="currentPassword" class="form-label small fw-semibold">Current password</label>
                                        <div class="input-group tc-input-group<?= isset($passwordErrors['current_password']) ? ' tc-input-group-invalid' : '' ?>">
                                            <span class="input-group-text tc-input-icon" aria-hidden="true">
                                                <i class="bi bi-lock"></i>
                                            </span>
                                            <input
                                                type="password"
                                                class="form-control<?= isset($passwordErrors['current_password']) ? ' is-invalid' : '' ?>"
                                                id="currentPassword"
                                                name="current_password"
                                                required
                                                autocomplete="current-password"
                                            >
                                        </div>
                                        <div class="invalid-feedback tc-field-error" id="currentPasswordError"><?= e($passwordErrors['current_password'] ?? '') ?></div>
                                    </div>
                                <?php else: ?>
                                    <p class="small text-muted mb-3">
                                        Add a password so you can also sign in with your email address or disconnect Google later.
                                    </p>
                                <?php endif; ?>

                                <div class="mb-3">
                                    <label for="newPassword" class="form-label small fw-semibold">New password</label>
                                    <div class="input-group tc-input-group<?= isset($passwordErrors['new_password']) ? ' tc-input-group-invalid' : '' ?>">
                                        <span class="input-group-text tc-input-icon" aria-hidden="true">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input
                                            type="password"
                                            class="form-control<?= isset($passwordErrors['new_password']) ? ' is-invalid' : '' ?>"
                                            id="newPassword"
                                            name="new_password"
                                            required
                                            minlength="8"
                                            autocomplete="new-password"
                                            placeholder="At least 8 characters"
                                        >
                                    </div>
                                    <div class="invalid-feedback tc-field-error" id="newPasswordError"><?= e($passwordErrors['new_password'] ?? '') ?></div>
                                </div>

                                <div class="mb-4">
                                    <label for="newPasswordConfirm" class="form-label small fw-semibold">Confirm new password</label>
                                    <div class="input-group tc-input-group<?= isset($passwordErrors['new_password_confirm']) ? ' tc-input-group-invalid' : '' ?>">
                                        <span class="input-group-text tc-input-icon" aria-hidden="true">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input
                                            type="password"
                                            class="form-control<?= isset($passwordErrors['new_password_confirm']) ? ' is-invalid' : '' ?>"
                                            id="newPasswordConfirm"
                                            name="new_password_confirm"
                                            required
                                            minlength="8"
                                            autocomplete="new-password"
                                            placeholder="Re-enter new password"
                                        >
                                    </div>
                                    <div class="invalid-feedback tc-field-error" id="newPasswordConfirmError"><?= e($passwordErrors['new_password_confirm'] ?? '') ?></div>
                                </div>

                                <button type="submit" class="btn btn-outline-primary w-100 tc-touch-target">
                                    <?= $isPasswordlessGoogle ? 'Set password' : 'Update password' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <!-- 4. Connected Accounts Card -->
            <?php if ($googleEnabled || $googleIdentity !== null): ?>
                <div class="col-12">
                    <section class="card" aria-labelledby="connectedAccountsHeading">
                        <div class="card-body p-4">
                            <h2 id="connectedAccountsHeading" class="tc-section-serif h4 mb-3">Connected accounts</h2>

                            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                                <div class="d-flex align-items-start gap-3">
                                    <span class="tc-icon-square" aria-hidden="true">
                                        <i class="bi bi-google"></i>
                                    </span>
                                    <div>
                                        <div class="fw-semibold">Google</div>
                                        <?php if ($googleIdentity !== null): ?>
                                            <div class="small text-muted">
                                                <?= e((string) $googleIdentity['email']) ?>
                                                <?php if (!empty($googleIdentity['created_at'])): ?>
                                                    &middot; Connected <?= e(date('M j, Y', strtotime((string) $googleIdentity['created_at']))) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="small text-muted">Not connected. Link Google for faster sign-in.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="flex-shrink-0">
                                    <?php if ($googleIdentity !== null): ?>
                                        <?php if ($hasPassword): ?>
                                            <button type="button" class="btn btn-outline-danger tc-touch-target" id="googleDisconnectBtn">
                                                Disconnect
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-outline-primary tc-touch-target" id="scrollToSetPasswordBtn">
                                                Set a password first
                                            </button>
                                        <?php endif; ?>
                                    <?php elseif ($googleEnabled): ?>
                                        <button type="button" class="btn btn-outline-primary tc-touch-target" id="googleConnectBtn">
                                            Connect
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div id="connectedAccountFeedback" class="small mt-3 d-none" aria-live="polite"></div>
                        </div>
                    </section>
                </div>
            <?php endif; ?>

            <!-- 4. Appearance Card (Dark Mode Toggle Switch with Icon) -->
            <div class="col-12">
                <section class="card" aria-labelledby="appearanceHeading">
                    <div class="card-body p-4">
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                            <div class="d-flex align-items-start gap-3">
                                <span class="tc-icon-square" aria-hidden="true">
                                    <i id="profileDarkModeIcon" class="bi <?= $isDark ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?>"></i>
                                </span>
                                <div>
                                    <h2 id="appearanceHeading" class="tc-section-serif h4 mb-1">Appearance</h2>
                                    <p class="small text-muted mb-0">
                                        Switch between warm Paper &amp; Ink light mode and deep teal dark mode. Saved to your account.
                                    </p>
                                </div>
                            </div>

                            <div class="form-check form-switch tc-appearance-switch mb-0">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    role="switch"
                                    id="profileDarkModeSwitch"
                                    <?= $isDark ? 'checked' : '' ?>
                                >
                                <label class="form-check-label fw-semibold small" for="profileDarkModeSwitch" id="profileDarkModeLabel">
                                    <?= $isDark ? 'Dark mode on' : 'Dark mode off' ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/profile.js')) ?>"></script>
