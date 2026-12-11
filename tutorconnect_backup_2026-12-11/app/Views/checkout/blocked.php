<?php
/**
 * Friendly checkout gate page (guest / wrong role / own course / already enrolled / already subscribed).
 * Reuses the actionable error component.
 *
 * Expected variables: $blockedIcon, $blockedTone, $blockedTitle, $blockedMessage,
 * $blockedActionLabel, $blockedActionHref, $blockedSecondaryLabel, $blockedSecondaryHref
 */
?>
<div class="row justify-content-center py-4">
    <div class="col-12 col-md-9 col-lg-7">
        <section class="tc-card p-3 p-md-4" aria-label="Checkout unavailable">
            <?php
            $aeId = 'checkoutBlockedNotice';
            $aeIcon = (string) ($blockedIcon ?? 'bi-info-circle-fill');
            $aeTone = (string) ($blockedTone ?? 'info');
            $aeTitle = (string) ($blockedTitle ?? 'Checkout is not available');
            $aeMessage = (string) ($blockedMessage ?? '');
            $aeActionLabel = $blockedActionLabel ?? null;
            $aeActionHref = $blockedActionHref ?? null;
            $aeSecondaryLabel = $blockedSecondaryLabel ?? null;
            $aeSecondaryHref = $blockedSecondaryHref ?? null;
            require __DIR__ . '/../partials/action_error.php';
            ?>
        </section>
    </div>
</div>
