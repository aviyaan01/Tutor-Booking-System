<?php
/**
 * Single global navigation bar partial included by app/Views/layouts/main.php.
 * Keeps all JS hooks intact: #mainNav, #darkModeToggle, #darkModeIcon,
 * #notificationsDropdown, #notificationsBellBtn, #notificationsUnreadBadge,
 * #notificationsMarkAllBtn, #notificationsList, and POST /logout form.
 */

$rawUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$baseUrlPath = base_path_url();
if ($baseUrlPath !== '' && ($rawUriPath === $baseUrlPath || str_starts_with($rawUriPath, $baseUrlPath . '/'))) {
    $rawUriPath = substr($rawUriPath, strlen($baseUrlPath));
}
$currentPath = '/' . trim($rawUriPath, '/');
if ($currentPath === '') {
    $currentPath = '/';
}

$isNavActive = static function (string $prefix, bool $exact = false) use ($currentPath): bool {
    if ($exact) {
        return $currentPath === $prefix;
    }
    return $currentPath === $prefix || str_starts_with($currentPath, $prefix . '/');
};

$userRole = $currentUser['role'] ?? null;
$dashboardPath = match ($userRole) {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    default => 'student/dashboard',
};

$avatarColorClass = match ($userRole) {
    'admin' => 'tc-avatar-ink',
    'tutor' => 'tc-avatar-coral',
    default => 'tc-avatar-teal',
};

$roleChipClass = match ($userRole) {
    'admin' => 'tc-chip-coral',
    'tutor' => 'tc-chip-teal',
    default => 'tc-chip',
};

