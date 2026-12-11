<?php
/**
 * Mobile bottom tab bar (< 768px) with safe-area padding and active states.
 * Tabs: Home, Tutors, Courses, Dashboard, Profile.
 */

$tabRawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$tabBasePath = base_path_url();
if ($tabBasePath !== '' && ($tabRawPath === $tabBasePath || str_starts_with($tabRawPath, $tabBasePath . '/'))) {
    $tabRawPath = substr($tabRawPath, strlen($tabBasePath));
}
$tabCurrentPath = '/' . trim($tabRawPath, '/');
if ($tabCurrentPath === '') {
    $tabCurrentPath = '/';
}

$tabIsPrefix = static function (string $prefix, bool $exact = false) use ($tabCurrentPath): bool {
    if ($exact || $prefix === '/') {
        return $tabCurrentPath === $prefix;
    }
    return $tabCurrentPath === $prefix || str_starts_with($tabCurrentPath, $prefix . '/');
};

$tabUser = $currentUser ?? auth();
$tabRole = $tabUser['role'] ?? null;
$tabDashboardHref = $tabUser
    ? url(match ($tabRole) {
        'admin' => 'admin',
        'tutor' => 'tutor/dashboard',
        default => 'student/dashboard',
    })
    : url('login');
$tabProfileHref = $tabUser ? url('profile') : url('signup');

$isHomeTab = $tabIsPrefix('/', true);
$isTutorsTab = $tabIsPrefix('/tutors');
$isCoursesTab = $tabIsPrefix('/courses') || $tabIsPrefix('/learn') || $tabIsPrefix('/student/courses') || $tabIsPrefix('/tutor/courses');
$isDashTab = $tabIsPrefix('/student/dashboard') || $tabIsPrefix('/tutor/dashboard') || $tabIsPrefix('/admin') || $tabIsPrefix('/bookings');
$isProfileTab = $tabIsPrefix('/profile') || $tabIsPrefix('/tutor/profile') || $tabIsPrefix('/tutor/verification');
?>
<nav class="tc-bottom-tabs d-md-none" id="mobileBottomTabs" aria-label="Mobile navigation">
    <a
        href="<?= e(url()) ?>"
        class="tc-bottom-tab<?= $isHomeTab ? ' is-active' : '' ?>"
        <?= $isHomeTab ? 'aria-current="page"' : '' ?>
    >
        <i class="bi <?= $isHomeTab ? 'bi-house-fill' : 'bi-house' ?>" aria-hidden="true"></i>
        <span>Home</span>
    </a>
    <a
        href="<?= e(url('tutors')) ?>"
        class="tc-bottom-tab<?= $isTutorsTab ? ' is-active' : '' ?>"
        <?= $isTutorsTab ? 'aria-current="page"' : '' ?>
    >
        <i class="bi bi-search" aria-hidden="true"></i>
        <span>Tutors</span>
    </a>
    <a
        href="<?= e(url('courses')) ?>"
        class="tc-bottom-tab<?= $isCoursesTab ? ' is-active' : '' ?>"
        <?= $isCoursesTab ? 'aria-current="page"' : '' ?>
    >
        <i class="bi <?= $isCoursesTab ? 'bi-collection-play-fill' : 'bi-collection-play' ?>" aria-hidden="true"></i>
        <span>Courses</span>
    </a>
    <a
        href="<?= e($tabDashboardHref) ?>"
        class="tc-bottom-tab<?= $isDashTab ? ' is-active' : '' ?>"
        <?= $isDashTab ? 'aria-current="page"' : '' ?>
    >
        <i class="bi <?= $isDashTab ? 'bi-grid-1x2-fill' : 'bi-grid-1x2' ?>" aria-hidden="true"></i>
        <span>Dashboard</span>
    </a>
    <a
        href="<?= e($tabProfileHref) ?>"
        class="tc-bottom-tab<?= $isProfileTab ? ' is-active' : '' ?>"
        <?= $isProfileTab ? 'aria-current="page"' : '' ?>
    >
        <i class="bi <?= $isProfileTab ? 'bi-person-fill' : 'bi-person' ?>" aria-hidden="true"></i>
        <span>Profile</span>
    </a>
</nav>
