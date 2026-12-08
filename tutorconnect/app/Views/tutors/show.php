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

                <!-- Highlighted hourly price + Save heart button -->
                <div class="d-flex flex-column align-items-stretch align-items-md-end gap-2 align-self-stretch align-self-md-start">
                    <div class="tc-profile-price-box">
                        <span class="tc-eyebrow mb-1">1-on-1 rate</span>
                        <div class="d-flex align-items-baseline gap-1">
                            <span class="tc-profile-price-value"><?= e(money($hourlyRate)) ?></span>
                            <span class="text-muted small fw-medium">/hr</span>
                        </div>
                    </div>
                    <?php if ($isGuest || $isStudent): ?>
                        <?php $tutorSaved = !empty($isFavorited); ?>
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

                        <?php if (empty($reviews)): ?>
                            <?php
                            $emptyClass = 'tc-review-empty';
                            $emptyVariant = 'reviews';
                            $emptyHeadingTag = 'h3';
                            $emptyTitle = 'No reviews yet';
                            $emptyMessage = 'Reviews appear here after students complete a 1-on-1 session with ' . $tutorName . '.';
                            $emptyActionLabel = $isStudent ? 'Pick a time slot' : 'Browse other tutors';
                            $emptyActionHref = $isStudent ? '#slotPickerCard' : url('tutors');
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

        <!-- Right Column: Sticky "Book a session" week-strip card on Desktop / Inline on Mobile -->
        <div class="col-12 col-lg-4">
            <div class="tc-booking-sticky">
                <aside
                    class="card tc-booking-card w-100"
                    id="slotPickerCard"
                    data-tutor-id="<?= $tutorId ?>"
                    data-hourly-rate="<?= e(number_format($hourlyRate, 2, '.', '')) ?>"
                    data-is-student="<?= $isStudent ? '1' : '0' ?>"
                    aria-labelledby="bookingPickerHeading"
                >
                    <div class="card-body p-4">
                        <?php if ($isGuest): ?>
                            <!-- 4. Guest State -->
                            <div class="tc-state-icon mb-3">
                                <i class="bi bi-calendar-check" aria-hidden="true"></i>
                            </div>
                            <h2 id="bookingPickerHeading" class="tc-section-serif h4 mb-2">Log in to book</h2>
                            <p class="small text-muted mb-4">
                                <?php if ($totalOpenSlots > 0): ?>
                                    <?= e($tutorName) ?> has <?= $totalOpenSlots ?> open <?= $totalOpenSlots === 1 ? 'slot' : 'slots' ?> available. Sign in as a student or create a free account to request a session.
                                <?php else: ?>
                                    Sign in as a student or create a free account to check upcoming availability and book with <?= e($tutorName) ?>.
                                <?php endif; ?>
                            </p>
                            <div class="d-grid gap-2">
                                <a href="<?= e(url('login')) ?>" class="btn btn-primary w-100">Log in</a>
                                <a href="<?= e(url('signup')) ?>" class="btn btn-outline-primary w-100">Sign up</a>
                            </div>
                        <?php else: ?>
                            <div class="d-flex align-items-baseline justify-content-between gap-2 mb-1">
                                <h2 id="bookingPickerHeading" class="tc-section-serif h4 mb-0">Book a session</h2>
                                <span class="small fw-semibold text-muted"><?= e(money($hourlyRate)) ?>/hr</span>
                            </div>
                            <p class="small text-muted mb-3">
                                Pick a day and time <span id="slotPickerTimezone">(local time)</span>.
                            </p>

                            <?php if (!$isStudent): ?>
                                <div class="alert tc-alert tc-alert-info mb-3" role="status">
                                    <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
                                    <div class="tc-alert-body small">Only student accounts can book tutoring slots.</div>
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

                            <!-- 14-day horizontal week-strip -->
                            <div
                                class="tc-week-strip mb-3"
                                id="slotWeekStrip"
                                role="tablist"
                                aria-label="Choose a day in the next 14 days"
                            >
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

                            <!-- Active day heading + time chips -->
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="tc-slot-date-heading mb-0" id="activeDayHeading">
                                    <?= e(date('D, M j, Y', strtotime($activeDayKey))) ?>
                                </h3>
                                <span class="small text-muted" id="activeDaySlotCount"></span>
                            </div>

                            <div class="tc-slots-panel" id="slotsByDateList" role="tabpanel" aria-labelledby="activeDayHeading">
                                <?php if (empty($slotsByDate)): ?>
                                    <div class="tc-review-empty text-center py-4 px-3" data-empty-slots>
                                        <p class="fw-medium mb-1">No open slots right now</p>
                                        <p class="small text-muted mb-0">Check back later for new availability.</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($slotsByDate as $dateKey => $daySlots): ?>
                                        <div
                                            data-date-group="<?= e($dateKey) ?>"
                                            class="<?= $dateKey === $activeDayKey ? '' : 'd-none' ?>"
                                        >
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
                                                    $durationHrs = intdiv($durationMins, 60);
                                                    $durationRem = $durationMins % 60;
                                                    if ($durationHrs > 0 && $durationRem > 0) {
                                                        $durationLabel = $durationHrs . ' hr ' . $durationRem . ' min';
                                                    } elseif ($durationHrs > 0 && $durationMins > 60) {
                                                        $durationLabel = $durationHrs . ' hrs';
                                                    } else {
                                                        $durationLabel = $durationMins . ' min';
                                                    }
                                                    $slotPrice = round($hourlyRate * ($durationMins / 60), 2);
                                                    $slotStatus = (string) ($slot['status'] ?? 'open');
                                                    $isAvailable = $slotStatus === 'open';
                                                    ?>
                                                    <?php if ($isStudent): ?>
                                                        <button
                                                            type="button"
                                                            class="tc-slot-chip js-book-slot<?= $isAvailable ? '' : ' is-unavailable' ?>"
                                                            data-slot-row="<?= (int) $slot['id'] ?>"
                                                            data-slot-id="<?= (int) $slot['id'] ?>"
                                                            data-start-iso="<?= e($startIso) ?>"
                                                            data-end-iso="<?= e($endIso) ?>"
                                                            data-slot-date="<?= e($dateLabel) ?>"
                                                            data-slot-time="<?= e($timeLabel) ?>"
                                                            data-slot-duration="<?= e($durationLabel) ?>"
                                                            data-slot-price="<?= e(number_format($slotPrice, 2, '.', '')) ?>"
                                                            aria-pressed="false"
                                                            <?= $isAvailable ? '' : 'disabled aria-disabled="true"' ?>
                                                        ><?= e($chipTimeLabel) ?></button>
                                                    <?php else: ?>
                                                        <button
                                                            type="button"
                                                            class="tc-slot-chip is-unavailable"
                                                            data-slot-row="<?= (int) $slot['id'] ?>"
                                                            data-slot-id="<?= (int) $slot['id'] ?>"
                                                            data-start-iso="<?= e($startIso) ?>"
                                                            data-end-iso="<?= e($endIso) ?>"
                                                            data-slot-date="<?= e($dateLabel) ?>"
                                                            data-slot-time="<?= e($timeLabel) ?>"
                                                            data-slot-duration="<?= e($durationLabel) ?>"
                                                            data-slot-price="<?= e(number_format($slotPrice, 2, '.', '')) ?>"
                                                            disabled
                                                            aria-disabled="true"
                                                        ><?= e($chipTimeLabel) ?></button>
                                                    <?php endif; ?>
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
                                    <div class="fw-bold flex-shrink-0" id="bookingSelectionPrice"><?= e(money($hourlyRate)) ?></div>
                                </div>
                                <button
                                    type="button"
                                    id="requestBookingBtn"
                                    class="btn btn-primary w-100"
                                    disabled
                                >Select a time slot</button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>

