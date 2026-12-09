<?php
/**
 * Course Video Player Page (GET /learn/{courseId}).
 * Accessible to enrolled students, the course owner, and admins.
 * Two columns on desktop (video left, lessons + progress right); stacks on mobile.
 */

$course = $course ?? [];
$lessons = $lessons ?? [];
$completedIds = $completedIds ?? [];
$progressPercent = (int) ($progressPercent ?? 0);
$canTrackProgress = (bool) ($canTrackProgress ?? false);
$isOwner = (bool) ($isOwner ?? false);
$isAdmin = (bool) ($isAdmin ?? false);
$requestedLessonId = (int) ($requestedLessonId ?? 0);
$certificate = $certificate ?? null;
$certificateCode = is_array($certificate) ? (string) ($certificate['code'] ?? '') : '';
$certificateUrl = $certificateCode !== '' ? url('certificate/' . $certificateCode) : '';

$courseId = (int) ($course['id'] ?? 0);
$completedLookup = array_flip($completedIds);

$formatDuration = static function (?int $seconds): string {
    if ($seconds === null || $seconds <= 0) {
        return '—';
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
};

$initialLesson = $lessons[0] ?? null;
if ($requestedLessonId > 0) {
    foreach ($lessons as $l) {
        if ((int) $l['id'] === $requestedLessonId) {
            $initialLesson = $l;
            break;
        }
    }
}
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <a href="<?= e($canTrackProgress ? url('student/courses') : url('courses/' . $courseId)) ?>" class="btn btn-link px-0 text-decoration-none tc-back-link">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        <?= $canTrackProgress ? 'Back to My Courses' : 'Back to course overview' ?>
    </a>

    <?php if (!$canTrackProgress): ?>
        <span class="tc-badge tc-badge-neutral">
            <i class="bi bi-eye me-1" aria-hidden="true"></i>
            <?= $isOwner ? 'Instructor preview' : 'Admin preview' ?>
        </span>
    <?php endif; ?>
</div>

<section class="mb-4">
    <h1 class="tc-serif-title h2 mb-1"><?= e((string) ($course['title'] ?? 'Course Player')) ?></h1>
    <p class="small text-body-secondary mb-0">
        Taught by
        <a href="<?= e(url('tutors/' . (int) ($course['tutor_id'] ?? 0))) ?>" class="text-decoration-none fw-semibold">
            <?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
        </a>
        &middot; <?= count($lessons) ?> <?= count($lessons) === 1 ? 'lesson' : 'lessons' ?>
    </p>
</section>

<?php if (empty($lessons)): ?>
    <div class="tc-card tc-empty-state text-center py-5 px-4">
        <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
            <i class="bi bi-film"></i>
        </div>
        <h2 class="h4 tc-serif-title mb-2">No lessons in this course yet</h2>
        <p class="text-body-secondary mb-0">Check back soon once the tutor uploads video lessons.</p>
    </div>
<?php else: ?>
    <div
        id="coursePlayerRoot"
        class="row g-4 align-items-start"
        data-course-id="<?= $courseId ?>"
        data-can-track="<?= $canTrackProgress ? '1' : '0' ?>"
        data-requested-lesson="<?= $requestedLessonId ?>"
    >
        <!-- Left column: Video player + lesson details + prev/next + complete toggle -->
        <div class="col-12 col-lg-8">
            <div class="tc-card overflow-hidden mb-3">
                <div class="ratio ratio-16x9 bg-black position-relative">
                    <video
                        id="courseVideoPlayer"
                        controls
                        controlsList="nodownload"
                        playsinline
                        preload="metadata"
                        src="<?= e(url('video/' . (int) $initialLesson['id'])) ?>"
                        class="w-100 h-100"
                    >
                        Your browser does not support HTML5 video playback.
                    </video>
                </div>

                <!-- 3-second cancelable auto-advance banner (shown when a lesson ends) -->
                <div id="autoAdvanceBanner" class="tc-auto-advance-banner px-4 py-3 d-none" role="status" aria-live="polite">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="small fw-semibold">
                            <i class="bi bi-skip-forward-circle-fill me-1 text-primary" aria-hidden="true"></i>
                            Up next in <span id="autoAdvanceSeconds">3</span>s:
                            <span id="autoAdvanceNextTitle"></span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" id="cancelAutoAdvanceBtn" class="btn btn-sm btn-outline-secondary">
                                Cancel
                            </button>
                            <button type="button" id="playNextNowBtn" class="btn btn-sm btn-primary">
                                Play now
                            </button>
                        </div>
                    </div>
                </div>

                <div class="p-4">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                        <div>
                            <div class="small text-body-secondary mb-1">
                                Lesson <span id="activeLessonPosition">1</span> of <?= count($lessons) ?>
                                &middot; <span id="activeLessonDuration"><?= e($formatDuration($initialLesson['duration_seconds'] ?? null)) ?></span>
                            </div>
                            <h2 id="activeLessonTitle" class="h4 fw-bold mb-0">
                                <?= e((string) ($initialLesson['title'] ?? '')) ?>
                            </h2>
                        </div>

                        <?php if ($canTrackProgress): ?>
                            <?php $initCompleted = isset($completedLookup[(int) $initialLesson['id']]); ?>
                            <button
                                type="button"
                                id="toggleCompleteBtn"
                                class="btn <?= $initCompleted ? 'btn-success' : 'btn-outline-primary' ?>"
                                data-lesson-id="<?= (int) $initialLesson['id'] ?>"
                                data-completed="<?= $initCompleted ? '1' : '0' ?>"
                            >
                                <i class="bi <?= $initCompleted ? 'bi-check-circle-fill' : 'bi-circle' ?> me-1" aria-hidden="true"></i>
                                <span data-btn-label><?= $initCompleted ? 'Completed' : 'Mark as complete' ?></span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <p id="activeLessonDescription" class="text-body-secondary mb-4<?= empty($initialLesson['description']) ? ' d-none' : '' ?>">
                        <?= e((string) ($initialLesson['description'] ?? '')) ?>
                    </p>

                    <div class="d-flex align-items-center justify-content-between gap-2 pt-3 border-top">
                        <button type="button" id="prevLessonBtn" class="btn btn-outline-secondary" disabled>
                            <i class="bi bi-chevron-left me-1" aria-hidden="true"></i>Previous lesson
                        </button>
                        <button type="button" id="nextLessonBtn" class="btn btn-primary"<?= count($lessons) <= 1 ? ' disabled' : '' ?>>
                            Next lesson<i class="bi bi-chevron-right ms-1" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right column: Overall progress bar + Lesson list (stacks below video on mobile) -->
        <div class="col-12 col-lg-4">
            <aside class="tc-card p-4 tc-sticky-card" aria-label="Course lessons">
                <?php if ($canTrackProgress): ?>
                    <div class="mb-4 pb-3 border-bottom">
                        <div class="d-flex justify-content-between align-items-center small fw-semibold mb-1">
                            <span>Course progress</span>
                            <span id="courseProgressPercent"><?= $progressPercent ?>%</span>
                        </div>
                        <div class="progress mb-1" style="height: 8px;">
                            <div
                                id="courseProgressBar"
                                class="progress-bar"
                                role="progressbar"
                                style="width: <?= $progressPercent ?>%;"
                                aria-valuenow="<?= $progressPercent ?>"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            ></div>
                        </div>
                        <div id="courseProgressCounts" class="small text-body-secondary">
                            <?= count($completedIds) ?> of <?= count($lessons) ?> <?= count($lessons) === 1 ? 'lesson' : 'lessons' ?> completed
                        </div>
                        <a
                            id="downloadCertificateBtn"
                            href="<?= e($certificateUrl !== '' ? $certificateUrl : '#') ?>"
                            class="btn btn-success btn-sm w-100 mt-3<?= ($certificateUrl !== '' && $progressPercent >= 100) ? '' : ' d-none' ?>"
                        >
                            <i class="bi bi-award me-1" aria-hidden="true"></i>Download certificate
                        </a>
                    </div>
                <?php endif; ?>

                <h2 class="h6 fw-bold mb-3">Lessons</h2>

                <div id="playerLessonList" class="list-group list-group-flush tc-player-lesson-list">
                    <?php foreach ($lessons as $idx => $lesson): ?>
                        <?php
                        $lid = (int) $lesson['id'];
                        $isCompleted = isset($completedLookup[$lid]);
                        $isActive = ($initialLesson && (int) $initialLesson['id'] === $lid);
                        $durStr = $formatDuration($lesson['duration_seconds'] ?? null);
                        ?>
                        <button
                            type="button"
                            class="list-group-item list-group-item-action tc-player-lesson-item d-flex align-items-start gap-2 text-start<?= $isActive ? ' is-active' : '' ?>"
                            data-lesson-index="<?= $idx ?>"
                            data-lesson-id="<?= $lid ?>"
                            data-lesson-title="<?= e((string) $lesson['title']) ?>"
                            data-lesson-description="<?= e((string) ($lesson['description'] ?? '')) ?>"
                            data-lesson-duration="<?= e($durStr) ?>"
                            data-video-url="<?= e(url('video/' . $lid)) ?>"
                            data-completed="<?= $isCompleted ? '1' : '0' ?>"
                            aria-current="<?= $isActive ? 'true' : 'false' ?>"
                        >
                            <span class="pt-1 flex-shrink-0" data-check-icon>
                                <?php if ($isCompleted): ?>
                                    <i class="bi bi-check-circle-fill text-success" title="Completed" aria-label="Completed"></i>
                                <?php else: ?>
                                    <i class="bi bi-play-circle text-body-secondary" aria-hidden="true"></i>
                                <?php endif; ?>
                            </span>
                            <span class="flex-grow-1 min-w-0">
                                <span class="d-block small fw-semibold text-truncate">
                                    <?= $idx + 1 ?>. <?= e((string) $lesson['title']) ?>
                                </span>
                                <span class="d-block small text-body-secondary">
                                    <?= e($durStr) ?>
                                </span>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </aside>
        </div>
    </div>

    <script src="<?= e(asset('js/course-player.js')) ?>" defer></script>
<?php endif; ?>
