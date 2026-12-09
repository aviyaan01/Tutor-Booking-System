<?php
/**
 * Monthly subscription checkout (GET /subscribe/checkout/{id}).
 * Layout + behaviour are shared with /checkout/{courseId} via partials/checkout_summary.php,
 * partials/checkout_payment_form.php and public/assets/js/checkout.js.
 * Price and dates are read from the database; card inputs have no name attribute and are never submitted.
 */

$sub = $subscription ?? [];
$subId = (int) ($sub['id'] ?? 0);
$tutorId = (int) ($sub['tutor_id'] ?? 0);
$tutorName = (string) ($sub['tutor_name'] ?? 'Verified tutor');
$classesTotal = (int) ($sub['classes_total'] ?? 12);
$sessionMinutes = (int) ($sub['session_minutes'] ?? 60);
$price = (float) ($sub['price'] ?? 0);
$perClass = (float) ($sub['per_class_price'] ?? 0);
$status = (string) ($sub['status'] ?? 'pending_payment');
$sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
$ttlMinutes = (int) ($ttlMinutes ?? 15);
$isExpired = ($status === 'expired' || $status === 'cancelled');
$startDate = (string) ($sub['start_date'] ?? '');
$endDate = (string) ($sub['end_date'] ?? '');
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
            : "Your {$classesTotal} class slots are held for {$ttlMinutes} minutes. Complete payment to confirm them." ?>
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
    <?php
    $csTitle = $classesTotal . ' classes / month';
    $csTutorName = $tutorName;
    $csThumbUrl = '';
    $csAvatarUrl = !empty($sub['tutor_avatar']) ? upload_url((string) $sub['tutor_avatar']) : '';
    $csInitialText = $tutorName;
    $csRound = true;
    $csMeta = [
        ['icon' => 'bi-clock', 'text' => $classesTotal . ' classes, ' . $sessionMinutes . ' min each'],
        ['icon' => 'bi-tag', 'text' => money($perClass) . ' per class'],
    ];
    $csDateRange = $startDate !== '' ? $startDate . ' → ' . $endDate . ' (GMT+6)' : '';
    $csRows = [
        ['label' => 'Monthly plan', 'html' => money_html($price)],
    ];
    $csFee = 0.0;
    $csTotal = $price;
    $csCoupon = false;
    ?>
    <div class="row g-4 align-items-start">
        <div class="col-12 col-lg-5 order-1 order-lg-2">
            <?php require dirname(__DIR__) . '/partials/checkout_summary.php'; ?>

            <?php if (!empty($sessions)): ?>
                <section class="tc-card p-4 mt-3" aria-labelledby="reservedDatesHeading">
                    <h2 id="reservedDatesHeading" class="h6 fw-bold mb-2">Reserved class dates (<?= count($sessions) ?>)</h2>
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
                </section>
            <?php endif; ?>
        </div>
        <div class="col-12 col-lg-7 order-2 order-lg-1">
            <?php
            $pfMode = 'subscription';
            $pfPayPath = 'api/subscriptions/' . $subId . '/pay';
            $pfCouponPath = '';
            $pfTotal = $price;
            $pfInstantText = 'Classes reserved for you';
            $pfRestartUrl = url('tutors/' . $tutorId);
            $pfRestartLabel = 'Choose a new schedule';
            $pfAllowFree = false;
            require dirname(__DIR__) . '/partials/checkout_payment_form.php';
            ?>
        </div>
    </div>

    <script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
<?php endif; ?>
