<?php
use App\Core\Csrf;
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= e(url()) ?>">
            <i class="bi bi-mortarboard-fill me-1"></i>TutorConnect
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(url('tutors')) ?>">Find Tutors</a>
                </li>
                <?php if ($currentUser && $currentUser['role'] === 'student'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('bookings')) ?>">My Bookings</a>
                    </li>
                <?php endif; ?>
                <?php if ($currentUser && $currentUser['role'] === 'tutor'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('tutor/dashboard')) ?>">Tutor Dashboard</a>
                    </li>
                <?php endif; ?>
                <?php if ($currentUser && $currentUser['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(url('admin')) ?>">Admin Panel</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <?php if ($currentUser): ?>
                    <span class="text-white-50 small d-none d-lg-inline">
                        <?= e($currentUser['name']) ?> (<?= e(ucfirst($currentUser['role'])) ?>)
                    </span>
                    <form method="POST" action="<?= e(url('logout')) ?>" class="d-inline m-0">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Log Out</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('login')) ?>" class="btn btn-outline-light btn-sm">Log In</a>
                    <a href="<?= e(url('register')) ?>" class="btn btn-light btn-sm text-primary fw-semibold">Sign Up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="container py-4 flex-grow-1">
    <div id="toastContainer" class="mb-3">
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
    </div>
