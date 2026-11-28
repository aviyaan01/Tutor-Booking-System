<?php
$user = $user ?? auth();
$dashboardPath = match ($user['role'] ?? '') {
    'admin' => 'admin',
    'tutor' => 'tutor/dashboard',
    'student' => 'student/dashboard',
    default => '',
};
?>
<div class="row justify-content-center py-4">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm border-0 text-center">
            <div class="card-body p-4 p-md-5">
                <div class="display-4 fw-bold text-warning mb-2">403</div>
                <h1 class="h4 fw-bold mb-2">Access Denied</h1>
                <p class="text-muted mb-4">
                    You do not have permission to view this page with your current account role.
                </p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <?php if ($dashboardPath !== ''): ?>
                        <a href="<?= e(url($dashboardPath)) ?>" class="btn btn-primary">Go to My Dashboard</a>
                    <?php endif; ?>
                    <a href="<?= e(url()) ?>" class="btn btn-outline-secondary">Back to Home</a>
                </div>
            </div>
        </div>
    </div>
</div>
