<?php
/** @var array<string, mixed> $profile */
/** @var bool $isVerified */
/** @var array<int, ?array<string, mixed>> $plansByCount */
/** @var bool $trialEnabledFlag */
/** @var float $trialRate */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $submittedPost */

$profile = $profile ?? [];
$isVerified = !empty($isVerified);
$plansByCount = $plansByCount ?? [12 => null, 15 => null];
$trialEnabledFlag = (bool) ($trialEnabledFlag ?? true);
$trialRate = (float) ($trialRate ?? 0);
$errors = $errors ?? [];
$submittedPost = $submittedPost ?? null;
$currSym = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳';

$headerEyebrow = 'Tutor pricing';
$headerTitle = 'Monthly Plans';
$headerSubtitle = 'Offer structured 12-class and 15-class monthly plans so students can commit to consistent progress.';
$headerActionLabel = 'Tutor dashboard';
$headerActionUrl = url('tutor/dashboard');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-grid-1x2';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<?php if (!$isVerified): ?>
    <div class="alert tc-alert tc-alert-warning mb-4" role="alert">
        <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body">
            <div class="fw-semibold mb-1">Verification required to publish plans</div>
            <div class="small mb-2">Only verified tutors can publish monthly plans. Complete your verification first, then return here to enable your plans.</div>
            <a href="<?= e(url('tutor/verification')) ?>" class="btn btn-sm btn-primary">Go to Verification Center</a>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($errors['general'])): ?>
    <div class="alert tc-alert tc-alert-danger mb-4" role="alert">
        <i class="bi bi-exclamation-circle-fill tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body"><?= e($errors['general']) ?></div>
    </div>
<?php endif; ?>

