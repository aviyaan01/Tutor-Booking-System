<?php
/**
 * Simulated Checkout Success / Receipt Page (GET /checkout/{courseId}/success).
 */

$course = $course ?? [];
$enrollment = $enrollment ?? [];
$receipt = $receipt ?? null;

$courseId = (int) ($course['id'] ?? 0);
$reference = (string) ($receipt['reference'] ?? ('ENR-' . (int) ($enrollment['id'] ?? 0)));
$amount = $receipt !== null ? (float) ($receipt['amount'] ?? 0) : (float) ($enrollment['price_paid'] ?? 0);
$paidDateRaw = (string) ($receipt['created_at'] ?? ($enrollment['created_at'] ?? ''));
$paidDate = $paidDateRaw !== '' ? date('M j, Y \a\t g:i A', strtotime($paidDateRaw)) : date('M j, Y');
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-md-8 col-lg-6">
        <section class="tc-card p-4 p-md-5 text-center">
            <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                <i class="bi bi-check-circle-fill"></i>
            </div>

            <span class="tc-badge tc-badge-confirmed mb-2"><?= $amount <= 0 ? 'Free enrollment confirmed' : 'Simulated payment confirmed' ?></span>
            <h1 class="tc-serif-title mb-2">You're enrolled!</h1>
            <p class="text-body-secondary mb-4">
                You now have full lifetime access to
                <strong><?= e((string) ($course['title'] ?? 'this course')) ?></strong>.
            </p>

            <!-- Receipt summary -->
            <div class="tc-video-meta-box rounded-3 p-3 p-md-4 text-start mb-4">
                <h2 class="h6 fw-bold mb-3">Receipt summary</h2>
                <dl class="row mb-0 small g-2">
                    <dt class="col-5 text-body-secondary fw-normal">Reference</dt>
                    <dd class="col-7 text-end fw-semibold font-monospace mb-0"><?= e($reference) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Course</dt>
                    <dd class="col-7 text-end fw-semibold mb-0"><?= e((string) ($course['title'] ?? '')) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Instructor</dt>
                    <dd class="col-7 text-end mb-0"><?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Amount paid</dt>
                    <dd class="col-7 text-end fw-bold mb-0"><?= e(money((float) $amount)) ?></dd>

                    <dt class="col-5 text-body-secondary fw-normal">Date</dt>
                    <dd class="col-7 text-end mb-0"><?= e($paidDate) ?></dd>
                </dl>
            </div>

            <div class="d-grid gap-2">
                <a href="<?= e(url('learn/' . $courseId)) ?>" class="btn btn-primary btn-lg">
                    <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Start learning
                </a>
                <a href="<?= e(url('courses/' . $courseId)) ?>" class="btn btn-outline-secondary">
                    Back to course overview
                </a>
            </div>
        </section>
    </div>
</div>
