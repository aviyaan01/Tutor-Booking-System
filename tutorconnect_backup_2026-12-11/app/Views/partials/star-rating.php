<?php
/**
 * Reusable star-rating display (filled / half / empty stars).
 *
 * Variables:
 *   - float  $starRating   Rating from 0.0 to 5.0
 *   - string $starSize     Optional extra class (e.g. 'tc-stars-sm')
 */
$starRating = max(0.0, min(5.0, (float) ($starRating ?? 0)));
$starSize = (string) ($starSize ?? '');
$roundedHalf = round($starRating * 2) / 2;
$fullStars = (int) floor($roundedHalf);
$hasHalf = ($roundedHalf - $fullStars) >= 0.5;
$emptyStars = max(0, 5 - $fullStars - ($hasHalf ? 1 : 0));
$ariaRating = number_format($starRating, 1);
?>
<span class="tc-stars<?= $starSize !== '' ? ' ' . e($starSize) : '' ?>" aria-label="<?= e($ariaRating) ?> out of 5 stars">
    <?php for ($i = 0; $i < $fullStars; $i++): ?>
        <i class="bi bi-star-fill tc-star" aria-hidden="true"></i>
    <?php endfor; ?>
    <?php if ($hasHalf): ?>
        <i class="bi bi-star-half tc-star" aria-hidden="true"></i>
    <?php endif; ?>
    <?php for ($i = 0; $i < $emptyStars; $i++): ?>
        <i class="bi bi-star tc-star-empty" aria-hidden="true"></i>
    <?php endfor; ?>
</span>
