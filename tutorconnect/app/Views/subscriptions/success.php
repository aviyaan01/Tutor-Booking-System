<?php
/**
 * Monthly subscription payment success / receipt (GET /subscribe/checkout/{id}/success).
 */

$sub = $subscription ?? [];
$payment = is_array($sub['payment'] ?? null) ? $sub['payment'] : [];
$subId = (int) ($sub['id'] ?? 0);
$tutorId = (int) ($sub['tutor_id'] ?? 0);
$tutorName = (string) ($sub['tutor_name'] ?? 'Verified tutor');
$classesTotal = (int) ($sub['classes_total'] ?? 0);
$sessionMinutes = (int) ($sub['session_minutes'] ?? 60);
$amount = isset($payment['amount']) ? (float) $payment['amount'] : (float) ($sub['price'] ?? 0);
$reference = (string) ($payment['reference'] ?? ('SUB-' . $subId));
$paidDateRaw = (string) ($payment['created_at'] ?? ($sub['updated_at'] ?? ''));
$paidDate = $paidDateRaw !== '' ? date('M j, Y \a\t g:i A', strtotime($paidDateRaw)) : date('M j, Y');
$sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
$payMethod = (string) ($payment['method'] ?? 'card');
$payHint = isset($payment['account_hint']) ? (string) $payment['account_hint'] : null;
$paymentSummary = \App\Services\PaymentMethods::formatSummary($payMethod, $payHint);

ob_start();
$pmKey = $payMethod !== '' ? $payMethod : 'card';
$pmSize = 'sm';
require dirname(__DIR__) . '/partials/payment_method_badge.php';
$badgeHtml = (string) ob_get_clean();
$methodHtml = '<span class="d-inline-flex align-items-center justify-content-end gap-2">' . $badgeHtml . '<span>' . e($paymentSummary) . '</span></span>';

$rcBadge = 'Payment confirmed';
$rcTitle = 'Monthly plan active!';
$rcMessageHtml = 'All <strong>' . $classesTotal . ' classes</strong> with <strong>' . e($tutorName) . '</strong> are confirmed and added to your schedule.';
$rcRows = [
    ['label' => 'Reference', 'html' => e($reference), 'mono' => true],
    ['label' => 'Item', 'html' => e($classesTotal . ' classes, ' . $sessionMinutes . ' min each')],
    ['label' => 'Tutor', 'html' => e($tutorName)],
    ['label' => 'Payment method', 'html' => $methodHtml],
    ['label' => 'Schedule', 'html' => e((string) ($sub['start_date'] ?? '')) . ' &rarr; ' . e((string) ($sub['end_date'] ?? ''))],
    ['label' => 'Date', 'html' => e($paidDate)],
    ['label' => 'Amount paid', 'html' => '<strong>' . money_html($amount) . '</strong>'],
];

ob_start();
if (!empty($sessions)): ?>
    <div class="text-start mb-4">
        <div class="small fw-semibold mb-2">Confirmed sessions (GMT+6)</div>
        <ul class="tc-review-dates-list list-unstyled mb-0">
            <?php foreach ($sessions as $s): ?>
                <li class="tc-review-date-item">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="tc-review-date-idx"><?= (int) $s['index'] ?></span>
                        <span class="text-truncate">
                            <?= e((string) $s['day_label']) ?> &middot; <?= e((string) $s['start_time']) ?>&ndash;<?= e((string) $s['end_time']) ?>
                        </span>
                    </div>
                    <span class="badge tc-badge-confirmed flex-shrink-0">Confirmed</span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif;
$rcExtraHtml = (string) ob_get_clean();

$rcPrimaryLabel = 'View my subscription';
$rcPrimaryHref = url('student/subscriptions');
$rcPrimaryIcon = 'bi-calendar-check';
$rcSecondaryLabel = 'Back to tutor profile';
$rcSecondaryHref = url('tutors/' . $tutorId);

require dirname(__DIR__) . '/partials/checkout_receipt.php';
?>
<script src="<?= e(asset('js/checkout.js')) ?>" defer></script>
