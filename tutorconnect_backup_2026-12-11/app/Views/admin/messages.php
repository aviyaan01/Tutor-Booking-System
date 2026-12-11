<?php
/**
 * Admin Contact Messages Inbox (GET /admin/messages).
 * @var array<int, array<string, mixed>> $messages
 * @var array<string, mixed> $pagination
 * @var string $filter
 */
$activeAdminNav = $activeAdminNav ?? 'messages';
$filter = $filter ?? 'all';
$messages = is_array($messages ?? null) ? $messages : [];
$pagination = is_array($pagination ?? null) ? $pagination : ['total' => 0, 'unread_count' => 0, 'page' => 1, 'total_pages' => 1];
$unreadCount = (int) ($pagination['unread_count'] ?? 0);
$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Contact messages</h1>
                <p class="tc-page-subtitle mb-0">Review inquiries submitted through the public /contact page.</p>
            </div>
            <div class="tc-page-actions">
                <span class="tc-chip-coral">
                    <?= $unreadCount ?> unread
                </span>
            </div>
        </header>

        <!-- Filter tabs: All / Unread / Read -->
        <div class="d-flex flex-wrap gap-2 mb-4" role="navigation" aria-label="Filter contact messages">
            <a href="<?= e(url('admin/messages?filter=all')) ?>" class="btn btn-sm tc-touch-btn d-inline-flex align-items-center <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                All
            </a>
            <a href="<?= e(url('admin/messages?filter=unread')) ?>" class="btn btn-sm tc-touch-btn d-inline-flex align-items-center <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                Unread (<?= $unreadCount ?>)
            </a>
            <a href="<?= e(url('admin/messages?filter=read')) ?>" class="btn btn-sm tc-touch-btn d-inline-flex align-items-center <?= $filter === 'read' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                Read
            </a>
        </div>

        <?php if (empty($messages)): ?>
            <?php
            $emptyVariant = 'inbox';
            $emptyHeadingTag = 'h2';
            $emptyTitle = 'No contact messages';
            $emptyMessage = $filter === 'unread'
                ? 'All contact inquiries have been marked as read.'
                : 'No messages have been submitted through the contact form yet.';
            $emptyActionLabel = 'Back to dashboard';
            $emptyActionHref = url('admin');
            $emptyActionClass = 'btn btn-outline-primary btn-sm';
            require dirname(__DIR__) . '/partials/empty-state.php';
            ?>
        <?php else: ?>
            <div class="vstack gap-3 mb-4">
                <?php foreach ($messages as $msg): ?>
                    <?php
                    $msgId = (int) ($msg['id'] ?? 0);
                    $isRead = !empty($msg['is_read']);
                    $createdLabel = !empty($msg['created_at'])
                        ? date('M j, Y \a\t H:i', strtotime((string) $msg['created_at'])) . ' UTC'
                        : '';
                    ?>
                    <article class="tc-card p-4<?= $isRead ? '' : ' tc-sub-hero-card' ?>" data-contact-msg-id="<?= $msgId ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h2 class="h6 fw-bold mb-0"><?= e((string) ($msg['subject'] ?? '')) ?></h2>
                                    <span class="badge <?= $isRead ? 'tc-badge-neutral' : 'tc-badge-open' ?>">
                                        <?= $isRead ? 'Read' : 'Unread' ?>
                                    </span>
                                </div>
                                <div class="small text-muted">
                                    From <strong><?= e((string) ($msg['name'] ?? '')) ?></strong>
                                    (<?= e((string) ($msg['email'] ?? '')) ?>) &middot; <?= e($createdLabel) ?>
                                </div>
                            </div>

                            <form method="POST" action="<?= e(url('admin/messages/' . $msgId . '/toggle-read')) ?>" class="flex-shrink-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="is_read" value="<?= $isRead ? '0' : '1' ?>">
                                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                <input type="hidden" name="page" value="<?= $currentPage ?>">
                                <button type="submit" class="btn btn-sm <?= $isRead ? 'btn-outline-secondary' : 'btn-outline-primary' ?> tc-touch-btn">
                                    <i class="bi <?= $isRead ? 'bi-envelope' : 'bi-envelope-open' ?> me-1" aria-hidden="true"></i>
                                    <?= $isRead ? 'Mark unread' : 'Mark read' ?>
                                </button>
                            </form>
                        </div>

                        <p class="small mb-0 text-body-secondary tc-review-comment">
                            <?= nl2br(e((string) ($msg['message'] ?? ''))) ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Contact messages pagination">
                    <ul class="pagination justify-content-center justify-content-sm-end mb-0 tc-pagination">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('admin/messages?filter=' . rawurlencode($filter) . '&page=' . max(1, $currentPage - 1))) ?>">Prev</a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e(url('admin/messages?filter=' . rawurlencode($filter) . '&page=' . $p)) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('admin/messages?filter=' . rawurlencode($filter) . '&page=' . min($totalPages, $currentPage + 1))) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
