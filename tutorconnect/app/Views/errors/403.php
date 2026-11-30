<?php
$user = $user ?? auth();
$dashboardPath = match ($user['role'] ?? '') {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    'student' => 'student/dashboard',
    default => '',
};
?>
<section class="tc-error-shell" aria-labelledby="error403Heading">
    <div class="card tc-error-card text-center">
        <div class="card-body p-4 p-md-5">
            <div class="tc-error-icon-circle mx-auto mb-4" aria-hidden="true">
                <i class="bi bi-shield-lock"></i>
            </div>
            <span class="tc-eyebrow mb-2">Error 403</span>
            <h1 id="error403Heading" class="tc-error-title mb-2">Access denied</h1>
            <p class="text-muted mb-4">
                You do not have permission to open this page with your current account role.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="<?= e(url()) ?>" class="btn btn-primary">Back to home</a>
                <?php if ($dashboardPath !== ''): ?>
                    <a href="<?= e(url($dashboardPath)) ?>" class="btn btn-outline-primary">Go to dashboard</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
