<?php
/**
 * Study Plan Checklist Panel beside the subscription class list.
 * Expects:
 *   - array $sub (with id, status, classes_total, sessions, study_plan)
 *   - string $studyPlanRole ('student' | 'tutor')
 */
$subId = (int) ($sub['id'] ?? 0);
$subStatus = (string) ($sub['status'] ?? '');
$sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
$studyPlan = is_array($sub['study_plan'] ?? null) ? $sub['study_plan'] : null;
$planStatus = (string) ($studyPlan['status'] ?? 'ai_draft');
$planItems = is_array($studyPlan['items'] ?? null) ? $studyPlan['items'] : [];
$isApproved = ($planStatus === 'tutor_approved');

$completedByIndex = [];
foreach ($sessions as $sess) {
    $idx = (int) ($sess['index'] ?? 0);
    if ($idx > 0 && ($sess['display_status'] ?? '') === 'completed') {
        $completedByIndex[$idx] = true;
    }
}
?>
<div class="tc-study-plan-panel border rounded-3 p-3 h-100" data-study-plan-box="<?= $subId ?>">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h3 class="h6 fw-bold mb-0">
            <i class="bi bi-journal-check me-1" aria-hidden="true"></i>Study plan
        </h3>
        <?php if ($studyPlan): ?>
            <span class="<?= $isApproved ? 'tc-chip-teal' : 'tc-chip-coral' ?> small" data-study-plan-badge>
                <?= $isApproved ? 'Approved by your tutor' : 'AI draft, reviewed by your tutor' ?>
            </span>
        <?php else: ?>
            <span class="tc-chip small">Optional</span>
        <?php endif; ?>
    </div>

    <div class="alert tc-alert tc-alert-warning d-none py-2 px-3 small mb-2" data-study-plan-alert role="status" aria-live="polite"></div>

    <?php if ($studyPlanRole === 'student'): ?>
        <?php if (!$studyPlan && $subStatus === 'active'): ?>
            <p class="small text-muted mb-2">
                Generate a personalized <?= (int) ($sub['classes_total'] ?? 12) ?>-class checklist from your goal. Your tutor can review and adjust it.
            </p>
            <form class="js-study-plan-generate-form" data-sub-id="<?= $subId ?>" novalidate>
                <div class="mb-2">
                    <label for="studyGoal<?= $subId ?>" class="form-label small fw-semibold mb-1">Your goal</label>
                    <textarea
                        id="studyGoal<?= $subId ?>"
                        class="form-control form-control-sm js-study-goal-input"
                        rows="2"
                        maxlength="300"
                        placeholder="e.g. Master integration & differential equations for HSC"
                        required
                    ></textarea>
                    <div class="d-flex justify-content-end">
                        <span class="small text-muted js-study-goal-counter">0 / 300</span>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="studyExamDate<?= $subId ?>" class="form-label small fw-semibold mb-1">Exam / deadline date (optional)</label>
                    <input type="date" id="studyExamDate<?= $subId ?>" class="form-control form-control-sm js-study-exam-date">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-100 tc-touch-btn js-study-plan-submit">
                    <i class="bi bi-stars me-1" aria-hidden="true"></i>Create my study plan
                </button>
            </form>
        <?php elseif (!$studyPlan): ?>
            <p class="small text-muted mb-0">No study plan was created for this subscription.</p>
        <?php else: ?>
            <div class="small mb-2">
                <strong>Goal:</strong> <?= e((string) ($studyPlan['goal'] ?? '')) ?>
                <?php if (!empty($studyPlan['exam_date'])): ?>
                    <div class="text-muted">Target date: <?= e((string) $studyPlan['exam_date']) ?></div>
                <?php endif; ?>
            </div>
            <div class="vstack gap-2 tc-study-plan-checklist" data-study-plan-list>
                <?php foreach ($planItems as $item): ?>
                    <?php
                    $cNum = (int) ($item['class_number'] ?? 0);
                    $isDone = !empty($completedByIndex[$cNum]);
                    ?>
                    <div class="tc-study-plan-item p-2 rounded-2 border<?= $isDone ? ' is-done' : '' ?>">
                        <div class="d-flex align-items-start gap-2">
                            <i class="bi <?= $isDone ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' ?> mt-1" aria-hidden="true"></i>
                            <div class="min-w-0 small">
                                <div class="fw-semibold">Class <?= $cNum ?>: <?= e((string) ($item['topic'] ?? '')) ?></div>
                                <div class="text-muted">Activity: <?= e((string) ($item['activity'] ?? '')) ?></div>
                                <div class="text-muted">Homework: <?= e((string) ($item['homework'] ?? '')) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?php if (!$studyPlan): ?>
            <p class="small text-muted mb-0">The student has not generated a study plan yet.</p>
        <?php else: ?>
            <div class="small mb-2">
                <strong>Student goal:</strong> <?= e((string) ($studyPlan['goal'] ?? '')) ?>
                <?php if (!empty($studyPlan['exam_date'])): ?>
                    <div class="text-muted">Target date: <?= e((string) $studyPlan['exam_date']) ?></div>
                <?php endif; ?>
            </div>
            <form class="js-tutor-study-plan-form" data-sub-id="<?= $subId ?>" novalidate>
                <div class="vstack gap-2 tc-study-plan-checklist mb-3">
                    <?php foreach ($planItems as $idx => $item): ?>
                        <?php $cNum = (int) ($item['class_number'] ?? ($idx + 1)); ?>
                        <div class="p-2 rounded-2 border js-tutor-plan-row" data-class-number="<?= $cNum ?>">
                            <div class="small fw-semibold mb-1">Class <?= $cNum ?></div>
                            <input
                                type="text"
                                class="form-control form-control-sm mb-1 js-plan-topic"
                                maxlength="120"
                                value="<?= e((string) ($item['topic'] ?? '')) ?>"
                                aria-label="Class <?= $cNum ?> topic"
                                placeholder="Topic"
                                required
                            >
                            <input
                                type="text"
                                class="form-control form-control-sm mb-1 js-plan-activity"
                                maxlength="180"
                                value="<?= e((string) ($item['activity'] ?? '')) ?>"
                                aria-label="Class <?= $cNum ?> activity"
                                placeholder="Short activity"
                                required
                            >
                            <input
                                type="text"
                                class="form-control form-control-sm js-plan-homework"
                                maxlength="180"
                                value="<?= e((string) ($item['homework'] ?? '')) ?>"
                                aria-label="Class <?= $cNum ?> homework"
                                placeholder="Homework"
                                required
                            >
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-outline-primary btn-sm tc-touch-btn js-tutor-save-plan" data-approve="0">
                        Save edits
                    </button>
                    <button type="button" class="btn btn-primary btn-sm tc-touch-btn js-tutor-approve-plan" data-approve="1">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i><?= $isApproved ? 'Update & keep approved' : 'Approve study plan' ?>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
