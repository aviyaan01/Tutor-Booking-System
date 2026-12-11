<?php
/** @var array $user */
/** @var string $activeAdminNav */
/** @var string $sectionTitle */
/** @var string $sectionSubtitle */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0"><?= e($sectionTitle ?? 'Admin section') ?></h1>
                <p class="tc-page-subtitle mb-0"><?= e($sectionSubtitle ?? '') ?></p>
            </div>
        </header>

        <div class="card tc-state-card text-center">
            <div class="card-body py-5 px-4">
                <div class="tc-state-icon mx-auto mb-3">
                    <i class="bi bi-tools" aria-hidden="true"></i>
                </div>
                <p class="fw-medium mb-3">This management screen is ready to be wired.</p>
                <a href="<?= e(url('admin')) ?>" class="btn btn-outline-primary">Back to dashboard</a>
            </div>
        </div>
    </section>
</div>
