<?php
/**
 * Public Course Detail Page (GET /courses/{id}).
 * Published courses are visible to everyone; non-published courses can be previewed by owner or admin.
 */

$course = $course ?? [];
$lessons = $lessons ?? [];
$isPublished = $isPublished ?? true;
$isOwner = $isOwner ?? false;
$isAdmin = $isAdmin ?? false;
$isStudent = $isStudent ?? false;
$isEnrolled = $isEnrolled ?? false;
$progressPercent = (int) ($progressPercent ?? 0);
$completedLessonIds = $completedLessonIds ?? [];
$completedLookup = array_flip($completedLessonIds);

$user = auth();
$isGuest = ($user === null);

$courseId = (int) ($course['id'] ?? 0);
$tutorId = (int) ($course['tutor_id'] ?? 0);
$price = (float) ($course['price'] ?? 0);
$isFree = ($price <= 0);
$priceLabel = $isFree
    ? 'Free'
    : '$' . (floor($price) == $price ? number_format($price, 0) : number_format($price, 2));

$lessonCount = count($lessons);
$totalDurationSec = (int) ($course['total_duration'] ?? 0);
$totalMin = $totalDurationSec > 0 ? max(1, (int) round($totalDurationSec / 60)) : 0;
$totalDurationLabel = $totalMin >= 60
    ? intdiv($totalMin, 60) . 'h' . ($totalMin % 60 > 0 ? ' ' . ($totalMin % 60) . 'm' : '')
    : ($totalMin > 0 ? $totalMin . 'm' : '0m');

$updatedAt = !empty($course['updated_at']) ? date('M j, Y', strtotime((string) $course['updated_at'])) : 'Recently';
$thumbUrl = !empty($course['thumbnail']) ? course_thumb_url((string) $course['thumbnail']) : '';

