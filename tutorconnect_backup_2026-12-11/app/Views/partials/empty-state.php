<?php
/**
 * Reusable Empty State partial with original inline teal/coral SVG illustration + one clear action button.
 *
 * Supported variables (reset cleanly after rendering):
 *   - string  $emptyId            Optional wrapper id attribute
 *   - string  $emptyClass         Optional extra wrapper CSS classes (e.g. 'tc-card d-none')
 *   - string  $emptyVariant       'search' | 'calendar' | 'courses' | 'reviews' | 'inbox' (default: 'search')
 *   - string  $emptyTitle         Required heading text
 *   - string  $emptyMessage       Supporting sentence
 *   - string  $emptyActionLabel   Optional single action button label
 *   - string  $emptyActionHref    Optional link URL (renders <a> if set)
 *   - string  $emptyActionId      Optional button id (renders <button type="button"> if href is empty)
 *   - string  $emptyActionIcon    Optional Bootstrap Icon class (e.g. 'bi-search')
 *   - string  $emptyActionClass   Optional button class (default: 'btn btn-primary')
 *   - string  $emptyHeadingTag    'h2' | 'h3' (default: 'h2')
 *   - string  $emptyTitleId       Optional heading id attribute
 *   - string  $emptyMessageId     Optional paragraph id attribute
 */

$esId = (string) ($emptyId ?? '');
$esClass = trim('tc-empty-state text-center py-5 px-4 ' . (string) ($emptyClass ?? ''));
$esVariant = (string) ($emptyVariant ?? 'search');
$esTitle = (string) ($emptyTitle ?? 'Nothing here yet');
$esMessage = (string) ($emptyMessage ?? '');
$esActionLabel = (string) ($emptyActionLabel ?? '');
$esActionHref = (string) ($emptyActionHref ?? '');
$esActionId = (string) ($emptyActionId ?? '');
$esActionIcon = (string) ($emptyActionIcon ?? '');
$esActionClass = (string) ($emptyActionClass ?? 'btn btn-primary');
$rawHeadingTag = (string) ($emptyHeadingTag ?? 'h2');
$esHeadingTag = in_array($rawHeadingTag, ['h2', 'h3'], true) ? $rawHeadingTag : 'h2';
$esTitleId = (string) ($emptyTitleId ?? '');
$esMessageId = (string) ($emptyMessageId ?? '');
?>
<div<?= $esId !== '' ? ' id="' . e($esId) . '"' : '' ?> class="<?= e($esClass) ?>">
    <div class="tc-empty-svg mx-auto mb-3" aria-hidden="true">
        <?php if ($esVariant === 'calendar'): ?>
            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                <rect x="21" y="25" width="46" height="40" rx="10" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" />
                <path d="M21 37H67" stroke="var(--tc-primary)" stroke-width="2.5" />
                <path d="M33 20V29M55 20V29" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linecap="round" />
                <rect x="30" y="45" width="9" height="9" rx="2.5" fill="var(--tc-accent-tint)" stroke="var(--tc-accent)" stroke-width="2" />
                <path d="M46 49.5H58M46 56.5H54" stroke="var(--tc-border)" stroke-width="2.5" stroke-linecap="round" />
            </svg>
        <?php elseif ($esVariant === 'courses'): ?>
            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                <rect x="19" y="26" width="50" height="34" rx="9" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" />
                <path d="M40 36.5L52 43L40 49.5V36.5Z" fill="var(--tc-accent)" />
                <path d="M31 66H57" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linecap="round" />
            </svg>
        <?php elseif ($esVariant === 'reviews'): ?>
            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                <path d="M22 30C22 25.5817 25.5817 22 30 22H58C62.4183 22 66 25.5817 66 30V50C66 54.4183 62.4183 58 58 58H40L29 66V58H30C25.5817 58 22 54.4183 22 50V30Z" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linejoin="round" />
                <path d="M44 31L46.4 36.2L52 36.9L47.9 40.8L48.9 46.4L44 43.7L39.1 46.4L40.1 40.8L36 36.9L41.6 36.2L44 31Z" fill="var(--tc-accent)" />
            </svg>
        <?php elseif ($esVariant === 'inbox'): ?>
            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                <path d="M22 38L28 24H60L66 38V59C66 62.3137 63.3137 65 60 65H28C24.6863 65 22 62.3137 22 59V38Z" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linejoin="round" />
                <path d="M22 44H35L38 50H50L53 44H66" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linejoin="round" />
                <circle cx="44" cy="34" r="4" fill="var(--tc-accent)" />
            </svg>
        <?php else: ?>
            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                <circle cx="40" cy="40" r="16" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" />
                <path d="M52 52L64 64" stroke="var(--tc-primary)" stroke-width="3" stroke-linecap="round" />
                <circle cx="40" cy="40" r="5" fill="var(--tc-accent-tint)" stroke="var(--tc-accent)" stroke-width="2" />
            </svg>
        <?php endif; ?>
    </div>

    <<?= $esHeadingTag ?><?= $esTitleId !== '' ? ' id="' . e($esTitleId) . '"' : '' ?> class="tc-state-title h5 mb-2">
        <?= e($esTitle) ?>
    </<?= $esHeadingTag ?>>

    <?php if ($esMessage !== ''): ?>
        <p<?= $esMessageId !== '' ? ' id="' . e($esMessageId) . '"' : '' ?> class="text-body-secondary small mb-4 mx-auto tc-empty-msg">
            <?= e($esMessage) ?>
        </p>
    <?php endif; ?>

    <?php if ($esActionLabel !== ''): ?>
        <?php if ($esActionHref !== ''): ?>
            <a href="<?= e($esActionHref) ?>"<?= $esActionId !== '' ? ' id="' . e($esActionId) . '"' : '' ?> class="<?= e($esActionClass) ?> tc-empty-action-btn">
                <?php if ($esActionIcon !== ''): ?>
                    <i class="bi <?= e($esActionIcon) ?> me-1" aria-hidden="true"></i>
                <?php endif; ?>
                <span><?= e($esActionLabel) ?></span>
            </a>
        <?php else: ?>
            <button type="button"<?= $esActionId !== '' ? ' id="' . e($esActionId) . '"' : '' ?> class="<?= e($esActionClass) ?> tc-empty-action-btn">
                <?php if ($esActionIcon !== ''): ?>
                    <i class="bi <?= e($esActionIcon) ?> me-1" aria-hidden="true"></i>
                <?php endif; ?>
                <span><?= e($esActionLabel) ?></span>
            </button>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
unset(
    $emptyId, $emptyClass, $emptyVariant, $emptyTitle, $emptyMessage,
    $emptyActionLabel, $emptyActionHref, $emptyActionId, $emptyActionIcon,
    $emptyActionClass, $emptyHeadingTag, $emptyTitleId, $emptyMessageId
);
