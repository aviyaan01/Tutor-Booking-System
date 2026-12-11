<?php
/**
 * Blade-less verification badges partial.
 * Used by tutor cards, public tutor profile, tutor profile editor, and Verification Center.
 *
 * Expected inputs (optional):
 *   $verificationBadges array{
 *     email_verified?: bool,
 *     phone_verified?: bool,
 *     institution_verified?: bool,
 *     fully_verified?: bool,
 *     is_expired?: bool,
 *     verification_status?: string,
 *     headline?: string
 *   }
 *   $badgeMode string 'full' (default) | 'compact'
 */

$vb = is_array($verificationBadges ?? null) ? $verificationBadges : [];
$vbMode = ($badgeMode ?? 'full') === 'compact' ? 'compact' : 'full';

$vbEmail = !empty($vb['email_verified']);
$vbPhone = !empty($vb['phone_verified']);
$vbInst = !empty($vb['institution_verified']);
$vbFully = !empty($vb['fully_verified']) || ($vbEmail && $vbPhone && $vbInst && (($vb['verification_status'] ?? '') === 'verified'));
$vbHeadline = trim((string) ($vb['headline'] ?? ''));
?>
<?php if ($vbMode === 'compact'): ?>
    <?php if ($vbFully): ?>
        <span class="tc-chip-teal tc-verified-chip" title="Email, phone, and institution verified">
            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
            <span>Verified</span>
        </span>
    <?php endif; ?>
    <?php if ($vbHeadline !== ''): ?>
        <span class="small text-body-secondary d-block text-truncate"><?= e($vbHeadline) ?></span>
    <?php endif; ?>
<?php else: ?>
    <div class="d-flex flex-wrap align-items-center gap-2 tc-verification-badges">
        <?php if ($vbFully): ?>
            <span class="tc-chip-teal tc-verified-chip" title="Email, phone, and institution proof are all verified">
                <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                <span>Fully verified</span>
            </span>
        <?php endif; ?>

        <?php if ($vbEmail): ?>
            <span class="tc-chip" title="Email address verified">
                <i class="bi bi-envelope-check-fill text-success" aria-hidden="true"></i>
                <span>Email verified</span>
            </span>
        <?php endif; ?>

        <?php if ($vbPhone): ?>
            <span class="tc-chip" title="Phone number verified via OTP">
                <i class="bi bi-phone-fill text-success" aria-hidden="true"></i>
                <span>Phone verified</span>
            </span>
        <?php endif; ?>

        <?php if ($vbInst): ?>
            <span class="tc-chip" title="Institution affiliation verified">
                <i class="bi bi-mortarboard-fill text-success" aria-hidden="true"></i>
                <span>Institution verified</span>
            </span>
        <?php endif; ?>
    </div>
<?php endif; ?>
