<?php
$title = ($pageTitle ?? APP_NAME) . ' | ' . APP_NAME;
$defaultMetaDesc = 'Find verified university tutors on TutorConnect. Choose 12 or 15 class monthly plans, schedule conflict-free live sessions, and learn from recorded courses.';
$metaDescription = trim((string) ($metaDescription ?? ''));
if ($metaDescription === '') {
    $metaDescription = $defaultMetaDesc;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$origin = $scheme . '://' . $host;
$canonicalUrl = trim((string) ($canonicalUrl ?? ''));
if ($canonicalUrl === '') {
    $canonicalUrl = $origin . $reqPath;
} elseif (!str_starts_with($canonicalUrl, 'http://') && !str_starts_with($canonicalUrl, 'https://')) {
    $canonicalUrl = $origin . '/' . ltrim($canonicalUrl, '/');
}

$ogType = trim((string) ($ogType ?? 'website')) ?: 'website';
$ogImageRaw = trim((string) ($ogImage ?? ''));
if ($ogImageRaw === '') {
    $ogImageUrl = $origin . asset('img/og-default.png');
} elseif (str_starts_with($ogImageRaw, 'http://') || str_starts_with($ogImageRaw, 'https://')) {
    $ogImageUrl = $ogImageRaw;
} else {
    $ogImageUrl = $origin . '/' . ltrim($ogImageRaw, '/');
}

$currentUser = $currentUser ?? auth();
$flashSuccess = $flashSuccess ?? flash('success');
$flashError = $flashError ?? flash('error');
$flashWarning = $flashWarning ?? flash('warning');
$flashInfo = $flashInfo ?? flash('info');
$initialTheme = ($currentUser && !empty($currentUser['dark_mode'])) ? 'dark' : 'light';

$footerDashboardPath = match ($currentUser['role'] ?? null) {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    default => 'student/dashboard',
};

$flashItems = array_filter([
    ['type' => 'success', 'icon' => 'bi-check-circle-fill', 'message' => $flashSuccess],
    ['type' => 'danger',  'icon' => 'bi-x-circle-fill', 'message' => $flashError],
    ['type' => 'warning', 'icon' => 'bi-exclamation-triangle-fill', 'message' => $flashWarning],
    ['type' => 'info',    'icon' => 'bi-info-circle-fill', 'message' => $flashInfo],
], static fn (array $item): bool => !empty($item['message']));
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= e($initialTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAF6EF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0C1D20" media="(prefers-color-scheme: dark)">
    <meta name="theme-color" id="tcThemeColorMeta" content="<?= $initialTheme === 'dark' ? '#0C1D20' : '#FAF6EF' ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(asset('img/favicon-32.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(asset('img/favicon-180.png')) ?>">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:site_name" content="<?= e(APP_NAME) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:image" content="<?= e($ogImageUrl) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImageUrl) ?>">
    <?= csrf_meta() ?>
    <meta name="base-url" content="<?= e(rtrim(url(), '/')) ?>">
    <meta name="currency-symbol" content="<?= e(defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳') ?>">
    <meta name="user-role" content="<?= e($currentUser ? (string) ($currentUser['role'] ?? 'student') : 'guest') ?>">
    <title><?= e($title) ?></title>
    <?php if (!$currentUser): ?>
    <script src="<?= e(asset('js/theme-init.js')) ?>"></script>
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 tc-page-body">

<a href="#mainContent" class="tc-skip-link">Skip to main content</a>

<!-- Global Fetch loading spinner overlay (soft teal on translucent sand/dark) -->
<div id="globalSpinner" class="tc-spinner-overlay d-none" role="status" aria-live="polite" aria-label="Loading">
    <div class="tc-spinner-badge">
        <div class="spinner-border tc-spinner-ring" aria-hidden="true"></div>
        <span class="visually-hidden">Loading...</span>
    </div>
</div>

<!-- Toast container for Fetch API feedback -->
<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3 tc-toast-container" aria-live="polite" aria-atomic="true"></div>

<?php if (function_exists('isDemoMode') && isDemoMode()): ?>
<div class="tc-demo-banner" id="demoModeBanner" role="region" aria-label="Demo project notice">
    <div class="container tc-container d-flex align-items-center justify-content-between gap-2 py-1">
        <span class="small fw-medium">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Demo project: payments are simulated
        </span>
        <button type="button" class="btn-close btn-close-sm tc-demo-banner-close" id="dismissDemoBannerBtn" aria-label="Dismiss demo notice"></button>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/navbar.php'; ?>

<main id="mainContent" tabindex="-1" class="container tc-container tc-main flex-grow-1">
    <!-- Server-rendered flash messages -->
    <div id="flashArea" class="tc-flash-area<?= empty($flashItems) ? '' : ' mb-4' ?>">
        <?php foreach ($flashItems as $item): ?>
            <div class="alert tc-alert tc-alert-<?= e($item['type']) ?> alert-dismissible fade show" role="alert">
                <i class="bi <?= e($item['icon']) ?> tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body"><?= e($item['message']) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
    </div>

    <?= $content ?>
</main>

<footer class="tc-footer mt-auto" aria-label="Site footer">
    <div class="container tc-container py-4 py-md-5">
        <div class="row g-4">
            <!-- Column 1: Brand -->
            <div class="col-12 col-sm-6 col-lg-4">
                <a class="tc-brand mb-2" href="<?= e(url()) ?>">
                    <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="32" height="32" class="rounded-2 flex-shrink-0" aria-hidden="true">
                    <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                </a>
                <p class="tc-footer-tagline mb-2">
                    Conflict-free monthly tutoring plans and recorded courses with verified university tutors, online or in person.
                </p>
                <span class="tc-chip small">Demo project</span>
            </div>

            <!-- Column 2: Explore -->
            <div class="col-6 col-lg-2">
                <h2 class="tc-footer-heading">Explore</h2>
                <ul class="list-unstyled tc-footer-links mb-0">
                    <li><a href="<?= e(url('tutors')) ?>">Find tutors</a></li>
                    <li><a href="<?= e(url('courses')) ?>">Courses</a></li>
                    <li><a href="<?= e(url('faq')) ?>">FAQ</a></li>
                    <?php if ($currentUser): ?>
                        <li><a href="<?= e(url($footerDashboardPath)) ?>">Dashboard</a></li>
                    <?php else: ?>
                        <li><a href="<?= e(url('signup')) ?>">Become a tutor</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Column 3: Company -->
            <div class="col-6 col-lg-3">
                <h2 class="tc-footer-heading">Company</h2>
                <ul class="list-unstyled tc-footer-links mb-0">
                    <li><a href="<?= e(url('about')) ?>">About us</a></li>
                    <li><a href="<?= e(url('terms')) ?>">Terms of service</a></li>
                    <li><a href="<?= e(url('privacy')) ?>">Privacy policy</a></li>
                    <li><a href="<?= e(url('contact')) ?>">Contact us</a></li>
                </ul>
            </div>

            <!-- Column 4: Contact -->
            <div class="col-12 col-sm-6 col-lg-3">
                <h2 class="tc-footer-heading">Contact</h2>
                <ul class="list-unstyled tc-footer-links mb-2">
                    <li><a href="<?= e(url('contact')) ?>">Send a message</a></li>
                    <li><span class="tc-footer-text">support@tutorconnect.local</span></li>
                    <li><span class="tc-footer-text">Sat–Thu, 10:00–19:00 GMT+6</span></li>
                </ul>
            </div>
        </div>

        <hr class="tc-divider my-4">

        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 tc-footer-meta">
            <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</span>
            <span>Demo tutoring marketplace &mdash; simulated payments only</span>
        </div>
    </div>
</footer>

<?php require dirname(__DIR__) . '/partials/mobile_tab_bar.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if ($currentUser): ?>
<script src="<?= e(asset('js/notifications.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
