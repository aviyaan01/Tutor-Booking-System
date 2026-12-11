<?php
/**
 * Tutor Lesson Management: list/reorder/edit/delete lessons and upload MP4 videos (<= 2K, <= 300 MB).
 */

$course = $course ?? [];
$lessons = $lessons ?? [];
$courseId = (int) ($course['id'] ?? 0);
$courseStatus = (string) ($course['status'] ?? 'draft');

$formatDuration = static function (?int $seconds): string {
    if ($seconds === null || $seconds <= 0) {
        return '—';
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%d:%02d:%02d', $h, $m, $s);
    }
    return sprintf('%d:%02d', $m, $s);
};

$formatSize = static function (int $bytes): string {
    if ($bytes <= 0) {
        return '0 MB';
    }
    $mb = $bytes / (1024 * 1024);
    if ($mb < 1) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return number_format($mb, 1) . ' MB';
};

$resolutionBadge = static function (int $w, int $h): string {
    if ($w <= 0 || $h <= 0) {
        return 'Video';
    }
    $short = min($w, $h);
    return $short . 'p';
};

$statusMeta = match ($courseStatus) {
    'published' => ['label' => 'Published', 'class' => 'tc-badge-confirmed'],
    'pending'   => ['label' => 'Pending review', 'class' => 'tc-badge-pending'],
    'rejected'  => ['label' => 'Rejected', 'class' => 'tc-badge-cancelled'],
    default     => ['label' => 'Draft', 'class' => 'tc-badge-neutral'],
};
?>

<div class="mb-3">
    <a href="<?= e(url('tutor/courses')) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to My Courses
    </a>
</div>

<section class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h1 class="tc-serif-title mb-0"><?= e((string) ($course['title'] ?? 'Course Lessons')) ?></h1>
            <span class="tc-badge <?= e($statusMeta['class']) ?>"><?= e($statusMeta['label']) ?></span>
        </div>
        <p class="text-body-secondary mb-0">
            <span id="lessonCountText"><?= count($lessons) ?></span>
            <span id="lessonCountUnit"><?= count($lessons) === 1 ? 'lesson' : 'lessons' ?></span>
            &middot; Drag lessons or use arrow buttons to reorder.
        </p>
    </div>
    <a href="<?= e(url('tutor/courses/' . $courseId . '/edit')) ?>" class="btn btn-outline-secondary">
        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit course details
    </a>
</section>

<div
    id="lessonsWorkspace"
    class="row g-4"
    data-course-id="<?= $courseId ?>"
    data-course-status="<?= e($courseStatus) ?>"
    data-max-bytes="<?= (int) (defined('MAX_VIDEO_BYTES') ? MAX_VIDEO_BYTES : 300 * 1024 * 1024) ?>"
    data-max-width="<?= (int) (defined('MAX_VIDEO_WIDTH') ? MAX_VIDEO_WIDTH : 2560) ?>"
    data-max-height="<?= (int) (defined('MAX_VIDEO_HEIGHT') ? MAX_VIDEO_HEIGHT : 1440) ?>"
