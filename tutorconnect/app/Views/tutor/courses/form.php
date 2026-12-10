<?php
/**
 * Create / Edit Recorded Course form (tutor role only).
 */

$isEdit = $isEdit ?? false;
$course = $course ?? null;
$subjects = $subjects ?? [];
$errors = $errors ?? [];

$courseId = $isEdit && $course ? (int) $course['id'] : 0;
$formAction = $isEdit
    ? url('tutor/courses/' . $courseId . '/edit')
    : url('tutor/courses/create');

$titleVal = old('title', $isEdit ? (string) ($course['title'] ?? '') : '');
$descriptionVal = old('description', $isEdit ? (string) ($course['description'] ?? '') : '');
$subjectVal = old('subject_id', $isEdit && !empty($course['subject_id']) ? (string) $course['subject_id'] : '');

$defaultPrice = $isEdit ? (float) ($course['price'] ?? 0) : 0.0;
$defaultPricingType = $defaultPrice > 0 ? 'paid' : 'free';
$pricingTypeVal = old('pricing_type', $defaultPricingType);
if (!in_array($pricingTypeVal, ['free', 'paid'], true)) {
    $pricingTypeVal = $defaultPricingType;
}
$priceVal = old('price', $defaultPrice > 0 ? number_format($defaultPrice, 2, '.', '') : '');
$isFree = ($pricingTypeVal === 'free');

$existingThumb = ($isEdit && !empty($course['thumbnail'])) ? course_thumb_url((string) $course['thumbnail']) : '';
$isRejected = ($isEdit && ($course['status'] ?? '') === 'rejected');
$rejectReason = $isEdit ? trim((string) ($course['reject_reason'] ?? '')) : '';
?>

<div class="mb-3">
    <a href="<?= e(url('tutor/courses')) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to My Courses
    </a>
</div>

<section class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="tc-serif-title mb-1"><?= $isEdit ? 'Edit Course' : 'Create a Course' ?></h1>
        <p class="text-body-secondary mb-0">
            <?= $isEdit
                ? 'Update your course details, pricing, or cover thumbnail.'
                : 'Set up the basics for your recorded course. You can add video lessons next.' ?>
        </p>
    </div>
    <?php if ($isEdit): ?>
        <a href="<?= e(url('tutor/courses/' . $courseId . '/lessons')) ?>" class="btn btn-outline-primary">
            <i class="bi bi-film me-1" aria-hidden="true"></i>Manage lessons (<?= (int) ($course['lesson_count'] ?? 0) ?>)
        </a>
    <?php endif; ?>
</section>

<?php if ($isRejected): ?>
    <div class="alert tc-alert tc-alert-danger mb-4" role="alert">
        <i class="bi bi-x-circle-fill tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body">
            <strong>This course was rejected during review.</strong>
            <?php if ($rejectReason !== ''): ?>
                <div class="mt-1">Reason: <?= e($rejectReason) ?></div>
            <?php else: ?>
                <div class="mt-1">Please review your course details and lessons, then resubmit from My Courses.</div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<form
    id="tutorCourseForm"
    method="POST"
    action="<?= e($formAction) ?>"
    enctype="multipart/form-data"
    novalidate
