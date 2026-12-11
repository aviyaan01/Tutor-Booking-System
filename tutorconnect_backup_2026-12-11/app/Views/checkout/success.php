<?php
/**
 * Course payment success / receipt (GET /checkout/{courseId}/success).
 */

$course = $course ?? [];
$enrollment = $enrollment ?? [];
$receipt = $receipt ?? null;

$courseId = (int) ($course['id'] ?? 0);
$reference = (string) ($receipt['reference'] ?? ('ENR-' . (int) ($enrollment['id'] ?? 0)));
$amount = $receipt !== null ? (float) ($receipt['amount'] ?? 0) : (float) ($enrollment['price_paid'] ?? 0);
$paidDateRaw = (string) ($receipt['created_at'] ?? ($enrollment['created_at'] ?? ''));
$paidDate = $paidDateRaw !== '' ? date('M j, Y \a\t g:i A', strtotime($paidDateRaw)) : date('M j, Y');
$courseTitle = (string) ($course['title'] ?? 'this course');
$payMethod = (string) ($receipt['method'] ?? '');
$payHint = isset($receipt['account_hint']) ? (string) $receipt['account_hint'] : null;
$paymentSummary = $amount <= 0
    ? 'Free enrollment'
    : \App\Services\PaymentMethods::formatSummary($payMethod !== '' ? $payMethod : 'card', $payHint);

$methodHtml = e($paymentSummary);
if ($amount > 0) {
    ob_start();
    $pmKey = $payMethod !== '' ? $payMethod : 'card';
    $pmSize = 'sm';
    require dirname(__DIR__) . '/partials/payment_method_badge.php';
    $badgeHtml = (string) ob_get_clean();
    $methodHtml = '<span class="d-inline-flex align-items-center justify-content-end gap-2">' . $badgeHtml . '<span>' . e($paymentSummary) . '</span></span>';
}

$rcBadge = $amount <= 0 ? 'Free enrollment confirmed' : 'Payment confirmed';
$rcTitle = "You're enrolled!";
$rcMessageHtml = 'You now have full lifetime access to <strong>' . e($courseTitle) . '</strong>.';
$rcRows = [
    ['label' => 'Reference', 'html' => e($reference), 'mono' => true],
    ['label' => 'Item', 'html' => e($courseTitle)],
    ['label' => 'Instructor', 'html' => e((string) ($course['tutor_name'] ?? 'Verified tutor'))],
    ['label' => 'Payment method', 'html' => $methodHtml],
    ['label' => 'Date', 'html' => e($paidDate)],
    ['label' => 'Amount paid', 'html' => '<strong>' . money_html($amount) . '</strong>'],
];
$rcExtraHtml = '';
$rcPrimaryLabel = 'Start learning';
$rcPrimaryHref = url('learn/' . $courseId);
$rcPrimaryIcon = 'bi-play-circle';
$rcSecondaryLabel = 'Back to course overview';
$rcSecondaryHref = url('courses/' . $courseId);

require dirname(__DIR__) . '/partials/checkout_receipt.php';
?>
<script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
