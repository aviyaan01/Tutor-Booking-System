<?php
/** @var array $tutor */
/** @var array<string, array<int, array<string, mixed>>> $slotsByDate */
/** @var array<int, array<string, mixed>> $reviews */
$currentUser = $currentUser ?? auth();
$isGuest = !$currentUser;
$isStudent = $currentUser && ($currentUser['role'] ?? '') === 'student';

$tutorId = (int) ($tutor['user_id'] ?? $tutor['id'] ?? 0);
$tutorName = (string) ($tutor['name'] ?? 'Tutor');
$initials = '';
foreach (preg_split('/\s+/', trim($tutorName)) ?: [] as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    if (mb_strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'T';
}

$avatarPalette = ['tc-avatar-teal', 'tc-avatar-ink', 'tc-avatar-coral'];
$avatarToneClass = $avatarPalette[abs($tutorId) % count($avatarPalette)];
$avatarUrl = !empty($tutor['avatar']) ? upload_url((string) $tutor['avatar']) : '';

$modeMap = [
    'online' => 'Online',
    'offline' => 'In-person',
    'both' => 'Online & in-person',
];
$modeLabel = $modeMap[(string) ($tutor['mode'] ?? '')] ?? 'Online';
$avgRating = (float) ($tutor['avg_rating'] ?? 0);
$reviewCount = (int) ($tutor['review_count'] ?? 0);
$experienceYears = (int) ($tutor['experience_years'] ?? 0);
$hourlyRate = (float) ($tutor['hourly_rate'] ?? 0);
$hourlyRateFormatted = fmod($hourlyRate, 1.0) === 0.0
    ? number_format($hourlyRate, 0)
    : number_format($hourlyRate, 2);

$subjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];
$totalOpenSlots = 0;
foreach ($slotsByDate as $dayGroup) {
    $totalOpenSlots += count($dayGroup);
}
?>
<div class="tc-profile-page">
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0 tc-breadcrumb">
            <li class="breadcrumb-item"><a href="<?= e(url('tutors')) ?>">Tutors</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($tutorName) ?></li>
        </ol>
    </nav>

    <!-- 1. Profile Header Card -->
    <section class="card tc-profile-header-card mb-4" aria-labelledby="tutorProfileName">
        <div class="card-body p-4 p-md-5">
            <div class="d-flex flex-column flex-md-row align-items-start justify-content-between gap-4">
                <div class="d-flex flex-column flex-sm-row align-items-start gap-3 gap-md-4 flex-grow-1 min-w-0">
                    <?php if ($avatarUrl !== ''): ?>
                        <img
                            src="<?= e($avatarUrl) ?>"
                            alt="<?= e($tutorName) ?> profile photo"
                            class="tc-profile-avatar-88 rounded-circle object-fit-cover border flex-shrink-0"
                        >
                    <?php else: ?>
                        <span
                            class="tc-profile-avatar-88 <?= e($avatarToneClass) ?>"
                            aria-hidden="true"
                        ><?= e($initials) ?></span>
                    <?php endif; ?>

                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h1 id="tutorProfileName" class="tc-profile-name mb-0"><?= e($tutorName) ?></h1>
                            <?php if (empty($badges) || empty($badges['fully_verified'])): ?>
                                <span class="tc-chip-teal tc-verified-chip">
                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                                    <span>Verified</span>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($badges['headline'])): ?>
                            <div class="small text-body-secondary mb-2">
                                <i class="bi bi-mortarboard me-1" aria-hidden="true"></i><?= e((string) $badges['headline']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($badges)): ?>
                            <div class="mb-2">
                                <?php
                                $verificationBadges = $badges;
                                $badgeMode = 'full';
                                require dirname(__DIR__) . '/partials/verification_badges.php';
                                ?>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <?php
                            $starRating = $avgRating;
                            $starSize = '';
                            require dirname(__DIR__) . '/partials/star-rating.php';
                            ?>
                            <span class="fw-bold"><?= e(number_format($avgRating, 1)) ?></span>
                            <span class="text-muted small">(<?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?>)</span>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="tc-chip-coral">
                                <i class="bi bi-camera-video" aria-hidden="true"></i>
                                <span><?= e($modeLabel) ?></span>
                            </span>
                            <span class="tc-chip">
                                <i class="bi bi-briefcase" aria-hidden="true"></i>
                                <span><?= $experienceYears ?> <?= $experienceYears === 1 ? 'year' : 'years' ?> experience</span>
                            </span>
                            <?php foreach ($subjects as $sub): ?>
                                <span class="tc-chip"><?= e((string) ($sub['name'] ?? '')) ?></span>
                            <?php endforeach; ?>
                        </div>

                        <?php
                        $tutorAreas = is_array($tutorAreas ?? null) ? $tutorAreas : [];
                        $tutorVenues = is_array($tutorVenues ?? null) ? $tutorVenues : [];
                        $venueLabels = [
                            'student_home' => ["Student's home", 'bi-house-door'],
                            'tutor_place' => ["Tutor's place", 'bi-door-open'],
                            'public_place' => ['Public place', 'bi-cup-hot'],
                            'campus' => ['Campus', 'bi-mortarboard'],
                        ];
                        $showsInPerson = in_array((string) ($tutor['mode'] ?? 'online'), ['offline', 'both'], true);
                        ?>
                        <?php if ($showsInPerson && (!empty($tutorAreas) || !empty($tutorVenues))): ?>
                            <div class="mt-3 pt-3 border-top d-flex flex-column gap-2" id="publicTutorLocationsWrap">
                                <?php if (!empty($tutorAreas)): ?>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="small fw-semibold text-body-secondary">Teaches in:</span>
                                        <?php foreach ($tutorAreas as $area): ?>
                                            <span class="tc-chip tc-chip-teal">
                                                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                                                <span><?= e((string) ($area['path'] ?? ($area['name'] ?? ''))) ?></span>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($tutorVenues)): ?>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="small fw-semibold text-body-secondary">Venues:</span>
                                        <?php foreach ($tutorVenues as $vKey): ?>
                                            <?php if (isset($venueLabels[$vKey])): ?>
                                                <span class="tc-chip">
                                                    <i class="bi <?= e($venueLabels[$vKey][1]) ?>" aria-hidden="true"></i>
                                                    <span><?= e($venueLabels[$vKey][0]) ?></span>
                                                </span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Highlighted monthly plan price + Save heart button -->
                <?php
                $activePlans = is_array($activePlans ?? null) ? $activePlans : [];
                $cheapestPlan = is_array($cheapestPlan ?? null) ? $cheapestPlan : null;
                $hasActivePlan = !empty($hasActivePlan) && $cheapestPlan !== null;
                $trialEnabled = !empty($trialEnabled) && (defined('TRIAL_ENABLED') ? (bool) TRIAL_ENABLED : true);
                ?>
                <div class="d-flex flex-column align-items-stretch align-items-md-end gap-2 align-self-stretch align-self-md-start">
                    <div class="tc-profile-price-box">
                        <span class="tc-eyebrow mb-1">Monthly plans</span>
                        <?php if ($hasActivePlan): ?>
                            <div class="d-flex align-items-baseline gap-1">
                                <span class="text-muted small fw-medium">From</span>
                                <span class="tc-profile-price-value"><?= money_html((float) $cheapestPlan['price']) ?></span>
                                <span class="text-muted small fw-medium">/ month</span>
                            </div>
                        <?php else: ?>
                            <div class="fw-semibold text-muted">No plan yet</div>
                        <?php endif; ?>
                        <?php if ($trialEnabled && $hourlyRate > 0): ?>
                            <div class="small text-body-secondary mt-1">
                                Optional 1-hour trial: <strong><?= money_html($hourlyRate) ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($isGuest || $isStudent): ?>
                        <?php $tutorSaved = !empty($isFavorited); ?>
                        <div class="d-flex flex-wrap gap-2 justify-content-md-end">
                            <button
                                type="button"
                                id="tutorDetailFavBtn"
                                class="btn btn-outline-secondary tc-fav-pill-btn js-favorite-btn<?= $tutorSaved ? ' is-saved' : '' ?>"
                                data-fav-type="tutor"
                                data-fav-id="<?= $tutorId ?>"
                                data-fav-saved="<?= $tutorSaved ? '1' : '0' ?>"
                                aria-pressed="<?= $tutorSaved ? 'true' : 'false' ?>"
                                aria-label="<?= e($tutorSaved ? "Remove {$tutorName} from saved" : "Save {$tutorName}") ?>"
                            >
                                <i class="bi <?= $tutorSaved ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i>
                                <span class="js-fav-label"><?= $tutorSaved ? 'Saved' : 'Save tutor' ?></span>
                            </button>
                            <?php if ($isStudent): ?>
                                <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="tutor_id" value="<?= $tutorId ?>">
                                    <button type="submit" id="messageTutorProfileBtn" class="btn btn-outline-primary tc-touch-btn">
                                        <i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Message tutor
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="<?= e(url('login?next=' . rawurlencode(url('tutors/' . $tutorId)))) ?>" id="messageTutorProfileBtn" class="btn btn-outline-primary tc-touch-btn d-inline-flex align-items-center">
                                    <i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Message tutor
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- 2. Two Columns: Left (About, Education & Experience, Reviews) + Right (Sticky Book a Session) -->
    <div class="row g-4 align-items-start">
        <!-- Left Column -->
        <div class="col-12 col-lg-8">
            <div class="vstack gap-4">
                <!-- Monthly Plans Overview -->
                <section class="card" aria-labelledby="tutorPlansHeading">
                    <div class="card-body p-4">
                        <h2 id="tutorPlansHeading" class="tc-section-serif h4 mb-3">Monthly plans</h2>
                        <?php if (empty($activePlans)): ?>
                            <p class="text-muted mb-3">This tutor has not published a monthly plan yet.</p>
                            <button type="button" class="btn btn-outline-secondary" disabled aria-disabled="true">
                                Book (No plan yet)
                            </button>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($activePlans as $plan): ?>
                                    <?php
                                    $pClasses = (int) ($plan['classes_per_month'] ?? 12);
                                    $pMins = (int) ($plan['session_minutes'] ?? 60);
                                    $pPrice = (float) ($plan['price'] ?? 0);
                                    $pPerClass = $pClasses > 0 ? round($pPrice / $pClasses, 2) : 0;
                                    ?>
                                    <div class="col-12 col-sm-6">
                                        <div class="tc-info-tile h-100 flex-column align-items-start gap-2">
                                            <span class="tc-chip tc-chip-teal"><?= $pClasses ?> classes / month</span>
                                            <div class="d-flex align-items-baseline gap-1">
                                                <span class="h4 fw-bold mb-0 tc-currency"><?= money_html($pPrice) ?></span>
                                                <span class="small text-muted">/ month</span>
                                            </div>
                                            <div class="small text-body-secondary">
                                                = <?= money_html($pPerClass) ?> per class &middot; <?= $pMins ?> min each
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- About -->
                <section class="card" aria-labelledby="aboutTutorHeading">
                    <div class="card-body p-4">
                        <h2 id="aboutTutorHeading" class="tc-section-serif h4 mb-3">About</h2>
                        <?php if (trim((string) ($tutor['bio'] ?? '')) !== ''): ?>
                            <p class="tc-profile-bio mb-0"><?= nl2br(e((string) $tutor['bio'])) ?></p>
                        <?php else: ?>
                            <p class="text-muted mb-0">No bio provided yet.</p>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Education & Experience -->
                <section class="card" aria-labelledby="credentialsHeading">
                    <div class="card-body p-4">
                        <h2 id="credentialsHeading" class="tc-section-serif h4 mb-3">Education and experience</h2>
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <div class="tc-info-tile h-100">
                                    <span class="tc-icon-square tc-icon-square-sm" aria-hidden="true">
                                        <i class="bi bi-mortarboard"></i>
                                    </span>
                                    <div>
                                        <div class="small text-muted mb-1">Education</div>
                                        <div class="fw-semibold">
                                            <?= trim((string) ($tutor['education'] ?? '')) !== '' ? e((string) $tutor['education']) : 'Not specified' ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <div class="tc-info-tile h-100">
                                    <span class="tc-icon-square tc-icon-square-sm" aria-hidden="true">
                                        <i class="bi bi-briefcase"></i>
                                    </span>
                                    <div>
                                        <div class="small text-muted mb-1">Experience</div>
                                        <div class="fw-semibold">
                                            <?= $experienceYears ?> <?= $experienceYears === 1 ? 'year' : 'years' ?> of teaching
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Student Reviews -->
                <section class="card" aria-labelledby="reviewsHeading">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h2 id="reviewsHeading" class="tc-section-serif h4 mb-0">Reviews</h2>
                            <div class="d-flex align-items-center gap-2">
                                <?php
                                $starRating = $avgRating;
                                $starSize = 'tc-stars-sm';
                                require dirname(__DIR__) . '/partials/star-rating.php';
                                ?>
                                <span class="small fw-semibold"><?= e(number_format($avgRating, 1)) ?> (<?= $reviewCount ?>)</span>
                            </div>
                        </div>

                        <?php if (!empty($aiReviewSummary)) { require dirname(__DIR__) . '/partials/ai-review-summary.php'; } ?>

                        <?php if (empty($reviews)): ?>
                            <?php
                            $emptyClass = 'tc-review-empty';
                            $emptyVariant = 'reviews';
                            $emptyHeadingTag = 'h3';
                            $emptyTitle = 'No reviews yet';
                            $emptyMessage = 'Reviews appear here after students complete a 1-on-1 session with ' . $tutorName . '.';
                            $emptyActionLabel = $isStudent ? 'Choose a monthly plan' : 'Browse other tutors';
                            $emptyActionHref = $isStudent ? '#monthlyPlanCard' : url('tutors');
                            $emptyActionClass = 'btn btn-outline-primary btn-sm';
                            require dirname(__DIR__) . '/partials/empty-state.php';
                            ?>
                        <?php else: ?>
                            <div class="vstack gap-3">
                                <?php foreach ($reviews as $review): ?>
                                    <?php
                                    $rating = max(0, min(5, (int) ($review['rating'] ?? 0)));
                                    $rawStudentName = trim((string) ($review['student_name'] ?? 'Student'));
                                    $studentParts = preg_split('/\s+/', $rawStudentName) ?: [];
                                    $studentFirstName = $studentParts[0] !== '' ? $studentParts[0] : 'Student';
                                    ?>
                                    <article class="tc-review-card">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <?php
                                                $starRating = (float) $rating;
                                                $starSize = 'tc-stars-sm';
                                                require dirname(__DIR__) . '/partials/star-rating.php';
                                                ?>
                                                <span class="fw-semibold small"><?= e($studentFirstName) ?></span>
                                            </div>
                                            <time class="small text-muted">
                                                <?= e(date('M j, Y', strtotime((string) ($review['created_at'] ?? 'now')))) ?>
                                            </time>
                                        </div>
                                        <?php if (trim((string) ($review['comment'] ?? '')) !== ''): ?>
                                            <p class="small mb-0 tc-review-comment"><?= nl2br(e((string) $review['comment'])) ?></p>
                                        <?php else: ?>
                                            <p class="small text-muted fst-italic mb-0">Rated <?= $rating ?> out of 5 stars.</p>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>

        <!-- Right Column: Sticky "Choose your monthly plan" 4-step card on Desktop / Inline on Mobile -->
        <?php
        $weeklyTimesByPlan = is_array($weeklyTimesByPlan ?? null) ? $weeklyTimesByPlan : [];
        $minStartDate = (string) ($minStartDate ?? date('Y-m-d', strtotime('+1 day')));
        $maxStartDate = (string) ($maxStartDate ?? date('Y-m-d', strtotime('+30 days')));
        $preselectedPlanId = (int) ($preselectedPlanId ?? 0);
        $defaultPlan = !empty($activePlans) ? $activePlans[0] : null;
        if ($preselectedPlanId > 0) {
            foreach ($activePlans as $cand) {
                if ((int) ($cand['id'] ?? 0) === $preselectedPlanId) {
                    $defaultPlan = $cand;
                    break;
                }
            }
        }
        $defaultPlanId = $defaultPlan ? (int) $defaultPlan['id'] : 0;
        $defaultPlanClasses = $defaultPlan ? (int) $defaultPlan['classes_per_month'] : 12;
        $defaultPlanPrice = $defaultPlan ? (float) $defaultPlan['price'] : 0.0;
        $loginReturnUrl = url('login?next=' . rawurlencode(url('tutors/' . $tutorId)));
        $checkoutBaseUrl = url('subscriptions/checkout');
        $planWeekDays = [
            ['iso' => 6, 'short' => 'Sat', 'full' => 'Saturday'],
            ['iso' => 7, 'short' => 'Sun', 'full' => 'Sunday'],
            ['iso' => 1, 'short' => 'Mon', 'full' => 'Monday'],
            ['iso' => 2, 'short' => 'Tue', 'full' => 'Tuesday'],
            ['iso' => 3, 'short' => 'Wed', 'full' => 'Wednesday'],
            ['iso' => 4, 'short' => 'Thu', 'full' => 'Thursday'],
            ['iso' => 5, 'short' => 'Fri', 'full' => 'Friday'],
        ];
        $plansPayload = [];
        foreach ($activePlans as $pl) {
            $pCpm = (int) ($pl['classes_per_month'] ?? 12);
            $pPr = round((float) ($pl['price'] ?? 0), 2);
            $plansPayload[] = [
                'id' => (int) ($pl['id'] ?? 0),
                'classes_per_month' => $pCpm,
                'session_minutes' => (int) ($pl['session_minutes'] ?? 60),
                'price' => $pPr,
                'price_formatted' => money($pPr),
                'per_class_formatted' => money(round($pPr / max(1, $pCpm), 2)),
            ];
        }
        $isOwnTutorProfile = !$isGuest && (int) ($currentUser['id'] ?? 0) === $tutorId;
        $firstSubjectId = !empty($subjects[0]['id']) ? (int) $subjects[0]['id'] : 0;
        $findOtherTutorsUrl = url('tutors' . ($firstSubjectId > 0 ? ('?subject=' . $firstSubjectId) : ''));
        $viewerRole = (string) ($currentUser['role'] ?? 'guest');
        $viewerDashboardUrl = $viewerRole === 'admin' ? url('admin') : url('tutor/dashboard');
        $hasWeeklySchedule = false;
        foreach ($weeklyTimesByPlan as $dayMap) {
            if (is_array($dayMap)) {
                foreach ($dayMap as $timesArr) {
                    if (!empty($timesArr)) {
                        $hasWeeklySchedule = true;
                        break 2;
                    }
                }
            }
        }
        $isBookableTutor = $hasActivePlan && $hasWeeklySchedule;
        ?>
        <div class="col-12 col-lg-4">
            <div class="tc-booking-sticky">
                <?php if ($isOwnTutorProfile): ?>
                    <aside class="card tc-booking-card w-100" id="ownProfilePlanNotice" aria-labelledby="ownProfileHeading">
                        <div class="card-body p-4">
                            <h2 id="ownProfileHeading" class="tc-section-serif h4 mb-3">Your tutor profile</h2>
                            <?php
                            $aeIcon = 'bi-person-badge';
                            $aeTone = 'info';
                            $aeTitle = 'This is your profile';
                            $aeMessage = 'Students use this area to subscribe to your monthly plans. Manage your pricing and weekly hours from your tutor workspace.';
                            $aeActionLabel = 'Edit plans';
                            $aeActionHref = url('tutor/plans');
                            $aeSecondaryLabel = 'Edit weekly hours';
                            $aeSecondaryHref = url('tutor/availability');
                            require dirname(__DIR__) . '/partials/action_error.php';
                            ?>
                        </div>
                    </aside>
                <?php else: ?>
                <aside
                    class="card tc-booking-card w-100"
                    id="monthlyPlanCard"
                    data-tutor-id="<?= $tutorId ?>"
                    data-preview-url="<?= e(url('api/tutors/' . $tutorId . '/subscription-preview')) ?>"
                    data-create-url="<?= e(url('api/subscriptions')) ?>"
                    data-login-url="<?= e($loginReturnUrl) ?>"
                    data-contact-url="<?= e(url('contact')) ?>"
                    data-tutors-url="<?= e($findOtherTutorsUrl) ?>"
                    data-dashboard-url="<?= e($viewerDashboardUrl) ?>"
                    data-is-guest="<?= $isGuest ? '1' : '0' ?>"
                    data-is-student="<?= $isStudent ? '1' : '0' ?>"
                    data-is-self="0"
                    data-min-start="<?= e($minStartDate) ?>"
                    data-max-start="<?= e($maxStartDate) ?>"
                    data-plans="<?= e((string) json_encode($plansPayload, JSON_UNESCAPED_UNICODE)) ?>"
                    data-default-plan-id="<?= $defaultPlanId ?>"
                    data-weekly-times="<?= e((string) json_encode($weeklyTimesByPlan, JSON_UNESCAPED_UNICODE)) ?>"
                    aria-labelledby="monthlyPlanCardHeading"
                >
                    <div class="card-body p-4">
                        <div class="d-flex align-items-baseline justify-content-between gap-2 mb-3">
                            <h2 id="monthlyPlanCardHeading" class="tc-section-serif h4 mb-0">Choose your monthly plan</h2>
                            <?php if ($isBookableTutor): ?>
                                <span class="tc-chip-teal small">GMT+6</span>
                            <?php endif; ?>
                        </div>

                        <?php if (!$isBookableTutor): ?>
                            <?php
                            $aeIcon = 'bi-calendar-x';
                            $aeTone = 'warning';
                            $aeTitle = 'This tutor is not accepting new students';
                            $aeMessage = !$hasActivePlan
                                ? ($tutorName . ' has not published an active monthly plan yet.')
                                : ($tutorName . ' has not added weekly recurring hours yet.');
                            $aeActionLabel = 'Find other tutors';
                            $aeActionHref = $findOtherTutorsUrl;
                            require dirname(__DIR__) . '/partials/action_error.php';
                            ?>
                        <?php else: ?>
                            <?php if (!$isGuest && !$isStudent): ?>
                                <div class="mb-3">
                                    <?php
                                    $aeIcon = 'bi-person-lock';
                                    $aeTone = 'info';
                                    $aeTitle = 'Only students can subscribe';
                                    $aeMessage = 'Switch to a student account to subscribe to a monthly plan.';
                                    $aeActionLabel = 'Go to my dashboard';
                                    $aeActionHref = $viewerDashboardUrl;
                                    require dirname(__DIR__) . '/partials/action_error.php';
                                    ?>
                                </div>
                            <?php endif; ?>

                            <!-- 4-Step Progress Stepper -->
                            <ol class="tc-plan-stepper mb-3" id="planStepper" aria-label="Monthly plan booking steps">
                                <li class="tc-plan-step is-active" data-step-indicator="1">
                                    <button type="button" class="tc-plan-step-btn js-step-jump" data-step-target="1" aria-current="step">
                                        <span class="tc-plan-step-num">1</span>
                                        <span class="tc-plan-step-label">Plan</span>
                                    </button>
                                </li>
                                <li class="tc-plan-step" data-step-indicator="2">
                                    <button type="button" class="tc-plan-step-btn js-step-jump" data-step-target="2">
                                        <span class="tc-plan-step-num">2</span>
                                        <span class="tc-plan-step-label">Days</span>
                                    </button>
                                </li>
                                <li class="tc-plan-step" data-step-indicator="3">
                                    <button type="button" class="tc-plan-step-btn js-step-jump" data-step-target="3">
                                        <span class="tc-plan-step-num">3</span>
                                        <span class="tc-plan-step-label">Start</span>
                                    </button>
                                </li>
                                <li class="tc-plan-step" data-step-indicator="4">
                                    <button type="button" class="tc-plan-step-btn js-step-jump" data-step-target="4">
                                        <span class="tc-plan-step-num">4</span>
                                        <span class="tc-plan-step-label">Review</span>
                                    </button>
                                </li>
                            </ol>

                            <div id="planStepperError" class="mb-3 d-none" role="status" aria-live="polite"></div>

                            <!-- STEP 1: Select Plan -->
                            <div class="tc-plan-pane" data-step-pane="1">
                                <p class="small text-muted mb-2">Pick how many classes you want each month:</p>
                                <div class="vstack gap-2 mb-3" role="radiogroup" aria-label="Monthly plan options">
                                    <?php foreach ($activePlans as $idx => $plan): ?>
                                        <?php
                                        $pid = (int) ($plan['id'] ?? 0);
                                        $pClasses = (int) ($plan['classes_per_month'] ?? 12);
                                        $pMins = (int) ($plan['session_minutes'] ?? 60);
                                        $pPrice = (float) ($plan['price'] ?? 0);
                                        $pPerClass = round($pPrice / max(1, $pClasses), 2);
                                        $isSelected = ($pid === $defaultPlanId);
                                        ?>
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked="<?= $isSelected ? 'true' : 'false' ?>"
                                            class="tc-plan-option-card js-plan-option<?= $isSelected ? ' is-selected' : '' ?>"
                                            data-plan-id="<?= $pid ?>"
                                            data-plan-classes="<?= $pClasses ?>"
                                            data-plan-minutes="<?= $pMins ?>"
                                            data-plan-price="<?= e(number_format($pPrice, 2, '.', '')) ?>"
                                            data-plan-price-label="<?= e(money($pPrice)) ?>"
                                        >
                                            <div class="d-flex justify-content-between align-items-start gap-2 w-100">
                                                <div class="text-start">
                                                    <div class="fw-bold tc-plan-option-title"><?= $pClasses ?> classes / month</div>
                                                    <div class="small text-muted"><?= $pMins ?> min per class</div>
                                                </div>
                                                <div class="text-end flex-shrink-0">
                                                    <div class="fw-bold tc-currency tc-plan-option-price"><?= money_html($pPrice) ?></div>
                                                    <div class="small tc-plan-per-class">= <?= money_html($pPerClass) ?>/class</div>
                                                </div>
                                            </div>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="btn btn-primary w-100 tc-touch-btn js-step-next" data-next-step="2">
                                    <span>Choose weekly days</span>
                                    <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                </button>
                            </div>

                            <!-- STEP 2: Weekly Days & Times -->
                            <div class="tc-plan-pane d-none" data-step-pane="2">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <span class="small fw-semibold">Pick 2–5 weekly days</span>
                                    <span class="small text-muted" id="selectedDaysCountLabel">0 selected</span>
                                </div>
                                <p class="small text-muted mb-2" id="planPaceHint">
                                    <?= $defaultPlanClasses ?> classes = about <?= $defaultPlanClasses === 15 ? '4' : '3' ?> days a week for 4 weeks.
                                </p>

                                <div class="tc-weekday-chips mb-3" id="planWeekdayChips" role="group" aria-label="Weekly class days">
                                    <?php foreach ($planWeekDays as $wd): ?>
                                        <button
                                            type="button"
                                            class="tc-weekday-chip js-weekday-chip"
                                            data-iso-day="<?= (int) $wd['iso'] ?>"
                                            data-day-full="<?= e($wd['full']) ?>"
                                            aria-pressed="false"
                                        ><?= e($wd['short']) ?></button>
                                    <?php endforeach; ?>
                                </div>

                                <div id="planNoWeeklyAlert" class="alert tc-alert tc-alert-warning small py-2 px-3 mb-3 d-none" role="status">
                                    <i class="bi bi-calendar-x tc-alert-icon" aria-hidden="true"></i>
                                    <div class="tc-alert-body">This tutor has not set weekly recurring hours yet.</div>
                                </div>

                                <div id="selectedDayTimesList" class="vstack gap-2 mb-3"></div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-secondary tc-touch-btn js-step-prev" data-prev-step="1">
                                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                        <span class="visually-hidden">Back</span>
                                    </button>
                                    <button type="button" class="btn btn-primary flex-grow-1 tc-touch-btn js-step-next" data-next-step="3" id="step2NextBtn">
                                        <span>Pick start date</span>
                                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- STEP 3: Start Date -->
                            <div class="tc-plan-pane d-none" data-step-pane="3">
                                <div class="mb-3">
                                    <label for="planStartDateInput" class="form-label small fw-semibold">First possible class date (GMT+6)</label>
                                    <input
                                        type="date"
                                        id="planStartDateInput"
                                        class="form-control tc-touch-input"
                                        value="<?= e($minStartDate) ?>"
                                        min="<?= e($minStartDate) ?>"
                                        max="<?= e($maxStartDate) ?>"
                                        required
                                    >
                                    <div class="form-text">Earliest tomorrow, within 30 days. All classes complete within 42 days.</div>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-secondary tc-touch-btn js-step-prev" data-prev-step="2">
                                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                        <span class="visually-hidden">Back</span>
                                    </button>
                                    <button type="button" class="btn btn-primary flex-grow-1 tc-touch-btn js-step-next" data-next-step="4" id="step3NextBtn">
                                        <span>Review schedule</span>
                                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- STEP 4: Review & Continue -->
                            <div class="tc-plan-pane d-none" data-step-pane="4">
                                <div id="planReviewLoading" class="text-center py-4 d-none" role="status" aria-live="polite">
                                    <span class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></span>
                                    <span class="small text-muted">Checking exact dates &amp; availability…</span>
                                </div>

                                <div id="planReviewContent" class="d-none">
                                    <div id="planReviewAlert" class="alert alert-danger py-2 px-3 small mb-3 d-none" role="alert"></div>

                                    <dl class="tc-confirm-summary small mb-3">
                                        <div class="tc-confirm-row">
                                            <dt>Plan</dt>
                                            <dd id="reviewPlanSummary">—</dd>
                                        </div>
                                        <div class="tc-confirm-row">
                                            <dt>Schedule</dt>
                                            <dd id="reviewDateRange">—</dd>
                                        </div>
                                        <div class="tc-confirm-row tc-confirm-row-total">
                                            <dt>Total</dt>
                                            <dd id="reviewTotalPrice">—</dd>
                                        </div>
                                    </dl>

                                    <!-- Generated class dates (collapsible on mobile, open on desktop) -->
                                    <div class="mb-3">
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm w-100 d-flex justify-content-between align-items-center d-lg-none mb-2 tc-touch-btn"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#planReviewDatesCollapse"
                                            aria-expanded="false"
                                            aria-controls="planReviewDatesCollapse"
                                        >
                                            <span id="reviewDatesToggleLabel">View all class dates</span>
                                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                        </button>
                                        <div class="small fw-semibold mb-1 d-none d-lg-block" id="reviewDatesDesktopLabel">Class dates (GMT+6)</div>
                                        <div class="collapse d-lg-block" id="planReviewDatesCollapse">
                                            <ul class="tc-review-dates-list list-unstyled mb-0" id="reviewDatesList"></ul>
                                        </div>
                                    </div>

                                    <p class="small text-muted tc-policy-note mb-3" id="reviewCancellationPolicy"></p>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-secondary tc-touch-btn js-step-prev" data-prev-step="3">
                                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                        <span class="visually-hidden">Back</span>
                                    </button>
                                    <button
                                        type="button"
                                        id="continueToPaymentBtn"
                                        class="btn btn-primary flex-grow-1 tc-touch-btn"
                                        disabled
                                    >
                                        <?= $isGuest ? 'Log in to continue' : 'Continue to payment' ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </aside>
                <?php endif; ?>

                <?php if ($trialEnabled && !$isOwnTutorProfile): ?>
                    <div class="text-center mt-2">
                        <button
                            type="button"
                            class="btn btn-link btn-sm text-decoration-none tc-trial-link"
                            id="openTrialSessionLink"
                            data-bs-toggle="modal"
                            data-bs-target="#trialSessionModal"
                        >
                            <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                            Want to try first? Book a 1-hour trial session (<?= money_html($hourlyRate) ?>)
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- 3. Mobile Sticky Bottom Bar (< 992px) -->
<div class="tc-mobile-book-bar d-lg-none" id="mobileBookBar" role="region" aria-label="Monthly plan summary">
    <div class="container tc-container d-flex align-items-center justify-content-between gap-3">
        <div class="min-w-0">
            <div class="d-flex align-items-baseline gap-1">
                <?php if ($hasActivePlan): ?>
                    <span class="fw-bold fs-5 tc-currency" id="mobilePlanPrice"><?= money_html($defaultPlanPrice) ?></span>
                    <span class="small text-muted">/ mo</span>
                <?php else: ?>
                    <span class="fw-bold fs-6 text-muted" id="mobilePlanPrice">No plan yet</span>
                <?php endif; ?>
            </div>
            <div class="small text-muted text-truncate" id="mobilePlanLabel">
                <?= $hasActivePlan ? ($defaultPlanClasses . ' classes / month') : 'Monthly plan unavailable' ?>
            </div>
        </div>

        <?php if (!$hasActivePlan): ?>
            <button type="button" class="btn btn-outline-secondary flex-shrink-0" disabled aria-disabled="true">Unavailable</button>
        <?php else: ?>
            <button
                type="button"
                id="mobilePlanContinueBtn"
                class="btn btn-primary flex-shrink-0 tc-mobile-book-btn tc-touch-btn"
            >Continue</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($trialEnabled): ?>
