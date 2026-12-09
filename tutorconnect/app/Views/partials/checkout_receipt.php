<?php
/**
 * Shared payment success / receipt card for course and subscription checkouts.
 *
 * Expected variables:
 * - string  $rcBadge          e.g. "Payment confirmed"
 * - string  $rcTitle          e.g. "You're enrolled!"
 * - string  $rcMessageHtml    Safe HTML sentence under the title
 * - array   $rcRows           List of ['label' => '', 'html' => '<safe html>', 'mono' => bool]
 * - string  $rcExtraHtml      Optional safe HTML rendered under the receipt box (e.g. confirmed sessions)
 * - string  $rcPrimaryLabel / $rcPrimaryHref / $rcPrimaryIcon
 * - ?string $rcSecondaryLabel / $rcSecondaryHref
 */
$rcBadge = (string) ($rcBadge ?? 'Payment confirmed');
$rcTitle = (string) ($rcTitle ?? '');
$rcMessageHtml = (string) ($rcMessageHtml ?? '');
$rcRows = is_array($rcRows ?? null) ? $rcRows : [];
$rcExtraHtml = (string) ($rcExtraHtml ?? '');
$rcPrimaryLabel = (string) ($rcPrimaryLabel ?? 'Continue');
$rcPrimaryHref = (string) ($rcPrimaryHref ?? url());
$rcPrimaryIcon = (string) ($rcPrimaryIcon ?? 'bi-arrow-right');
$rcSecondaryLabel = isset($rcSecondaryLabel) ? (string) $rcSecondaryLabel : '';
$rcSecondaryHref = isset($rcSecondaryHref) ? (string) $rcSecondaryHref : '';
?>
<div class="row justify-content-center py-3">
    <div class="col-12 col-md-9 col-lg-7">
        <section class="tc-card tc-receipt p-4 p-md-5" aria-labelledby="receiptTitle">
            <div class="d-none d-print-block tc-receipt-print-brand">
                <strong><?= e(APP_NAME) ?></strong> &middot; Payment receipt
            </div>

            <div class="text-center">
                <svg class="tc-check-anim" viewBox="0 0 52 52" width="72" height="72" role="img" aria-label="Success">
                    <circle class="tc-check-circle" cx="26" cy="26" r="24" fill="none" />
                    <path class="tc-check-mark" fill="none" d="M14 27l8 8 16-17" />
                </svg>
                <div><span class="tc-badge tc-badge-confirmed mb-2"><?= e($rcBadge) ?></span></div>
                <h1 id="receiptTitle" class="tc-serif-title mb-2"><?= e($rcTitle) ?></h1>
                <p class="text-body-secondary mb-4"><?= $rcMessageHtml ?></p>
            </div>

            <div class="tc-video-meta-box rounded-3 p-3 p-md-4 text-start mb-4">
                <h2 class="h6 fw-bold mb-3">Receipt</h2>
                <dl class="row mb-0 small g-2">
                    <?php foreach ($rcRows as $row): ?>
                        <dt class="col-5 text-body-secondary fw-normal"><?= e((string) ($row['label'] ?? '')) ?></dt>
                        <dd class="col-7 text-end mb-0<?= !empty($row['mono']) ? ' font-monospace fw-semibold' : '' ?>"><?= (string) ($row['html'] ?? '') ?></dd>
                    <?php endforeach; ?>
                </dl>
            </div>

            <?= $rcExtraHtml ?>

            <div class="d-grid gap-2 d-print-none">
                <a href="<?= e($rcPrimaryHref) ?>" class="btn btn-primary btn-lg tc-touch-btn">
                    <i class="bi <?= e($rcPrimaryIcon) ?> me-1" aria-hidden="true"></i><?= e($rcPrimaryLabel) ?>
                </a>
                <button type="button" class="btn btn-outline-secondary tc-touch-btn" data-print-receipt>
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Download receipt
                </button>
                <?php if ($rcSecondaryLabel !== '' && $rcSecondaryHref !== ''): ?>
                    <a href="<?= e($rcSecondaryHref) ?>" class="btn btn-link text-decoration-none tc-touch-btn"><?= e($rcSecondaryLabel) ?></a>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
<?php
unset($rcBadge, $rcTitle, $rcMessageHtml, $rcRows, $rcExtraHtml, $rcPrimaryLabel, $rcPrimaryHref, $rcPrimaryIcon, $rcSecondaryLabel, $rcSecondaryHref);
