<?php
/** @var bool $isAdminMode */
/** @var array<int, array<string, mixed>> $courses */
/** @var array<int, array<string, mixed>> $coupons */
/** @var string $apiBase */

$isAdminMode = !empty($isAdminMode);
$courses = $courses ?? [];
$coupons = $coupons ?? [];
$apiBase = (string) ($apiBase ?? url('api/tutor/coupons'));

$headerEyebrow = $isAdminMode ? 'Administration' : 'Tutor tools';
$headerTitle = $isAdminMode ? 'Manage coupons' : 'Course coupons';
$headerSubtitle = $isAdminMode
    ? 'Create global promotional codes or course-specific discounts and monitor redemptions.'
    : 'Create and manage discount codes for your own paid courses.';
$headerActionLabel = $isAdminMode ? 'Admin panel' : 'My courses';
$headerActionUrl = url($isAdminMode ? 'admin' : 'tutor/courses');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = $isAdminMode ? 'bi-speedometer2' : 'bi-collection-play';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="row g-4 align-items-start" id="couponsManagerRoot" data-api-base="<?= e($apiBase) ?>" data-is-admin="<?= $isAdminMode ? '1' : '0' ?>">
    <!-- Create Coupon Form -->
    <div class="col-12 col-lg-4">
        <section class="tc-card p-4" aria-label="Create coupon">
            <h2 class="h5 fw-bold mb-3">Create coupon</h2>

            <?php if (!$isAdminMode && empty($courses)): ?>
                <div class="alert tc-alert tc-alert-info mb-0 small" role="note">
                    <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">
                        You do not have any paid courses yet. Create a paid course first before creating course coupons.
                    </div>
                </div>
            <?php else: ?>
                <form id="createCouponForm" novalidate>
                    <div class="mb-3">
                        <label for="couponCodeInput" class="form-label small fw-semibold">Code <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="couponCodeInput"
                            name="code"
                            class="form-control text-uppercase font-monospace"
                            maxlength="30"
                            placeholder="e.g. SAVE20"
                            autocomplete="off"
                            required
                        >
                        <div class="form-text">3–30 chars: letters, numbers, `-` or `_`.</div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="couponTypeSelect" class="form-label small fw-semibold">Type <span class="text-danger">*</span></label>
                            <select id="couponTypeSelect" name="type" class="form-select" required>
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed (<?= e(defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳') ?>)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="couponValueInput" class="form-label small fw-semibold">Value <span class="text-danger">*</span></label>
                            <input
                                type="number"
                                id="couponValueInput"
                                name="value"
                                class="form-control"
                                min="1"
                                max="100"
                                step="0.01"
                                placeholder="20"
                                required
                            >
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="couponCourseSelect" class="form-label small fw-semibold">
                            Scope <?= $isAdminMode ? '' : '<span class="text-danger">*</span>' ?>
                        </label>
                        <select id="couponCourseSelect" name="course_id" class="form-select" <?= $isAdminMode ? '' : 'required' ?>>
                            <?php if ($isAdminMode): ?>
                                <option value="">Global (all paid courses)</option>
                            <?php else: ?>
                                <option value="">Select one of your paid courses...</option>
                            <?php endif; ?>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int) $c['id'] ?>">
                                    <?= e((string) $c['title']) ?> (<?= e(money((float) ($c['price'] ?? 0))) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="couponMaxUsesInput" class="form-label small fw-semibold">Max uses</label>
                            <input
                                type="number"
                                id="couponMaxUsesInput"
                                name="max_uses"
                                class="form-control"
                                min="1"
                                step="1"
                                placeholder="Unlimited"
                            >
                        </div>
                        <div class="col-6">
                            <label for="couponExpiresInput" class="form-label small fw-semibold">Expires (UTC)</label>
                            <input
                                type="date"
                                id="couponExpiresInput"
                                name="expires_at"
                                class="form-control"
                                min="<?= e(gmdate('Y-m-d')) ?>"
                            >
                        </div>
                    </div>

                    <div id="createCouponError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>

                    <button type="submit" id="createCouponBtn" class="btn btn-primary w-100">
                        <i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i>Create coupon
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <!-- Existing Coupons List -->
    <div class="col-12 col-lg-8">
        <section class="tc-card p-4" aria-label="Existing coupons">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0">Existing coupons</h2>
                <span class="badge text-bg-secondary" id="couponsCountBadge"><?= count($coupons) ?></span>
            </div>

            <?php if (empty($coupons)): ?>
                <div id="couponsEmptyState">
                    <?php
                    $emptyVariant = 'courses';
                    $emptyTitle = 'No coupons yet';
                    $emptyMessage = $isAdminMode
                        ? 'Create a global or course-specific coupon on the left to offer discounts at checkout.'
                        : 'Create your first coupon code to offer percentage or fixed discounts on your courses.';
                    $emptyActionLabel = '';
                    $emptyActionHref = '';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="couponsTable">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Discount</th>
                                <th scope="col">Scope</th>
                                <th scope="col">Usage</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="couponsTableBody">
                            <?php foreach ($coupons as $cp): ?>
                                <?php
                                $isExpired = !empty($cp['expires_at']) && strtotime((string) $cp['expires_at'] . ' UTC') <= time();
                                $isExhausted = $cp['max_uses'] !== null && (int) $cp['used_count'] >= (int) $cp['max_uses'];
                                $discountText = $cp['type'] === 'percent'
                                    ? rtrim(rtrim(number_format((float) $cp['value'], 2), '0'), '.') . '% off'
                                    : money((float) $cp['value']) . ' off';
                                ?>
                                <tr data-coupon-row="<?= (int) $cp['id'] ?>">
                                    <td>
                                        <span class="fw-bold font-monospace"><?= e((string) $cp['code']) ?></span>
                                        <?php if (!empty($cp['expires_at'])): ?>
                                            <div class="small text-body-secondary">
                                                Exp: <?= e(gmdate('M j, Y', strtotime((string) $cp['expires_at'] . ' UTC'))) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="fw-semibold"><?= e($discountText) ?></span></td>
                                    <td>
                                        <?php if ($cp['course_id'] === null): ?>
                                            <span class="badge tc-badge-confirmed">Global</span>
                                        <?php else: ?>
                                            <span class="small"><?= e((string) ($cp['course_title'] ?? ('Course #' . (int) $cp['course_id']))) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?= (int) $cp['used_count'] ?> / <?= $cp['max_uses'] !== null ? (int) $cp['max_uses'] : '∞' ?>
                                    </td>
                                    <td>
                                        <?php if ($isExpired): ?>
                                            <span class="badge text-bg-secondary js-coupon-status">Expired</span>
                                        <?php elseif ($isExhausted): ?>
                                            <span class="badge text-bg-secondary js-coupon-status">Limit reached</span>
                                        <?php elseif ($cp['active']): ?>
                                            <span class="badge tc-badge-confirmed js-coupon-status">Active</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-secondary js-coupon-status">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm js-toggle-coupon-btn"
                                                data-coupon-id="<?= (int) $cp['id'] ?>"
                                                data-active="<?= $cp['active'] ? '1' : '0' ?>"
                                            ><?= $cp['active'] ? 'Disable' : 'Enable' ?></button>
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-delete-coupon-btn"
                                                data-coupon-id="<?= (int) $cp['id'] ?>"
                                                aria-label="Delete coupon <?= e((string) $cp['code']) ?>"
                                            >
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<script src="<?= e(asset('js/coupons.js')) ?>" defer></script>