// Build 1–2 uppercase initials for solid-color avatar fallback
$userInitials = 'U';
if ($currentUser && !empty($currentUser['name'])) {
    $parts = preg_split('/\s+/', trim((string) $currentUser['name'])) ?: [];
    $first = mb_substr($parts[0] ?? 'U', 0, 1);
    $second = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    $userInitials = mb_strtoupper($first . $second);
}
?>
<nav class="navbar navbar-expand-lg tc-navbar sticky-top" aria-label="Main navigation">
    <div class="container tc-container">
        <!-- Brand: 36px rounded-10px teal square with white "T" + Inter 700 wordmark -->
        <a class="navbar-brand tc-brand" href="<?= e(url()) ?>">
            <span class="tc-brand-mark" aria-hidden="true">T</span>
            <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
        </a>

        <button
            class="navbar-toggler tc-nav-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNav"
            aria-controls="mainNav"
            aria-expanded="false"
            aria-label="Toggle navigation"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 tc-nav-links">
                <li class="nav-item">
                    <a
                        class="nav-link<?= $isNavActive('/tutors') ? ' active' : '' ?>"
                        href="<?= e(url('tutors')) ?>"
                        <?= $isNavActive('/tutors') ? 'aria-current="page"' : '' ?>
                    >Find tutors</a>
                </li>
                <li class="nav-item">
                    <a
                        class="nav-link<?= $isNavActive('/courses') ? ' active' : '' ?>"
                        href="<?= e(url('courses')) ?>"
                        <?= $isNavActive('/courses') ? 'aria-current="page"' : '' ?>
                    >Courses</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link tc-nav-link-muted" href="<?= e(url()) ?>#how-it-works">How it works</a>
                </li>

                <?php if ($userRole === 'student'): ?>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/student/dashboard', true) ? ' active' : '' ?>"
                            href="<?= e(url('student/dashboard')) ?>"
                            <?= $isNavActive('/student/dashboard', true) ? 'aria-current="page"' : '' ?>
                        >Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/bookings') ? ' active' : '' ?>"
                            href="<?= e(url('bookings')) ?>"
                            <?= $isNavActive('/bookings') ? 'aria-current="page"' : '' ?>
                        >My bookings</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/student/courses') ? ' active' : '' ?>"
                            href="<?= e(url('student/courses')) ?>"
                            <?= $isNavActive('/student/courses') ? 'aria-current="page"' : '' ?>
                        >My courses</a>
                    </li>
                <?php elseif ($userRole === 'tutor'): ?>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/tutor/dashboard', true) ? ' active' : '' ?>"
                            href="<?= e(url('tutor/dashboard')) ?>"
                            <?= $isNavActive('/tutor/dashboard', true) ? 'aria-current="page"' : '' ?>
                        >Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/tutor/availability', true) ? ' active' : '' ?>"
                            href="<?= e(url('tutor/availability')) ?>"
                            <?= $isNavActive('/tutor/availability', true) ? 'aria-current="page"' : '' ?>
                        >Availability</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/tutor/courses') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/courses')) ?>"
                            <?= $isNavActive('/tutor/courses') ? 'aria-current="page"' : '' ?>
                        >My courses</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/tutor/profile', true) ? ' active' : '' ?>"
                            href="<?= e(url('tutor/profile')) ?>"
                            <?= $isNavActive('/tutor/profile', true) ? 'aria-current="page"' : '' ?>
                        >Profile</a>
                    </li>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/tutor/verification') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/verification')) ?>"
                            <?= $isNavActive('/tutor/verification') ? 'aria-current="page"' : '' ?>
                        >Verification</a>
                    </li>
                <?php elseif ($userRole === 'admin'): ?>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isNavActive('/admin') ? ' active' : '' ?>"
                            href="<?= e(url('admin')) ?>"
                            <?= $isNavActive('/admin') ? 'aria-current="page"' : '' ?>
                        >Admin panel</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center gap-2 pt-3 pt-lg-0 mt-2 mt-lg-0 tc-nav-actions">
                <?php if ($currentUser): ?>
                    <div class="d-flex align-items-center gap-2 tc-nav-utility-row">
                        <!-- Notification bell dropdown -->
                        <div class="dropdown flex-grow-1 flex-lg-grow-0" id="notificationsDropdown">
                            <button
                                type="button"
                                id="notificationsBellBtn"
                                class="btn btn-outline-secondary tc-icon-btn tc-nav-full-mobile position-relative"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                aria-expanded="false"
                                aria-label="Notifications"
                                title="Notifications"
                            >
                                <i class="bi bi-bell"></i>
                                <span class="d-lg-none ms-1">Notifications</span>
                                <span
                                    id="notificationsUnreadBadge"
                                    class="position-absolute top-0 start-100 translate-middle badge rounded-pill tc-badge-coral d-none"
                                >0</span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end p-0 tc-notifications-menu" aria-labelledby="notificationsBellBtn">
                                <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                                    <span class="fw-semibold small">Notifications</span>
                                    <button type="button" id="notificationsMarkAllBtn" class="btn btn-link btn-sm p-0 text-decoration-none d-none">
                                        Mark all as read
                                    </button>
                                </div>
                                <div id="notificationsList" class="list-group list-group-flush tc-notifications-list">
                                    <div class="px-3 py-3 text-center text-body-secondary small">Loading notifications...</div>
                                </div>
                            </div>
                        </div>

                        <!-- Dark mode toggle -->
                        <button
                            type="button"
                            id="darkModeToggle"
                            class="btn btn-outline-secondary tc-icon-btn"
                            data-authenticated="1"
                            aria-label="Toggle dark mode"
                            title="Toggle light/dark mode"
                        >
                            <i id="darkModeIcon" class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?>"></i>
                        </button>
                    </div>

                    <!-- User account dropdown -->
                    <div class="dropdown tc-user-dropdown" id="userAccountDropdown">
                        <button
                            type="button"
                            id="userAccountBtn"
                            class="btn btn-outline-secondary tc-user-trigger tc-nav-full-mobile dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                        >
                            <?php if (!empty($currentUser['avatar'])): ?>
                                <img
                                    src="<?= e(upload_url($currentUser['avatar'])) ?>"
                                    alt="<?= e($currentUser['name']) ?>"
                                    class="tc-nav-avatar rounded-circle object-fit-cover"
                                >
                            <?php else: ?>
                                <span class="tc-nav-avatar-placeholder <?= e($avatarColorClass) ?>" aria-hidden="true">
                                    <?= e($userInitials) ?>
                                </span>
                            <?php endif; ?>
                            <span class="tc-nav-user-name"><?= e($currentUser['name']) ?></span>
                        </button>

                        <div class="dropdown-menu dropdown-menu-end tc-user-menu" aria-labelledby="userAccountBtn">
                            <div class="px-3 py-2 border-bottom mb-1">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <span class="fw-semibold text-truncate"><?= e($currentUser['name']) ?></span>
                                    <span class="<?= e($roleChipClass) ?> tc-role-chip"><?= e(ucfirst((string) $userRole)) ?></span>
                                </div>
                                <div class="small text-muted text-truncate"><?= e($currentUser['email']) ?></div>
                            </div>

                            <a class="dropdown-item tc-user-menu-item" href="<?= e(url($dashboardPath)) ?>">
                                <i class="bi bi-grid-1x2"></i>
                                <span>Dashboard</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item" href="<?= e(url('profile')) ?>">
                                <i class="bi bi-person"></i>
                                <span>Profile</span>
                            </a>

                            <hr class="dropdown-divider my-1">

                            <form method="POST" action="<?= e(url('logout')) ?>" class="m-0">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item tc-user-menu-item tc-user-menu-logout">
                                    <i class="bi bi-box-arrow-right"></i>
                                    <span>Log out</span>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <button
                        type="button"
                        id="darkModeToggle"
                        class="btn btn-outline-secondary tc-icon-btn align-self-start align-self-lg-center"
                        data-authenticated="0"
                        aria-label="Toggle dark mode"
                        title="Toggle light/dark mode"
                    >
                        <i id="darkModeIcon" class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?>"></i>
                    </button>
                    <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary">Log in</a>
                    <a href="<?= e(url('signup')) ?>" class="btn btn-primary">Sign up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
