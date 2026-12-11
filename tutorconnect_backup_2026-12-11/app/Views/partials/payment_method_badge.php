<?php
/**
 * Reusable Payment Method Badge Partial.
 * Renders a simple, non-trademarked text/icon badge for card, bkash, rocket, or upay.
 * Real logo files can be dropped in here later without touching any other view.
 *
 * Expected variables:
 * - string $pmKey   'card' | 'bkash' | 'rocket' | 'upay'
 * - string $pmSize  'sm' | 'md' (default 'md')
 */
$pmKey = strtolower(trim((string) ($pmKey ?? 'card')));
if (!in_array($pmKey, ['card', 'bkash', 'rocket', 'upay'], true)) {
    $pmKey = 'card';
}
$pmSize = ($pmSize ?? 'md') === 'sm' ? 'sm' : 'md';
$pmText = match ($pmKey) {
    'bkash' => 'bK',
    'rocket' => 'RK',
    'upay' => 'UP',
    default => '',
};
$pmTitle = \App\Services\PaymentMethods::label($pmKey);
?>
<span class="tc-pm-badge tc-pm-badge-<?= e($pmKey) ?> tc-pm-badge-<?= e($pmSize) ?>" aria-hidden="true" title="<?= e($pmTitle) ?>">
    <?php if ($pmKey === 'card'): ?>
        <i class="bi bi-credit-card-fill"></i>
    <?php else: ?>
        <span><?= e($pmText) ?></span>
    <?php endif; ?>
</span>
<?php
unset($pmKey, $pmSize, $pmText, $pmTitle);
