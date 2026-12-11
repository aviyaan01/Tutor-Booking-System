<?php
/**
 * Admin Audit Log (GET /admin/audit-log).
 * Read-only paginated table of admin moderation actions and private document views.
 */

$activeAdminNav = $activeAdminNav ?? 'audit_log';
$audit = $audit ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 20, 'total_pages' => 1];
$items = is_array($audit['items'] ?? null) ? $audit['items'] : [];
$page = (int) ($audit['page'] ?? 1);
$totalPages = (int) ($audit['total_pages'] ?? 1);
$total = (int) ($audit['total'] ?? 0);
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Audit log</h1>
                <p class="tc-page-subtitle mb-0">Read-only record of verification decisions, revocations, and private identity document views.</p>
            </div>
            <div class="tc-page-actions">
                <a href="<?= e(url('admin/verification')) ?>" class="btn btn-outline-primary">
                    <i class="bi bi-patch-check me-1" aria-hidden="true"></i>Verification queue
                </a>
            </div>
        </header>

        <div class="card tc-card">
            <div class="card-body p-0">
                <?php if (empty($items)): ?>
                    <div class="tc-empty-state p-5 text-center">
                        <div class="tc-state-icon mx-auto mb-3">
                            <i class="bi bi-journal-text" aria-hidden="true"></i>
                        </div>
                        <h2 class="tc-section-serif h5 mb-1">No audit entries yet</h2>
                        <p class="small text-body-secondary mb-0">
                            Admin document views and verification decisions will appear here automatically.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th scope="col" class="ps-4">Time (UTC)</th>
                                    <th scope="col">Admin</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Target</th>
                                    <th scope="col" class="pe-4">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $entry): ?>
                                    <?php
                                    $action = (string) ($entry['action'] ?? '');
                                    $badgeClass = match ($action) {
                                        'verification_approve' => 'tc-badge-confirmed',
                                        'verification_reject', 'verification_revoke' => 'tc-badge-cancelled',
                                        default => 'tc-badge-pending',
                                    };
                                    $rawDetails = (string) ($entry['details'] ?? '');
                                    $displayDetails = $rawDetails;
                                    if ($rawDetails !== '' && str_starts_with($rawDetails, '{')) {
                                        $decoded = json_decode($rawDetails, true);
                                        if (is_array($decoded) && isset($decoded['reason'])) {
                                            $displayDetails = 'Reason: ' . (string) $decoded['reason'];
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td class="ps-4 text-nowrap text-body-secondary"><?= e((string) ($entry['created_at'] ?? '')) ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= e((string) ($entry['admin_name'] ?? 'Admin')) ?></div>
                                            <div class="text-body-secondary"><?= e((string) ($entry['admin_email'] ?? '')) ?></div>
                                        </td>
                                        <td><span class="tc-badge <?= e($badgeClass) ?>"><?= e($action) ?></span></td>
                                        <td class="text-nowrap">
                                            <code><?= e((string) ($entry['target_type'] ?? '')) ?>#<?= (int) ($entry['target_id'] ?? 0) ?></code>
                                        </td>
                                        <td class="pe-4"><?= e($displayDetails !== '' ? $displayDetails : '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3">
                    <div class="small text-body-secondary">
                        Showing page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> total entries)
                    </div>
                    <nav aria-label="Audit log pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('admin/audit-log') . '?page=' . max(1, $page - 1)) ?>">Previous</a>
                            </li>
                            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                                <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                                    <a class="page-link" href="<?= e(url('admin/audit-log') . '?page=' . $p) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('admin/audit-log') . '?page=' . min($totalPages, $page + 1)) ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