>
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- Left column: Course details & pricing -->
        <div class="col-12 col-lg-8">
            <div class="tc-card p-4 mb-4">
                <h2 class="h5 fw-bold mb-3">Course details</h2>

                <div class="mb-3">
                    <label for="courseTitle" class="form-label fw-medium">
                        Course title <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="text"
                        id="courseTitle"
                        name="title"
                        class="form-control<?= isset($errors['title']) ? ' is-invalid' : '' ?>"
                        value="<?= e($titleVal) ?>"
                        minlength="5"
                        maxlength="150"
                        required
                        placeholder="e.g. Calculus I: Limits, Derivatives & Integrals"
                        aria-describedby="courseTitleHelp courseTitleError"
                    >
                    <div class="d-flex justify-content-between align-items-center mt-1">
                        <div id="courseTitleHelp" class="form-text m-0">Between 5 and 150 characters.</div>
                        <span id="courseTitleCount" class="small text-body-secondary">0 / 150</span>
                    </div>
                    <div id="courseTitleError" class="invalid-feedback">
                        <?= e((string) ($errors['title'] ?? 'Course title must be between 5 and 150 characters.')) ?>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="courseSubject" class="form-label fw-medium">Subject</label>
                    <select
                        id="courseSubject"
                        name="subject_id"
                        class="form-select<?= isset($errors['subject_id']) ? ' is-invalid' : '' ?>"
                    >
                        <option value="">Select a subject (optional)</option>
                        <?php foreach ($subjects as $subject): ?>
                            <?php $sid = (string) $subject['id']; ?>
                            <option value="<?= e($sid) ?>"<?= $subjectVal === $sid ? ' selected' : '' ?>>
                                <?= e((string) $subject['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['subject_id'])): ?>
                        <div class="invalid-feedback"><?= e((string) $errors['subject_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-0">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                        <label for="courseDescription" class="form-label fw-medium mb-0">Description</label>
                        <button
                            type="button"
                            id="improveCourseDescAiBtn"
                            class="btn btn-outline-primary btn-sm js-ai-improve-btn"
                            data-ai-improve-field="course_description"
                            data-target-input="#courseDescription"
                            data-panel="#aiImproveCoursePanel"
                            data-course-id="<?= (int) ($course['id'] ?? 0) ?>"
                        >
                            <i class="bi bi-stars me-1" aria-hidden="true"></i>Improve with AI
                        </button>
                    </div>
                    <textarea
                        id="courseDescription"
                        name="description"
                        rows="5"
                        maxlength="5000"
                        class="form-control<?= isset($errors['description']) ? ' is-invalid' : '' ?>"
                        placeholder="Describe what students will learn, prerequisites, and how the lessons are structured..."
                    ><?= e($descriptionVal) ?></textarea>
                    <div class="d-flex justify-content-between align-items-center mt-1">
                        <div class="form-text m-0">Optional, up to 5,000 characters.</div>
                        <span id="courseDescCount" class="small text-body-secondary">0 / 5000</span>
                    </div>
                    <?php if (isset($errors['description'])): ?>
                        <div class="invalid-feedback"><?= e((string) $errors['description']) ?></div>
                    <?php endif; ?>
                    <?php
                    $aiPanelId = 'aiImproveCoursePanel';
                    $aiImproveField = 'course_description';
                    require dirname(__DIR__, 2) . '/partials/ai-improve-panel.php';
                    ?>
                </div>
            </div>

            <!-- Pricing card -->
            <div class="tc-card p-4">
                <h2 class="h5 fw-bold mb-3">Pricing</h2>

                <div class="mb-3">
                    <span class="form-label fw-medium d-block">Course type</span>
                    <div class="btn-group" role="group" aria-label="Course pricing type">
                        <input
                            type="radio"
                            class="btn-check"
                            name="pricing_type"
                            id="pricingFree"
                            value="free"
                            autocomplete="off"
                            <?= $isFree ? 'checked' : '' ?>
                        >
                        <label class="btn btn-outline-primary" for="pricingFree">
                            <i class="bi bi-gift me-1" aria-hidden="true"></i>Free
                        </label>

                        <input
                            type="radio"
                            class="btn-check"
                            name="pricing_type"
                            id="pricingPaid"
                            value="paid"
                            autocomplete="off"
                            <?= !$isFree ? 'checked' : '' ?>
                        >
                        <label class="btn btn-outline-primary" for="pricingPaid">
                            <i class="bi bi-tag me-1" aria-hidden="true"></i>Paid
                        </label>
                    </div>
                </div>

                <?php
                $currSym = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳';
                $currCode = defined('CURRENCY_CODE') ? CURRENCY_CODE : 'BDT';
                $maxCoursePrice = defined('MAX_COURSE_PRICE') ? (float) MAX_COURSE_PRICE : 5000.0;
                ?>
                <div class="mb-0" style="max-width: 280px;">
                    <label for="coursePrice" class="form-label fw-medium">Price (<?= e($currCode) ?>)</label>
                    <div class="input-group">
                        <span class="input-group-text tc-currency"><?= e($currSym) ?></span>
                        <input
                            type="number"
                            id="coursePrice"
                            name="price"
                            class="form-control<?= isset($errors['price']) ? ' is-invalid' : '' ?>"
                            value="<?= e($isFree ? '0' : $priceVal) ?>"
                            min="0"
                            max="<?= (int) $maxCoursePrice ?>"
                            step="1"
                            placeholder="1200"
                            <?= $isFree ? 'disabled' : 'required' ?>
                            aria-describedby="coursePriceHelp coursePriceError"
                        >
                        <div id="coursePriceError" class="invalid-feedback">
                            <?= e((string) ($errors['price'] ?? ('Enter a valid price between ' . money(1) . ' and ' . money($maxCoursePrice) . '.'))) ?>
                        </div>
                    </div>
                    <div id="coursePriceHelp" class="form-text">
                        Set between <?= money_html(1) ?> and <?= money_html($maxCoursePrice) ?> for paid courses, or switch to Free (<?= money_html(0) ?>).
                    </div>
                </div>
            </div>
        </div>

        <!-- Right column: Thumbnail upload -->
        <div class="col-12 col-lg-4">
            <div class="tc-card p-4">
                <h2 class="h5 fw-bold mb-3">Course thumbnail</h2>

                <div class="tc-course-thumb-wrap rounded-3 overflow-hidden mb-3">
                    <img
                        id="courseThumbPreview"
                        src="<?= e($existingThumb) ?>"
                        alt="Course thumbnail preview"
                        class="tc-course-thumb w-100 h-100 object-fit-cover<?= $existingThumb !== '' ? '' : ' d-none' ?>"
                    >
                    <div
                        id="courseThumbPlaceholder"
                        class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100<?= $existingThumb !== '' ? ' d-none' : '' ?>"
                    >
                        <i class="bi bi-image fs-1 mb-1" aria-hidden="true"></i>
                        <span class="small">16:9 cover image</span>
                    </div>
                </div>

                <label for="courseThumbnail" class="form-label fw-medium">
                    <?= $existingThumb !== '' ? 'Replace thumbnail' : 'Upload thumbnail' ?>
                </label>
                <input
                    type="file"
                    id="courseThumbnail"
                    name="thumbnail"
                    accept="image/jpeg,image/png,image/webp"
                    class="form-control<?= isset($errors['thumbnail']) ? ' is-invalid' : '' ?>"
                    aria-describedby="courseThumbHelp courseThumbError"
                >
                <div id="courseThumbError" class="invalid-feedback">
                    <?= e((string) ($errors['thumbnail'] ?? 'Only JPG, PNG, or WEBP images up to 2 MB are allowed.')) ?>
                </div>
                <div id="courseThumbHelp" class="form-text">
                    Optional. JPG, PNG, or WEBP, max 2 MB. Recommended 16:9 ratio.
                </div>
            </div>

            <div class="d-grid gap-2 mt-4">
                <button type="submit" id="courseSubmitBtn" class="btn btn-primary btn-lg">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>
                    <?= $isEdit ? 'Save changes' : 'Create draft course' ?>
                </button>
                <a href="<?= e(url('tutor/courses')) ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </div>
</form>

<script src="<?= e(asset('js/tutor-courses.js')) ?>" defer></script>
<script src="<?= e(asset('js/ai-improve.js')) ?>" defer></script>
