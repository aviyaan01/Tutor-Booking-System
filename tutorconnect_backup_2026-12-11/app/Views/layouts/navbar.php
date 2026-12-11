<?php
/**
 * Single global navigation bar + Bootstrap 5 offcanvas drawer partial included by app/Views/layouts/main.php.
 * Keeps all JS hooks intact: #darkModeToggle, #darkModeIcon, .js-dark-mode-toggle,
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
    if ($exact || $prefix === '/') {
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

// Tutor verification dot: read cheaply from data already in view scope if available
$tutorVerifDotClass = '';
if ($userRole === 'tutor') {
    $knownStatus = null;
    if (isset($verificationStatus) && is_string($verificationStatus) && $verificationStatus !== '') {
        $knownStatus = strtolower($verificationStatus);
    } elseif (isset($profile) && is_array($profile) && !empty($profile['verification_status'])) {
        $knownStatus = strtolower((string) $profile['verification_status']);
    }
    if ($knownStatus !== null) {
        $tutorVerifDotClass = match ($knownStatus) {
            'verified' => 'tc-drawer-dot-verified',
            'pending' => 'tc-drawer-dot-pending',
            default => 'tc-drawer-dot-incomplete',
        };
    }
}

// Optional counts already in view scope (zero extra DB queries)
$drawerPendingSubjects = (isset($pendingSubjectsCount) && is_int($pendingSubjectsCount) && $pendingSubjectsCount > 0)
    ? $pendingSubjectsCount
    : 0;
$navPendingBookings = 0;
if (isset($pendingBookingsCount) && is_int($pendingBookingsCount) && $pendingBookingsCount > 0) {
    $navPendingBookings = $pendingBookingsCount;
} elseif (isset($stats['pending']) && is_int($stats['pending']) && $stats['pending'] > 0) {
    $navPendingBookings = $stats['pending'];
}

// Highlight avatar button with a subtle dot when current page lives inside the avatar dropdown
$isMenuPageActive = false;
if ($currentUser) {
    $isMenuPageActive = $isNavActive('/profile');
    if ($userRole === 'student') {
        $isMenuPageActive = $isMenuPageActive
            || $isNavActive('/bookings')
            || $isNavActive('/student/courses')
            || $isNavActive('/student/saved')
            || $isNavActive('/student/subscriptions');
    } elseif ($userRole === 'tutor') {
        $isMenuPageActive = $isMenuPageActive
            || $isNavActive('/tutor/courses')
            || $isNavActive('/tutor/availability')
            || $isNavActive('/tutor/plans')
            || $isNavActive('/tutor/subscriptions')
            || $isNavActive('/tutor/verification');
    } elseif ($userRole === 'admin') {
        $isMenuPageActive = $isMenuPageActive
            || $isNavActive('/admin', true)
            || $isNavActive('/admin/courses')
            || $isNavActive('/admin/users')
            || $isNavActive('/admin/verification');
    }
}

$navSearchQuery = ($currentPath === '/tutors' && isset($_GET['q']))
    ? trim((string) $_GET['q'])
    : '';
$unreadMessagesCount = isset($unreadMessagesCount) ? max(0, (int) $unreadMessagesCount) : 0;
$unreadMessagesLabel = $unreadMessagesCount > 99 ? '99+' : (string) $unreadMessagesCount;
?>
<header class="tc-navbar sticky-top">
    <div class="container tc-container tc-navbar-inner">
        <!-- Brand & mobile hamburger (<992px) -->
        <div class="tc-navbar-brand-group">
            <button
                type="button"
                id="navDrawerToggle"
                class="tc-hamburger-btn d-lg-none"
                data-bs-toggle="offcanvas"
                data-bs-target="#tcNavDrawer"
                aria-controls="tcNavDrawer"
                aria-expanded="false"
                aria-label="Open menu"
            >
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            <a class="tc-brand" href="<?= e(url()) ?>" aria-label="<?= e(APP_NAME) ?> home">
                <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="32" height="32" class="rounded-2 flex-shrink-0" aria-hidden="true">
                <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
            </a>
        </div>

        <!-- Desktop inline links (>=992px): max 3 links -->
        <nav class="tc-desktop-nav d-none d-lg-flex" aria-label="Primary navigation">
            <a
                class="tc-nav-link<?= $isNavActive('/tutors') ? ' active' : '' ?>"
                href="<?= e(url('tutors')) ?>"
                <?= $isNavActive('/tutors') ? 'aria-current="page"' : '' ?>
            >Find tutors</a>
            <a
                class="tc-nav-link<?= $isNavActive('/courses') ? ' active' : '' ?>"
                href="<?= e(url('courses')) ?>"
                <?= $isNavActive('/courses') ? 'aria-current="page"' : '' ?>
            >Courses</a>
            <?php if (!$currentUser): ?>
                <a
                    class="tc-nav-link"
                    href="<?= e(url()) ?>#how-it-works"
                >How it works</a>
            <?php else: ?>
                <a
                    class="tc-nav-link<?= $isNavActive('/' . $dashboardPath, true) ? ' active' : '' ?>"
                    href="<?= e(url($dashboardPath)) ?>"
                    <?= $isNavActive('/' . $dashboardPath, true) ? 'aria-current="page"' : '' ?>
                >Dashboard</a>
            <?php endif; ?>
        </nav>

        <!-- Desktop inline search (>=992px) -->
        <form
            class="tc-nav-search d-none d-lg-flex"
            method="GET"
            action="<?= e(url('tutors')) ?>"
            role="search"
            aria-label="Search tutors"
        >
            <label for="navDesktopSearch" class="visually-hidden">Search tutors</label>
            <input
                type="search"
                id="navDesktopSearch"
                name="q"
                class="tc-nav-search-input"
                value="<?= e($navSearchQuery) ?>"
                placeholder="Search tutors..."
                autocomplete="off"
            >
            <button
                type="submit"
                class="tc-nav-search-btn"
                aria-label="Search tutors"
                title="Search tutors"
            >
                <i class="bi bi-search" aria-hidden="true"></i>
            </button>
        </form>

        <!-- Right utility actions -->
        <div class="tc-navbar-right">

            <?php if ($currentUser): ?>
                <?php if (in_array($userRole, ['student', 'tutor'], true)): ?>
                    <!-- Messages icon link with unread badge -->
                    <a
                        href="<?= e(url('messages')) ?>"
                        id="navMessagesBtn"
                        class="btn btn-outline-secondary tc-icon-btn position-relative<?= $isNavActive('/messages') ? ' active' : '' ?>"
                        aria-label="Messages<?= $unreadMessagesCount > 0 ? ' (' . $unreadMessagesCount . ' unread)' : '' ?>"
                        title="Messages"
                    >
                        <i class="bi bi-chat-dots" aria-hidden="true"></i>
                        <span
                            id="messagesUnreadBadge"
                            class="position-absolute top-0 start-100 translate-middle badge rounded-pill tc-badge-coral js-messages-unread-badge<?= $unreadMessagesCount > 0 ? '' : ' d-none' ?>"
                        ><?= e($unreadMessagesLabel) ?></span>
                    </a>
                <?php endif; ?>

                <!-- Notification bell dropdown -->
                <div class="dropdown" id="notificationsDropdown">
                    <button
                        type="button"
                        id="notificationsBellBtn"
                        class="btn btn-outline-secondary tc-icon-btn position-relative"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                        aria-label="Notifications"
                        title="Notifications"
                    >
                        <i class="bi bi-bell" aria-hidden="true"></i>
                        <span
                            id="notificationsUnreadBadge"
                            class="position-absolute top-0 start-100 translate-middle badge rounded-pill tc-badge-coral d-none"
                        >0</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-0 tc-notifications-menu" aria-labelledby="notificationsBellBtn">
                        <div class="tc-notifications-header d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <span class="fw-semibold small">Notifications</span>
                            <button type="button" id="notificationsMarkAllBtn" class="btn btn-link btn-sm p-0 text-decoration-none d-none">
                                Mark all as read
                            </button>
                        </div>
                        <div id="notificationsList" class="list-group list-group-flush tc-notifications-list">
                            <div class="tc-notif-skeleton px-3 py-3" aria-label="Loading notifications">
                                <div class="tc-notif-skeleton-row mb-2"></div>
                                <div class="tc-notif-skeleton-row tc-notif-skeleton-row-short"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Avatar dropdown (initials/photo): grouped role & account links -->
                <div class="dropdown tc-user-dropdown" id="userAccountDropdown">
                    <button
                        type="button"
                        id="userAccountBtn"
                        class="btn btn-outline-secondary tc-user-trigger dropdown-toggle position-relative"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="Account menu"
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
                        <span class="tc-nav-user-name d-none d-xl-inline"><?= e($currentUser['name']) ?></span>
                        <?php if ($isMenuPageActive): ?>
                            <span class="tc-avatar-active-dot" aria-hidden="true"></span>
                        <?php endif; ?>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end tc-user-menu" aria-labelledby="userAccountBtn">
                        <div class="px-3 py-2 border-bottom mb-1">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <span class="fw-semibold text-truncate"><?= e($currentUser['name']) ?></span>
                                <span class="<?= e($roleChipClass) ?> tc-role-chip flex-shrink-0"><?= e(ucfirst((string) $userRole)) ?></span>
                            </div>
                            <div class="small text-muted text-truncate"><?= e($currentUser['email']) ?></div>
                        </div>

                        <?php if ($userRole === 'student'): ?>
                            <div class="tc-user-menu-section-label">Learning</div>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/bookings') ? ' active' : '' ?>" href="<?= e(url('bookings')) ?>" <?= $isNavActive('/bookings') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-calendar-check" aria-hidden="true"></i>
                                <span>My bookings</span>
                                <?php if ($navPendingBookings > 0): ?>
                                    <span class="badge rounded-pill tc-badge-coral ms-auto"><?= $navPendingBookings ?></span>
                                <?php endif; ?>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/student/courses') ? ' active' : '' ?>" href="<?= e(url('student/courses')) ?>" <?= $isNavActive('/student/courses') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-play-btn" aria-hidden="true"></i>
                                <span>My courses</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/student/saved') ? ' active' : '' ?>" href="<?= e(url('student/saved')) ?>" <?= $isNavActive('/student/saved') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-heart" aria-hidden="true"></i>
                                <span>Saved</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/student/subscriptions') ? ' active' : '' ?>" href="<?= e(url('student/subscriptions')) ?>" <?= $isNavActive('/student/subscriptions') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-calendar-range" aria-hidden="true"></i>
                                <span>My subscriptions</span>
                            </a>
                            <hr class="dropdown-divider my-1">
                        <?php elseif ($userRole === 'tutor'): ?>
                            <div class="tc-user-menu-section-label">Teaching</div>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/tutor/courses') ? ' active' : '' ?>" href="<?= e(url('tutor/courses')) ?>" <?= $isNavActive('/tutor/courses') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-collection-play" aria-hidden="true"></i>
                                <span>My courses</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/tutor/availability') ? ' active' : '' ?>" href="<?= e(url('tutor/availability')) ?>" <?= $isNavActive('/tutor/availability') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                <span>Availability</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/tutor/plans') ? ' active' : '' ?>" href="<?= e(url('tutor/plans')) ?>" <?= $isNavActive('/tutor/plans') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-calendar-range" aria-hidden="true"></i>
                                <span>Monthly plans</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/tutor/subscriptions') ? ' active' : '' ?>" href="<?= e(url('tutor/subscriptions')) ?>" <?= $isNavActive('/tutor/subscriptions') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-people" aria-hidden="true"></i>
                                <span>Subscriptions</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/tutor/verification') ? ' active' : '' ?>" href="<?= e(url('tutor/verification')) ?>" <?= $isNavActive('/tutor/verification') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-patch-check" aria-hidden="true"></i>
                                <span>Verification</span>
                                <?php if ($tutorVerifDotClass !== ''): ?>
                                    <span class="tc-drawer-status-dot <?= e($tutorVerifDotClass) ?> ms-auto" aria-hidden="true"></span>
                                <?php endif; ?>
                            </a>
                            <hr class="dropdown-divider my-1">
                        <?php elseif ($userRole === 'admin'): ?>
                            <div class="tc-user-menu-section-label">Admin</div>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/admin', true) ? ' active' : '' ?>" href="<?= e(url('admin')) ?>" <?= $isNavActive('/admin', true) ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-speedometer2" aria-hidden="true"></i>
                                <span>Admin panel</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/admin/courses') ? ' active' : '' ?>" href="<?= e(url('admin/courses')) ?>" <?= $isNavActive('/admin/courses') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-collection-play" aria-hidden="true"></i>
                                <span>Courses</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/admin/users') ? ' active' : '' ?>" href="<?= e(url('admin/users')) ?>" <?= $isNavActive('/admin/users') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-people" aria-hidden="true"></i>
                                <span>Users</span>
                            </a>
                            <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/admin/verification') ? ' active' : '' ?>" href="<?= e(url('admin/verification')) ?>" <?= $isNavActive('/admin/verification') ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-patch-check" aria-hidden="true"></i>
                                <span>Verification</span>
                            </a>
                            <hr class="dropdown-divider my-1">
                        <?php endif; ?>

                        <div class="tc-user-menu-section-label">Account</div>
                        <a class="dropdown-item tc-user-menu-item<?= $isNavActive('/profile') ? ' active' : '' ?>" href="<?= e(url('profile')) ?>" <?= $isNavActive('/profile') ? 'aria-current="page"' : '' ?>>
                            <i class="bi bi-person" aria-hidden="true"></i>
                            <span>Profile</span>
                        </a>
                        <button
                            type="button"
                            id="darkModeToggle"
                            class="dropdown-item tc-user-menu-item js-dark-mode-toggle"
                            data-authenticated="1"
                            aria-label="Toggle dark mode"
                        >
                            <i id="darkModeIcon" class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?> js-dark-mode-icon" aria-hidden="true"></i>
                            <span class="js-dark-mode-label"><?= $initialTheme === 'dark' ? 'Light mode' : 'Dark mode' ?></span>
                        </button>

                        <hr class="dropdown-divider my-1">

                        <form method="POST" action="<?= e(url('logout')) ?>" class="m-0">
                            <?= csrf_field() ?>
                            <button type="submit" class="dropdown-item tc-user-menu-item tc-user-menu-logout">
                                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                <span>Log out</span>
                            </button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <button
                    type="button"
                    id="darkModeToggle"
                    class="btn btn-outline-secondary tc-icon-btn tc-bar-theme-btn js-dark-mode-toggle"
                    data-authenticated="0"
                    aria-label="Toggle dark mode"
                    title="Toggle light/dark mode"
                >
                    <i id="darkModeIcon" class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?> js-dark-mode-icon" aria-hidden="true"></i>
                </button>
                <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary d-none d-sm-inline-flex tc-bar-auth-btn">Log in</a>
                <a href="<?= e(url('signup')) ?>" class="btn btn-primary d-none d-sm-inline-flex tc-bar-auth-btn">Sign up</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- Global Navigation Offcanvas Drawer (320px, max 88vw) -->
<aside
    class="offcanvas offcanvas-start tc-nav-drawer"
    tabindex="-1"
    id="tcNavDrawer"
    aria-labelledby="tcNavDrawerLabel"
>
    <div class="offcanvas-header tc-drawer-header">
        <a class="tc-brand" href="<?= e(url()) ?>" id="tcNavDrawerLabel">
            <span class="tc-brand-mark" aria-hidden="true">T</span>
            <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
        </a>
        <button
            type="button"
            class="btn-close tc-drawer-close"
            data-bs-dismiss="offcanvas"
            aria-label="Close menu"
        ></button>
    </div>

    <nav class="offcanvas-body tc-drawer-body" aria-label="Primary drawer navigation">
        <!-- Mobile search box at top of drawer -->
        <form
            class="tc-drawer-search"
            method="GET"
            action="<?= e(url('tutors')) ?>"
            role="search"
            aria-label="Search tutors"
        >
            <label for="navMobileSearch" class="visually-hidden">Search tutors</label>
            <input
                type="search"
                id="navMobileSearch"
                name="q"
                class="tc-drawer-search-input"
                value="<?= e($navSearchQuery) ?>"
                placeholder="Search tutors..."
                autocomplete="off"
            >
            <button
                type="submit"
                class="tc-drawer-search-btn"
                aria-label="Search tutors"
                title="Search tutors"
            >
                <i class="bi bi-search" aria-hidden="true"></i>
            </button>
        </form>

        <!-- Explore Section (all roles) -->
        <div class="tc-drawer-section">
            <div class="tc-drawer-section-label">Explore</div>
            <ul class="tc-drawer-list">
                <li>
                    <a
                        class="tc-drawer-link<?= $isNavActive('/tutors') ? ' active' : '' ?>"
                        href="<?= e(url('tutors')) ?>"
                        <?= $isNavActive('/tutors') ? 'aria-current="page"' : '' ?>
                    >
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span>Find tutors</span>
                    </a>
                </li>
                <li>
                    <a
                        class="tc-drawer-link<?= $isNavActive('/courses') ? ' active' : '' ?>"
                        href="<?= e(url('courses')) ?>"
                        <?= $isNavActive('/courses') ? 'aria-current="page"' : '' ?>
                    >
                        <i class="bi bi-collection-play" aria-hidden="true"></i>
                        <span>Courses</span>
                    </a>
                </li>
                <?php if ($userRole !== 'admin'): ?>
                    <li>
                        <a
                            class="tc-drawer-link"
                            href="<?= e(url()) ?>#how-it-works"
                        >
                            <i class="bi bi-compass" aria-hidden="true"></i>
                            <span>How it works</span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <?php if ($userRole === 'student'): ?>
            <div class="tc-drawer-section">
                <div class="tc-drawer-section-label">My learning</div>
                <ul class="tc-drawer-list">
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/student/dashboard', true) ? ' active' : '' ?>"
                            href="<?= e(url('student/dashboard')) ?>"
                            <?= $isNavActive('/student/dashboard', true) ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/bookings') ? ' active' : '' ?>"
                            href="<?= e(url('bookings')) ?>"
                            <?= $isNavActive('/bookings') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-calendar-check" aria-hidden="true"></i>
                            <span>My bookings</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/student/courses') ? ' active' : '' ?>"
                            href="<?= e(url('student/courses')) ?>"
                            <?= $isNavActive('/student/courses') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-play-btn" aria-hidden="true"></i>
                            <span>My courses</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/student/saved') ? ' active' : '' ?>"
                            href="<?= e(url('student/saved')) ?>"
                            <?= $isNavActive('/student/saved') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-heart" aria-hidden="true"></i>
                            <span>Saved</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/student/subscriptions') ? ' active' : '' ?>"
                            href="<?= e(url('student/subscriptions')) ?>"
                            <?= $isNavActive('/student/subscriptions') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-calendar-range" aria-hidden="true"></i>
                            <span>My subscriptions</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/messages') ? ' active' : '' ?>"
                            href="<?= e(url('messages')) ?>"
                            <?= $isNavActive('/messages') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <span>Messages</span>
                            <span class="badge rounded-pill tc-badge-coral ms-auto js-messages-unread-badge<?= $unreadMessagesCount > 0 ? '' : ' d-none' ?>"><?= e($unreadMessagesLabel) ?></span>
                        </a>
                    </li>
                </ul>
            </div>
        <?php elseif ($userRole === 'tutor'): ?>
            <div class="tc-drawer-section">
                <div class="tc-drawer-section-label">Teaching</div>
                <ul class="tc-drawer-list">
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/dashboard', true) ? ' active' : '' ?>"
                            href="<?= e(url('tutor/dashboard')) ?>"
                            <?= $isNavActive('/tutor/dashboard', true) ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/availability') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/availability')) ?>"
                            <?= $isNavActive('/tutor/availability') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-calendar3" aria-hidden="true"></i>
                            <span>Availability</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/plans') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/plans')) ?>"
                            <?= $isNavActive('/tutor/plans') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-calendar-range" aria-hidden="true"></i>
                            <span>Monthly plans</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/subscriptions') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/subscriptions')) ?>"
                            <?= $isNavActive('/tutor/subscriptions') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span>Subscriptions</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/courses') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/courses')) ?>"
                            <?= $isNavActive('/tutor/courses') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-collection-play" aria-hidden="true"></i>
                            <span>My courses</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/coupons') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/coupons')) ?>"
                            <?= $isNavActive('/tutor/coupons') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                            <span>Coupons</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/messages') ? ' active' : '' ?>"
                            href="<?= e(url('messages')) ?>"
                            <?= $isNavActive('/messages') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <span>Messages</span>
                            <span class="badge rounded-pill tc-badge-coral ms-auto js-messages-unread-badge<?= $unreadMessagesCount > 0 ? '' : ' d-none' ?>"><?= e($unreadMessagesLabel) ?></span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/profile') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/profile')) ?>"
                            <?= $isNavActive('/tutor/profile') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-person-badge" aria-hidden="true"></i>
                            <span>Profile</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/tutor/verification') ? ' active' : '' ?>"
                            href="<?= e(url('tutor/verification')) ?>"
                            <?= $isNavActive('/tutor/verification') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-patch-check" aria-hidden="true"></i>
                            <span>Verification</span>
                            <?php if ($tutorVerifDotClass !== ''): ?>
                                <span class="tc-drawer-status-dot <?= e($tutorVerifDotClass) ?> ms-auto" aria-hidden="true"></span>
                            <?php endif; ?>
                        </a>
                    </li>
                </ul>
            </div>
        <?php elseif ($userRole === 'admin'): ?>
            <div class="tc-drawer-section">
                <div class="tc-drawer-section-label">Admin</div>
                <ul class="tc-drawer-list">
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin', true) ? ' active' : '' ?>"
                            href="<?= e(url('admin')) ?>"
                            <?= $isNavActive('/admin', true) ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-speedometer2" aria-hidden="true"></i>
                            <span>Admin panel</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/verification') ? ' active' : '' ?>"
                            href="<?= e(url('admin/verification')) ?>"
                            <?= $isNavActive('/admin/verification') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-patch-check" aria-hidden="true"></i>
                            <span>Verification</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/courses') ? ' active' : '' ?>"
                            href="<?= e(url('admin/courses')) ?>"
                            <?= $isNavActive('/admin/courses') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-collection-play" aria-hidden="true"></i>
                            <span>Courses</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/coupons') ? ' active' : '' ?>"
                            href="<?= e(url('admin/coupons')) ?>"
                            <?= $isNavActive('/admin/coupons') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                            <span>Coupons</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/users') ? ' active' : '' ?>"
                            href="<?= e(url('admin/users')) ?>"
                            <?= $isNavActive('/admin/users') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span>Users</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/subjects') ? ' active' : '' ?>"
                            href="<?= e(url('admin/subjects')) ?>"
                            <?= $isNavActive('/admin/subjects') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-book" aria-hidden="true"></i>
                            <span>Subjects</span>
                            <?php if ($drawerPendingSubjects > 0): ?>
                                <span class="badge rounded-pill tc-badge-coral ms-auto"><?= $drawerPendingSubjects ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/institutions') ? ' active' : '' ?>"
                            href="<?= e(url('admin/institutions')) ?>"
                            <?= $isNavActive('/admin/institutions') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-building" aria-hidden="true"></i>
                            <span>Institutions</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/locations') ? ' active' : '' ?>"
                            href="<?= e(url('admin/locations')) ?>"
                            <?= $isNavActive('/admin/locations') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-geo-alt" aria-hidden="true"></i>
                            <span>Locations</span>
                        </a>
                    </li>
                    <li>
                        <a
                            class="tc-drawer-link<?= $isNavActive('/admin/audit-log') ? ' active' : '' ?>"
                            href="<?= e(url('admin/audit-log')) ?>"
                            <?= $isNavActive('/admin/audit-log') ? 'aria-current="page"' : '' ?>
                        >
                            <i class="bi bi-journal-text" aria-hidden="true"></i>
                            <span>Audit log</span>
                        </a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Theme switch row inside drawer (shown on ultra-narrow screens when bar icon is hidden) -->
        <div class="tc-drawer-section tc-drawer-theme-section">
            <div class="tc-drawer-section-label">Appearance</div>
            <button
                type="button"
                class="tc-drawer-link w-100 border-0 bg-transparent text-start js-dark-mode-toggle"
                data-authenticated="<?= $currentUser ? '1' : '0' ?>"
                aria-label="Toggle dark mode"
            >
                <i class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?> js-dark-mode-icon" aria-hidden="true"></i>
                <span class="js-dark-mode-label"><?= $initialTheme === 'dark' ? 'Light mode' : 'Dark mode' ?></span>
            </button>
        </div>

        <?php if (!$currentUser): ?>
            <!-- Guest Auth Buttons at bottom of drawer -->
            <div class="tc-drawer-guest-actions mt-auto pt-3">
                <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary w-100">Log in</a>
                <a href="<?= e(url('signup')) ?>" class="btn btn-primary w-100">Sign up</a>
            </div>
        <?php endif; ?>
    </nav>

    <?php if ($currentUser): ?>
        <div class="tc-drawer-footer">
            <div class="tc-drawer-user-meta">
                <span class="tc-drawer-user-name text-truncate"><?= e($currentUser['name']) ?></span>
                <span class="<?= e($roleChipClass) ?> tc-role-chip flex-shrink-0"><?= e(ucfirst((string) $userRole)) ?></span>
            </div>
            <form method="POST" action="<?= e(url('logout')) ?>" class="m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-secondary tc-drawer-logout-btn w-100">
                    <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>
                    <span>Log out</span>
                </button>
            </form>
        </div>
    <?php endif; ?>
</aside>
