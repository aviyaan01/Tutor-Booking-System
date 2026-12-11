<?php
/**
 * Course checkout (GET /checkout/{courseId}).
 * Layout + behaviour are shared with /subscribe/checkout/{id} via partials/checkout_summary.php,
 * partials/checkout_payment_form.php and public/assets/js/checkout.js.
 * The price shown here is display-only: the server re-reads it from the database inside the pay transaction.
 */

$course = $course ?? [];
$courseId = (int) ($course['id'] ?? 0);
$price = (float) ($course['price'] ?? 0);
$lessonCount = (int) ($course['lesson_count'] ?? 0);
$totalSeconds = (int) ($course['total_duration'] ?? 0);
$thumbUrl = !empty($course['thumbnail']) ? course_thumb_url((string) $course['thumbnail']) : '';

$csTitle = (string) ($course['title'] ?? 'Course');
$csTutorName = (string) ($course['tutor_name'] ?? 'Verified tutor');
$csThumbUrl = $thumbUrl;
$csAvatarUrl = '';
$csMeta = [['icon' => 'bi-collection-play', 'text' => $lessonCount . ' ' . ($lessonCount === 1 ? 'lesson' : 'lessons')]];
if ($totalSeconds > 0) {
    $mins = (int) round($totalSeconds / 60);
    $csMeta[] = ['icon' => 'bi-clock', 'text' => $mins >= 60 ? floor($mins / 60) . 'h ' . ($mins % 60) . 'm of video' : $mins . ' min of video'];
}
$csDateRange = '';
$csRows = [
    ['label' => 'Course price', 'html' => money_html($price), 'amountId' => 'summaryOriginalPrice'],
    ['label' => 'Coupon discount', 'html' => '-' . money_html(0), 'rowId' => 'summaryDiscountRow', 'amountId' => 'summaryDiscountAmount', 'hidden' => true, 'class' => 'text-success'],
];
$csFee = 0.0;
$csTotal = $price;
$csCoupon = true;
?>

<div class="mb-3">
    <a href="<?= e(url('courses/' . $courseId)) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to course
    </a>
</div>

<section class="mb-4">
    <h1 class="tc-serif-title mb-1">Checkout</h1>
    <p class="text-body-secondary mb-0">Complete your enrollment to unlock all lessons immediately.</p>
</section>

<div class="row g-4 align-items-start">
    <div class="col-12 col-lg-5 order-1 order-lg-2">
        <?php require dirname(__DIR__) . '/partials/checkout_summary.php'; ?>
    </div>
    <div class="col-12 col-lg-7 order-2 order-lg-1">
        <?php
        $pfMode = 'course';
        $pfPayPath = 'api/checkout/' . $courseId . '/pay';
        $pfCouponPath = 'api/checkout/' . $courseId . '/coupon';
        $pfTotal = $price;
        $pfInstantText = 'Instant access';
        $pfRestartUrl = url('courses/' . $courseId);
        $pfRestartLabel = 'Back to course';
        $pfAllowFree = true;
        require dirname(__DIR__) . '/partials/checkout_payment_form.php';
        ?>
    </div>
</div>

<script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
