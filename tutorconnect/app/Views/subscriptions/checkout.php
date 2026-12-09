<?php
/**
 * Monthly Subscription Simulated Checkout Page (GET /subscribe/checkout/{id}).
 * Price and dates are read strictly from the database.
 * Demo card inputs have NO name attributes and are never submitted to the server.
 */

$sub = $subscription ?? [];
$subId = (int) ($sub['id'] ?? 0);
$tutorId = (int) ($sub['tutor_id'] ?? 0);
$tutorName = (string) ($sub['tutor_name'] ?? 'Verified tutor');
$classesTotal = (int) ($sub['classes_total'] ?? 12);
$sessionMinutes = (int) ($sub['session_minutes'] ?? 60);
$price = (float) ($sub['price'] ?? 0);
$perClass = (float) ($sub['per_class_price'] ?? 0);
$priceFormatted = money($price);
$status = (string) ($sub['status'] ?? 'pending_payment');
$sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
$ttlMinutes = (int) ($ttlMinutes ?? 15);
$isExpired = ($status === 'expired' || $status === 'cancelled');
?>

<div class="mb-3">
    <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to <?= e($tutorName) ?>
    </a>
</div>

<section class="mb-4">
    <h1 class="tc-serif-title mb-1">Monthly plan checkout</h1>
    <p class="text-body-secondary mb-0">
        <?= $isExpired
            ? 'This reservation hold has expired and its time slots were released.'
            : "Your {$classesTotal} class slots are held for {$ttlMinutes} minutes. Complete simulated payment to confirm them." ?>
    </p>
</section>

<?php if ($isExpired): ?>
    <div class="tc-card p-4 p-md-5 text-center">
        <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
            <i class="bi bi-hourglass-bottom"></i>
        </div>
        <h2 class="tc-section-serif h4 mb-2">Reservation hold expired</h2>
        <p class="text-body-secondary mb-4">
            Unpaid monthly plan reservations expire automatically after <?= $ttlMinutes ?> minutes so other students can book those times.
        </p>
        <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="btn btn-primary tc-touch-btn">
            <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>Choose a new schedule
        </a>
    </div>
<?php else: ?>
    <div class="alert tc-alert tc-alert-info mb-4" role="note">
        <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body">
            <strong>Simulated payment &mdash; no real money is charged.</strong>
            This is a demo checkout. Card fields below are for demonstration only, have no <code>name</code> attributes, and are never sent to or stored on the server.
        </div>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Left: Simulated Card Payment Form (same style as course checkout) -->
        <div class="col-12 col-lg-7">
            <div class="tc-card p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h5 fw-bold mb-0">Simulated payment details</h2>
                    <span class="tc-badge tc-badge-neutral">Demo mode</span>
                </div>

                <div id="subPayError" class="alert alert-danger py-2 px-3 small mb-3 d-none" role="alert" aria-live="polite"></div>

                <form
                    id="subscriptionCheckoutForm"
                    data-subscription-id="<?= $subId ?>"
                    data-pay-url="<?= e(url('api/subscriptions/' . $subId . '/pay')) ?>"
                    novalidate
                >
                    <div class="mb-3">
                        <label for="simSubCardName" class="form-label fw-medium">Cardholder name</label>
                        <input
                            type="text"
                            id="simSubCardName"
                            class="form-control tc-touch-input"
                            placeholder="Noyon"
                            autocomplete="off"
                            required
                        >
                        <div class="invalid-feedback">Please enter a name for this demo checkout.</div>
                    </div>

                    <div class="mb-3">
                        <label for="simSubCardNumber" class="form-label fw-medium">Card number (demo only)</label>
                        <div class="input-group">
                            <span class="input-group-text" aria-hidden="true"><i class="bi bi-credit-card"></i></span>
                            <input
                                type="text"
                                id="simSubCardNumber"
                                class="form-control tc-touch-input"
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
                            <label for="simSubCardExpiry" class="form-label fw-medium">Expiry (MM/YY)</label>
                            <input
                                type="text"
                                id="simSubCardExpiry"
                                class="form-control tc-touch-input"
                                inputmode="numeric"
                                maxlength="5"
                                placeholder="12/28"
                                autocomplete="off"
                                required
                            >
                            <div class="invalid-feedback">Enter MM/YY (e.g. 12/28).</div>
                        </div>
                        <div class="col-6">
                            <label for="simSubCardCvc" class="form-label fw-medium">CVC</label>
                            <input
                                type="text"
                                id="simSubCardCvc"
                                class="form-control tc-touch-input"
                                inputmode="numeric"
                                maxlength="4"
                                placeholder="123"
                                autocomplete="off"
                                required
                            >
                            <div class="invalid-feedback">Enter 3 or 4 digits.</div>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" id="subPayNowBtn" class="btn btn-primary btn-lg tc-touch-btn">
                            <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>
                            <span>Pay <?= e($priceFormatted) ?> (Simulated)</span>
                        </button>
                        <p class="small text-body-secondary text-center mb-0">
                            No real charge will be made. All <?= $classesTotal ?> sessions will be confirmed immediately.
                        </p>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right: Order Summary (DB-verified price + exact reserved dates) -->
        <div class="col-12 col-lg-5">
            <aside class="tc-card p-4 tc-sticky-card" aria-label="Subscription summary">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h5 fw-bold mb-0">Plan summary</h2>
                    <span class="tc-chip-teal small"><?= $classesTotal ?> classes</span>
                </div>

                <div class="mb-3 pb-3 border-bottom">
                    <div class="fw-bold"><?= e($tutorName) ?></div>
                    <div class="small text-body-secondary">
                        <?= $classesTotal ?> classes / month &middot; <?= $sessionMinutes ?> min each (= <?= e(money($perClass)) ?>/class)
                    </div>
                    <div class="small text-body-secondary mt-1">
                        <?= e((string) ($sub['start_date'] ?? '')) ?> &rarr; <?= e((string) ($sub['end_date'] ?? '')) ?> (GMT+6)
                    </div>
                </div>

                <div class="mb-3 pb-3 border-bottom">
                    <div class="small fw-semibold mb-2">Reserved class dates (<?= count($sessions) ?>)</div>
                    <ul class="tc-review-dates-list list-unstyled mb-0">
                        <?php foreach ($sessions as $s): ?>
                            <li class="tc-review-date-item">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="tc-review-date-idx"><?= (int) $s['index'] ?></span>
                                    <span class="text-truncate">
                                        <?= e((string) $s['day_label']) ?> &middot; <?= e((string) $s['start_time']) ?>&ndash;<?= e((string) $s['end_time']) ?>
                                    </span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2 small text-body-secondary">
                    <span>Monthly plan</span>
                    <span><?= e($priceFormatted) ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3 small text-body-secondary">
                    <span>Platform fee</span>
                    <span><?= e(money(0)) ?></span>
                </div>

                <div class="d-flex justify-content-between align-items-baseline pt-3 border-top">
                    <span class="fw-bold">Total</span>
                    <span class="h4 fw-bold mb-0 tc-currency"><?= e($priceFormatted) ?></span>
                </div>
            </aside>
        </div>
    </div>

    <script src="<?= e(asset('js/subscription-checkout.js')) ?>"></script>
<?php endif; ?>
