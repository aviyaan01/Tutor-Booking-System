<?php
/**
 * Monthly Subscription Checkout Success / Receipt Page (GET /subscribe/checkout/{id}/success).
 */

$sub = $subscription ?? [];
$payment = is_array($sub['payment'] ?? null) ? $sub['payment'] : [];
$tutorId = (int) ($sub['tutor_id'] ?? 0);
$tutorName = (string) ($sub['tutor_name'] ?? 'Verified tutor');
$classesTotal = (int) ($sub['classes_total'] ?? 0);
$sessionMinutes = (int) ($sub['session_minutes'] ?? 60);
$amount = isset($payment['amount']) ? (float) $payment['amount'] : (float) ($sub['price'] ?? 0);
$reference = (string) ($payment['reference'] ?? ('SUB-' . (int) ($sub['id'] ?? 0)));
$paidDateRaw = (string) ($payment['created_at'] ?? ($sub['updated_at'] ?? ''));
$paidDate = $paidDateRaw !== '' ? date('M j, Y \a\t g:i A', strtotime($paidDateRaw)) : date('M j, Y');
$sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-md-8 col-lg-6">
        <section class="tc-card p-4 p-md-5 text-center">
            <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                <i class="bi bi-check-circle-fill"></i>
            </div>

            <span class="tc-badge tc-badge-confirmed mb-2">Simulated payment confirmed</span>
            <h1 class="tc-serif-title mb-2">Monthly plan active!</h1>
            <p class="text-body-secondary mb-4">
                All <strong><?= $classesTotal ?> classes</strong> with <strong><?= e($tutorName) ?></strong> are confirmed and added to your schedule.
            </p>

            <!-- Receipt summary -->
            <div class="tc-video-meta-box rounded-3 p-3 p-md-4 text-start mb-4">
                <h2 class="h6 fw-bold mb-3">Receipt summary</h2>
                <dl class="row mb-0 small g-2">
                    <dt class="col-5 text-body-secondary fw-normal">Reference</dt>
                    <dd class="col-7 text-end fw-semibold font-monospace mb-0"><?= e($reference) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Tutor</dt>
                    <dd class="col-7 text-end fw-semibold mb-0"><?= e($tutorName) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Plan</dt>
                    <dd class="col-7 text-end mb-0"><?= $classesTotal ?> classes &middot; <?= $sessionMinutes ?> min</dd>

                    <dt class="col-5 text-body-secondary fw-normal">Schedule</dt>
                    <dd class="col-7 text-end mb-0"><?= e((string) ($sub['start_date'] ?? '')) ?> &rarr; <?= e((string) ($sub['end_date'] ?? '')) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Amount paid</dt>
                    <dd class="col-7 text-end fw-bold tc-currency mb-0"><?= e(money($amount)) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Date</dt>
                    <dd class="col-7 text-end mb-0"><?= e($paidDate) ?></dd>
                </dl>
            </div>

            <?php if (!empty($sessions)): ?>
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
            <?php endif; ?>

            <div class="d-grid gap-2">
                <a href="<?= e(url('student/dashboard')) ?>" class="btn btn-primary btn-lg tc-touch-btn">
                    <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>View my dashboard
                </a>
                <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="btn btn-outline-secondary tc-touch-btn">
                    Back to tutor profile
                </a>
            </div>
        </section>
    </div>
</div>