<form method="POST" action="<?= e(url('tutor/plans')) ?>" id="tutorPlansForm" novalidate>
    <?= csrf_field() ?>

    <div class="row g-4 mb-4">
        <?php foreach ([12, 15] as $cpm): ?>
            <?php
            $prefix = 'plan_' . $cpm;
            $existing = $plansByCount[$cpm] ?? null;
            $isActive = $submittedPost !== null
                ? !empty($submittedPost[$prefix . '_active'])
                : ($existing !== null ? !empty($existing['active']) : false);
            $priceVal = $submittedPost !== null
                ? trim((string) ($submittedPost[$prefix . '_price'] ?? ''))
                : ($existing !== null ? rtrim(rtrim(number_format((float) $existing['price'], 2, '.', ''), '0'), '.') : '');
            $minutesVal = $submittedPost !== null
                ? (int) ($submittedPost[$prefix . '_minutes'] ?? 60)
                : ($existing !== null ? (int) $existing['session_minutes'] : 60);
            $perClassPreview = (is_numeric($priceVal) && (float) $priceVal > 0)
                ? money(round(((float) $priceVal) / $cpm, 2))
                : '—';
            ?>
            <div class="col-12 col-lg-6">
                <section class="tc-card p-4 h-100 tc-plan-editor-card" data-plan-card="<?= $cpm ?>" aria-labelledby="planHeading<?= $cpm ?>">
                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3 pb-3 border-bottom">
                        <div>
                            <span class="tc-chip tc-chip-teal mb-2"><?= $cpm === 12 ? 'Standard pace' : 'Intensive pace' ?></span>
                            <h2 id="planHeading<?= $cpm ?>" class="h4 tc-serif-title mb-1"><?= $cpm ?> classes / month</h2>
                            <p class="small text-body-secondary mb-0">
                                <?= $cpm === 12 ? 'Ideal for 3 classes per week over 4 weeks.' : 'Ideal for 3–4 classes per week for faster mastery.' ?>
                            </p>
                        </div>

                        <div class="form-check form-switch m-0 pt-1">
                            <input
                                class="form-check-input js-plan-toggle"
                                type="checkbox"
                                role="switch"
                                id="<?= e($prefix) ?>_active"
                                name="<?= e($prefix) ?>_active"
                                value="1"
                                data-plan-classes="<?= $cpm ?>"
                                <?= $isActive ? 'checked' : '' ?>
                                <?= !$isVerified ? 'disabled' : '' ?>
                            >
                            <label class="form-check-label small fw-semibold" for="<?= e($prefix) ?>_active">
                                Enable
                            </label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="<?= e($prefix) ?>_price" class="form-label small fw-semibold">
                            Monthly price (<?= e($currSym) ?> BDT)
                        </label>
                        <div class="input-group">
                            <span class="input-group-text" aria-hidden="true"><?= e($currSym) ?></span>
                            <input
                                type="number"
                                id="<?= e($prefix) ?>_price"
                                name="<?= e($prefix) ?>_price"
                                class="form-control js-plan-price-input<?= isset($errors[$prefix . '_price']) ? ' is-invalid' : '' ?>"
                                min="500"
                                max="50000"
                                step="50"
                                value="<?= e($priceVal) ?>"
                                placeholder="<?= $cpm === 12 ? 'e.g. 6000' : 'e.g. 7200' ?>"
                                data-plan-classes="<?= $cpm ?>"
                                <?= !$isVerified ? 'disabled' : '' ?>
                            >
                            <div class="invalid-feedback"><?= e($errors[$prefix . '_price'] ?? '') ?></div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1 small">
                            <span class="text-body-secondary">Range: <?= money_html(500) ?> – <?= money_html(50000) ?></span>
                            <span
                                class="fw-semibold text-primary js-per-class-helper"
                                id="perClassHelper<?= $cpm ?>"
                                aria-live="polite"
                            >= <?= e($perClassPreview) ?> per class</span>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label for="<?= e($prefix) ?>_minutes" class="form-label small fw-semibold">
                            Session length
                        </label>
                        <select
                            id="<?= e($prefix) ?>_minutes"
                            name="<?= e($prefix) ?>_minutes"
                            class="form-select<?= isset($errors[$prefix . '_minutes']) ? ' is-invalid' : '' ?>"
                            <?= !$isVerified ? 'disabled' : '' ?>
                        >
                            <?php foreach ([30, 45, 60, 90] as $mins): ?>
                                <option value="<?= $mins ?>" <?= $minutesVal === $mins ? 'selected' : '' ?>>
                                    <?= $mins ?> minutes
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= e($errors[$prefix . '_minutes'] ?? '') ?></div>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($trialEnabledFlag): ?>
        <?php
        $trialActive = $submittedPost !== null
            ? !empty($submittedPost['trial_active'])
            : ($trialRate > 0);
        $trialPriceVal = $submittedPost !== null
            ? trim((string) ($submittedPost['trial_price'] ?? ''))
            : ($trialRate > 0 ? rtrim(rtrim(number_format($trialRate, 2, '.', ''), '0'), '.') : '');
        ?>
        <section class="tc-card p-4 mb-4" aria-labelledby="trialPlanHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div>
                    <span class="tc-chip mb-1">Optional</span>
                    <h2 id="trialPlanHeading" class="h5 fw-bold mb-1">Trial session (1 hour)</h2>
                    <p class="small text-body-secondary mb-0">
                        Let new students book a one-time 1-hour trial session before committing to a monthly plan.
                    </p>
                </div>
                <div class="form-check form-switch m-0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="trial_active"
                        name="trial_active"
                        value="1"
                        <?= $trialActive ? 'checked' : '' ?>
                        <?= !$isVerified ? 'disabled' : '' ?>
                    >
                    <label class="form-check-label small fw-semibold" for="trial_active">Offer trial session</label>
                </div>
            </div>

            <div class="row g-3" id="trialPriceWrap">
                <div class="col-12 col-sm-6 col-md-4">
                    <label for="trial_price" class="form-label small fw-semibold">Trial price (<?= e($currSym) ?> BDT)</label>
                    <div class="input-group">
                        <span class="input-group-text" aria-hidden="true"><?= e($currSym) ?></span>
                        <input
                            type="number"
                            id="trial_price"
                            name="trial_price"
                            class="form-control<?= isset($errors['trial_price']) ? ' is-invalid' : '' ?>"
                            min="<?= (int) (defined('MIN_HOURLY_RATE') ? MIN_HOURLY_RATE : 100) ?>"
                            max="<?= (int) (defined('MAX_HOURLY_RATE') ? MAX_HOURLY_RATE : 20000) ?>"
                            step="50"
                            value="<?= e($trialPriceVal) ?>"
                            placeholder="e.g. 500"
                            <?= !$isVerified ? 'disabled' : '' ?>
                        >
                        <div class="invalid-feedback"><?= e($errors['trial_price'] ?? '') ?></div>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <div id="plansClientError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert" aria-live="polite"></div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <p class="small text-body-secondary mb-0">
            At least one monthly plan must be enabled for your profile to appear as bookable.
        </p>
        <button
            type="submit"
            id="savePlansBtn"
            class="btn btn-primary btn-lg"
            <?= !$isVerified ? 'disabled' : '' ?>
        >
            <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save monthly plans
        </button>
    </div>
</form>

<script src="<?= e(asset('js/tutor-plans.js')) ?>" defer></script>
