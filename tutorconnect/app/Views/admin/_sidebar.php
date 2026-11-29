<?php
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => url('admin')],
    ['key' => 'tutors', 'label' => 'Tutors', 'icon' => 'bi-patch-check', 'href' => url('admin/tutors'), 'hasPendingBadge' => true],
    ['key' => 'users', 'label' => 'Users', 'icon' => 'bi-people', 'href' => url('admin/users')],
    ['key' => 'subjects', 'label' => 'Subjects', 'icon' => 'bi-book', 'href' => url('admin/subjects')],
];
?>
<aside class="col-12 col-lg-3" aria-label="Admin navigation">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent py-3">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-shield-lock-fill text-primary"></i>
                <span class="fw-bold small text-uppercase">Admin Panel</span>
            </div>
        </div>
        <nav class="list-group list-group-flush tc-admin-sidebar-nav" id="adminSidebarNav">
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = $activeAdminNav === $item['key']; ?>
                <a
                    href="<?= e($item['href']) ?>"
                    class="list-group-item list-group-item-action d-flex align-items-center justify-content-between py-2 px-3<?= $isActive ? ' active fw-semibold' : '' ?>"
                    <?= $isActive ? 'aria-current="page"' : '' ?>
                >
                    <span>
                        <i class="bi <?= e($item['icon']) ?> me-2" aria-hidden="true"></i><?= e($item['label']) ?>
                    </span>
                    <?php if (!empty($item['hasPendingBadge'])): ?>
                        <span id="sidebarPendingBadge" class="badge rounded-pill <?= $isActive ? 'bg-light text-primary' : 'bg-warning text-dark' ?> d-none">0</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</aside>
