<?php
/**
 * Reusable "What students say" AI-generated review summary card.
 * Expects $aiReviewSummary = ['summary' => string, 'tags' => string[], 'review_count' => int]|null.
 * Hidden automatically when null (e.g. < 3 reviews or AI disabled without cache).
 */
if (empty($aiReviewSummary) || empty($aiReviewSummary['summary'])) {
    return;
}
$summaryText = (string) $aiReviewSummary['summary'];
$summaryTags = is_array($aiReviewSummary['tags'] ?? null) ? array_slice($aiReviewSummary['tags'], 0, 3) : [];
?>
<div class="tc-ai-review-summary mb-4" aria-label="AI-generated student review summary">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 class="h6 fw-bold mb-0">What students say</h3>
        <span class="tc-chip-teal"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI-generated summary</span>
    </div>
    <p class="mb-2 small text-body-secondary"><?= e($summaryText) ?></p>
    <?php if (!empty($summaryTags)): ?>
        <div class="d-flex flex-wrap align-items-center gap-1">
            <span class="small text-muted me-1">Most mentioned:</span>
            <?php foreach ($summaryTags as $tag): ?>
                <span class="tc-chip"><?= e((string) $tag) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
