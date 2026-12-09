<?php
/**
 * Reusable Actionable Error / Notice Card Partial.
 * Renders: icon, title, one-line explanation, primary 44px action button, optional secondary link.
 *
 * Expected variables:
 * - string  $aeIcon          Bootstrap icon class (default 'bi-exclamation-circle-fill')
 * - string  $aeTone          'warning' | 'danger' | 'info' (default 'warning')
 * - string  $aeTitle         Short friendly heading
 * - string  $aeMessage       One-line explanation
 * - ?string $aeActionLabel   Primary button text
 * - ?string $aeActionHref    Primary button URL (if link)
 * - ?string $aeSecondaryLabel Optional secondary link text
 * - ?string $aeSecondaryHref  Optional secondary link URL
 * - ?string $aeId            Optional container ID
 */
$aeIcon = (string) ($aeIcon ?? 'bi-exclamation-circle-fill');
$aeTone = (string) ($aeTone ?? 'warning');
$aeTitle = (string) ($aeTitle ?? 'Action required');
$aeMessage = (string) ($aeMessage ?? '');
$aeActionLabel = isset($aeActionLabel) && trim((string) $aeActionLabel) !== '' ? trim((string) $aeActionLabel) : null;
$aeActionHref = isset($aeActionHref) && trim((string) $aeActionHref) !== '' ? trim((string) $aeActionHref) : null;
$aeSecondaryLabel = isset($aeSecondaryLabel) && trim((string) $aeSecondaryLabel) !== '' ? trim((string) $aeSecondaryLabel) : null;
$aeSecondaryHref = isset($aeSecondaryHref) && trim((string) $aeSecondaryHref) !== '' ? trim((string) $aeSecondaryHref) : null;
$aeId = isset($aeId) ? trim((string) $aeId) : '';
?>
<div
    class="tc-action-error tc-action-error-<?= e($aeTone) ?>"
    <?= $aeId !== '' ? 'id="' . e($aeId) . '"' : '' ?>
    role="status"
    aria-live="polite"
>
    <div class="d-flex align-items-start gap-3">
        <span class="tc-action-error-icon flex-shrink-0" aria-hidden="true">
            <i class="bi <?= e($aeIcon) ?>"></i>
        </span>
        <div class="min-w-0 flex-grow-1">
            <div class="fw-bold tc-action-error-title mb-1"><?= e($aeTitle) ?></div>
            <?php if ($aeMessage !== ''): ?>
                <p class="small text-body-secondary mb-3"><?= e($aeMessage) ?></p>
            <?php endif; ?>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($aeActionLabel !== null && $aeActionHref !== null): ?>
                    <a href="<?= e($aeActionHref) ?>" class="btn btn-primary btn-sm tc-touch-btn d-inline-flex align-items-center">
                        <?= e($aeActionLabel) ?>
                    </a>
                <?php endif; ?>
                <?php if ($aeSecondaryLabel !== null && $aeSecondaryHref !== null): ?>
                    <a href="<?= e($aeSecondaryHref) ?>" class="btn btn-link btn-sm text-decoration-none px-1 tc-touch-btn d-inline-flex align-items-center">
                        <?= e($aeSecondaryLabel) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php
unset($aeIcon, $aeTone, $aeTitle, $aeMessage, $aeActionLabel, $aeActionHref, $aeSecondaryLabel, $aeSecondaryHref, $aeId);