>
    <!-- Left column: Ordered lesson list -->
    <div class="col-12 col-lg-7">
        <div class="tc-card p-4">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0">Course lessons</h2>
                <span id="reorderStatus" class="small text-body-secondary d-none">
                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving order...
                </span>
            </div>

            <!-- Empty state -->
            <div id="lessonsEmptyState" class="tc-empty-state text-center py-5 px-3<?= empty($lessons) ? '' : ' d-none' ?>">
                <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                    <i class="bi bi-film"></i>
                </div>
                <h3 class="h5 tc-serif-title mb-2">No lessons uploaded yet</h3>
                <p class="small text-body-secondary mb-0 mx-auto" style="max-width: 360px;">
                    Use the form on the right to upload your first MP4 lesson (up to 2K 2560&times;1440 and 300 MB).
                </p>
            </div>

            <!-- Lesson rows -->
            <div id="lessonsList" class="d-flex flex-column gap-3<?= empty($lessons) ? ' d-none' : '' ?>">
                <?php foreach ($lessons as $index => $lesson): ?>
                    <?php
                    $lid = (int) $lesson['id'];
                    $w = (int) ($lesson['width'] ?? 0);
                    $h = (int) ($lesson['height'] ?? 0);
                    $dur = $lesson['duration_seconds'] !== null ? (int) $lesson['duration_seconds'] : null;
                    $size = (int) ($lesson['file_size'] ?? 0);
                    $isPreview = !empty($lesson['is_free_preview']);
                    ?>
                    <article
                        class="tc-lesson-row p-3 rounded-3"
                        draggable="true"
                        data-lesson-id="<?= $lid ?>"
                        data-lesson-title="<?= e((string) $lesson['title']) ?>"
                        data-lesson-description="<?= e((string) ($lesson['description'] ?? '')) ?>"
                        data-lesson-preview="<?= $isPreview ? '1' : '0' ?>"
                    >
                        <div class="d-flex align-items-start gap-3">
                            <div class="d-flex flex-column align-items-center gap-1 pt-1">
                                <span class="tc-lesson-drag-handle" title="Drag to reorder" aria-hidden="true">
                                    <i class="bi bi-grip-vertical"></i>
                                </span>
                                <span class="tc-lesson-pos small fw-bold" data-lesson-pos><?= $index + 1 ?></span>
                            </div>

                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                    <h3 class="h6 fw-bold mb-0 text-truncate" data-lesson-title-text>
                                        <?= e((string) $lesson['title']) ?>
                                    </h3>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="tc-chip tc-chip-teal" data-lesson-res-badge title="<?= $w ?>x<?= $h ?>">
                                            <?= e($resolutionBadge($w, $h)) ?>
                                        </span>
                                    </div>
                                </div>

                                <p class="small text-body-secondary mb-2<?= empty($lesson['description']) ? ' d-none' : '' ?>" data-lesson-desc-text>
                                    <?= e((string) ($lesson['description'] ?? '')) ?>
                                </p>

                                <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mb-2">
                                    <span>
                                        <i class="bi bi-clock me-1" aria-hidden="true"></i>
                                        <span data-lesson-duration><?= e($formatDuration($dur)) ?></span>
                                    </span>
                                    <span>
                                        <i class="bi bi-hdd me-1" aria-hidden="true"></i>
                                        <span data-lesson-size><?= e($formatSize($size)) ?></span>
                                    </span>
                                </div>

                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                                    <div class="form-check form-switch mb-0">
                                        <input
                                            class="form-check-input js-toggle-preview"
                                            type="checkbox"
                                            role="switch"
                                            id="previewSwitch<?= $lid ?>"
                                            data-lesson-id="<?= $lid ?>"
                                            <?= $isPreview ? 'checked' : '' ?>
                                        >
                                        <label class="form-check-label small" for="previewSwitch<?= $lid ?>">
                                            Free preview
                                        </label>
                                    </div>

                                    <div class="d-flex align-items-center gap-1">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary js-move-up"
                                            data-lesson-id="<?= $lid ?>"
                                            aria-label="Move lesson up"
                                            title="Move up"
                                        >
                                            <i class="bi bi-arrow-up" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary js-move-down"
                                            data-lesson-id="<?= $lid ?>"
                                            aria-label="Move lesson down"
                                            title="Move down"
                                        >
                                            <i class="bi bi-arrow-down" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-primary js-edit-lesson"
                                            data-lesson-id="<?= $lid ?>"
                                            aria-label="Edit lesson"
                                            title="Edit lesson"
                                        >
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger js-delete-lesson"
                                            data-lesson-id="<?= $lid ?>"
                                            aria-label="Delete lesson"
                                            title="Delete lesson"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right column: Add lesson form -->
    <div class="col-12 col-lg-5">
        <div class="tc-card p-4 tc-sticky-card">
            <h2 class="h5 fw-bold mb-1">Add a lesson</h2>
            <p class="small text-body-secondary mb-3">
                MP4 only, max 2K (2560&times;1440), up to 300 MB.
            </p>

            <form id="addLessonForm" enctype="multipart/form-data" novalidate>
                <input type="hidden" id="lessonVideoWidth" name="width" value="0">
                <input type="hidden" id="lessonVideoHeight" name="height" value="0">
                <input type="hidden" id="lessonVideoDuration" name="duration" value="">

                <div class="mb-3">
                    <label for="lessonTitle" class="form-label fw-medium">
                        Lesson title <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="text"
                        id="lessonTitle"
                        name="title"
                        class="form-control"
                        minlength="3"
                        maxlength="150"
                        required
                        placeholder="e.g. Introduction to Derivatives"
                    >
                    <div class="invalid-feedback">Lesson title must be between 3 and 150 characters.</div>
                </div>

                <div class="mb-3">
                    <label for="lessonDescription" class="form-label fw-medium">Description</label>
                    <textarea
                        id="lessonDescription"
                        name="description"
                        rows="3"
                        maxlength="2000"
                        class="form-control"
                        placeholder="Optional summary or key takeaways for students..."
                    ></textarea>
                </div>

                <div class="form-check form-switch mb-3">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="lessonFreePreview"
                        name="is_free_preview"
                        value="1"
                    >
                    <label class="form-check-label" for="lessonFreePreview">
                        Allow as free preview
                    </label>
                </div>

                <div class="mb-3">
                    <label for="lessonVideoFile" class="form-label fw-medium">
                        Video file (MP4) <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="file"
                        id="lessonVideoFile"
                        name="video"
                        accept="video/mp4,.mp4"
                        class="form-control"
                        required
                    >
                    <div class="form-text">MP4 format, max 2560&times;1440 (2K), max 300 MB.</div>
                </div>

                <!-- Client-side detected video metadata -->
                <div id="videoMetaPreview" class="tc-video-meta-box rounded-3 p-3 mb-3 d-none" aria-live="polite">
                    <div class="d-flex align-items-center gap-2 small fw-semibold mb-1">
                        <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i>
                        <span>Video ready to upload</span>
                    </div>
                    <div class="small text-body-secondary" id="videoMetaDetails"></div>
                </div>

                <!-- Client-side validation block alert -->
                <div id="videoClientError" class="alert tc-alert tc-alert-danger py-2 px-3 small mb-3 d-none" role="alert">
                    <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body" id="videoClientErrorText"></div>
                </div>

                <!-- Real XHR upload progress bar -->
                <div id="uploadProgressWrap" class="mb-3 d-none" aria-live="polite">
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="fw-medium">Uploading video...</span>
                        <span id="uploadProgressPct" class="fw-bold">0%</span>
                    </div>
                    <div class="progress mb-2" style="height: 10px;">
                        <div
                            id="uploadProgressBar"
                            class="progress-bar progress-bar-striped progress-bar-animated"
                            role="progressbar"
                            style="width: 0%;"
                            aria-valuenow="0"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        ></div>
                    </div>
                    <button type="button" id="cancelUploadBtn" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel upload
                    </button>
                </div>

                <!-- Server upload error / retry / refresh feedback -->
                <div id="uploadServerError" class="mb-3 d-none" role="status" aria-live="polite"></div>

                <div class="d-grid">
                    <button type="submit" id="addLessonSubmitBtn" class="btn btn-primary">
                        <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Upload lesson
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Lesson Modal -->
<div class="modal fade" id="editLessonModal" tabindex="-1" aria-labelledby="editLessonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <form id="editLessonForm" enctype="multipart/form-data" novalidate>
                <input type="hidden" id="editLessonId" value="">
                <input type="hidden" id="editVideoWidth" name="width" value="0">
                <input type="hidden" id="editVideoHeight" name="height" value="0">
                <input type="hidden" id="editVideoDuration" name="duration" value="">

                <div class="modal-header">
                    <h2 class="modal-title h5 tc-serif-title" id="editLessonModalLabel">Edit lesson</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="editLessonTitle" class="form-label fw-medium">
                            Lesson title <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            id="editLessonTitle"
                            name="title"
                            class="form-control"
                            minlength="3"
                            maxlength="150"
                            required
                        >
                        <div class="invalid-feedback">Lesson title must be between 3 and 150 characters.</div>
                    </div>

                    <div class="mb-3">
                        <label for="editLessonDescription" class="form-label fw-medium">Description</label>
                        <textarea
                            id="editLessonDescription"
                            name="description"
                            rows="3"
                            maxlength="2000"
                            class="form-control"
                        ></textarea>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                            id="editLessonFreePreview"
                            name="is_free_preview"
                            value="1"
                        >
                        <label class="form-check-label" for="editLessonFreePreview">
                            Allow as free preview
                        </label>
                    </div>

                    <div class="mb-2">
                        <label for="editLessonVideoFile" class="form-label fw-medium">
                            Replace video (optional, MP4)
                        </label>
                        <input
                            type="file"
                            id="editLessonVideoFile"
                            name="video"
                            accept="video/mp4,.mp4"
                            class="form-control"
                        >
                        <div class="form-text">Leave empty to keep the current video. Max 2K (2560&times;1440), 300 MB.</div>
                    </div>

                    <div id="editVideoMetaPreview" class="tc-video-meta-box rounded-3 p-2 mt-2 d-none small">
                        <i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>
                        <span id="editVideoMetaDetails"></span>
                    </div>

                    <div id="editVideoClientError" class="alert tc-alert tc-alert-danger py-2 px-3 small mt-2 mb-0 d-none" role="alert">
                        <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
                        <div class="tc-alert-body" id="editVideoClientErrorText"></div>
                    </div>

                    <div id="editUploadProgressWrap" class="mt-3 d-none">
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span>Uploading replacement video...</span>
                            <span id="editUploadProgressPct" class="fw-bold">0%</span>
                        </div>
                        <div class="progress mb-2" style="height: 8px;">
                            <div
                                id="editUploadProgressBar"
                                class="progress-bar progress-bar-striped progress-bar-animated"
                                role="progressbar"
                                style="width: 0%;"
                                aria-valuenow="0"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            ></div>
                        </div>
                        <button type="button" id="cancelEditUploadBtn" class="btn btn-sm btn-outline-danger">
                            Cancel upload
                        </button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="saveEditLessonBtn" class="btn btn-primary">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Lesson Confirmation Modal -->
<div class="modal fade" id="deleteLessonModal" tabindex="-1" aria-labelledby="deleteLessonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header border-bottom-0 pb-0">
                <h2 class="modal-title h5 tc-serif-title" id="deleteLessonModalLabel">Delete lesson?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Are you sure you want to delete <strong id="deleteLessonTitle">this lesson</strong>?
                </p>
                <p class="small text-body-secondary mb-0">
                    The video file will be permanently removed from the server. Published courses must keep at least one lesson.
                </p>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteLessonBtn">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete lesson
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/lesson-upload.js')) ?>" defer></script>