<!-- 3. Mobile Sticky Bottom "Book" Bar (< 992px) -->
<div class="tc-mobile-book-bar d-lg-none" id="mobileBookBar" role="region" aria-label="Booking summary">
    <div class="container tc-container d-flex align-items-center justify-content-between gap-3">
        <div class="min-w-0">
            <div class="d-flex align-items-baseline gap-1">
                <span class="fw-bold fs-5" id="mobileSelectedSlotPrice"><?= e(money($hourlyRate)) ?></span>
                <span class="small text-muted" id="mobileSelectedSlotUnit">/hr</span>
            </div>
            <div class="small text-muted text-truncate" id="mobileSelectedSlotLabel">
                <?= $totalOpenSlots > 0 ? ($totalOpenSlots . ' open ' . ($totalOpenSlots === 1 ? 'slot' : 'slots') . ' available') : 'No open slots' ?>
            </div>
        </div>

        <?php if ($isGuest): ?>
            <a href="<?= e(url('login')) ?>" class="btn btn-primary flex-shrink-0">Log in to book</a>
        <?php elseif ($isStudent): ?>
            <button
                type="button"
                id="mobileBookSlotBtn"
                class="btn btn-primary flex-shrink-0 tc-mobile-book-btn"
            >
                <?= $totalOpenSlots > 0 ? 'Choose a slot' : 'View schedule' ?>
            </button>
        <?php else: ?>
            <button type="button" class="btn btn-outline-secondary flex-shrink-0" disabled>Student only</button>
        <?php endif; ?>
    </div>
</div>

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
<?php if (!$isGuest): ?>
<script src="<?= e(asset('js/booking.js')) ?>"></script>
<?php endif; ?>
