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
$reviewSummary = $reviewSummary ?? [
    'rating_avg' => (float) ($course['rating_avg'] ?? 0.0),
    'rating_count' => (int) ($course['rating_count'] ?? 0),
    'breakdown' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
];
$reviewsPage = $reviewsPage ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 5, 'total_pages' => 1];
$userReview = $userReview ?? null;
$canReview = !empty($canReview);
$courseRatingAvg = (float) ($reviewSummary['rating_avg'] ?? 0.0);
$courseRatingCount = (int) ($reviewSummary['rating_count'] ?? 0);
$courseBreakdown = is_array($reviewSummary['breakdown'] ?? null)
    ? $reviewSummary['breakdown']
    : [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

$user = auth();
$isGuest = ($user === null);

$courseId = (int) ($course['id'] ?? 0);
$tutorId = (int) ($course['tutor_id'] ?? 0);
$price = (float) ($course['price'] ?? 0);
$isFree = ($price <= 0);
$priceLabel = $isFree
    ? 'Free'
    : money($price);
$priceHtml = $isFree
    ? 'Free'
    : money_html($price);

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
                    <?= $priceHtml ?>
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

                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                    <h1 class="tc-serif-title mb-0"><?= e((string) $course['title']) ?></h1>
                    <?php if ($isGuest || $isStudent): ?>
                        <?php $courseSaved = !empty($isFavorited); ?>
                        <button
                            type="button"
                            id="courseDetailFavBtn"
                            class="btn btn-outline-secondary tc-fav-pill-btn js-favorite-btn flex-shrink-0<?= $courseSaved ? ' is-saved' : '' ?>"
                            data-fav-type="course"
                            data-fav-id="<?= $courseId ?>"
                            data-fav-saved="<?= $courseSaved ? '1' : '0' ?>"
                            aria-pressed="<?= $courseSaved ? 'true' : 'false' ?>"
                            aria-label="<?= e($courseSaved ? 'Remove course from saved' : 'Save course') ?>"
                        >
                            <i class="bi <?= $courseSaved ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i>
                            <span class="js-fav-label"><?= $courseSaved ? 'Saved' : 'Save course' ?></span>
                        </button>
                    <?php endif; ?>
                </div>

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
                    <span class="d-inline-flex align-items-center gap-1" id="courseHeaderRating">
                        <i class="bi bi-star-fill text-warning" aria-hidden="true"></i>
                        <?php if ($courseRatingCount > 0): ?>
                            <strong class="text-body" id="courseHeaderRatingAvg"><?= e(number_format($courseRatingAvg, 1)) ?></strong>
                            <span id="courseHeaderRatingCount">(<?= $courseRatingCount ?> <?= $courseRatingCount === 1 ? 'review' : 'reviews' ?>)</span>
                        <?php else: ?>
                            <strong class="text-body" id="courseHeaderRatingAvg">New</strong>
                            <span id="courseHeaderRatingCount">(0 reviews)</span>
                        <?php endif; ?>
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

        <!-- Course Reviews: Summary bars 5-1, Write/Edit review form, Paginated reviews list -->
        <section
            class="tc-card p-4 mt-4"
            id="courseReviewsSection"
            data-course-id="<?= $courseId ?>"
            aria-labelledby="courseReviewsHeading"
        >
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <h2 id="courseReviewsHeading" class="h4 tc-serif-title mb-0">Student reviews</h2>
                <span class="small text-body-secondary" id="courseReviewsTotalLabel">
                    <?= $courseRatingCount ?> <?= $courseRatingCount === 1 ? 'review' : 'reviews' ?>
                </span>
            </div>

            <!-- Rating Summary + 5-to-1 Breakdown Bars -->
            <?php if (!empty($aiReviewSummary)) { require dirname(__DIR__) . '/partials/ai-review-summary.php'; } ?>
            <div class="tc-rating-summary mb-4">
                <div class="tc-rating-summary-score">
                    <div class="tc-rating-big-num" id="courseSummaryAvg">
                        <?= $courseRatingCount > 0 ? e(number_format($courseRatingAvg, 1)) : '0.0' ?>
                    </div>
                    <div id="courseSummaryStars" class="mb-1">
                        <?php
                        $starRating = $courseRatingAvg;
                        $starSize = '';
                        require dirname(__DIR__) . '/partials/star-rating.php';
                        ?>
                    </div>
                    <div class="small text-body-secondary" id="courseSummaryCount">
                        <?= $courseRatingCount ?> <?= $courseRatingCount === 1 ? 'rating' : 'ratings' ?>
                    </div>
                </div>

                <div class="tc-rating-bars" id="courseRatingBars" aria-label="Rating distribution from 5 to 1 stars">
                    <?php for ($star = 5; $star >= 1; $star--): ?>
                        <?php
                        $starCnt = (int) ($courseBreakdown[$star] ?? 0);
                        $starPct = $courseRatingCount > 0 ? (int) round(($starCnt / $courseRatingCount) * 100) : 0;
                        ?>
                        <div class="tc-rating-bar-row" data-bar-star="<?= $star ?>">
                            <span class="tc-rating-bar-label"><?= $star ?> <i class="bi bi-star-fill text-warning" aria-hidden="true"></i></span>
                            <div class="progress tc-rating-bar-track" role="progressbar" aria-label="<?= $star ?> stars" aria-valuenow="<?= $starPct ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: <?= $starPct ?>%;" data-bar-fill="<?= $star ?>"></div>
                            </div>
                            <span class="tc-rating-bar-count" data-bar-count="<?= $star ?>"><?= $starCnt ?></span>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- Review Form (Enrolled students with >= 1 completed lesson; can edit existing review) -->
            <?php if ($canReview): ?>
                <?php
                $existingRating = (int) ($userReview['rating'] ?? 0);
                $existingComment = (string) ($userReview['comment'] ?? '');
                ?>
                <div class="tc-course-review-form-box mb-4">
                    <h3 class="h6 fw-bold mb-2" id="courseReviewFormTitle">
                        <?= $userReview ? 'Edit your review' : 'Leave a review' ?>
                    </h3>
                    <form id="courseReviewForm" data-course-id="<?= $courseId ?>" novalidate>
                        <div class="mb-3">
                            <span class="form-label small fw-semibold d-block mb-1">Your rating <span class="text-danger">*</span></span>
                            <div class="tc-star-picker" id="courseStarPicker" role="radiogroup" aria-label="Course rating from 1 to 5 stars">
                                <?php for ($s = 1; $s <= 5; $s++): ?>
                                    <button
                                        type="button"
                                        class="tc-star-pick-btn<?= $s <= $existingRating ? ' is-filled' : '' ?>"
                                        data-star-value="<?= $s ?>"
                                        role="radio"
                                        aria-checked="<?= $s === $existingRating ? 'true' : 'false' ?>"
                                        aria-label="<?= $s ?> <?= $s === 1 ? 'star' : 'stars' ?>"
                                    >
                                        <i class="bi <?= $s <= $existingRating ? 'bi-star-fill' : 'bi-star' ?>" aria-hidden="true"></i>
                                    </button>
                                <?php endfor; ?>
                                <span class="small text-body-secondary ms-2" id="courseStarPickerLabel">
                                    <?= $existingRating > 0 ? ($existingRating . ' / 5') : 'Select a rating' ?>
                                </span>
                            </div>
                            <input type="hidden" id="courseReviewRatingInput" name="rating" value="<?= $existingRating > 0 ? $existingRating : '' ?>">
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="courseReviewComment" class="form-label small fw-semibold mb-0">Review comment (optional)</label>
                                <span class="small text-body-secondary" id="courseReviewCharCount"><?= mb_strlen($existingComment) ?>/500</span>
                            </div>
                            <textarea
                                id="courseReviewComment"
                                name="comment"
                                class="form-control"
                                rows="3"
                                maxlength="500"
                                placeholder="Share what you liked or how this course helped you..."
                            ><?= e($existingComment) ?></textarea>
                        </div>

                        <div id="courseReviewFormError" class="small text-danger mb-2 d-none" role="alert"></div>

                        <button type="submit" id="courseReviewSubmitBtn" class="btn btn-primary">
                            <?= $userReview ? 'Update review' : 'Submit review' ?>
                        </button>
                    </form>
                </div>
            <?php elseif ($isStudent && $isEnrolled): ?>
                <div class="alert tc-alert tc-alert-info mb-4" role="status">
                    <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body small">
                        Complete at least 1 lesson in this course to unlock reviews.
                        <a href="<?= e(url('learn/' . $courseId)) ?>" class="fw-semibold text-decoration-none ms-1">Continue learning &rarr;</a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Reviews List -->
            <div id="courseReviewsList" class="vstack gap-3">
                <?php $reviewItems = $reviewsPage['items'] ?? []; ?>
                <?php if (empty($reviewItems)): ?>
                    <?php
                    $emptyClass = 'tc-review-empty';
                    $emptyVariant = 'reviews';
                    $emptyHeadingTag = 'h3';
                    $emptyTitle = 'No reviews yet';
                    $emptyMessage = 'Reviews from enrolled students who have completed at least one lesson will appear here.';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                <?php else: ?>
                    <?php foreach ($reviewItems as $rev): ?>
                        <?php
                        $rRating = max(1, min(5, (int) ($rev['rating'] ?? 5)));
                        $rName = trim((string) ($rev['student_name'] ?? 'Student'));
                        $rParts = preg_split('/\s+/', $rName) ?: [];
                        $rInitials = mb_strtoupper(mb_substr($rParts[0] ?? 'S', 0, 1) . (count($rParts) > 1 ? mb_substr($rParts[count($rParts) - 1], 0, 1) : ''));
                        ?>
                        <article class="tc-review-card">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <?php if (!empty($rev['student_avatar_url'])): ?>
                                        <img src="<?= e((string) $rev['student_avatar_url']) ?>" alt="<?= e($rName) ?>" width="32" height="32" class="rounded-circle object-fit-cover flex-shrink-0">
                                    <?php else: ?>
                                        <span class="tc-nav-avatar-placeholder tc-avatar-teal flex-shrink-0" aria-hidden="true"><?= e($rInitials) ?></span>
                                    <?php endif; ?>
                                    <span class="fw-semibold small text-truncate"><?= e($rName) ?></span>
                                    <?php
                                    $starRating = (float) $rRating;
                                    $starSize = 'tc-stars-sm';
                                    require dirname(__DIR__) . '/partials/star-rating.php';
                                    ?>
                                </div>
                                <time class="small text-muted"><?= e((string) ($rev['date_label'] ?? '')) ?></time>
                            </div>
                            <?php if (!empty($rev['comment'])): ?>
                                <p class="small mb-0 tc-review-comment"><?= nl2br(e((string) $rev['comment'])) ?></p>
                            <?php else: ?>
                                <p class="small text-muted fst-italic mb-0">Rated <?= $rRating ?> out of 5 stars.</p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Reviews Pagination -->
            <?php
            $revCurPage = (int) ($reviewsPage['page'] ?? 1);
            $revTotalPages = (int) ($reviewsPage['total_pages'] ?? 1);
            ?>
            <nav
                id="courseReviewsPaginationNav"
                class="mt-4<?= $revTotalPages <= 1 ? ' d-none' : '' ?>"
                aria-label="Course reviews pagination"
            >
                <ul id="courseReviewsPagination" class="pagination justify-content-center mb-0 tc-pagination">
                    <?php if ($revTotalPages > 1): ?>
                        <li class="page-item<?= $revCurPage <= 1 ? ' disabled' : '' ?>">
                            <button type="button" class="page-link" data-review-page="<?= max(1, $revCurPage - 1) ?>"<?= $revCurPage <= 1 ? ' disabled' : '' ?>>Previous</button>
                        </li>
                        <?php for ($p = 1; $p <= $revTotalPages; $p++): ?>
                            <li class="page-item<?= $p === $revCurPage ? ' active' : '' ?>">
                                <button type="button" class="page-link" data-review-page="<?= $p ?>"<?= $p === $revCurPage ? ' aria-current="page"' : '' ?>><?= $p ?></button>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item<?= $revCurPage >= $revTotalPages ? ' disabled' : '' ?>">
                            <button type="button" class="page-link" data-review-page="<?= min($revTotalPages, $revCurPage + 1) ?>"<?= $revCurPage >= $revTotalPages ? ' disabled' : '' ?>>Next</button>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </section>
    </div>

    <!-- Sticky Action Card (Right Column) -->
    <div class="col-12 col-lg-4">
        <aside class="tc-card p-4 tc-sticky-card" aria-label="Course enrollment">
            <div class="d-flex align-items-baseline justify-content-between gap-2 mb-3">
                <div>
                    <span class="display-6 fw-bold <?= $isFree ? 'tc-price-free' : 'tc-price-paid' ?>">
                        <?= $priceHtml ?>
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

                <a href="<?= e(url('learn/' . $courseId)) ?>" class="btn btn-primary btn-lg w-100 mb-3">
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
                        <i class="bi bi-bag-check me-1" aria-hidden="true"></i>Buy now &mdash; <?= $priceHtml ?>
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
