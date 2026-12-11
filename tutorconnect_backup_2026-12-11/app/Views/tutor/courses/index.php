<?php
/**
 * Tutor Courses Management: list of the tutor's recorded courses as cards
 * with status pills, lesson counts, and in-place Submit / Unpublish / Delete actions.
 */

$courses = $courses ?? [];
$isVerified = $isVerified ?? false;

$statusMeta = static function (string $status): array {
    return match ($status) {
        'published' => ['label' => 'Published', 'class' => 'tc-badge-confirmed', 'icon' => 'bi-check-circle-fill'],
        'pending'   => ['label' => 'Pending review', 'class' => 'tc-badge-pending', 'icon' => 'bi-hourglass-split'],
        'rejected'  => ['label' => 'Rejected', 'class' => 'tc-badge-cancelled', 'icon' => 'bi-x-circle-fill'],
        default     => ['label' => 'Draft', 'class' => 'tc-badge-neutral', 'icon' => 'bi-pencil-square'],
    };
};
?>

<section class="tc-dashboard-header d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="tc-serif-title mb-1">My Courses</h1>
        <p class="text-body-secondary mb-0">
            Create recorded video courses, organize lessons, and publish them for students.
        </p>
    </div>
    <a href="<?= e(url('tutor/courses/create')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New course
    </a>
</section>

<?php if (!$isVerified): ?>
    <div class="alert tc-alert tc-alert-warning mb-4" role="status">
        <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body">
            <strong>Verification pending:</strong> You can create draft courses and upload lessons now,
            but your tutor account must be verified by an admin before you can submit a course for review.
        </div>
    </div>
<?php endif; ?>

<!-- Empty state (shown initially if 0 courses, or revealed via JS after deleting the last course) -->
<div id="tutorCoursesEmpty" class="tc-card tc-empty-state text-center py-5 px-4<?= empty($courses) ? '' : ' d-none' ?>">
    <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
        <i class="bi bi-collection-play"></i>
    </div>
    <h2 class="h4 tc-serif-title mb-2">No courses yet</h2>
    <p class="text-body-secondary mb-4 mx-auto" style="max-width: 440px;">
        Package your expertise into self-paced video lessons. Offer courses for free or set a price up to <?= money_html(defined('MAX_COURSE_PRICE') ? (float) MAX_COURSE_PRICE : 5000.0) ?>.
    </p>
    <a href="<?= e(url('tutor/courses/create')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create your first course
    </a>
</div>

