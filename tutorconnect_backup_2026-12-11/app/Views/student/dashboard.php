<?php
/** @var array $user */
/** @var array{upcoming: int, pending: int, completed: int, total_spent: float} $stats */
/** @var array<int, array<string, mixed>> $upcoming */
/** @var array<int, array<string, mixed>> $pending */
/** @var array<int, array<string, mixed>> $past */

$stats = $stats ?? ['upcoming' => 0, 'pending' => 0, 'completed' => 0, 'total_spent' => 0.0];
$upcoming = $upcoming ?? [];
$pending = $pending ?? [];
$past = $past ?? [];

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$displayName = (string) ($user['name'] ?? 'Student');
$totalSpent = (float) ($stats['total_spent'] ?? 0.0);
$totalSpentFormatted = fmod($totalSpent, 1.0) === 0.0
    ? number_format($totalSpent, 0)
    : number_format($totalSpent, 2);

$formatMoney = static function (float $amount): string {
    return money($amount);
};

$headerEyebrow = 'Student dashboard';
$headerTitle = $greeting . ', ' . $displayName;
$headerSubtitle = 'Track upcoming sessions, monitor pending requests, and review completed lessons.';
$headerActionLabel = 'Find a tutor';
$headerActionUrl = url('tutors');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-search';
require dirname(__DIR__) . '/partials/page-header.php';

$nextSessionRole = 'student';
require dirname(__DIR__) . '/partials/next_session_hero.php';

$activeSub = is_array($activeSubscription ?? null) ? $activeSubscription : null;
?>

<!-- Monthly Plan Hero Card -->
<section class="tc-card p-4 mb-4 tc-sub-hero-card" aria-labelledby="studentMonthlyPlanHeading" id="studentMonthlyPlanCard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="tc-eyebrow mb-1">Monthly plan</span>
            <h2 id="studentMonthlyPlanHeading" class="tc-section-serif h4 mb-0">
                <?= $activeSub ? e((string) $activeSub['tutor_name']) . ' · ' . (int) $activeSub['classes_total'] . ' classes / month' : 'No active monthly plan' ?>
            </h2>
        </div>
        <a href="<?= e(url('student/subscriptions')) ?>" class="btn btn-sm btn-outline-primary tc-touch-btn d-inline-flex align-items-center">
            <span>Manage plans</span>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </a>
    </div>

    <?php if ($activeSub): ?>
        <?php
        $subDone = (int) $activeSub['classes_completed'];
        $subTotal = (int) $activeSub['classes_total'];
        $subPct = (int) ($activeSub['progress_pct'] ?? 0);
        $subNext = is_array($activeSub['next_session'] ?? null) ? $activeSub['next_session'] : null;
        $renewState = (string) ($activeSub['renewal_state'] ?? 'none');
        ?>
        <div class="row g-3 align-items-center">
            <div class="col-12 col-md-7">
                <div class="d-flex justify-content-between align-items-baseline small mb-1">
                    <span class="fw-semibold"><?= $subDone ?> / <?= $subTotal ?> classes completed</span>
                    <span class="text-muted">Ends <?= e((string) $activeSub['end_date']) ?></span>
                </div>
                <div class="progress tc-sub-progress mb-2" role="progressbar" aria-valuenow="<?= $subPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Monthly plan progress">
                    <div class="progress-bar bg-primary" style="width: <?= $subPct ?>%"></div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 small">
                    <span class="tc-chip-teal"><?= (int) $activeSub['session_minutes'] ?> min / class</span>
                    <span class="tc-chip"><?= (int) $activeSub['reschedules_left'] ?> reschedules left</span>
                    <?php if ($renewState === 'renew_soon'): ?>
                        <span class="tc-chip-coral">
                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                            <span>Ending soon</span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12 col-md-5">
                <div class="tc-video-meta-box rounded-3 p-3">
                    <?php if ($subNext): ?>
                        <div class="small text-muted mb-1">Next class</div>
                        <div class="fw-semibold small mb-1">
                            <?= e((string) $subNext['day_label']) ?> &middot; <?= e((string) $subNext['start_time']) ?> GMT+6
                        </div>
                        <div class="small text-primary fw-semibold mb-2 js-sub-countdown" data-start-iso="<?= e((string) $subNext['start_iso']) ?>"></div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if (!empty($subNext['meeting_link'])): ?>
                                <a
                                    href="<?= e((string) $subNext['meeting_link']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-primary btn-sm<?= !empty($subNext['can_join']) ? '' : ' disabled' ?>"
                                    <?= !empty($subNext['can_join']) ? '' : 'aria-disabled="true" tabindex="-1"' ?>
                                >
                                    <i class="bi bi-camera-video me-1" aria-hidden="true"></i>Join class
                                </a>
                            <?php endif; ?>
                            <?php if ($renewState === 'renew_soon'): ?>
                                <a href="<?= e(url((string) $activeSub['renew_url'])) ?>" class="btn btn-outline-primary btn-sm">
                                    Renew plan
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="small text-muted mb-2">All scheduled classes have passed or been completed.</div>
                        <a href="<?= e(url((string) $activeSub['renew_url'])) ?>" class="btn btn-primary btn-sm">Renew plan</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-3 p-3 rounded-3 tc-video-meta-box">
            <div class="small text-body-secondary">
                Subscribe to a verified tutor's 12 or 15 class monthly plan for a consistent weekly schedule.
            </div>
            <a href="<?= e(url('tutors')) ?>" class="btn btn-sm btn-primary text-nowrap">
                <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Explore tutors
            </a>
        </div>
    <?php endif; ?>
