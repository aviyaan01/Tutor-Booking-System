<?php
/**
 * Student Saved Tutors & Courses Page (GET /student/saved).
 * Variables:
 *   - array<int, array<string, mixed>> $savedTutors
 *   - array<int, array<string, mixed>> $savedCourses
 *   - string $activeTab ('tutors' | 'courses')
 */

$savedTutors = $savedTutors ?? [];
$savedCourses = $savedCourses ?? [];
$activeTab = ($activeTab ?? 'tutors') === 'courses' ? 'courses' : 'tutors';

$modeLabels = [
    'online' => 'Online',
    'offline' => 'In-person',
    'both' => 'Online & in-person',
];
$avatarPalette = ['tc-avatar-teal', 'tc-avatar-ink', 'tc-avatar-coral'];

$makeInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? 'T', 0, 1);
    $second = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $second);
};

$headerEyebrow = 'My learning';
$headerTitle = 'Saved tutors & courses';
$headerSubtitle = 'Keep track of tutors and recorded courses you want to revisit or book later.';
$headerActionLabel = 'Find tutors';
$headerActionUrl = url('tutors');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-search';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<section id="savedPageRoot" aria-label="Saved items">
    <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll mb-4" id="savedTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button
                class="nav-link<?= $activeTab === 'tutors' ? ' active' : '' ?>"
                id="saved-tutors-tab"
                data-bs-toggle="tab"
                data-bs-target="#saved-tutors-pane"
                type="button"
                role="tab"
                aria-controls="saved-tutors-pane"
                aria-selected="<?= $activeTab === 'tutors' ? 'true' : 'false' ?>"
            >
                <i class="bi bi-people me-1" aria-hidden="true"></i>
                <span>Tutors</span>
                <span class="tc-pill-count" id="savedTutorsCount"><?= count($savedTutors) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link<?= $activeTab === 'courses' ? ' active' : '' ?>"
                id="saved-courses-tab"
                data-bs-toggle="tab"
                data-bs-target="#saved-courses-pane"
                type="button"
                role="tab"
                aria-controls="saved-courses-pane"
                aria-selected="<?= $activeTab === 'courses' ? 'true' : 'false' ?>"
            >
                <i class="bi bi-collection-play me-1" aria-hidden="true"></i>
                <span>Courses</span>
                <span class="tc-pill-count" id="savedCoursesCount"><?= count($savedCourses) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="savedTabContent">
        <!-- Saved Tutors Tab -->
        <div
            class="tab-pane fade<?= $activeTab === 'tutors' ? ' show active' : '' ?>"
            id="saved-tutors-pane"
            role="tabpanel"
            aria-labelledby="saved-tutors-tab"
            tabindex="0"
        >
            <div id="savedTutorsEmpty" class="card tc-state-card<?= empty($savedTutors) ? '' : ' d-none' ?>">
                <?php
                $emptyVariant = 'search';
                $emptyTitle = 'No saved tutors yet';
                $emptyMessage = 'Tap the heart button on any tutor card or profile to bookmark them for later.';
                $emptyActionLabel = 'Find tutors';
                $emptyActionHref = url('tutors');
                $emptyActionIcon = 'bi-search';
                require dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            </div>

            <div class="row g-4<?= empty($savedTutors) ? ' d-none' : '' ?>" id="savedTutorsGrid">
                <?php foreach ($savedTutors as $idx => $tutor): ?>
                    <?php
                    $tid = (int) ($tutor['user_id'] ?? 0);
                    $tName = (string) ($tutor['name'] ?? 'Tutor');
                    $tRating = (float) ($tutor['avg_rating'] ?? 0);
                    $tReviews = (int) ($tutor['review_count'] ?? 0);
                    $tRate = (float) ($tutor['hourly_rate'] ?? 0);
                    $tMode = $modeLabels[(string) ($tutor['mode'] ?? 'online')] ?? 'Online';
                    $tSubjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];
                    $tBio = trim((string) ($tutor['bio'] ?? ''));
                    $avatarCls = $avatarPalette[$idx % count($avatarPalette)];
                    ?>
                    <div class="col-12 col-md-6 col-lg-4" data-saved-card="tutor" data-saved-id="<?= $tid ?>">
                        <article class="card tc-card-hover tc-tutor-card h-100">
                            <div class="card-body tc-tutor-card-body d-flex flex-column">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                                    <div class="tc-tutor-card-header flex-grow-1 min-w-0">
                                        <?php if (!empty($tutor['avatar_url'])): ?>
                                            <img
                                                src="<?= e((string) $tutor['avatar_url']) ?>"
                                                alt="<?= e($tName) ?>"
                                                width="52"
                                                height="52"
                                                loading="lazy"
                                                class="tc-avatar rounded-circle object-fit-cover flex-shrink-0"
                                            >
                                        <?php else: ?>
                                            <span class="tc-avatar-placeholder <?= e($avatarCls) ?> flex-shrink-0" aria-hidden="true">
                                                <?= e($makeInitials($tName)) ?>
                                            </span>
                                        <?php endif; ?>

                                        <div class="tc-tutor-card-meta">
                                            <div class="tc-tutor-card-name-row mb-1">
                                                <h2 class="tc-tutor-name mb-0"><?= e($tName) ?></h2>
                                                <span class="tc-chip-teal tc-verified-chip">
                                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>Verified
                                                </span>
                                            </div>
                                            <div class="tc-tutor-card-rating">
                                                <?php
                                                $starRating = $tRating;
                                                $starSize = 'tc-stars-sm';
                                                require dirname(__DIR__) . '/partials/star-rating.php';
                                                ?>
                                                <span class="fw-semibold"><?= e(number_format($tRating, 1)) ?></span>
                                                <span class="text-muted">(<?= $tReviews ?>)</span>
                                            </div>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        class="tc-fav-btn is-saved js-favorite-btn"
                                        data-fav-type="tutor"
                                        data-fav-id="<?= $tid ?>"
                                        data-fav-saved="1"
                                        data-remove-on-unsave="1"
                                        aria-pressed="true"
                                        aria-label="Remove <?= e($tName) ?> from saved"
                                        title="Remove from saved"
                                    >
                                        <i class="bi bi-heart-fill" aria-hidden="true"></i>
                                    </button>
                                </div>

                                <div class="tc-tutor-card-chips mb-3">
                                    <span class="tc-chip-coral"><?= e($tMode) ?></span>
                                    <?php foreach (array_slice($tSubjects, 0, 3) as $sub): ?>
                                        <span class="tc-chip"><?= e((string) ($sub['name'] ?? '')) ?></span>
                                    <?php endforeach; ?>
                                </div>

                                <p class="tc-tutor-card-bio mb-0 flex-grow-1">
                                    <?= e($tBio !== '' ? $tBio : 'Verified tutor ready to help.') ?>
                                </p>

                                <hr class="tc-tutor-card-divider">

                                <div class="tc-tutor-card-footer mt-auto">
                                    <?php $tMinMonthly = isset($tutor['min_monthly_price']) && $tutor['min_monthly_price'] !== null ? (float) $tutor['min_monthly_price'] : null; ?>
                                    <div class="tc-tutor-price tc-price-pill">
                                        <?php if ($tMinMonthly !== null && $tMinMonthly > 0): ?>
                                            <span class="tc-tutor-price-unit me-1">From</span>
                                            <span class="tc-tutor-price-value"><?= money_html($tMinMonthly) ?></span>
                                            <span class="tc-tutor-price-unit">/ month</span>
                                        <?php else: ?>
                                            <span class="tc-tutor-price-unit fw-semibold">No plan yet</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($tMinMonthly !== null && $tMinMonthly > 0): ?>
                                        <a href="<?= e(url('tutors/' . $tid)) ?>" class="btn btn-primary btn-sm tc-tutor-profile-btn">
                                            View profile
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" disabled aria-disabled="true">Book</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Saved Courses Tab -->
        <div
            class="tab-pane fade<?= $activeTab === 'courses' ? ' show active' : '' ?>"
            id="saved-courses-pane"
            role="tabpanel"
            aria-labelledby="saved-courses-tab"
            tabindex="0"
        >
            <div id="savedCoursesEmpty" class="card tc-state-card<?= empty($savedCourses) ? '' : ' d-none' ?>">
                <?php
                $emptyVariant = 'courses';
                $emptyTitle = 'No saved courses yet';
                $emptyMessage = 'Save recorded courses you are interested in to compare lessons and enroll when ready.';
                $emptyActionLabel = 'Browse courses';
                $emptyActionHref = url('courses');
                $emptyActionIcon = 'bi-collection-play';
                require dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            </div>

            <div class="row g-4<?= empty($savedCourses) ? ' d-none' : '' ?>" id="savedCoursesGrid">
                <?php foreach ($savedCourses as $course): ?>
                    <?php
                    $cid = (int) ($course['id'] ?? 0);
                    $cTitle = (string) ($course['title'] ?? 'Course');
                    $cPrice = (float) ($course['price'] ?? 0);
                    $cFree = $cPrice <= 0;
                    $cPriceLabel = $cFree ? 'Free' : money($cPrice);
                    $cLessons = (int) ($course['lesson_count'] ?? 0);
                    $cRating = (float) ($course['rating_avg'] ?? 0);
                    $cCount = (int) ($course['rating_count'] ?? 0);
                    $cThumb = (string) ($course['thumbnail_url'] ?? '');
                    ?>
                    <div class="col-12 col-md-6 col-lg-4" data-saved-card="course" data-saved-id="<?= $cid ?>">
                        <article class="card tc-card-hover tc-course-card h-100 overflow-hidden d-flex flex-column">
                            <div class="tc-course-thumb-wrap position-relative">
                                <a href="<?= e(url('courses/' . $cid)) ?>" class="d-block w-100 h-100 text-decoration-none">
                                    <?php if ($cThumb !== ''): ?>
                                        <img
                                            src="<?= e($cThumb) ?>"
                                            alt="<?= e($cTitle) ?>"
                                            width="640"
                                            height="360"
                                            loading="lazy"
                                            class="tc-course-thumb w-100 h-100 object-fit-cover"
                                        >
                                    <?php else: ?>
                                        <div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                                            <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                                            <span class="small">Recorded course</span>
                                        </div>
                                    <?php endif; ?>
                                </a>
                                <button
                                    type="button"
                                    class="tc-fav-btn tc-fav-btn-overlay is-saved js-favorite-btn position-absolute top-0 start-0 m-3"
                                    data-fav-type="course"
                                    data-fav-id="<?= $cid ?>"
                                    data-fav-saved="1"
                                    data-remove-on-unsave="1"
                                    aria-pressed="true"
                                    aria-label="Remove <?= e($cTitle) ?> from saved"
                                    title="Remove from saved"
                                >
                                    <i class="bi bi-heart-fill" aria-hidden="true"></i>
                                </button>
                                <span class="tc-course-price-pill <?= $cFree ? 'tc-status-chip-done' : 'tc-badge-coral' ?> position-absolute top-0 end-0 m-3">
                                    <?= e($cPriceLabel) ?>
                                </span>
                            </div>

                            <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <span class="tc-chip tc-chip-teal"><?= e((string) ($course['subject_name'] ?? 'General')) ?></span>
                                    <?php if (!empty($course['tutor_verified'])): ?>
                                        <span class="tc-chip-teal tc-verified-chip">
                                            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>Verified
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h2 class="h5 fw-bold mb-1 tc-course-card-title">
                                    <a href="<?= e(url('courses/' . $cid)) ?>" class="text-decoration-none text-reset">
                                        <?= e($cTitle) ?>
                                    </a>
                                </h2>
                                <p class="small text-body-secondary mb-2">
                                    <i class="bi bi-person-circle me-1" aria-hidden="true"></i><?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
                                </p>
                                <div class="tc-tutor-card-rating mb-3">
                                    <?php
                                    $starRating = $cRating;
                                    $starSize = 'tc-stars-sm';
                                    require dirname(__DIR__) . '/partials/star-rating.php';
                                    ?>
                                    <?php if ($cCount > 0): ?>
                                        <span class="fw-semibold"><?= e(number_format($cRating, 1)) ?></span>
                                        <span class="text-muted">(<?= $cCount ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">No reviews yet</span>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mt-auto pt-3 border-top">
                                    <span class="small text-body-secondary">
                                        <i class="bi bi-collection-play me-1" aria-hidden="true"></i><?= $cLessons ?> <?= $cLessons === 1 ? 'lesson' : 'lessons' ?>
                                    </span>
                                    <a href="<?= e(url('courses/' . $cid)) ?>" class="btn btn-primary btn-sm">View course</a>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