<!-- Optional 1-Hour Trial Session Modal (preserves existing one-off slot picker) -->
<div class="modal fade" id="trialSessionModal" tabindex="-1" aria-labelledby="trialSessionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title tc-section-serif h5 mb-0" id="trialSessionModalLabel">1-hour trial session</h2>
                    <div class="small text-muted"><?= money_html($hourlyRate) ?> &middot; single session with <?= e($tutorName) ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div
                    id="slotPickerCard"
                    data-tutor-id="<?= $tutorId ?>"
                    data-hourly-rate="<?= e(number_format($hourlyRate, 2, '.', '')) ?>"
                    data-is-student="<?= $isStudent ? '1' : '0' ?>"
                >
                    <?php if ($isGuest): ?>
                        <p class="small text-muted mb-3">
                            Sign in as a student to book a 1-hour trial session with <?= e($tutorName) ?>.
                        </p>
                        <div class="d-grid gap-2">
                            <a href="<?= e($loginReturnUrl) ?>" class="btn btn-primary">Log in to book trial</a>
                            <a href="<?= e(url('signup')) ?>" class="btn btn-outline-primary">Sign up</a>
                        </div>
                    <?php else: ?>
                        <p class="small text-muted mb-3">
                            Pick a day and time <span id="slotPickerTimezone">(local time)</span>.
                        </p>
                        <?php if (!$isStudent): ?>
                            <div class="alert tc-alert tc-alert-info mb-3" role="status">
                                <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
                                <div class="tc-alert-body small">Only student accounts can book trial sessions.</div>
                            </div>
                        <?php endif; ?>

                        <?php
                        $todayMidnight = strtotime('today');
                        $weekDays = [];
                        $firstAvailableKey = null;
                        for ($dIdx = 0; $dIdx < 14; $dIdx++) {
                            $dayTs = strtotime("+{$dIdx} days", $todayMidnight);
                            $dayKey = date('Y-m-d', $dayTs);
                            $hasFree = !empty($slotsByDate[$dayKey]);
                            if ($hasFree && $firstAvailableKey === null) {
                                $firstAvailableKey = $dayKey;
                            }
                            $weekDays[] = [
                                'key' => $dayKey,
                                'dow' => date('D', $dayTs),
                                'num' => date('j', $dayTs),
                                'full' => date('D, M j', $dayTs),
                                'hasFree' => $hasFree,
                            ];
                        }
                        $activeDayKey = $firstAvailableKey ?? ($weekDays[0]['key'] ?? date('Y-m-d'));
                        ?>

                        <div class="tc-week-strip mb-3" id="slotWeekStrip" role="tablist" aria-label="Choose a trial day in the next 14 days">
                            <?php foreach ($weekDays as $wd): ?>
                                <?php $isDaySelected = $wd['key'] === $activeDayKey; ?>
                                <button
                                    type="button"
                                    role="tab"
                                    class="tc-day-chip<?= $isDaySelected ? ' is-active' : '' ?><?= $wd['hasFree'] ? ' has-slots' : '' ?>"
                                    data-date-key="<?= e($wd['key']) ?>"
                                    aria-selected="<?= $isDaySelected ? 'true' : 'false' ?>"
                                    aria-label="<?= e($wd['full'] . ($wd['hasFree'] ? ', free slots available' : ', no free slots')) ?>"
                                >
                                    <span class="tc-day-dow"><?= e($wd['dow']) ?></span>
                                    <span class="tc-day-num"><?= e($wd['num']) ?></span>
                                    <span class="tc-day-dot" aria-hidden="true"></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <h3 class="tc-slot-date-heading mb-0" id="activeDayHeading">
                                <?= e(date('D, M j, Y', strtotime($activeDayKey))) ?>
                            </h3>
                            <span class="small text-muted" id="activeDaySlotCount"></span>
                        </div>

                        <div class="tc-slots-panel" id="slotsByDateList" role="tabpanel" aria-labelledby="activeDayHeading">
                            <?php if (empty($slotsByDate)): ?>
                                <div class="tc-review-empty text-center py-4 px-3" data-empty-slots>
                                    <p class="fw-medium mb-1">No open trial slots right now</p>
                                    <p class="small text-muted mb-0">Try choosing a monthly plan instead.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($slotsByDate as $dateKey => $daySlots): ?>
                                    <div data-date-group="<?= e($dateKey) ?>" class="<?= $dateKey === $activeDayKey ? '' : 'd-none' ?>">
                                        <div class="tc-slot-chips" data-date-slots>
                                            <?php foreach ($daySlots as $slot): ?>
                                                <?php
                                                $startTs = strtotime((string) $slot['start_time']);
                                                $endTs = strtotime((string) $slot['end_time']);
                                                $startIso = date('c', $startTs);
                                                $endIso = date('c', $endTs);
                                                $chipTimeLabel = date('H:i', $startTs) . ' – ' . date('H:i', $endTs);
                                                $timeLabel = date('H:i', $startTs) . ' - ' . date('H:i', $endTs);
                                                $dateLabel = date('D, M j, Y', $startTs);
                                                $durationMins = max(1, (int) round(($endTs - $startTs) / 60));
                                                $durationLabel = $durationMins . ' min';
                                                $slotPrice = round($hourlyRate * ($durationMins / 60), 2);
                                                $isAvailable = ($slot['status'] ?? 'open') === 'open';
                                                ?>
                                                <button
                                                    type="button"
                                                    class="tc-slot-chip<?= ($isStudent && $isAvailable) ? ' js-book-slot' : ' is-unavailable' ?>"
                                                    data-slot-row="<?= (int) $slot['id'] ?>"
                                                    data-slot-id="<?= (int) $slot['id'] ?>"
                                                    data-start-iso="<?= e($startIso) ?>"
                                                    data-end-iso="<?= e($endIso) ?>"
                                                    data-slot-date="<?= e($dateLabel) ?>"
                                                    data-slot-time="<?= e($timeLabel) ?>"
                                                    data-slot-duration="<?= e($durationLabel) ?>"
                                                    data-slot-price="<?= e(number_format($slotPrice, 2, '.', '')) ?>"
                                                    aria-pressed="false"
                                                    <?= ($isStudent && $isAvailable) ? '' : 'disabled aria-disabled="true"' ?>
                                                ><?= e($chipTimeLabel) ?></button>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if ($isStudent): ?>
                            <hr class="tc-divider my-3">
                            <div class="tc-booking-summary mb-3">
                                <div class="small text-muted text-truncate" id="bookingSelectionSummary">Select a time slot above</div>
                                <div class="fw-bold flex-shrink-0" id="bookingSelectionPrice"><?= money_html($hourlyRate) ?></div>
                            </div>
                            <button type="button" id="requestBookingBtn" class="btn btn-primary w-100" disabled>Select a time slot</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isStudent): ?>
