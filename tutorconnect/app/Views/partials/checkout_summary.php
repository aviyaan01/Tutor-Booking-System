<?php
/**
 * Shared order summary for /checkout/{courseId} and /subscribe/checkout/{id}.
 * Mobile: collapsible bar at the top showing the total. Desktop (>=lg): always open, sticky.
 *
 * Expected variables:
 * - string  $csTitle       Item title (clamped to 2 lines)
 * - string  $csTutorName   Tutor name
 * - ?string $csThumbUrl    Real course thumbnail URL (course checkout)
 * - ?string $csAvatarUrl   Tutor avatar URL (plan checkout)
 * - array   $csMeta        List of ['icon' => 'bi-...', 'text' => '...']
 * - string  $csDateRange   Optional date range text (plans)
 * - array   $csRows        List of ['label' => '', 'html' => '<money html>', 'rowId' => '', 'amountId' => '', 'hidden' => bool, 'class' => '']
 * - float   $csFee         Platform fee (row shown only when > 0)
 * - float   $csTotal       Total to pay
 * - bool    $csCoupon      Show the collapsed "Have a coupon?" block
 */
$csTitle = (string) ($csTitle ?? '');
$csTutorName = (string) ($csTutorName ?? '');
$csThumbUrl = isset($csThumbUrl) && trim((string) $csThumbUrl) !== '' ? (string) $csThumbUrl : '';
$csAvatarUrl = isset($csAvatarUrl) && trim((string) $csAvatarUrl) !== '' ? (string) $csAvatarUrl : '';
$csMeta = is_array($csMeta ?? null) ? $csMeta : [];
$csDateRange = (string) ($csDateRange ?? '');
$csRows = is_array($csRows ?? null) ? $csRows : [];
$csFee = (float) ($csFee ?? 0);
$csTotal = (float) ($csTotal ?? 0);
$csCoupon = !empty($csCoupon);
$csInitial = mb_strtoupper(mb_substr(trim((string) (isset($csInitialText) && $csInitialText !== '' ? $csInitialText : ($csTitle !== '' ? $csTitle : $csTutorName))), 0, 1)) ?: 'T';
$csRound = !empty($csRound);
$csMethods = \App\Services\PaymentMethods::list();
$csDefaultMethodLabel = \App\Services\PaymentMethods::label($csMethods[0] ?? 'card');
?>
<aside class="tc-card tc-order-summary" aria-label="Order summary">
    <button
        type="button"
        class="tc-order-toggle d-lg-none collapsed"
        data-bs-toggle="collapse"
        data-bs-target="#orderSummaryBody"
        aria-expanded="false"
        aria-controls="orderSummaryBody"
    >
        <span class="d-inline-flex align-items-center gap-2">
            <i class="bi bi-bag" aria-hidden="true"></i>
            <span class="fw-semibold">Order summary</span>
            <i class="bi bi-chevron-down tc-order-chevron" aria-hidden="true"></i>
        </span>
        <span class="fw-bold tc-money" id="summaryTotalMobile"><?= e(money($csTotal)) ?></span>
    </button>

    <div id="orderSummaryBody" class="collapse d-lg-block">
        <div class="p-4">
            <h2 class="h5 fw-bold mb-3 d-none d-lg-block">Order summary</h2>

            <div class="d-flex gap-3 mb-3 pb-3 border-bottom">
                <?php if ($csAvatarUrl !== ''): ?>
                    <img
                        src="<?= e($csAvatarUrl) ?>"
                        alt=""
                        width="64"
                        height="64"
                        class="tc-order-avatar flex-shrink-0"
                    >
                <?php elseif ($csThumbUrl !== ''): ?>
                    <img
                        src="<?= e($csThumbUrl) ?>"
                        alt=""
                        width="112"
                        height="70"
                        class="tc-order-thumb flex-shrink-0"
                    >
                <?php else: ?>
                    <span class="tc-order-thumb tc-order-thumb-fallback<?= $csRound ? ' tc-order-thumb-round' : '' ?> flex-shrink-0" aria-hidden="true"><?= e($csInitial) ?></span>
                <?php endif; ?>

                <div class="min-w-0">
                    <div class="fw-bold tc-order-title"><?= e($csTitle) ?></div>
                    <?php if ($csTutorName !== ''): ?>
                        <div class="small text-body-secondary text-truncate">By <?= e($csTutorName) ?></div>
                    <?php endif; ?>
                    <?php foreach ($csMeta as $metaItem): ?>
                        <div class="small text-body-secondary">
                            <?php if (!empty($metaItem['icon'])): ?>
                                <i class="bi <?= e((string) $metaItem['icon']) ?> me-1" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?= e((string) ($metaItem['text'] ?? '')) ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($csDateRange !== ''): ?>
                        <div class="small text-body-secondary">
                            <i class="bi bi-calendar-range me-1" aria-hidden="true"></i><?= e($csDateRange) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php foreach ($csRows as $row): ?>
                <div
                    <?= !empty($row['rowId']) ? 'id="' . e((string) $row['rowId']) . '"' : '' ?>
                    class="d-flex justify-content-between align-items-center mb-2 small <?= e((string) ($row['class'] ?? 'text-body-secondary')) ?><?= !empty($row['hidden']) ? ' d-none' : '' ?>"
                >
                    <span><?= e((string) ($row['label'] ?? '')) ?></span>
                    <span <?= !empty($row['amountId']) ? 'id="' . e((string) $row['amountId']) . '"' : '' ?>><?= (string) ($row['html'] ?? '') ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ($csFee > 0): ?>
                <div class="d-flex justify-content-between align-items-center mb-2 small text-body-secondary">
                    <span>Platform fee</span>
                    <span><?= money_html($csFee) ?></span>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-2 small text-body-secondary">
                <span>Payment method</span>
                <span class="fw-medium text-body" id="summaryPaymentMethod"><?= e($csDefaultMethodLabel) ?></span>
            </div>

            <?php if ($csCoupon): ?>
                <div class="pt-2 pb-1 border-top mt-3">
                    <button
                        type="button"
                        class="btn btn-link p-0 text-decoration-none fw-medium tc-coupon-toggle collapsed"
                        data-bs-toggle="collapse"
                        data-bs-target="#couponCollapse"
                        aria-expanded="false"
                        aria-controls="couponCollapse"
                    >
                        <i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i>Have a coupon?
                    </button>
                    <div id="couponCollapse" class="collapse">
                        <label for="checkoutCouponInput" class="form-label small fw-semibold mt-2 mb-1">Coupon code</label>
                        <div class="input-group">
                            <input
                                type="text"
                                id="checkoutCouponInput"
                                class="form-control text-uppercase font-monospace tc-touch-input"
                                maxlength="30"
                                placeholder="Enter code"
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                aria-describedby="couponFeedback"
                            >
                            <button type="button" id="applyCouponBtn" class="btn btn-outline-primary tc-touch-btn">Apply</button>
                        </div>
                        <div id="couponFeedback" class="small mt-1 d-none" role="status" aria-live="polite"></div>
                        <div id="appliedCouponChip" class="d-flex d-none align-items-center justify-content-between gap-2 px-2 py-1 mt-2 rounded-2 bg-body-tertiary small">
                            <span>
                                <i class="bi bi-ticket-perforated-fill text-primary me-1" aria-hidden="true"></i>
                                <strong id="appliedCouponCodeLabel" class="font-monospace"></strong>
                            </span>
                            <button type="button" id="removeCouponBtn" class="btn btn-link btn-sm p-0 text-decoration-none text-danger">Remove</button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-baseline pt-3 mt-3 border-top">
                <span class="fw-bold">Total</span>
                <span class="h4 fw-bold mb-0 tc-money" id="summaryTotalPrice"><?= e(money($csTotal)) ?></span>
            </div>
        </div>
    </div>
</aside>
