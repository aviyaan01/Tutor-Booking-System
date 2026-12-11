<?php
$currentUser = null;
try {
    $currentUser = function_exists('auth') ? auth() : null;
} catch (\Throwable $_) {
    $currentUser = null;
}
$initialTheme = ($currentUser && !empty($currentUser['dark_mode'])) ? 'dark' : 'light';
$appName = defined('APP_NAME') ? APP_NAME : 'TutorConnect';
$homeHref = function_exists('url') ? url() : '/';
$styleHref = function_exists('asset') ? asset('css/style.css') : '/assets/css/style.css';
$themeInitHref = function_exists('asset') ? asset('js/theme-init.js') : '/assets/js/theme-init.js';
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$faviconHref = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231F7A7A'/%3E%3Ctext x='50%25' y='52%25' dominant-baseline='central' text-anchor='middle' fill='%23FFFFFF' font-family='Inter,system-ui,sans-serif' font-weight='700' font-size='38'%3ET%3C/text%3E%3C/svg%3E";
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $esc($initialTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAF6EF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0C1D20" media="(prefers-color-scheme: dark)">
    <link rel="icon" type="image/svg+xml" href="<?= $esc($faviconHref) ?>">
    <title>Server Error | <?= $esc($appName) ?></title>
    <?php if (!$currentUser): ?>
    <script src="<?= $esc($themeInitHref) ?>"></script>
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= $esc($styleHref) ?>" rel="stylesheet">
</head>
<body class="tc-page-body d-flex align-items-center justify-content-center min-vh-100 p-3">
<main class="tc-error-shell w-100" aria-labelledby="error500Heading">
    <div class="card tc-error-card text-center mx-auto">
        <div class="card-body p-4 p-md-5">
            <div class="tc-error-icon-circle mx-auto mb-4" aria-hidden="true">
                <i class="bi bi-exclamation-octagon"></i>
            </div>
            <span class="tc-eyebrow mb-2">Error 500</span>
            <h1 id="error500Heading" class="tc-error-title mb-2">Something went wrong</h1>
            <p class="text-muted mb-4">
                We hit an unexpected issue and logged the details. Please try again in a moment.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="<?= $esc($homeHref) ?>" class="btn btn-primary">Back to home</a>
            </div>
        </div>
    </div>
</main>
</body>
</html>
