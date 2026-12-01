<?php
/**
 * Public Home / Landing Page
 * Variables passed from HomeController::index():
 *   - array $subjects   Active subjects from Subject::allActive()
 *   - array $topTutors  Top 3 verified tutors from TutorProfile::searchPaginated()
 */

$subjects = $subjects ?? [];
$topTutors = $topTutors ?? [];
$featuredSubjects = array_slice($subjects, 0, 6);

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

            <!-- Search bar (submits GET /tutors?q=...) -->
            <form action="<?= e(url('tutors')) ?>" method="GET" class="tc-hero-search mb-3" role="search" aria-label="Search tutors">
                <span class="tc-hero-search-icon" aria-hidden="true">
                    <i class="bi bi-search"></i>
                </span>
                <label for="homeQuery" class="visually-hidden">Search by subject, topic, or tutor name</label>
                <input
                    type="search"
                    name="q"
                    id="homeQuery"
                    class="form-control tc-hero-search-input"
                    placeholder="Try Calculus, Python, Physics, or a tutor's name..."
                    maxlength="100"
                >
                <button type="submit" class="btn btn-primary tc-hero-search-btn">Search</button>
            </form>

            <!-- Subject chips -->
            <div class="tc-hero-chips" aria-label="Popular subjects">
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
            <aside class="card tc-showcase-card" aria-label="Sample session preview">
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
                    <p class="tc-showcase-caption mb-0 mt-2 text-center">Sample student dashboard preview</p>
                </div>
            </aside>
        </div>
    </div>
</section>

<!-- 2. Top-rated tutors (shown only when real verified tutors are available) -->
<?php if (!empty($topTutors)): ?>
<section class="tc-home-section" aria-labelledby="topTutorsHeading">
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
                        <div class="tc-tutor-card-header mb-3">
                            <?php if (!empty($tutor['avatar_url'])): ?>
                                <img
                                    src="<?= e((string) $tutor['avatar_url']) ?>"
                                    alt="<?= e($tutorName) ?>"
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
                            <div class="tc-tutor-price">
                                <span class="tc-tutor-price-value"><?= e(money($hourlyRate)) ?></span>
                                <span class="tc-tutor-price-unit">/hr</span>
                            </div>
                            <a href="<?= e(url('tutors/' . $tutorId)) ?>" class="btn btn-primary btn-sm tc-tutor-profile-btn stretched-link">
                                View profile
                            </a>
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
<section class="tc-home-section" aria-labelledby="popularCoursesHeading">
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
                    <a href="<?= e(url('courses/' . $cid)) ?>" class="tc-course-thumb-wrap position-relative d-block text-decoration-none">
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
                                <span class="small">Recorded course</span>
                            </div>
                        <?php endif; ?>
                        <span class="tc-course-price-pill <?= $isFree ? 'tc-status-chip-done' : 'tc-badge-coral' ?> position-absolute top-0 end-0 m-3">
                            <?= e($priceLabel) ?>
                        </span>
                    </a>
                    <div class="card-body p-4 d-flex flex-column flex-grow-1">
                        <div class="mb-2">
                            <span class="tc-chip tc-chip-teal"><?= e((string) ($course['subject_name'] ?? 'General')) ?></span>
                        </div>
                        <h3 class="h5 fw-bold mb-1 tc-course-card-title">
                            <a href="<?= e(url('courses/' . $cid)) ?>" class="text-decoration-none text-reset stretched-link">
                                <?= e((string) $course['title']) ?>
                            </a>
                        </h3>
                        <p class="small text-body-secondary mb-3">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i><?= e((string) ($course['tutor_name'] ?? 'Verified tutor')) ?>
                        </p>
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
<section id="how-it-works" class="tc-home-section tc-anchor-target" aria-labelledby="howItWorksHeading">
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
                    <p class="small text-muted mb-0">Filter verified tutors by subject, hourly rate, rating, and online or in-person preference.</p>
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

<!-- 4. Benefits row (4 small cards) -->
<section class="tc-home-section" aria-labelledby="benefitsHeading">
    <h2 id="benefitsHeading" class="visually-hidden">Why choose TutorConnect</h2>
    <div class="row g-3 g-lg-4">
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-patch-check"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Verified tutors</h3>
                    <p class="small text-muted mb-0">Every tutor profile is reviewed and approved by an admin before appearing in search.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-shield-check"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">No double-booking</h3>
                    <p class="small text-muted mb-0">Database-level slot locking ensures each open time slot can only be booked once.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-laptop"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Online or in person</h3>
                    <p class="small text-muted mb-0">Automatic Jitsi meeting links for online classes, or meet face-to-face on campus.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <div class="card h-100 tc-benefit-card">
                <div class="card-body p-4">
                    <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true">
                        <i class="bi bi-star"></i>
                    </span>
                    <h3 class="tc-benefit-title mb-1">Honest reviews</h3>
                    <p class="small text-muted mb-0">Only students who completed a session can rate and review their tutor.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 5. Final call-to-action band (solid teal, white text) -->
<section class="tc-cta-band" aria-labelledby="homeCtaHeading">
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
