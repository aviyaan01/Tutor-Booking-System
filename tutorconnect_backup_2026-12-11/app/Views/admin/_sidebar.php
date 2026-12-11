<?php
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
$pendingSubjectsCount = 0;
$unreadContactCount = 0;
try {
    $pendingSubjectsCount = (new \App\Models\Subject())->countPending();
} catch (\Throwable $se) {
    $pendingSubjectsCount = 0;
}
try {
    $unreadContactCount = (new \App\Models\ContactMessage())->countUnread();
} catch (\Throwable $ce) {
    $unreadContactCount = 0;
}
$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => url('admin')],
    ['key' => 'verification', 'label' => 'Verification', 'icon' => 'bi-patch-check', 'href' => url('admin/verification'), 'badgeId' => 'sidebarPendingBadge'],
    ['key' => 'courses', 'label' => 'Courses', 'icon' => 'bi-collection-play', 'href' => url('admin/courses'), 'badgeId' => 'sidebarPendingCoursesBadge'],
    ['key' => 'users', 'label' => 'Users', 'icon' => 'bi-people', 'href' => url('admin/users')],
    ['key' => 'subjects', 'label' => 'Subjects', 'icon' => 'bi-book', 'href' => url('admin/subjects'), 'badgeId' => 'sidebarPendingSubjectsBadge', 'initialCount' => $pendingSubjectsCount],
    ['key' => 'institutions', 'label' => 'Institutions', 'icon' => 'bi-building', 'href' => url('admin/institutions')],
    ['key' => 'locations', 'label' => 'Locations', 'icon' => 'bi-geo-alt', 'href' => url('admin/locations')],
    ['key' => 'messages', 'label' => 'Contact messages', 'icon' => 'bi-envelope', 'href' => url('admin/messages'), 'badgeId' => 'sidebarUnreadContactBadge', 'initialCount' => $unreadContactCount],
    ['key' => 'ai', 'label' => 'AI status', 'icon' => 'bi-cpu', 'href' => url('admin/ai')],
    ['key' => 'audit_log', 'label' => 'Audit log', 'icon' => 'bi-journal-text', 'href' => url('admin/audit-log')],
];
?>
<!-- Mobile Admin Menu trigger bar (< 992px) -->
<div class="col-12 d-lg-none">
    <button
        type="button"
        class="btn tc-admin-mobile-trigger w-100"
        data-bs-toggle="offcanvas"
        data-bs-target="#adminSidebarOffcanvas"
        aria-controls="adminSidebarOffcanvas"
    >
        <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
        <span>Admin navigation</span>
        <i class="bi bi-chevron-right ms-auto" aria-hidden="true"></i>
    </button>
</div>

<!-- Desktop Ink Sidebar / Mobile Offcanvas -->
<div class="col-12 col-lg-3">
    <aside
        class="offcanvas-lg offcanvas-start tc-admin-offcanvas"
        tabindex="-1"
        id="adminSidebarOffcanvas"
        aria-labelledby="adminSidebarLabel"
    >
        <div class="offcanvas-header tc-admin-offcanvas-header d-lg-none">
            <div class="d-flex align-items-center gap-2" id="adminSidebarLabel">
                <span class="tc-admin-brand-icon" aria-hidden="true"><i class="bi bi-shield-lock-fill"></i></span>
                <span class="fw-bold">Admin panel</span>
            </div>
            <button
                type="button"
                class="btn-close btn-close-white"
                data-bs-dismiss="offcanvas"
                data-bs-target="#adminSidebarOffcanvas"
                aria-label="Close admin menu"
            ></button>
        </div>

        <div class="offcanvas-body p-0">
            <div class="tc-admin-sidebar w-100">
                <div class="tc-admin-sidebar-head d-none d-lg-flex">
                    <span class="tc-admin-brand-icon" aria-hidden="true"><i class="bi bi-shield-lock-fill"></i></span>
                    <div>
                        <div class="tc-admin-sidebar-title">Admin panel</div>
                        <div class="tc-admin-sidebar-sub">TutorConnect</div>
                    </div>
                </div>

                <nav class="tc-admin-nav" id="adminSidebarNav" aria-label="Admin navigation">
                    <?php foreach ($navItems as $item): ?>
                        <?php $isActive = $activeAdminNav === $item['key']; ?>
                        <a
                            href="<?= e($item['href']) ?>"
                            class="tc-admin-nav-link<?= $isActive ? ' active' : '' ?>"
                            <?= $isActive ? 'aria-current="page"' : '' ?>
                        >
                            <span class="d-inline-flex align-items-center gap-2">
                                <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
                                <span><?= e($item['label']) ?></span>
                            </span>
                            <?php if (!empty($item['badgeId'])): ?>
                                <?php $initCnt = (int) ($item['initialCount'] ?? 0); ?>
                                <span
                                    id="<?= e($item['badgeId']) ?>"
                                    class="badge rounded-pill tc-badge-coral<?= $initCnt > 0 ? '' : ' d-none' ?>"
                                ><?= $initCnt ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>
    </aside>
</div>