</section>

<!-- 2. Four Stat Cards (.tc-stat with 28x4px top bar: teal, amber, green, coral) -->
<section class="row g-3 mb-4" aria-label="Booking summary">
    <div class="col-6 col-lg-3">
        <div class="tc-stat h-100">
            <div class="tc-stat-value" id="statUpcomingCount"><?= (int) $stats['upcoming'] ?></div>
            <div class="tc-stat-label">Upcoming sessions</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-warning h-100">
            <div class="tc-stat-value" id="statPendingCount"><?= (int) $stats['pending'] ?></div>
            <div class="tc-stat-label">Pending requests</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-success h-100">
            <div class="tc-stat-value" id="statCompletedCount"><?= (int) $stats['completed'] ?></div>
            <div class="tc-stat-label">Completed lessons</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-coral h-100">
            <div class="tc-stat-value" id="statTotalSpent"><?= money_html($totalSpent) ?></div>
            <div class="tc-stat-label">Total spent</div>
        </div>
    </div>
</section>

<!-- 2b. Continue learning card -->
<?php $enrolledCourses = $enrolledCourses ?? []; ?>
<section class="tc-card p-4 mb-4" aria-labelledby="continueLearningHeading">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h2 id="continueLearningHeading" class="h5 fw-bold mb-0">Continue learning</h2>
            <p class="small text-body-secondary mb-0">Resume your self-paced recorded courses.</p>
        </div>
        <a href="<?= e(url(empty($enrolledCourses) ? 'courses' : 'student/courses')) ?>" class="btn btn-sm btn-outline-primary">
            <?= empty($enrolledCourses) ? 'Browse courses' : 'View all my courses' ?>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </a>
    </div>

    <?php if (empty($enrolledCourses)): ?>
        <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-3 p-3 rounded-3 tc-video-meta-box">
            <div class="small text-body-secondary">
                You have not enrolled in any recorded course yet. Explore free and paid courses taught by verified tutors.
            </div>
            <a href="<?= e(url('courses')) ?>" class="btn btn-sm btn-primary text-nowrap">
                <i class="bi bi-collection-play me-1" aria-hidden="true"></i>Browse courses
            </a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($enrolledCourses as $ec): ?>
                <?php
                $ecId = (int) ($ec['course_id'] ?? 0);
                $ecPct = (int) ($ec['progress_percent'] ?? 0);
                $ecDone = (int) ($ec['completed_lessons'] ?? 0);
                $ecTotal = (int) ($ec['lesson_count'] ?? 0);
                ?>
                <div class="col-12 col-md-4">
                    <div class="p-3 rounded-3 tc-video-meta-box h-100 d-flex flex-column">
                        <div class="small text-body-secondary mb-1 text-truncate">
                            <?= e((string) ($ec['tutor_name'] ?? 'Verified tutor')) ?>
                        </div>
                        <div class="fw-bold mb-2 text-truncate"><?= e((string) ($ec['title'] ?? '')) ?></div>
                        <div class="mt-auto">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="text-body-secondary"><?= $ecDone ?>/<?= $ecTotal ?> lessons</span>
                                <span class="fw-semibold"><?= $ecPct ?>%</span>
                            </div>
                            <div class="progress mb-3" style="height: 6px;">
                                <div
                                    class="progress-bar"
                                    role="progressbar"
                                    style="width: <?= $ecPct ?>%;"
                                    aria-valuenow="<?= $ecPct ?>"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ></div>
                            </div>
                            <a href="<?= e(url('learn/' . $ecId)) ?>" class="btn btn-sm btn-primary w-100">
                                <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Continue
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- 3. Pill Tabs: Upcoming / Pending / Past -->
<section class="mb-4" aria-label="Your sessions">
    <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll mb-3" id="studentBookingsTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button
                class="nav-link active"
                id="upcoming-tab"
                data-bs-toggle="tab"
                data-bs-target="#upcoming-pane"
                type="button"
                role="tab"
                aria-controls="upcoming-pane"
                aria-selected="true"
            >
                <span>Upcoming</span>
                <span class="tc-pill-count" id="tabBadgeUpcoming"><?= count($upcoming) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link"
                id="pending-tab"
                data-bs-toggle="tab"
                data-bs-target="#pending-pane"
                type="button"
                role="tab"
                aria-controls="pending-pane"
                aria-selected="false"
            >
                <span>Pending</span>
                <span class="tc-pill-count" id="tabBadgePending"><?= count($pending) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link"
                id="past-tab"
                data-bs-toggle="tab"
                data-bs-target="#past-pane"
                type="button"
                role="tab"
                aria-controls="past-pane"
                aria-selected="false"
            >
                <span>Past</span>
                <span class="tc-pill-count" id="tabBadgePast"><?= count($past) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="studentBookingsTabContent">
        <!-- Upcoming Tab -->
        <div class="tab-pane fade show active" id="upcoming-pane" role="tabpanel" aria-labelledby="upcoming-tab" tabindex="0">
            <?php if (empty($upcoming)): ?>
                <div class="card tc-state-card" data-empty-state="upcoming">
                    <?php
                    $emptyVariant = 'calendar';
                    $emptyTitle = 'No upcoming sessions';
                    $emptyMessage = 'Browse verified tutors and pick an open time slot to schedule your next 1-on-1 class.';
                    $emptyActionLabel = 'Find a tutor';
                    $emptyActionHref = url('tutors');
                    $emptyActionIcon = 'bi-search';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                </div>
            <?php else: ?>
                <div class="vstack gap-3" id="upcomingCardsRow">
                    <?php foreach ($upcoming as $b): ?>
                        <?php
                        $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                        $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                        $hasMeetingLink = !empty($b['meeting_link']);
                        $modeLabel = $hasMeetingLink ? 'Online' : 'In-person';
                        $priceLabel = $formatMoney((float) ($b['price'] ?? 0));
                        ?>
                        <article class="card tc-booking-row-card" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="confirmed">
                            <div class="card-body tc-booking-row-body">
                                <div class="tc-date-block" aria-hidden="true">
                                    <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                    <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                                </div>

                                <div class="tc-booking-info flex-grow-1 min-w-0">
                                    <h2 class="tc-booking-person mb-1 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                    <div class="tc-booking-meta">
                                        <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span><?= e($modeLabel) ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span class="fw-semibold text-body"><?= e($priceLabel) ?></span>
                                    </div>
                                    <?php
                                    $sVenueLabels = [
                                        'student_home' => "Student's home",
                                        'tutor_place' => "Tutor's place",
                                        'public_place' => 'Public place',
                                        'campus' => 'Campus',
                                    ];
                                    $bVenue = (string) ($b['venue_type'] ?? '');
                                    $bArea = (string) ($b['area_path'] ?? '');
                                    $bPlace = (string) ($b['meeting_place'] ?? '');
                                    ?>
                                    <?php if ($bVenue !== '' || $bArea !== '' || $bPlace !== ''): ?>
                                        <div class="small text-body-secondary mt-1">
                                            <i class="bi bi-geo-alt-fill text-primary me-1" aria-hidden="true"></i>
                                            <?php if ($bVenue !== '' && isset($sVenueLabels[$bVenue])): ?>
                                                <span class="fw-semibold"><?= e($sVenueLabels[$bVenue]) ?></span>
                                            <?php endif; ?>
                                            <?php if ($bArea !== ''): ?>
                                                <span><?= $bVenue !== '' ? ' · ' : '' ?><?= e($bArea) ?></span>
                                            <?php endif; ?>
                                            <?php if ($bPlace !== ''): ?>
                                                <div class="mt-1"><strong>Meeting place:</strong> <?= e($bPlace) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="tc-booking-right">
                                    <span class="badge tc-badge-confirmed booking-status-badge">Confirmed</span>

                                    <div class="tc-booking-actions">
                                        <?php if ($hasMeetingLink): ?>
                                            <a
                                                href="<?= e((string) $b['meeting_link']) ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn btn-accent btn-sm js-meeting-container"
                                            >
                                                <i class="bi bi-camera-video-fill" aria-hidden="true"></i>
                                                <span>Join meeting</span>
                                            </a>
                                        <?php endif; ?>

                                        <a
                                            href="<?= e(url('bookings/' . (int) $b['id'] . '/calendar.ics')) ?>"
                                            class="btn btn-outline-secondary btn-sm js-add-calendar-btn"
                                            aria-label="Add session with <?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?> to calendar"
                                        >
                                            <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                            <span>Add to calendar</span>
                                        </a>

                                        <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tutor_id" value="<?= (int) ($b['tutor_id'] ?? 0) ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-outline-primary btn-sm js-message-tutor-btn"
                                                aria-label="Message <?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                            >
                                                <i class="bi bi-chat-dots" aria-hidden="true"></i>
                                                <span>Message tutor</span>
                                            </button>
                                        </form>

                                        <span class="action-container">
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-cancel-booking-btn"
                                                data-booking-id="<?= (int) $b['id'] ?>"
                                                data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                data-booking-time="<?= e(date('D, M j, Y H:i', $startTs) . ' UTC') ?>"
                                            >Cancel</button>
                                        </span>

                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm js-report-booking-btn"
                                            data-booking-id="<?= (int) $b['id'] ?>"
                                            title="Report an issue"
                                        >
                                            <i class="bi bi-flag" aria-hidden="true"></i>
                                            <span>Report</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Pending Tab -->
        <div class="tab-pane fade" id="pending-pane" role="tabpanel" aria-labelledby="pending-tab" tabindex="0">
            <?php if (empty($pending)): ?>
                <div class="card tc-state-card" data-empty-state="pending">
                    <?php
                    $emptyVariant = 'inbox';
                    $emptyTitle = 'No pending requests';
                    $emptyMessage = 'When you request an open slot, it stays here until your tutor confirms it.';
                    $emptyActionLabel = 'Browse tutors';
                    $emptyActionHref = url('tutors');
                    $emptyActionClass = 'btn btn-outline-primary';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                </div>
            <?php else: ?>
                <div class="vstack gap-3" id="pendingCardsRow">
                    <?php foreach ($pending as $b): ?>
                        <?php
                        $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                        $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                        $priceLabel = $formatMoney((float) ($b['price'] ?? 0));
                        ?>
                        <article class="card tc-booking-row-card" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="pending">
                            <div class="card-body tc-booking-row-body">
                                <div class="tc-date-block" aria-hidden="true">
                                    <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                    <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                                </div>

                                <div class="tc-booking-info flex-grow-1 min-w-0">
                                    <h2 class="tc-booking-person mb-1 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                    <div class="tc-booking-meta">
                                        <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span><?= !empty($b['location_id']) ? 'In-person' : '1-on-1 session' ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span class="fw-semibold text-body"><?= e($priceLabel) ?></span>
                                    </div>
                                    <?php if (!empty($b['area_path'])): ?>
                                        <div class="small text-body-secondary mt-1">
                                            <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e((string) $b['area_path']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="tc-booking-right">
                                    <span class="badge tc-badge-pending booking-status-badge">Pending</span>

                                    <div class="tc-booking-actions">
                                        <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tutor_id" value="<?= (int) ($b['tutor_id'] ?? 0) ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-outline-primary btn-sm js-message-tutor-btn"
                                                aria-label="Message <?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                            >
                                                <i class="bi bi-chat-dots" aria-hidden="true"></i>
                                                <span>Message tutor</span>
                                            </button>
                                        </form>

                                        <span class="action-container">
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-cancel-booking-btn"
                                                data-booking-id="<?= (int) $b['id'] ?>"
                                                data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                data-booking-time="<?= e(date('D, M j, Y H:i', $startTs) . ' UTC') ?>"
                                            >Cancel</button>
                                        </span>

                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm js-report-booking-btn"
                                            data-booking-id="<?= (int) $b['id'] ?>"
                                            title="Report an issue"
                                        >
                                            <i class="bi bi-flag" aria-hidden="true"></i>
                                            <span>Report</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Past Tab -->
        <div class="tab-pane fade" id="past-pane" role="tabpanel" aria-labelledby="past-tab" tabindex="0">
            <?php if (empty($past)): ?>
                <div class="card tc-state-card" data-empty-state="past">
                    <?php
                    $emptyVariant = 'reviews';
                    $emptyTitle = 'No past sessions yet';
                    $emptyMessage = 'Completed, cancelled, and rejected sessions will appear here so you can leave reviews.';
                    $emptyActionLabel = 'Explore tutors';
                    $emptyActionHref = url('tutors');
                    $emptyActionClass = 'btn btn-outline-primary';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                </div>
            <?php else: ?>
                <div class="vstack gap-3" id="pastCardsRow">
                    <?php foreach ($past as $b): ?>
                        <?php
                        $status = (string) ($b['status'] ?? 'completed');
                        $badgeClass = match ($status) {
                            'completed' => 'tc-badge-completed',
                            'rejected' => 'tc-badge-rejected',
                            'cancelled' => 'tc-badge-cancelled',
                            default => 'tc-badge-cancelled',
                        };
                        $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                        $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                        $priceLabel = $formatMoney((float) ($b['price'] ?? 0));
                        ?>
                        <article class="card tc-booking-row-card" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="<?= e($status) ?>">
                            <div class="card-body tc-booking-row-body">
                                <div class="tc-date-block" aria-hidden="true">
                                    <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                    <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                                </div>

                                <div class="tc-booking-info flex-grow-1 min-w-0">
                                    <h2 class="tc-booking-person mb-1 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                    <div class="tc-booking-meta">
                                        <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span><?= !empty($b['location_id']) ? 'In-person' : '1-on-1 session' ?></span>
                                        <span class="tc-meta-sep" aria-hidden="true">|</span>
                                        <span class="fw-semibold text-body"><?= e($priceLabel) ?></span>
                                    </div>
                                    <?php if (!empty($b['area_path'])): ?>
                                        <div class="small text-body-secondary mt-1">
                                            <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e((string) $b['area_path']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="tc-booking-right">
                                    <span class="badge <?= e($badgeClass) ?> text-capitalize booking-status-badge"><?= e($status) ?></span>

                                    <div class="tc-booking-actions">
                                        <?php if ($status === 'completed'): ?>
                                            <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="tutor_id" value="<?= (int) ($b['tutor_id'] ?? 0) ?>">
                                                <button
                                                    type="submit"
                                                    class="btn btn-outline-primary btn-sm js-message-tutor-btn"
                                                    aria-label="Message <?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                >
                                                    <i class="bi bi-chat-dots" aria-hidden="true"></i>
                                                    <span>Message tutor</span>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (!empty($b['review_id'])): ?>
                                            <span class="tc-rated-pill">
                                                <i class="bi bi-star-fill tc-star" aria-hidden="true"></i>
                                                <span>Rated <?= (int) $b['review_rating'] ?>/5</span>
                                            </span>
                                        <?php elseif ($status === 'completed'): ?>
                                            <span class="review-action-container">
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-primary btn-sm js-leave-review-btn"
                                                    data-booking-id="<?= (int) $b['id'] ?>"
                                                    data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                >
                                                    <i class="bi bi-star" aria-hidden="true"></i>
                                                    <span>Leave review</span>
                                                </button>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../partials/booking_history.php'; ?>

<!-- Cancel Confirm Modal -->
<div class="modal fade" id="cancelConfirmModal" tabindex="-1" aria-labelledby="cancelConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="cancelConfirmModalLabel">Cancel session</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Are you sure you want to cancel your session with <strong id="cancelModalTutorName">Tutor</strong>?</p>
                <div class="tc-confirm-summary small mb-3" id="cancelModalTimeInfo"></div>
                <div class="alert tc-alert tc-alert-warning mb-0 small" role="note">
                    <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
                    <div class="tc-alert-body">Confirmed bookings can only be cancelled more than 12 hours before start time.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep booking</button>
                <button type="button" class="btn btn-accent" id="confirmCancelSubmitBtn">Confirm cancellation</button>
            </div>
        </div>
    </div>
</div>

<!-- 7. Leave Review Modal (large clickable stars + hover preview + char counter) -->
<div class="modal fade" id="leaveReviewModal" tabindex="-1" aria-labelledby="leaveReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="leaveReviewModalLabel">Leave a review</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">How was your session with <strong class="text-body" id="reviewModalTutorName">Tutor</strong>?</p>

                <div class="alert tc-alert tc-alert-danger small d-none mb-3" id="reviewModalError" role="alert"></div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold d-block mb-2">Your rating <span class="text-danger">*</span></label>
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="tc-review-star-picker" id="reviewStarGroup" role="radiogroup" aria-label="Star rating">
                            <?php for ($star = 1; $star <= 5; $star++): ?>
                                <button
                                    type="button"
                                    class="tc-review-star-btn js-review-star-btn"
                                    data-rating="<?= $star ?>"
                                    aria-label="Rate <?= $star ?> out of 5 stars"
                                    aria-checked="false"
                                    role="radio"
                                >
                                    <i class="bi bi-star" aria-hidden="true"></i>
                                </button>
                            <?php endfor; ?>
                        </div>
                        <span class="small fw-semibold text-muted" id="reviewRatingCaption">Select a rating</span>
                    </div>
                    <input type="hidden" id="reviewRatingInput" value="0">
                </div>

                <div class="mb-1">
                    <label for="reviewCommentInput" class="form-label small fw-semibold">Comment (optional)</label>
                    <textarea
                        id="reviewCommentInput"
                        class="form-control"
                        rows="3"
                        maxlength="500"
                        placeholder="Share what went well or how the tutor helped you..."
                    ></textarea>
                    <div class="d-flex justify-content-between align-items-center mt-1 small text-muted">
                        <span>Visible on the tutor's public profile</span>
                        <span id="reviewCommentCount">0 / 500</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="submitReviewBtn">Submit review</button>
            </div>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/partials/report_booking_modal.php'; ?>

<script src="<?= e(asset('js/student-dashboard.js')) ?>"></script>
<script src="<?= e(asset('js/booking-report.js')) ?>" defer></script>
<script src="<?= e(asset('js/subscriptions.js')) ?>" defer></script>
