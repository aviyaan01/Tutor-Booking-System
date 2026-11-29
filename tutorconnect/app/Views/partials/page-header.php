<?php
/**
 * Reusable page header partial.
 *
 * Usage in any view:
 *   $headerEyebrow = 'Student Portal';          // optional small coral eyebrow
 *   $headerTitle = 'My Bookings';               // required serif page title
 *   $headerSubtitle = 'Track upcoming sessions';// optional muted subtitle
 *   $headerActionLabel = 'Find a tutor';        // optional button label
 *   $headerActionUrl = url('tutors');           // optional button href
 *   $headerActionClass = 'btn btn-primary';     // optional button classes
 *   $headerActionIcon = 'bi-search';            // optional Bootstrap icon class
 *   $headerActionHtml = '';                     // optional custom right-side HTML
 *   require dirname(__DIR__) . '/partials/page-header.php';
 */
$headerEyebrow = $headerEyebrow ?? '';
$headerTitle = $headerTitle ?? ($pageTitle ?? '');
$headerSubtitle = $headerSubtitle ?? '';
$headerActionLabel = $headerActionLabel ?? '';
$headerActionUrl = $headerActionUrl ?? '';
$headerActionClass = $headerActionClass ?? 'btn btn-primary';
$headerActionIcon = $headerActionIcon ?? '';
$headerActionHtml = $headerActionHtml ?? '';
?>
<header class="tc-page-header">
    <div class="tc-page-header-text">
        <?php if ($headerEyebrow !== ''): ?>
            <span class="tc-eyebrow mb-1"><?= e($headerEyebrow) ?></span>
        <?php endif; ?>
        <h1 class="tc-page-title mb-0"><?= e($headerTitle) ?></h1>
        <?php if ($headerSubtitle !== ''): ?>
            <p class="tc-page-subtitle mb-0"><?= e($headerSubtitle) ?></p>
        <?php endif; ?>
    </div>

    <?php if ($headerActionHtml !== ''): ?>
        <div class="tc-page-actions">
            <?= $headerActionHtml ?>
        </div>
    <?php elseif ($headerActionLabel !== '' && $headerActionUrl !== ''): ?>
        <div class="tc-page-actions">
            <a href="<?= e($headerActionUrl) ?>" class="<?= e($headerActionClass) ?>">
                <?php if ($headerActionIcon !== ''): ?>
                    <i class="bi <?= e($headerActionIcon) ?>" aria-hidden="true"></i>
                <?php endif; ?>
                <span><?= e($headerActionLabel) ?></span>
            </a>
        </div>
    <?php endif; ?>
</header>
