<?php
/**
 * Public Home / Landing Page
 * Variables passed from HomeController::index():
 *   - array $subjects   Active subjects from Subject::allActive()
 *   - array $topTutors  Top 3 verified tutors from TutorProfile::searchPaginated()
 */

$subjects = $subjects ?? [];
$topTutors = $topTutors ?? [];
$viewerRole = ($currentUser['role'] ?? null);
$showFavBtn = ($viewerRole === null || $viewerRole === 'student');
$homeStats = $homeStats ?? [
    'verified_tutors' => 0,
    'completed_sessions' => 0,
    'published_courses' => 0,
    'avg_rating' => 0.0,
];
$featuredSubjects = array_slice($subjects, 0, 5);

$modeLabels = [
    'online' => 'Online',
    'offline' => 'In-person',
    'both' => 'Online & in-person',
];

$avatarPalette = ['tc-avatar-teal', 'tc-avatar-ink', 'tc-avatar-coral'];

$makeInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (empty($parts)) {
        return 'T';
    }
    $first = mb_substr($parts[0], 0, 1);
    $second = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $second);
};
?>

<!-- 1. Hero (flat sand background, two columns on desktop, stacked on mobile) -->
<section class="tc-home-hero" aria-labelledby="homeHeroTitle">
    <div class="row align-items-center g-4 g-lg-5">
        <div class="col-12 col-lg-7">
            <span class="tc-chip-coral mb-3">Verified tutors only</span>

            <h1 id="homeHeroTitle" class="tc-home-hero-title mb-3">
                Learn from tutors who are checked, rated and ready.
            </h1>

            <p class="tc-home-hero-subtext mb-4">
                Compare subject, price and real reviews. Pick an open slot and get confirmed in minutes.
            </p>

            <!-- Search mode switcher: Quick search vs Describe what you need (AI) -->
            <ul class="nav nav-pills tc-hero-search-tabs mb-2" id="homeHeroSearchTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="homeQuickSearchTab"
                        data-bs-toggle="pill"
                        data-bs-target="#homeQuickSearchPane"
                        type="button"
                        role="tab"
                        aria-controls="homeQuickSearchPane"
                        aria-selected="true"
                    >Quick search</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="homeAiSearchTab"
                        data-bs-toggle="pill"
                        data-bs-target="#homeAiSearchPane"
                        type="button"
                        role="tab"
                        aria-controls="homeAiSearchPane"
                        aria-selected="false"
                    ><i class="bi bi-stars me-1" aria-hidden="true"></i>Describe what you need</button>
                </li>
            </ul>

            <div class="tab-content mb-3">
                <div class="tab-pane fade show active" id="homeQuickSearchPane" role="tabpanel" aria-labelledby="homeQuickSearchTab">
                    <!-- Search bar (submits GET /tutors?q=...&subject=...) -->
                    <form action="<?= e(url('tutors')) ?>" method="GET" class="tc-hero-search" role="search" aria-label="Search tutors">
                        <div class="tc-hero-search-field">
                            <span class="tc-hero-search-icon" aria-hidden="true">
                                <i class="bi bi-search"></i>
                            </span>
                            <label for="homeQuery" class="visually-hidden">Search by topic or tutor name</label>
                            <input
                                type="search"
                                name="q"
                                id="homeQuery"
                                class="form-control tc-hero-search-input"
                                placeholder="Topic or tutor name..."
                                maxlength="100"
                            >
                        </div>

                        <span class="tc-hero-search-divider d-none d-sm-block" aria-hidden="true"></span>

                        <div class="tc-hero-search-select-wrap">
                            <label for="homeSubject" class="visually-hidden">Select subject</label>
                            <select
                                name="subject"
                                id="homeSubject"
                                class="form-select tc-hero-search-select"
                                aria-label="Filter by subject"
                            >
                                <option value="">All subjects</option>
                                <?php foreach ($subjects as $subOpt): ?>
                                    <option value="<?= (int) $subOpt['id'] ?>"><?= e((string) $subOpt['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary tc-hero-search-btn">Find tutors</button>
                    </form>
                </div>

                <div class="tab-pane fade" id="homeAiSearchPane" role="tabpanel" aria-labelledby="homeAiSearchTab">
                    <form action="<?= e(url('tutors')) ?>" method="GET" class="tc-hero-ai-form" role="search" aria-label="AI tutor finder">
                        <label for="homeAiPrompt" class="visually-hidden">Describe what you need</label>
                        <textarea
                            name="ai_q"
                            id="homeAiPrompt"
                            class="form-control mb-2"
                            rows="2"
                            maxlength="500"
                            placeholder="e.g. Calculus help, evenings, under 4000 a month — or বাংলায় লিখুন"
                            required
                        ></textarea>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm tc-chip tc-home-ai-example" data-ai-example="Calculus help, evenings, under 4000 a month">Calculus, evenings, &lt; 4000</button>
                                <button type="button" class="btn btn-sm tc-chip tc-home-ai-example" data-ai-example="গণিত এবং পদার্থবিজ্ঞান, অনলাইন, মাসে ৪০০০ টাকার মধ্যে">গণিত, অনলাইন, ৪০০০/মাস</button>
                            </div>
                            <span id="homeAiCounter" class="small text-muted">0 / 500</span>
                        </div>
                        <button type="submit" class="btn btn-primary tc-touch-btn">
                            <i class="bi bi-stars me-1" aria-hidden="true"></i>Find with AI
                        </button>
                    </form>
                </div>
            </div>

            <!-- Quick subject chips (4–5 active subjects, max 6) -->
            <div class="tc-hero-chips" aria-label="Quick subjects">
                <?php if (!empty($featuredSubjects)): ?>
                    <?php foreach ($featuredSubjects as $subject): ?>
                        <a
                            href="<?= e(url('tutors') . '?subject=' . (int) $subject['id']) ?>"
                            class="tc-chip tc-chip-link"
                        ><?= e((string) $subject['name']) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="<?= e(url('tutors')) ?>" class="tc-chip tc-chip-link">Mathematics</a>
                    <a href="<?= e(url('tutors')) ?>" class="tc-chip tc-chip-link">Computer Science</a>
                    <a href="<?= e(url('tutors')) ?>" class="tc-chip tc-chip-link">Physics</a>
                    <a href="<?= e(url('tutors')) ?>" class="tc-chip tc-chip-link">Chemistry</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Decorative "Next session" showcase card -->
        <div class="col-12 col-lg-5">
            <aside class="card tc-showcase-card" aria-label="Upcoming session preview">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <span class="tc-eyebrow">Next session</span>
                        <span class="badge tc-badge-confirmed">Confirmed</span>
                    </div>

                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="tc-avatar-teal tc-showcase-avatar" aria-hidden="true">MR</span>
                        <div class="min-w-0">
                            <div class="fw-semibold tc-showcase-name text-truncate">Dr. Maya Rahman</div>
                            <div class="small text-muted">Calculus II &middot; Thu, 4:00 PM</div>
                        </div>
                    </div>

                    <div class="tc-showcase-meta mb-4">
                        <span><i class="bi bi-camera-video me-1" aria-hidden="true"></i>Online 1-on-1</span>
                        <span><i class="bi bi-clock me-1" aria-hidden="true"></i>60 min</span>
                    </div>

                    <div class="btn btn-primary w-100 tc-showcase-btn" aria-hidden="true">
                        <i class="bi bi-camera-video-fill"></i>
                        <span>Join meeting</span>
                    </div>
                    <p class="tc-showcase-caption mb-0 mt-2 text-center">Student dashboard preview</p>
                </div>
            </aside>
        </div>
    </div>
</section>

<!-- 1b. Live stats strip (cached 10 min) -->
<section class="tc-stats-strip tc-reveal" aria-label="Platform statistics">
    <div class="tc-stats-grid">
        <div class="tc-stat-item">
            <span class="tc-stat-icon" aria-hidden="true"><i class="bi bi-patch-check"></i></span>
            <div>
                <div class="tc-stat-value"><?= e(number_format((int) ($homeStats['verified_tutors'] ?? 0))) ?></div>
                <div class="tc-stat-label">Verified tutors</div>
            </div>
        </div>
        <div class="tc-stat-item">
            <span class="tc-stat-icon" aria-hidden="true"><i class="bi bi-calendar2-check"></i></span>
            <div>
                <div class="tc-stat-value"><?= e(number_format((int) ($homeStats['completed_sessions'] ?? 0))) ?></div>
                <div class="tc-stat-label">Completed sessions</div>
            </div>
        </div>
        <div class="tc-stat-item">
            <span class="tc-stat-icon" aria-hidden="true"><i class="bi bi-collection-play"></i></span>
            <div>
                <div class="tc-stat-value"><?= e(number_format((int) ($homeStats['published_courses'] ?? 0))) ?></div>
                <div class="tc-stat-label">Courses</div>
            </div>
        </div>
        <div class="tc-stat-item">
            <span class="tc-stat-icon" aria-hidden="true"><i class="bi bi-star-fill"></i></span>
            <div>
                <div class="tc-stat-value">
                    <?php $avgStat = (float) ($homeStats['avg_rating'] ?? 0); ?>
                    <?= $avgStat > 0 ? e(number_format($avgStat, 1)) . ' / 5' : 'New' ?>
                </div>
                <div class="tc-stat-label">Average rating</div>
            </div>
        </div>
    </div>
</section>

<!-- 2. Top-rated tutors (shown only when real verified tutors are available) -->
<?php if (!empty($topTutors)): ?>
<section class="tc-home-section tc-reveal" aria-labelledby="topTutorsHeading">
    <div class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-between gap-2 mb-4">
        <div>
            <span class="tc-eyebrow mb-1">Top-rated</span>
            <h2 id="topTutorsHeading" class="tc-home-section-title mb-0">Top-rated tutors</h2>
        </div>
        <a href="<?= e(url('tutors')) ?>" class="tc-inline-link">
            <span>View all tutors</span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </a>
    </div>

    <div class="row g-4">
        <?php foreach ($topTutors as $idx => $tutor): ?>
            <?php
            $tutorName = (string) ($tutor['name'] ?? 'Tutor');
            $tutorId = (int) ($tutor['user_id'] ?? 0);
            $avgRating = (float) ($tutor['avg_rating'] ?? 0);
            $reviewCount = (int) ($tutor['review_count'] ?? 0);
            $hourlyRate = (float) ($tutor['hourly_rate'] ?? 0);
            $modeKey = (string) ($tutor['mode'] ?? 'online');
            $modeLabel = $modeLabels[$modeKey] ?? 'Online';
            $tutorTypeLabel = trim((string) ($tutor['tutor_type_label'] ?? ''));
            $instName = trim((string) ($tutor['institution_name'] ?? ''));
            $tutorSubjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];
            $shownSubjects = array_slice($tutorSubjects, 0, 3);
            $extraSubjects = max(0, count($tutorSubjects) - count($shownSubjects));
            $rawBio = trim((string) ($tutor['bio'] ?? ''));
            $bioSnippet = mb_strlen($rawBio) > 115 ? mb_substr($rawBio, 0, 112) . '...' : ($rawBio !== '' ? $rawBio : 'Verified tutor ready to help.');
            $avatarClass = $avatarPalette[$idx % count($avatarPalette)];
            ?>
            <div class="col-12 col-md-6 col-lg-4">
                <article class="card tc-card-hover tc-tutor-card h-100">
                    <div class="card-body tc-tutor-card-body d-flex flex-column">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                        <div class="tc-tutor-card-header flex-grow-1 min-w-0">
                            <?php if (!empty($tutor['avatar_url'])): ?>
                                <img
                                    src="<?= e((string) $tutor['avatar_url']) ?>"
                                    alt="<?= e($tutorName) ?>"
                                    width="56"
                                    height="56"
                                    loading="lazy"
                                    class="tc-avatar rounded-circle object-fit-cover flex-shrink-0"
                                >
                            <?php else: ?>
                                <span class="tc-avatar-placeholder <?= e($avatarClass) ?> flex-shrink-0" aria-hidden="true">
                                    <?= e($makeInitials($tutorName)) ?>
                                </span>
                            <?php endif; ?>

                            <div class="tc-tutor-card-meta">
                                <div class="tc-tutor-card-name-row mb-1">
                                    <h3 class="tc-tutor-name mb-0"><?= e($tutorName) ?></h3>
                                    <?php if (!empty($tutor['badges']['fully_verified'])): ?>
                                        <?php
                                        $verificationBadges = $tutor['badges'];
                                        $badgeMode = 'compact';
                                        require dirname(__DIR__) . '/partials/verification_badges.php';
                                        ?>
                                    <?php elseif (!empty($tutor['verified'])): ?>
                                        <span class="tc-chip-teal tc-verified-chip">
                                            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>Verified
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($tutorTypeLabel !== ''): ?>
                                        <span class="tc-chip"><?= e($tutorTypeLabel) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($instName !== ''): ?>
                                    <div class="tc-tutor-card-inst small text-body-secondary mb-1" title="<?= e($instName) ?>">
                                        <i class="bi bi-mortarboard flex-shrink-0" aria-hidden="true"></i>
                                        <span class="tc-tutor-card-inst-text"><?= e($instName) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="tc-tutor-card-rating">
                                    <?php
                                    $starRating = $avgRating;
                                    $starSize = 'tc-stars-sm';
                                    require dirname(__DIR__) . '/partials/star-rating.php';
                                    ?>
                                    <span class="fw-semibold"><?= e(number_format($avgRating, 1)) ?></span>
                                    <span class="text-muted">(<?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?>)</span>
                                </div>
                            </div>
                        </div>
                        <?php if ($showFavBtn): ?>
                            <?php $isFavT = !empty($tutor['is_favorited']); ?>
                            <button
                                type="button"
                                class="tc-fav-btn js-favorite-btn<?= $isFavT ? ' is-saved' : '' ?>"
                                data-fav-type="tutor"
                                data-fav-id="<?= $tutorId ?>"
                                data-fav-saved="<?= $isFavT ? '1' : '0' ?>"
                                aria-pressed="<?= $isFavT ? 'true' : 'false' ?>"
                                aria-label="<?= e($isFavT ? "Remove {$tutorName} from saved" : "Save {$tutorName}") ?>"
                                title="<?= e($isFavT ? 'Saved' : 'Save tutor') ?>"
                            >
                                <i class="bi <?= $isFavT ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i>
                            </button>
                        <?php endif; ?>
                        </div>

                        <div class="tc-tutor-card-chips mb-3">
                            <span class="tc-chip-coral"><?= e($modeLabel) ?></span>
                            <?php foreach ($shownSubjects as $sub): ?>
                                <span class="tc-chip"><?= e((string) ($sub['name'] ?? '')) ?></span>
                            <?php endforeach; ?>
                            <?php if ($extraSubjects > 0): ?>
                                <span class="tc-chip">+<?= $extraSubjects ?></span>
                            <?php endif; ?>
                        </div>

                        <p class="tc-tutor-card-bio mb-0 flex-grow-1"><?= e($bioSnippet) ?></p>

                        <hr class="tc-tutor-card-divider">

                        <div class="tc-tutor-card-footer mt-auto">
                            <?php $minMonthly = isset($tutor['min_monthly_price']) && $tutor['min_monthly_price'] !== null ? (float) $tutor['min_monthly_price'] : null; ?>
                            <div class="tc-tutor-price tc-price-pill">
                                <?php if ($minMonthly !== null && $minMonthly > 0): ?>
                                    <span class="tc-tutor-price-unit me-1">From</span>
                                    <span class="tc-tutor-price-value"><?= money_html($minMonthly) ?></span>
                                    <span class="tc-tutor-price-unit">/ month</span>
                                <?php else: ?>
                                    <span class="tc-tutor-price-unit fw-semibold">No plan yet</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($minMonthly !== null && $minMonthly > 0): ?>
                                <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="btn btn-primary btn-sm tc-tutor-profile-btn stretched-link">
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
</section>
<?php endif; ?>

<!-- 2b. Popular courses strip (only rendered if published courses exist) -->
<?php $popularCourses = $popularCourses ?? []; ?>
<?php if (!empty($popularCourses)): ?>
<section class="tc-home-section tc-reveal" aria-labelledby="popularCoursesHeading">
    <div class="d-flex flex-column flex-md-row align-items-start align-items-md-end justify-content-between gap-2 mb-4">
        <div>
            <span class="tc-eyebrow mb-1">Recorded courses</span>
            <h2 id="popularCoursesHeading" class="tc-home-section-title mb-1">Popular courses</h2>
            <p class="text-muted mb-0">Self-paced video courses crafted by verified tutors.</p>
        </div>
        <a href="<?= e(url('courses')) ?>" class="btn btn-outline-primary btn-sm">
            Explore all courses <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </a>
    </div>

    <div class="row g-4">
        <?php foreach ($popularCourses as $course): ?>
            <?php
            $cid = (int) ($course['id'] ?? 0);
            $price = (float) ($course['price'] ?? 0);
            $isFree = $price <= 0;
            $priceLabel = $isFree
                ? 'Free'
                : money($price);
            $lessonCount = (int) ($course['lesson_count'] ?? 0);
            $enrolledCount = (int) ($course['enrollment_count'] ?? 0);
            $durSec = (int) ($course['total_duration'] ?? 0);
            $totalMin = $durSec > 0 ? max(1, (int) round($durSec / 60)) : 0;
            $durLabel = $totalMin >= 60
                ? intdiv($totalMin, 60) . 'h' . ($totalMin % 60 > 0 ? ' ' . ($totalMin % 60) . 'm' : '')
                : ($totalMin > 0 ? $totalMin . 'm' : '0m');
            $thumbUrl = !empty($course['thumbnail']) ? course_thumb_url((string) $course['thumbnail']) : '';
            ?>
            <div class="col-12 col-md-6 col-lg-4">
                <article class="card tc-card-hover tc-course-card h-100 overflow-hidden d-flex flex-column">
                    <div class="tc-course-thumb-wrap position-relative">
                    <a href="<?= e(url('courses/' . $cid)) ?>" class="d-block w-100 h-100 text-decoration-none">
                        <?php if ($thumbUrl !== ''): ?>
                            <img
                                src="<?= e($thumbUrl) ?>"
                                alt="<?= e((string) $course['title']) ?>"
                                width="640"
                                height="360"
                                class="tc-course-thumb w-100 h-100 object-fit-cover"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                                <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                                <span class="small">Recorded course</span>
                            </div>
                        <?php endif; ?>
                    </a>
                    <?php if ($showFavBtn): ?>
                        <?php $isFavC = !empty($course['is_favorited']); ?>
                        <button
                            type="button"
                            class="tc-fav-btn tc-fav-btn-overlay js-favorite-btn<?= $isFavC ? ' is-saved' : '' ?> position-absolute top-0 start-0 m-3"
                            data-fav-type="course"
                            data-fav-id="<?= $cid ?>"
                            data-fav-saved="<?= $isFavC ? '1' : '0' ?>"
                            aria-pressed="<?= $isFavC ? 'true' : 'false' ?>"
                            aria-label="<?= e($isFavC ? 'Remove course from saved' : 'Save course') ?>"
                            title="<?= e($isFavC ? 'Saved' : 'Save course') ?>"
                        >
                            <i class="bi <?= $isFavC ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i>
                        </button>
                    <?php endif; ?>
                    <span class="tc-course-price-pill <?= $isFree ? 'tc-status-chip-done' : 'tc-badge-coral' ?> position-absolute top-0 end-0 m-3">
                        <?= e($priceLabel) ?>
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
                        <h3 class="h5 fw-bold mb-1 tc-course-card-title">
                            <a href="<?= e(url('courses/' . $cid)) ?>" class="text-decoration-none text-reset stretched-link">
                                <?= e((string) $course['title']) ?>
                            </a>
                        </h3>
                        <p class="small text-body-secondary mb-2">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i><?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
                        </p>
                        <?php
                        $cRating = (float) ($course['rating_avg'] ?? 0);
                        $cReviewCount = (int) ($course['rating_count'] ?? 0);
                        ?>
                        <div class="tc-tutor-card-rating mb-3">
                            <?php
                            $starRating = $cRating;
                            $starSize = 'tc-stars-sm';
                            require dirname(__DIR__) . '/partials/star-rating.php';
                            ?>
                            <?php if ($cReviewCount > 0): ?>
                                <span class="fw-semibold"><?= e(number_format($cRating, 1)) ?></span>
                                <span class="text-muted">(<?= $cReviewCount ?> <?= $cReviewCount === 1 ? 'review' : 'reviews' ?>)</span>
                            <?php else: ?>
                                <span class="text-muted">No reviews yet</span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mt-auto pt-3 border-top">
                            <span>
                                <i class="bi bi-collection-play me-1" aria-hidden="true"></i><?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                            </span>
                            <span>
                                <i class="bi bi-clock me-1" aria-hidden="true"></i><?= e($durLabel) ?>
                            </span>
                            <span class="ms-auto">
                                <i class="bi bi-people me-1" aria-hidden="true"></i><?= $enrolledCount ?> enrolled
                            </span>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- 3. How it works (3 numbered cards with teal-tint icon squares) -->
<section id="how-it-works" class="tc-home-section tc-anchor-target tc-reveal" aria-labelledby="howItWorksHeading">
    <div class="mb-4">
        <span class="tc-eyebrow mb-1">How it works</span>
        <h2 id="howItWorksHeading" class="tc-home-section-title mb-1">Book a session in three simple steps</h2>
        <p class="text-muted mb-0">No back-and-forth messages. Pick an open slot and get confirmed fast.</p>
    </div>

    <div class="row g-4">
        <div class="col-12 col-md-4">
            <div class="card h-100 tc-step-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="tc-icon-square" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <span class="tc-step-num" aria-hidden="true">01</span>
                    </div>
                    <h3 class="tc-card-title mb-2">Search</h3>
                    <p class="small text-muted mb-0">Filter verified tutors by subject, monthly plan price, rating, and online or in-person preference.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card h-100 tc-step-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="tc-icon-square" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
                        <span class="tc-step-num" aria-hidden="true">02</span>
                    </div>
                    <h3 class="tc-card-title mb-2">Book</h3>
                    <p class="small text-muted mb-0">Choose an open time slot directly from the tutor's live calendar with zero double-booking risk.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card h-100 tc-step-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="tc-icon-square" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
                        <span class="tc-step-num" aria-hidden="true">03</span>
                    </div>
                    <h3 class="tc-card-title mb-2">Learn and review</h3>
                    <p class="small text-muted mb-0">Join your confirmed session online or in person, then leave an honest review after class.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 4. Why students trust us (4 real-feature cards) -->
<section class="tc-home-section tc-reveal" aria-labelledby="trustHeading">
    <div class="mb-4">
        <span class="tc-eyebrow mb-1">Built for trust</span>
        <h2 id="trustHeading" class="tc-home-section-title mb-1">Why students trust us</h2>
        <p class="text-muted mb-0">Every workflow is backed by real verification, locking, and preview safeguards.</p>
    </div>

    <div class="row g-3 g-lg-4">
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-patch-check"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Verified tutors</h3>
                    <p class="small text-muted mb-0">Email, phone OTP, and institution proof are checked before a tutor appears in search.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-shield-check"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">No double booking</h3>
                    <p class="small text-muted mb-0">Database-level slot locking guarantees every open time slot can only be booked once.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-credit-card-2-front"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Protected checkout &amp; receipts</h3>
                    <p class="small text-muted mb-0">Server-priced checkout with idempotent enrollment records and instant downloadable receipts.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-play-circle"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Free preview lessons</h3>
                    <p class="small text-muted mb-0">Watch free preview videos right on the course page before you decide to enroll.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 4b. Short Frequently Asked Questions (full list on /faq) -->
<section class="tc-home-section tc-reveal" aria-labelledby="homeFaqHeading">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
        <div>
            <span class="tc-eyebrow mb-1">Questions &amp; answers</span>
            <h2 id="homeFaqHeading" class="tc-home-section-title mb-1">Frequently asked questions</h2>
            <p class="text-muted mb-0">Quick answers about monthly plans, verification, and recorded courses.</p>
        </div>
        <a href="<?= e(url('faq')) ?>" class="btn btn-outline-primary btn-sm tc-touch-btn d-inline-flex align-items-center">
            <span>View all FAQs</span>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </a>
    </div>

    <div class="accordion tc-faq-accordion" id="homeFaqAccordion">
        <div class="accordion-item tc-faq-item">
            <h3 class="accordion-header" id="faqHead1">
                <button class="accordion-button tc-faq-btn" type="button" data-bs-toggle="collapse" data-bs-target="#faqBody1" aria-expanded="true" aria-controls="faqBody1">
                    How do monthly tutoring plans work?
                </button>
            </h3>
            <div id="faqBody1" class="accordion-collapse collapse show" aria-labelledby="faqHead1" data-bs-parent="#homeFaqAccordion">
                <div class="accordion-body tc-faq-body">
                    Verified tutors offer 12-class and 15-class monthly plans. Pick your plan, choose 2–5 weekly days and open times, review all generated dates (within 42 days), and confirm at checkout.
                </div>
            </div>
        </div>

        <div class="accordion-item tc-faq-item">
            <h3 class="accordion-header" id="faqHead2">
                <button class="accordion-button tc-faq-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqBody2" aria-expanded="false" aria-controls="faqBody2">
                    How are tutors verified on TutorConnect?
                </button>
            </h3>
            <div id="faqBody2" class="accordion-collapse collapse" aria-labelledby="faqHead2" data-bs-parent="#homeFaqAccordion">
                <div class="accordion-body tc-faq-body">
                    Every tutor verifies their email address, confirms their phone number via a 6-digit OTP, and proves their institution affiliation via an institutional email domain or admin-reviewed ID document.
                </div>
            </div>
        </div>

        <div class="accordion-item tc-faq-item">
            <h3 class="accordion-header" id="faqHead3">
                <button class="accordion-button tc-faq-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqBody3" aria-expanded="false" aria-controls="faqBody3">
                    How does TutorConnect prevent double booking?
                </button>
            </h3>
            <div id="faqBody3" class="accordion-collapse collapse" aria-labelledby="faqHead3" data-bs-parent="#homeFaqAccordion">
                <div class="accordion-body tc-faq-body">
                    All sessions in a monthly plan are locked inside a single database transaction with a unique active-slot constraint, so two students can never book the same time slot.
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 5. Final call-to-action band (solid teal, white text) -->
<section class="tc-cta-band tc-reveal" aria-labelledby="homeCtaHeading">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-7">
            <h2 id="homeCtaHeading" class="tc-cta-title mb-2">Ready for your next 1-on-1 session?</h2>
            <p class="tc-cta-subtext mb-0">
                Browse verified tutors across university subjects and lock in a time that fits your week.
            </p>
        </div>
        <div class="col-12 col-lg-5">
            <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                <a href="<?= e(url('tutors')) ?>" class="btn tc-cta-btn-light">Find a tutor</a>
                <?php if (!$currentUser): ?>
                    <a href="<?= e(url('signup')) ?>" class="btn tc-cta-btn-outline">Become a tutor</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
