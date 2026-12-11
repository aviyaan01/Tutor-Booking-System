<?php
$currentUser = function_exists('auth') ? auth() : null;
$initialTheme = ($currentUser && !empty($currentUser['dark_mode'])) ? 'dark' : 'light';
$faviconHref = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231F7A7A'/%3E%3Ctext x='50%25' y='52%25' dominant-baseline='central' text-anchor='middle' fill='%23FFFFFF' font-family='Inter,system-ui,sans-serif' font-weight='700' font-size='38'%3ET%3C/text%3E%3C/svg%3E";
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= e($initialTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAF6EF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0C1D20" media="(prefers-color-scheme: dark)">
    <link rel="icon" type="image/svg+xml" href="<?= e($faviconHref) ?>">
    <title>Page Not Found | <?= e(APP_NAME) ?></title>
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
<body class="tc-page-body d-flex align-items-center justify-content-center min-vh-100 p-3">
<main class="tc-error-shell w-100" aria-labelledby="error404Heading">
    <div class="card tc-error-card text-center mx-auto">
        <div class="card-body p-4 p-md-5">
            <div class="tc-error-icon-circle mx-auto mb-4" aria-hidden="true">
                <i class="bi bi-compass"></i>
            </div>
            <span class="tc-eyebrow mb-2">Error 404</span>
            <h1 id="error404Heading" class="tc-error-title mb-2">Page not found</h1>
            <p class="text-muted mb-4">
                The page you are looking for does not exist or may have moved.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="<?= e(url()) ?>" class="btn btn-primary">Back to home</a>
                <a href="<?= e(url('tutors')) ?>" class="btn btn-outline-primary">Find a tutor</a>
            </div>
        </div>
    </div>
</main>
</body>
</html>
