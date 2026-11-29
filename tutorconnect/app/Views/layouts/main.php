<?php
$title = ($pageTitle ?? APP_NAME) . ' | ' . APP_NAME;
$currentUser = $currentUser ?? auth();
$flashSuccess = $flashSuccess ?? flash('success');
$flashError = $flashError ?? flash('error');
$flashWarning = $flashWarning ?? flash('warning');
$flashInfo = $flashInfo ?? flash('info');
$initialTheme = ($currentUser && !empty($currentUser['dark_mode'])) ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= e($initialTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= csrf_meta() ?>
    <meta name="base-url" content="<?= e(rtrim(url(), '/')) ?>">
    <title><?= e($title) ?></title>
    <?php if (!$currentUser): ?>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('tc_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-bs-theme', saved);
                }
            } catch (_) {}
        })();
    </script>
    <?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 bg-body-tertiary">

<!-- Global Fetch loading spinner overlay -->
<div id="globalSpinner" class="tc-spinner-overlay d-none" role="status" aria-live="polite" aria-label="Loading">
    <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" aria-hidden="true"></div>
    <span class="visually-hidden">Loading...</span>
</div>

<!-- Bootstrap Toast container for Fetch API notifications -->
<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3 tc-toast-container" aria-live="polite" aria-atomic="true"></div>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= e(url()) ?>">
            <i class="bi bi-mortarboard-fill me-1"></i><?= e(APP_NAME) ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url()) ?>">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url('tutors')) ?>">Tutors</a>
                </li>
                <?php if ($currentUser && $currentUser['role'] === 'student'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('student/dashboard')) ?>">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('bookings')) ?>">My Bookings</a>
                    </li>
                <?php elseif ($currentUser && $currentUser['role'] === 'tutor'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('tutor/dashboard')) ?>">Tutor Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('tutor/profile')) ?>">Tutor Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('tutor/availability')) ?>">Availability</a>
                    </li>
                <?php elseif ($currentUser && $currentUser['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('admin')) ?>">Admin Panel</a>
                    </li>
                <?php endif; ?>
                <?php if ($currentUser): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('profile')) ?>">Profile</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex flex-wrap align-items-center gap-2 pt-2 pt-lg-0 mt-2 mt-lg-0 border-top border-light border-opacity-25 border-lg-0">
                <button
                    type="button"
                    id="darkModeToggle"
                    class="btn btn-outline-light btn-sm"
                    data-authenticated="<?= $currentUser ? '1' : '0' ?>"
                    aria-label="Toggle dark mode"
                    title="Toggle light/dark mode"
                >
                    <i id="darkModeIcon" class="bi <?= $initialTheme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?>"></i>
                </button>

                <?php if ($currentUser): ?>
                    <div class="dropdown" id="notificationsDropdown">
                        <button
                            type="button"
                            id="notificationsBellBtn"
                            class="btn btn-outline-light btn-sm position-relative"
                            data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            aria-expanded="false"
                            aria-label="Notifications"
                            title="Notifications"
                        >
                            <i class="bi bi-bell-fill"></i>
                            <span class="d-lg-none ms-1">Notifications</span>
                            <span
                                id="notificationsUnreadBadge"
                                class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none"
                            >0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow p-0 tc-notifications-menu" aria-labelledby="notificationsBellBtn">
                            <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                                <span class="fw-semibold small">Notifications</span>
                                <button type="button" id="notificationsMarkAllBtn" class="btn btn-link btn-sm p-0 text-decoration-none d-none">
                                    Mark all read
                                </button>
                            </div>
                            <div id="notificationsList" class="list-group list-group-flush tc-notifications-list">
                                <div class="px-3 py-3 text-center text-body-secondary small">Loading notifications...</div>
                            </div>
                        </div>
                    </div>

                    <a href="<?= e(url('profile')) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-white">
                        <?php if (!empty($currentUser['avatar'])): ?>
                            <img src="<?= e(upload_url($currentUser['avatar'])) ?>" alt="<?= e($currentUser['name']) ?>" class="tc-nav-avatar rounded-circle object-fit-cover border border-light">
                        <?php else: ?>
                            <span class="tc-nav-avatar-placeholder rounded-circle bg-light text-primary fw-bold d-inline-flex align-items-center justify-content-center">
                                <?= e(strtoupper(mb_substr($currentUser['name'], 0, 1))) ?>
                            </span>
                        <?php endif; ?>
                        <span class="small d-none d-lg-inline">
                            <?= e($currentUser['name']) ?> (<?= e(ucfirst($currentUser['role'])) ?>)
                        </span>
                    </a>
                    <form method="POST" action="<?= e(url('logout')) ?>" class="d-inline m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('login')) ?>" class="btn btn-outline-light btn-sm">Login</a>
                    <a href="<?= e(url('signup')) ?>" class="btn btn-light btn-sm text-primary fw-semibold">Signup</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="container py-4 flex-grow-1">
    <!-- Server-rendered flash messages -->
    <div id="flashArea">
        <?php if (!empty($flashSuccess)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= e($flashSuccess) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= e($flashError) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashWarning)): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <?= e($flashWarning) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashInfo)): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= e($flashInfo) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
    </div>

    <?= $content ?>
</main>

<footer class="bg-body border-top py-3 mt-auto">
    <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center text-muted small gap-2">
        <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?> — University Final Project</span>
        <span>Conflict-free 1-on-1 tutoring appointments</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if ($currentUser): ?>
<script src="<?= e(asset('js/notifications.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
