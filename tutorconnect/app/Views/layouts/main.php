<?php
$title = ($pageTitle ?? APP_NAME) . ' | ' . APP_NAME;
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
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231F7A7A'/%3E%3Ctext x='50%25' y='52%25' dominant-baseline='central' text-anchor='middle' fill='%23FFFFFF' font-family='Inter,system-ui,sans-serif' font-weight='700' font-size='38'%3ET%3C/text%3E%3C/svg%3E">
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

<footer class="tc-footer mt-auto">
    <div class="container tc-container py-4 py-md-5">
        <div class="row g-4">
            <div class="col-12 col-md-5">
                <a class="tc-brand mb-2" href="<?= e(url()) ?>">
                    <span class="tc-brand-mark" aria-hidden="true">T</span>
                    <span class="tc-brand-wordmark"><?= e(APP_NAME) ?></span>
                </a>
                <p class="tc-footer-tagline mb-0">
                    Conflict-free 1-on-1 tutoring with verified university tutors, online or in person.
                </p>
            </div>

            <div class="col-6 col-md-3">
                <h2 class="tc-footer-heading">Quick links</h2>
                <ul class="list-unstyled tc-footer-links mb-0">
                    <li><a href="<?= e(url('tutors')) ?>">Find tutors</a></li>
                    <li><a href="<?= e(url()) ?>#how-it-works">How it works</a></li>
                    <?php if ($currentUser): ?>
                        <li><a href="<?= e(url($footerDashboardPath)) ?>">Dashboard</a></li>
                        <li><a href="<?= e(url('profile')) ?>">Account profile</a></li>
                    <?php else: ?>
                        <li><a href="<?= e(url('login')) ?>">Log in</a></li>
                        <li><a href="<?= e(url('signup')) ?>">Sign up</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="col-6 col-md-4">
                <h2 class="tc-footer-heading">Support</h2>
                <p class="tc-footer-text mb-0">
                    Need help with a booking, time slot, or tutor verification? Check your dashboard notifications or reach out at
                    <span class="fw-medium">support@tutorconnect.local</span>.
                </p>
            </div>
        </div>

        <hr class="tc-divider my-4">

        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 tc-footer-meta">
            <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></span>
            <span>Built for clear, conflict-free 1-on-1 learning</span>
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