$formatLessonDuration = static function (?int $seconds): string {
    if ($seconds === null || $seconds <= 0) {
        return '—';
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
};
?>

<div class="mb-3">
    <a href="<?= e(url('courses')) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Courses
    </a>
</div>

<?php if (!$isPublished): ?>
    <div class="alert tc-alert tc-alert-warning mb-4" role="status">
        <i class="bi bi-eye tc-alert-icon" aria-hidden="true"></i>
        <div class="tc-alert-body">
            <strong>Preview mode:</strong> This course is currently
            <strong><?= e(ucfirst((string) ($course['status'] ?? 'draft'))) ?></strong>
            and is only visible to <?= $isOwner ? 'you (the course owner)' : 'administrators' ?>.
        </div>
    </div>
<?php endif; ?>

<div class="row g-4 align-items-start">
    <!-- Main Left Column: Header, Description, Curriculum -->
    <div class="col-12 col-lg-8">
        <!-- Course Header Card -->
        <section class="tc-card overflow-hidden mb-4">
            <div class="tc-course-thumb-wrap position-relative">
                <?php if ($thumbUrl !== ''): ?>
                    <img
                        src="<?= e($thumbUrl) ?>"
                        alt="<?= e((string) $course['title']) ?>"
                        class="tc-course-thumb w-100 h-100 object-fit-cover"
                    >
                <?php else: ?>
                    <div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                        <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                        <span class="small">Recorded video course</span>
                    </div>
                <?php endif; ?>
                <span class="tc-badge <?= $isFree ? 'tc-badge-confirmed' : 'tc-badge-coral' ?> tc-course-status-pill position-absolute top-0 end-0 m-3">
                    <?= e($priceLabel) ?>
                </span>
            </div>

            <div class="p-4">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <?php if (!empty($course['subject_name'])): ?>
                        <span class="tc-chip tc-chip-teal"><?= e((string) $course['subject_name']) ?></span>
                    <?php else: ?>
                        <span class="tc-chip">General</span>
                    <?php endif; ?>
                    <span class="small text-body-secondary">
                        <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>Updated <?= e($updatedAt) ?>
                    </span>
                </div>

                <h1 class="tc-serif-title mb-3"><?= e((string) $course['title']) ?></h1>

                <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary">
                    <span>
                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>
                        Created by
                        <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="fw-semibold text-decoration-none">
                            <?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
                        </a>
                    </span>
                    <span>
                        <i class="bi bi-collection-play me-1" aria-hidden="true"></i>
                        <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                    </span>
                    <span>
                        <i class="bi bi-clock me-1" aria-hidden="true"></i>
                        <?= e($totalDurationLabel) ?> total
                    </span>
                    <span>
                        <i class="bi bi-people me-1" aria-hidden="true"></i>
                        <?= (int) ($course['enrollment_count'] ?? 0) ?> enrolled
                    </span>
                </div>
            </div>
        </section>

        <!-- About / Description Card -->
        <section class="tc-card p-4 mb-4">
            <h2 class="h5 fw-bold mb-3">About this course</h2>
            <?php if (!empty($course['description'])): ?>
                <div class="tc-course-description text-body-secondary">
                    <?= nl2br(e((string) $course['description'])) ?>
                </div>
            <?php else: ?>
                <p class="text-body-secondary fst-italic mb-0">
                    No course description has been provided yet.
                </p>
            <?php endif; ?>
        </section>

        <!-- Curriculum (Lesson List) -->
        <section class="tc-card p-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0">Course curriculum</h2>
                <span class="small text-body-secondary">
                    <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?> &middot; <?= e($totalDurationLabel) ?>
                </span>
            </div>

            <?php if (empty($lessons)): ?>
                <div class="text-center py-4 text-body-secondary">
                    <i class="bi bi-film fs-2 d-block mb-2" aria-hidden="true"></i>
                    <p class="mb-0 small">No lessons have been uploaded to this course yet.</p>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush tc-curriculum-list">
                    <?php foreach ($lessons as $idx => $lesson): ?>
                        <?php
                        $lid = (int) $lesson['id'];
                        $pos = (int) ($lesson['position'] ?? ($idx + 1));
                        $isPreview = !empty($lesson['is_free_preview']);
                        $isCompleted = isset($completedLookup[$lid]);
                        $canPlayPreview = $isPreview && ($isPublished || $isOwner || $isAdmin);
                        $canAccessFull = $isEnrolled || $isOwner || $isAdmin;
                        $dur = $lesson['duration_seconds'] !== null ? (int) $lesson['duration_seconds'] : null;
                        ?>
                        <div class="list-group-item px-0 py-3 d-flex align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-start gap-3 min-w-0">
                                <span class="tc-curriculum-num fw-bold small text-body-secondary pt-1">
                                    <?= $pos ?>.
                                </span>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate">
                                        <?= e((string) $lesson['title']) ?>
                                        <?php if ($isCompleted): ?>
                                            <i class="bi bi-check-circle-fill text-success ms-1" title="Completed" aria-label="Completed"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-body-secondary">
                                        <i class="bi bi-clock me-1" aria-hidden="true"></i><?= e($formatLessonDuration($dur)) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="flex-shrink-0 d-flex align-items-center gap-2">
                                <?php if ($canPlayPreview): ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary js-preview-lesson"
                                        data-lesson-id="<?= $lid ?>"
                                        data-lesson-title="<?= e((string) $lesson['title']) ?>"
                                        data-video-url="<?= e(url('video/' . $lid)) ?>"
                                    >
                                        <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Preview
                                    </button>
                                <?php elseif ($canAccessFull): ?>
                                    <span class="tc-chip tc-chip-teal small">
                                        <i class="bi bi-unlock me-1" aria-hidden="true"></i>Unlocked
                                    </span>
                                <?php else: ?>
                                    <span class="text-body-secondary small d-inline-flex align-items-center gap-1" title="Enroll to watch this lesson">
                                        <i class="bi bi-lock-fill" aria-hidden="true"></i>
                                        <span class="visually-hidden">Locked</span>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Sticky Action Card (Right Column) -->
    <div class="col-12 col-lg-4">
        <aside class="tc-card p-4 tc-sticky-card" aria-label="Course enrollment">
            <div class="d-flex align-items-baseline justify-content-between gap-2 mb-3">
                <div>
                    <span class="display-6 fw-bold <?= $isFree ? 'tc-price-free' : 'tc-price-paid' ?>">
                        <?= e($priceLabel) ?>
                    </span>
                    <?php if (!$isFree): ?>
                        <span class="small text-body-secondary ms-1">one-time</span>
                    <?php endif; ?>
                </div>
                <span class="tc-badge <?= $isFree ? 'tc-badge-confirmed' : 'tc-badge-coral' ?>">
                    <?= $isFree ? 'Free course' : 'Paid course' ?>
                </span>
            </div>

            <?php if ($isEnrolled): ?>
                <div class="mb-3 p-3 rounded-3 tc-video-meta-box">
                    <div class="d-flex justify-content-between align-items-center small fw-semibold mb-1">
                        <span>Your progress</span>
                        <span><?= $progressPercent ?>%</span>
                    </div>
                    <div class="progress mb-1" style="height: 8px;">
                        <div
                            class="progress-bar"
                            role="progressbar"
                            style="width: <?= $progressPercent ?>%;"
                            aria-valuenow="<?= $progressPercent ?>"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        ></div>
                    </div>
                    <div class="small text-body-secondary">
                        <?= count($completedLessonIds) ?> of <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?> completed
                    </div>
                </div>

                <a href="<?= e(url('courses/' . $courseId . '/learn')) ?>" class="btn btn-primary btn-lg w-100 mb-3">
                    <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Go to course
                </a>
            <?php elseif ($isOwner): ?>
                <div class="d-grid gap-2 mb-3">
                    <a href="<?= e(url('tutor/courses/' . $courseId . '/edit')) ?>" class="btn btn-primary btn-lg">
                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit course
                    </a>
                    <a href="<?= e(url('tutor/courses/' . $courseId . '/lessons')) ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-film me-1" aria-hidden="true"></i>Manage lessons
                    </a>
                </div>
            <?php elseif ($isGuest): ?>
                <div class="d-grid gap-2 mb-3">
                    <a href="<?= e(url('login')) ?>" class="btn btn-primary btn-lg">
                        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Log in to enroll
                    </a>
                    <a href="<?= e(url('signup')) ?>" class="btn btn-outline-secondary">
                        Create a student account
                    </a>
                </div>
            <?php elseif ($isStudent): ?>
                <?php if ($isFree): ?>
                    <button
                        type="button"
                        id="enrollFreeBtn"
                        class="btn btn-primary btn-lg w-100 mb-3"
                        data-course-id="<?= $courseId ?>"
                    >
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Enroll for free
                    </button>
                <?php else: ?>
                    <a href="<?= e(url('checkout/' . $courseId)) ?>" id="buyCourseBtn" class="btn btn-primary btn-lg w-100 mb-3">
                        <i class="bi bi-bag-check me-1" aria-hidden="true"></i>Buy now &mdash; <?= e($priceLabel) ?>
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <!-- Tutor who is not owner, or Admin -->
                <button type="button" class="btn btn-secondary btn-lg w-100 mb-2" disabled>
                    <?= $isFree ? 'Enroll for free' : 'Buy now' ?>
                </button>
                <p class="small text-body-secondary text-center mb-3">
                    <?= $isAdmin
                        ? 'Admin accounts cannot enroll in courses.'
                        : 'Switch to a student account to enroll in another tutor\'s course.' ?>
                </p>
            <?php endif; ?>

            <ul class="list-unstyled small text-body-secondary mb-0 d-flex flex-column gap-2 pt-3 border-top">
                <li>
                    <i class="bi bi-collection-play me-2 text-primary" aria-hidden="true"></i>
                    <?= $lessonCount ?> recorded video <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                </li>
                <li>
                    <i class="bi bi-clock me-2 text-primary" aria-hidden="true"></i>
                    <?= e($totalDurationLabel) ?> total on-demand video
                </li>
                <li>
                    <i class="bi bi-infinity me-2 text-primary" aria-hidden="true"></i>
                    Full lifetime access once enrolled
                </li>
                <li>
                    <i class="bi bi-patch-check me-2 text-primary" aria-hidden="true"></i>
                    Taught by a verified tutor
                </li>
            </ul>
        </aside>
    </div>
</div>

<!-- Free Preview Video Player Modal -->
<div class="modal fade" id="previewPlayerModal" tabindex="-1" aria-labelledby="previewPlayerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <div>
                    <span class="tc-badge tc-badge-confirmed me-2">Free preview</span>
                    <h2 class="modal-title h5 tc-serif-title d-inline align-middle" id="previewPlayerModalLabel">Lesson preview</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="ratio ratio-16x9 rounded-3 overflow-hidden bg-black">
                    <video id="previewVideoPlayer" controls playsinline preload="metadata" class="w-100 h-100">
                        Your browser does not support HTML5 video playback.
                    </video>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/course-detail.js')) ?>" defer></script>
