<?php
/** @var array $user */
/** @var string $activeAdminNav */
/** @var string $sectionTitle */
/** @var string $sectionSubtitle */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
?>
<div class="row g-4">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <div class="mb-4">
            <span class="badge bg-dark mb-2">Administrator</span>
            <h1 class="h3 fw-bold mb-1"><?= e($sectionTitle ?? 'Admin Section') ?></h1>
            <p class="text-body-secondary small mb-0"><?= e($sectionSubtitle ?? '') ?></p>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body py-5 text-center text-body-secondary">
                <i class="bi bi-tools fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                <p class="fw-medium mb-2">This management screen is ready to be wired.</p>
                <a href="<?= e(url('admin')) ?>" class="btn btn-outline-primary btn-sm">Back to Dashboard</a>
            </div>
        </div>
    </section>
</div>
