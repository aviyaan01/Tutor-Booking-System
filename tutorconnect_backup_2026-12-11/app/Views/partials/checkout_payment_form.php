<?php
/**
 * Shared payment form for /checkout/{courseId} and /subscribe/checkout/{id}.
 * Card inputs intentionally have NO name attribute: they are validated in the browser only
 * and are never submitted to the server.
 *
 * Expected variables:
 * - string $pfMode             'course' | 'subscription'
 * - string $pfPayPath          API path relative to the base URL (no leading slash needed)
 * - string $pfCouponPath       Coupon API path (course only, optional)
 * - float  $pfTotal            Total shown on the pay button (display only; server recomputes)
 * - string $pfInstantText      e.g. "Instant access" / "Classes reserved for you"
 * - string $pfRestartUrl       Optional URL for a "start over" action after 4xx failures
 * - string $pfRestartLabel     Label for that action
 * - bool   $pfAllowFree        Course checkout: render the "100% discount" notice block
 */
$pfMode = ($pfMode ?? 'course') === 'subscription' ? 'subscription' : 'course';
$pfPayPath = (string) ($pfPayPath ?? '');
$pfCouponPath = (string) ($pfCouponPath ?? '');
$pfTotal = (float) ($pfTotal ?? 0);
$pfInstantText = (string) ($pfInstantText ?? 'Instant access');
$pfRestartUrl = (string) ($pfRestartUrl ?? '');
$pfRestartLabel = (string) ($pfRestartLabel ?? 'Start over');
$pfAllowFree = !empty($pfAllowFree);
$pfMethods = \App\Services\PaymentMethods::list();
if (empty($pfMethods)) {
    $pfMethods = ['card'];
}
$pfDefaultMethod = $pfMethods[0];
?>
<section class="tc-card p-4" aria-labelledby="paymentHeading">
    <h2 id="paymentHeading" class="h5 fw-bold mb-1">Payment details</h2>
    <p class="small text-body-secondary mb-3">All fields are required.</p>

    <div id="checkoutAlert" class="tc-checkout-alert" role="status" aria-live="polite" aria-atomic="true" tabindex="-1"></div>

    <form
        id="checkoutForm"
        novalidate
        autocomplete="on"
        data-mode="<?= e($pfMode) ?>"
        data-pay-path="<?= e($pfPayPath) ?>"
        data-coupon-path="<?= e($pfCouponPath) ?>"
        data-restart-url="<?= e($pfRestartUrl) ?>"
        data-restart-label="<?= e($pfRestartLabel) ?>"
        data-original-formatted="<?= e(money($pfTotal)) ?>"
        data-selected-method="<?= e($pfDefaultMethod) ?>"
    >
        <?php if ($pfAllowFree): ?>
            <div id="freeCouponNotice" class="alert tc-alert tc-alert-success d-none mb-3" role="status">
                <i class="bi bi-check-circle-fill tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">
                    <strong>100% discount applied.</strong> No payment details are needed. Click below to enroll for free.
                </div>
            </div>
        <?php endif; ?>

        <div id="paymentMethodWrap" class="mb-4">
            <span class="form-label fw-medium d-block mb-2" id="paymentMethodGroupLabel">Payment method</span>
            <div class="tc-method-grid" role="radiogroup" aria-label="Payment method">
                <?php foreach ($pfMethods as $pmKey): ?>
                    <?php
                    $isSelected = ($pmKey === $pfDefaultMethod);
                    $pmLabel = \App\Services\PaymentMethods::label($pmKey);
                    ?>
                    <label class="tc-method-card<?= $isSelected ? ' is-selected' : '' ?>" data-method="<?= e($pmKey) ?>">
                        <input
                            type="radio"
                            class="visually-hidden tc-method-radio"
                            name="tc_payment_method_choice"
                            value="<?= e($pmKey) ?>"
                            <?= $isSelected ? 'checked' : '' ?>
                        >
                        <span class="tc-method-card-inner">
                            <span class="d-inline-flex align-items-center gap-2 min-w-0">
                                <?php $pmSize = 'sm'; require __DIR__ . '/payment_method_badge.php'; ?>
                                <span class="tc-method-label text-truncate"><?= e($pmLabel) ?></span>
                            </span>
                            <i class="bi bi-check-circle-fill tc-method-check" aria-hidden="true"></i>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <fieldset id="cardFieldsWrap" class="border-0 p-0 m-0<?= $pfDefaultMethod !== 'card' ? ' d-none' : '' ?>" <?= $pfDefaultMethod !== 'card' ? 'disabled' : '' ?>>
            <div class="mb-3">
                <label for="ccName" class="form-label fw-medium">Name on card</label>
                <input
                    type="text"
                    id="ccName"
                    class="form-control tc-touch-input"
                    autocomplete="cc-name"
                    autocapitalize="words"
                    spellcheck="false"
                    maxlength="60"
                    placeholder="Full name as shown on the card"
                    aria-describedby="ccNameError"
                    required
                >
                <div class="tc-co-error" id="ccNameError"></div>
            </div>

            <div class="mb-3">
                <label for="ccNumber" class="form-label fw-medium">Card number</label>
                <div class="input-group tc-co-input-group">
                    <span class="input-group-text" aria-hidden="true"><i class="bi bi-credit-card" id="ccBrandIcon"></i></span>
                    <input
                        type="text"
                        id="ccNumber"
                        class="form-control tc-touch-input"
                        inputmode="numeric"
                        autocomplete="cc-number"
                        spellcheck="false"
                        maxlength="23"
                        placeholder="0000 0000 0000 0000"
                        aria-describedby="ccNumberError"
                        required
                    >
                </div>
                <div class="tc-co-error" id="ccNumberError"></div>
            </div>

            <div class="row g-3 mb-1">
                <div class="col-6">
                    <label for="ccExp" class="form-label fw-medium">Expiry date</label>
                    <input
                        type="text"
                        id="ccExp"
                        class="form-control tc-touch-input"
                        inputmode="numeric"
                        autocomplete="cc-exp"
                        spellcheck="false"
                        maxlength="5"
                        placeholder="MM/YY"
                        aria-describedby="ccExpError"
                        required
                    >
                    <div class="tc-co-error" id="ccExpError"></div>
                </div>
                <div class="col-6">
                    <label for="ccCvc" class="form-label fw-medium">Security code</label>
                    <input
                        type="password"
                        id="ccCvc"
                        class="form-control tc-touch-input"
                        inputmode="numeric"
                        autocomplete="cc-csc"
                        spellcheck="false"
                        maxlength="4"
                        placeholder="CVC"
                        aria-describedby="ccCvcError"
                        required
                    >
                    <div class="tc-co-error" id="ccCvcError"></div>
                </div>
            </div>
        </fieldset>

        <fieldset id="walletFieldsWrap" class="border-0 p-0 m-0<?= $pfDefaultMethod === 'card' ? ' d-none' : '' ?>" <?= $pfDefaultMethod === 'card' ? 'disabled' : '' ?>>
            <div class="mb-3">
                <label for="walletNumber" class="form-label fw-medium" id="walletNumberLabel">
                    <?= e(\App\Services\PaymentMethods::label($pfDefaultMethod)) ?> account number
                </label>
                <div class="input-group tc-co-input-group">
                    <span class="input-group-text" aria-hidden="true"><i class="bi bi-phone"></i></span>
                    <input
                        type="tel"
                        id="walletNumber"
                        class="form-control tc-touch-input"
                        inputmode="numeric"
                        autocomplete="tel-national"
                        spellcheck="false"
                        maxlength="<?= $pfDefaultMethod === 'rocket' ? '12' : '11' ?>"
                        placeholder="01XXXXXXXXX"
                        aria-describedby="walletNumberError walletNumberSteps"
                    >
                </div>
                <div class="tc-co-error" id="walletNumberError"></div>
            </div>

            <ol class="tc-wallet-steps list-unstyled mb-0 small text-body-secondary" id="walletNumberSteps">
                <li>1. Enter your <span class="js-wallet-method-name"><?= e(\App\Services\PaymentMethods::label($pfDefaultMethod)) ?></span> number.</li>
                <li>2. Press Pay.</li>
                <li>3. We confirm the payment and unlock access.</li>
            </ol>
        </fieldset>

        <div class="d-grid mt-4">
            <button type="submit" id="payNowBtn" class="btn btn-primary btn-lg tc-touch-btn tc-pay-btn">
                <i class="bi bi-lock-fill me-2" id="payNowIcon" aria-hidden="true"></i>
                <span class="spinner-border spinner-border-sm me-2 d-none" id="payNowSpinner" role="status" aria-hidden="true"></span>
                <span id="payNowBtnLabel">Pay <?= money_html($pfTotal) ?></span>
            </button>
        </div>

        <ul class="tc-trust-row list-unstyled mb-2">
            <li><i class="bi bi-lock-fill" aria-hidden="true"></i> Secure checkout</li>
            <li><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> <?= e($pfInstantText) ?></li>
        </ul>

        <?php if (function_exists('showPaymentTestNotice') && showPaymentTestNotice()): ?>
            <p class="small text-body-secondary text-center mb-0" id="paymentTestNotice">Test mode: no real money is charged.</p>
        <?php endif; ?>
    </form>
</section>

<!-- Wallet Confirmation Blocking Overlay (1.5-2.5s) -->
<div id="walletWaitOverlay" class="tc-wallet-overlay d-none" role="dialog" aria-modal="true" aria-labelledby="walletWaitTitle" aria-live="polite">
    <div class="tc-wallet-overlay-card tc-card p-4 text-center">
        <div class="spinner-border text-primary mb-3" role="status" aria-hidden="true"></div>
        <h3 id="walletWaitTitle" class="h5 fw-bold mb-2">Waiting for confirmation</h3>
        <p class="small text-body-secondary mb-3" id="walletWaitSubtitle">Confirming your payment...</p>
        <button type="button" id="walletWaitCancelBtn" class="btn btn-outline-secondary btn-sm tc-touch-btn px-4">
            Cancel
        </button>
    </div>
</div>
<?php
unset($pfMode, $pfPayPath, $pfCouponPath, $pfTotal, $pfInstantText, $pfRestartUrl, $pfRestartLabel, $pfAllowFree, $pfMethods, $pfDefaultMethod);