<!-- Course cards grid -->
<div id="tutorCoursesGrid" class="row g-4<?= empty($courses) ? ' d-none' : '' ?>" data-tutor-verified="<?= $isVerified ? '1' : '0' ?>">
    <?php foreach ($courses as $course): ?>
        <?php
        $cid = (int) $course['id'];
        $status = (string) ($course['status'] ?? 'draft');
        $meta = $statusMeta($status);
        $price = (float) ($course['price'] ?? 0);
        $priceLabel = $price > 0 ? money($price) : 'Free';
        $lessonCount = (int) ($course['lesson_count'] ?? 0);
        $canSubmit = in_array($status, ['draft', 'rejected'], true);
        $canUnpublish = ($status === 'published');
        $thumbUrl = !empty($course['thumbnail']) ? course_thumb_url((string) $course['thumbnail']) : '';
        ?>
        <div class="col-12 col-md-6 col-xl-4" data-course-col="<?= $cid ?>">
            <article class="tc-card tc-course-card h-100 d-flex flex-column overflow-hidden" data-course-id="<?= $cid ?>" data-course-status="<?= e($status) ?>">
                <div class="tc-course-thumb-wrap position-relative">
                    <?php if ($thumbUrl !== ''): ?>
                        <img
                            src="<?= e($thumbUrl) ?>"
                            alt="<?= e((string) $course['title']) ?>"
                            class="tc-course-thumb w-100 h-100 object-fit-cover"
                            loading="lazy"
                        >
                    <?php else: ?>
                        <div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                            <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                            <span class="small">No thumbnail</span>
                        </div>
                    <?php endif; ?>

                    <span class="tc-badge <?= e($meta['class']) ?> tc-course-status-pill position-absolute top-0 start-0 m-3" data-status-pill>
                        <i class="bi <?= e($meta['icon']) ?> me-1" aria-hidden="true"></i>
                        <span data-status-label><?= e($meta['label']) ?></span>
                    </span>
                </div>

                <div class="p-4 d-flex flex-column flex-grow-1">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <?php if (!empty($course['subject_name'])): ?>
                            <span class="tc-chip tc-chip-teal text-truncate"><?= e((string) $course['subject_name']) ?></span>
                        <?php else: ?>
                            <span class="tc-chip text-truncate">General</span>
                        <?php endif; ?>

                        <span class="fw-bold <?= $price > 0 ? 'tc-price-paid' : 'tc-price-free' ?>">
                            <?= e($priceLabel) ?>
                        </span>
                    </div>

                    <h2 class="h5 fw-bold mb-2 tc-course-card-title">
                        <?= e((string) $course['title']) ?>
                    </h2>

                    <?php if (!empty($course['description'])): ?>
                        <p class="small text-body-secondary mb-3 tc-line-clamp-2">
                            <?= e((string) $course['description']) ?>
                        </p>
                    <?php else: ?>
                        <p class="small text-body-secondary fst-italic mb-3">No description added yet.</p>
                    <?php endif; ?>

                    <div class="d-flex align-items-center gap-3 small text-body-secondary mb-3">
                        <span>
                            <i class="bi bi-collection-play me-1" aria-hidden="true"></i>
                            <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                        </span>
                        <span>
                            <i class="bi bi-people me-1" aria-hidden="true"></i>
                            <?= (int) ($course['enrollment_count'] ?? 0) ?> enrolled
                        </span>
                    </div>

                    <?php if ($status === 'rejected' && !empty($course['reject_reason'])): ?>
                        <div class="alert tc-alert tc-alert-danger py-2 px-3 small mb-3" data-reject-banner role="note">
                            <i class="bi bi-exclamation-circle-fill tc-alert-icon" aria-hidden="true"></i>
                            <div class="tc-alert-body">
                                <strong>Rejected:</strong> <?= e((string) $course['reject_reason']) ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mt-auto pt-3 border-top d-flex flex-wrap gap-2">
                        <a href="<?= e(url('tutor/courses/' . $cid . '/edit')) ?>" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                        </a>
                        <a href="<?= e(url('tutor/courses/' . $cid . '/lessons')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-film me-1" aria-hidden="true"></i>Manage lessons
                        </a>

                        <button
                            type="button"
                            class="btn btn-sm btn-primary js-course-submit<?= $canSubmit ? '' : ' d-none' ?>"
                            data-course-id="<?= $cid ?>"
                            data-action-submit
                        >
                            <i class="bi bi-send me-1" aria-hidden="true"></i>Submit for review
                        </button>

                        <button
                            type="button"
                            class="btn btn-sm btn-outline-warning js-course-unpublish<?= $canUnpublish ? '' : ' d-none' ?>"
                            data-course-id="<?= $cid ?>"
                            data-action-unpublish
                        >
                            <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Unpublish
                        </button>

                        <button
                            type="button"
                            class="btn btn-sm btn-outline-danger ms-auto js-course-delete"
                            data-course-id="<?= $cid ?>"
                            data-course-title="<?= e((string) $course['title']) ?>"
                            aria-label="Delete <?= e((string) $course['title']) ?>"
                            title="Delete course"
                        >
                            <i class="bi bi-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </article>
        </div>
    <?php endforeach; ?>
</div>

<!-- Delete Course Confirmation Modal -->
<div class="modal fade" id="deleteCourseModal" tabindex="-1" aria-labelledby="deleteCourseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header border-bottom-0 pb-0">
                <h2 class="modal-title h5 tc-serif-title" id="deleteCourseModalLabel">Delete course?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Are you sure you want to permanently delete
                    <strong id="deleteCourseTitle">this course</strong>?
                </p>
                <p class="small text-body-secondary mb-0">
                    All lesson videos and the course thumbnail will be removed from disk. Courses with paid enrollments cannot be deleted — unpublish them instead.
                </p>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteCourseBtn">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete course
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/tutor-courses.js')) ?>" defer></script>
