<?php
/**
 * Simulated Checkout Page (GET /checkout/{courseId}).
 * Price is read strictly from the database. Fake card inputs have NO name attributes and are never submitted.
 */

$course = $course ?? [];
$courseId = (int) ($course['id'] ?? 0);
$price = (float) ($course['price'] ?? 0);
$priceFormatted = money($price);
$thumbUrl = !empty($course['thumbnail']) ? course_thumb_url((string) $course['thumbnail']) : '';
$lessonCount = (int) ($course['lesson_count'] ?? 0);
?>

<div class="mb-3">
    <a href="<?= e(url('courses/' . $courseId)) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to course
    </a>
</div>

<section class="mb-4">
    <h1 class="tc-serif-title mb-1">Checkout</h1>
    <p class="text-body-secondary mb-0">Complete your simulated enrollment to unlock all lessons immediately.</p>
</section>

<div class="alert tc-alert tc-alert-info mb-4" role="note">
    <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
    <div class="tc-alert-body">
        <strong>Simulated payment &mdash; no real money is charged.</strong>
        This is a demo checkout. Card fields below are for demonstration only, have no <code>name</code> attributes, and are never sent to or stored on the server.
    </div>
</div>

<div class="row g-4 align-items-start">
    <!-- Left: Fake Card Payment Form -->
    <div class="col-12 col-lg-7">
        <div class="tc-card p-4">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h2 class="h5 fw-bold mb-0">Simulated payment details</h2>
                <span class="tc-badge tc-badge-neutral">Demo mode</span>
            </div>

            <form id="simulatedCheckoutForm" data-course-id="<?= $courseId ?>" data-original-price-formatted="<?= e($priceFormatted) ?>" novalidate>
                <div id="freeCouponNotice" class="alert tc-alert tc-alert-success d-none mb-4" role="status">
                    <i class="bi bi-check-circle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">
                        <strong>100% discount applied!</strong> No payment details are needed &mdash; click below to enroll for free.
                    </div>
                </div>

                <div id="simCardFieldsWrap">
                    <div class="mb-3">
                    <label for="simCardName" class="form-label fw-medium">Cardholder name</label>
                    <input
                        type="text"
                        id="simCardName"
                        class="form-control"
                        placeholder="Noyon"
                        autocomplete="off"
                        required
                    >
                    <div class="invalid-feedback">Please enter a name for this demo checkout.</div>
                </div>

                <div class="mb-3">
                    <label for="simCardNumber" class="form-label fw-medium">Card number (demo only)</label>
                    <div class="input-group">
                        <span class="input-group-text" aria-hidden="true"><i class="bi bi-credit-card"></i></span>
                        <input
                            type="text"
                            id="simCardNumber"
                            class="form-control"
                            inputmode="numeric"
                            maxlength="19"
                            placeholder="4242 4242 4242 4242"
                            autocomplete="off"
                            required
                        >
                        <div class="invalid-feedback">Enter any 16-digit test number (e.g. 4242 4242 4242 4242).</div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <label for="simCardExpiry" class="form-label fw-medium">Expiry (MM/YY)</label>
                        <input
                            type="text"
                            id="simCardExpiry"
                            class="form-control"
                            inputmode="numeric"
                            maxlength="5"
                            placeholder="12/28"
                            autocomplete="off"
                            required
                        >
                        <div class="invalid-feedback">Enter MM/YY (e.g. 12/28).</div>
                    </div>
                    <div class="col-6">
                        <label for="simCardCvc" class="form-label fw-medium">CVC</label>
                        <input
                            type="text"
                            id="simCardCvc"
                            class="form-control"
                            inputmode="numeric"
                            maxlength="4"
                            placeholder="123"
                            autocomplete="off"
                            required
                        >
                        <div class="invalid-feedback">Enter 3 or 4 digits.</div>
                    </div>
                </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" id="payNowBtn" class="btn btn-primary btn-lg">
                        <i class="bi bi-lock-fill me-1" aria-hidden="true"></i><span id="payNowBtnLabel">Pay <?= e($priceFormatted) ?> (Simulated)</span>
                    </button>
                    <p class="small text-body-secondary text-center mb-0">
                        No real charge will be made. Instant lifetime access upon confirmation.
                    </p>
                </div>
            </form>
        </div>
    </div>

    <!-- Right: Order Summary (DB-verified price) -->
    <div class="col-12 col-lg-5">
        <aside class="tc-card p-4 tc-sticky-card" aria-label="Order summary">
            <h2 class="h5 fw-bold mb-3">Order summary</h2>

            <div class="d-flex gap-3 mb-3 pb-3 border-bottom">
                <div class="rounded-3 overflow-hidden flex-shrink-0" style="width: 96px; height: 60px;">
                    <?php if ($thumbUrl !== ''): ?>
                        <img
                            src="<?= e($thumbUrl) ?>"
                            alt="<?= e((string) $course['title']) ?>"
                            class="w-100 h-100 object-fit-cover"
                        >
                    <?php else: ?>
                        <div class="tc-course-thumb-placeholder d-flex align-items-center justify-content-center w-100 h-100">
                            <i class="bi bi-play-btn fs-4" aria-hidden="true"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <div class="fw-bold text-truncate"><?= e((string) $course['title']) ?></div>
                    <div class="small text-body-secondary">
                        By <?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
                    </div>
                    <div class="small text-body-secondary">
                        <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                    </div>
                </div>
            </div>

            <!-- Coupon Code Box -->
            <div class="mb-3 pb-3 border-bottom">
                <label for="checkoutCouponInput" class="form-label small fw-semibold mb-1">Have a coupon code?</label>
                <div class="input-group">
                    <input
                        type="text"
                        id="checkoutCouponInput"
                        class="form-control text-uppercase font-monospace"
                        maxlength="30"
                        placeholder="Enter code (e.g. WELCOME20)"
                        autocomplete="off"
                    >
                    <button type="button" id="applyCouponBtn" class="btn btn-outline-primary">Apply</button>
                </div>
                <div id="couponFeedback" class="small mt-1 d-none" role="status" aria-live="polite"></div>
                <div id="appliedCouponChip" class="d-none mt-2 d-flex align-items-center justify-content-between gap-2 px-2 py-1 rounded-2 bg-body-tertiary small">
                    <span>
                        <i class="bi bi-ticket-perforated-fill text-primary me-1" aria-hidden="true"></i>
                        <strong id="appliedCouponCodeLabel" class="font-monospace"></strong>
                    </span>
                    <button type="button" id="removeCouponBtn" class="btn btn-link btn-sm p-0 text-decoration-none text-danger">Remove</button>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2 small text-body-secondary">
                <span>Course price</span>
                <span id="summaryOriginalPrice"><?= e($priceFormatted) ?></span>
            </div>
            <div id="summaryDiscountRow" class="d-flex justify-content-between align-items-center mb-2 small text-success d-none">
                <span>Coupon discount</span>
                <span id="summaryDiscountAmount">-<?= e(money(0)) ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-3 small text-body-secondary">
                <span>Platform fee</span>
                <span><?= e(money(0)) ?></span>
            </div>

            <div class="d-flex justify-content-between align-items-baseline pt-3 border-top">
                <span class="fw-bold">Total</span>
                <span class="h4 fw-bold mb-0" id="summaryTotalPrice"><?= e($priceFormatted) ?></span>
            </div>
        </aside>
    </div>
</div>

<script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