<!-- 5. Confirm Booking Modal -->
<div class="modal fade" id="bookConfirmModal" tabindex="-1" aria-labelledby="bookConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="bookConfirmModalLabel">Confirm booking request</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Review your session details before sending your request. The tutor will confirm and share any online link once approved.
                </p>
                <dl class="tc-confirm-summary mb-0 small">
                    <div class="tc-confirm-row">
                        <dt>Tutor</dt>
                        <dd id="confirmBookingTutor"><?= e($tutorName) ?></dd>
                    </div>
                    <div class="tc-confirm-row">
                        <dt>Date</dt>
                        <dd id="confirmBookingDate">—</dd>
                    </div>
                    <div class="tc-confirm-row">
                        <dt>Time</dt>
                        <dd id="confirmBookingTime">—</dd>
                    </div>
                    <div class="tc-confirm-row">
                        <dt>Duration</dt>
                        <dd id="confirmBookingDuration">—</dd>
                    </div>
                    <div class="tc-confirm-row tc-confirm-row-total">
                        <dt>Price</dt>
                        <dd id="confirmBookingPrice">—</dd>
                    </div>
                </dl>

                <?php
                $tutorModeKey = strtolower(trim((string) ($tutor['mode'] ?? 'online')));
                $supportsInPerson = in_array($tutorModeKey, ['offline', 'both'], true);
                $modalVenues = is_array($tutorVenues ?? null) ? $tutorVenues : [];
                $modalAreas = is_array($tutorAreas ?? null) ? $tutorAreas : [];
                $modalVenueLabels = [
                    'student_home' => "Student's home",
                    'tutor_place' => "Tutor's place",
                    'public_place' => 'Public place',
                    'campus' => 'Campus',
                ];
                ?>
                <?php if ($supportsInPerson): ?>
                    <div
                        id="bookingLocationFieldsWrap"
                        class="mt-3 pt-3 border-top"
                        data-tutor-mode="<?= e($tutorModeKey) ?>"
                    >
                        <div class="mb-3">
                            <label class="form-label small fw-semibold d-block mb-2">Session mode</label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php if ($tutorModeKey === 'both'): ?>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="session_mode" id="sessionModeOnline" value="online" checked>
                                        <label class="form-check-label small" for="sessionModeOnline">Online (Jitsi)</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="session_mode" id="sessionModeInPerson" value="in_person">
                                        <label class="form-check-label small" for="sessionModeInPerson">In person</label>
                                    </div>
                                <?php else: ?>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="session_mode" id="sessionModeInPerson" value="in_person" checked>
                                        <label class="form-check-label small" for="sessionModeInPerson">In person</label>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div id="inPersonBookingInputs" class="<?= $tutorModeKey === 'both' ? 'd-none' : '' ?>">
                            <div class="mb-3">
                                <label for="bookingVenueSelect" class="form-label small fw-semibold">
                                    Meeting venue <span class="text-danger">*</span>
                                </label>
                                <select id="bookingVenueSelect" class="form-select form-select-sm" name="venue_type">
                                    <option value="">Select a venue...</option>
                                    <?php foreach ($modalVenues as $vk): ?>
                                        <?php if (isset($modalVenueLabels[$vk])): ?>
                                            <option value="<?= e($vk) ?>"><?= e($modalVenueLabels[$vk]) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="bookingAreaSelect" class="form-label small fw-semibold">
                                    Area <span class="text-danger">*</span>
                                </label>
                                <select id="bookingAreaSelect" class="form-select form-select-sm" name="location_id">
                                    <option value="">Select an area...</option>
                                    <?php foreach ($modalAreas as $area): ?>
                                        <option value="<?= (int) ($area['id'] ?? 0) ?>">
                                            <?= e((string) ($area['path'] ?? ($area['name'] ?? ''))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="alert tc-alert tc-alert-info py-2 px-3 small mb-2" role="note">
                                <i class="bi bi-shield-check tc-alert-icon" aria-hidden="true"></i>
                                <div class="tc-alert-body">
                                    <strong>Safety tip:</strong> For your first in-person session, prefer a public place such as a library, campus study hall, or café. The exact meeting place will be shared by your tutor after confirming.
                                </div>
                            </div>
                        </div>

                        <div id="bookingModalError" class="small text-danger d-none" role="alert"></div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="cancelBookingModalBtn" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmBookingBtn">Confirm booking</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<script src="<?= e(asset('js/monthly-plan.js')) ?>"></script>
<?php if (!$isGuest && $trialEnabled): ?>
<script src="<?= e(asset('js/booking.js')) ?>"></script>
<?php endif; ?>
