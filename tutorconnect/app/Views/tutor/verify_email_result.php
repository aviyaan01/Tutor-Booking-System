<?php
/**
 * Email Verification Link Result Page (GET /verify/email/{token}).
 */

$ok = (bool) ($ok ?? false);
$message = (string) ($message ?? '');
$badges = $badges ?? [];
$redirectTarget = url('tutor/verification');
?>

<div
    class="row justify-content-center py-4"
    id="verifyEmailResultRoot"
    data-auto-redirect="<?= $ok ? e($redirectTarget) : '' ?>"
>
    <div class="col-12 col-md-8 col-lg-6">
        <section class="card tc-card p-4 p-md-5 text-center">
            <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                <i class="bi <?= $ok ? 'bi-envelope-check-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
            </div>

            <span class="tc-badge <?= $ok ? 'tc-badge-confirmed' : 'tc-badge-cancelled' ?> mb-2">
                <?= $ok ? 'Verified' : 'Verification failed' ?>
            </span>

            <h1 class="tc-serif-title h3 mb-2">
                <?= $ok ? 'Email confirmed!' : 'Could not verify link' ?>
            </h1>

            <p class="text-body-secondary mb-4"><?= e($message) ?></p>

            <?php if ($ok && !empty($badges)): ?>
                <div class="d-flex flex-wrap justify-content-center gap-2 mb-4">
                    <?php if (!empty($badges['email_verified'])): ?>
                        <span class="tc-chip tc-chip-teal"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Email verified</span>
                    <?php endif; ?>
                    <?php if (!empty($badges['institution_verified'])): ?>
                        <span class="tc-chip tc-chip-teal"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Institution proof accepted</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="d-grid gap-2">
                <a href="<?= e($redirectTarget) ?>" class="btn btn-primary">
                    <i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Go to Tutor Verification
                </a>
                <?php if ($ok): ?>
                    <p class="small text-body-secondary mb-0">
                        Redirecting automatically in <span id="verifyRedirectSec">4</span>s...
                    </p>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<script src="<?= e(asset('js/tutor-verification.js')) ?>" defer></script>
