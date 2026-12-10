<?php
/**
 * Reusable side-by-side "Improve with AI" comparison panel.
 * Expected variables:
 *   - string $aiPanelId
 *   - string $aiImproveField ('bio' | 'course_description')
 */
$aiPanelId = $aiPanelId ?? 'aiImprovePanel';
$aiImproveField = $aiImproveField ?? 'bio';
?>
<div
    id="<?= e($aiPanelId) ?>"
    class="tc-ai-improve-panel card mt-2 d-none"
    data-ai-improve-panel="<?= e($aiImproveField) ?>"
    aria-live="polite"
>
    <div class="card-body p-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <span class="tc-chip-teal"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI-generated</span>
            <span class="small text-muted">Review before using. Nothing is saved until you click Save.</span>
        </div>

        <div class="alert tc-alert tc-alert-warning d-none py-2 px-3 mb-2 small" data-ai-error role="status"></div>

        <div class="row g-3 d-none" data-ai-compare>
            <div class="col-12 col-md-6">
                <div class="small fw-semibold text-muted mb-1">Original</div>
                <div class="tc-ai-compare-box small" data-ai-original></div>
            </div>
            <div class="col-12 col-md-6">
                <div class="small fw-semibold text-muted mb-1">AI-improved</div>
                <div class="tc-ai-compare-box tc-ai-compare-box-highlight small" data-ai-suggestion></div>
            </div>
            <div class="col-12 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm tc-touch-btn" data-ai-use>
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Use this
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm tc-touch-btn" data-ai-discard>
                    Discard
                </button>
            </div>
        </div>
    </div>
</div>
