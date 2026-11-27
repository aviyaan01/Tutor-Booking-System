<section class="p-4 p-md-5 bg-white rounded-3 shadow-sm border">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-8">
            <span class="badge bg-primary-subtle text-primary mb-2"><?= e(APP_NAME) ?></span>
            <h1 class="display-6 fw-bold mb-3">Welcome to TutorConnect</h1>
            <p class="lead text-muted mb-4"><?= e($subtitle ?? 'Tutor booking system powered by PHP 8 MVC and MySQL.') ?></p>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(url('tutors')) ?>" class="btn btn-primary">Browse Tutors</a>
                <?php if (!$currentUser): ?>
                    <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary">Log In</a>
                    <a href="<?= e(url('register')) ?>" class="btn btn-outline-secondary">Create Account</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
