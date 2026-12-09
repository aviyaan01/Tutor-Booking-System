<?php
/** @var array $user */
/** @var bool $isVerified */
/** @var array{pending: int, upcoming: int, completed: int, total_earnings: float} $stats */
/** @var array<int, array<string, mixed>> $pending */
/** @var array<int, array<string, mixed>> $upcoming */
/** @var array<int, array<string, mixed>> $past */

$isVerified = $isVerified ?? false;
$stats = $stats ?? ['pending' => 0, 'upcoming' => 0, 'completed' => 0, 'total_earnings' => 0.0];
$pending = $pending ?? [];
$upcoming = $upcoming ?? [];
$past = $past ?? [];
$totalEarnings = (float) ($stats['total_earnings'] ?? 0.0);
$totalEarningsFormatted = fmod($totalEarnings, 1.0) === 0.0
    ? number_format($totalEarnings, 0)
    : number_format($totalEarnings, 2);
$nowTs = time();

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$displayName = (string) ($user['name'] ?? 'Tutor');

$formatMoney = static function (float $amount): string {
    return money($amount);
};
$venueLabels = [
    'student_home' => "Student's home",
    'tutor_place' => "Tutor's place",
    'public_place' => 'Public place',
    'campus' => 'Campus',
];
?>

<?php if (!$isVerified): ?>
    <?php
    $vStatus = (string) ($verificationStatus ?? 'unverified');
    $bannerTone = in_array($vStatus, ['rejected', 'expired'], true) ? 'tc-alert-danger' : 'tc-alert-warning';
    $bannerTitle = match ($vStatus) {
        'pending' => 'Verification under review:',
        'rejected' => 'Verification needs attention:',
        'expired' => 'Student verification expired:',
        default => 'Complete tutor verification:',
    };
    $bannerText = match ($vStatus) {
        'pending' => 'Your verification submission is in the administrator review queue. Check your progress in the Verification Center.',
        'rejected' => 'Your previous verification submission was declined. Open the Verification Center to view the reason and resubmit.',
        'expired' => 'Your student tutor status has expired and your profile is hidden from search. Renew it in the Verification Center.',
        default => 'Verify your email, phone (OTP), and institution proof in the Verification Center so students can find and book you.',
    };
    ?>
    <div class="alert tc-alert <?= e($bannerTone) ?> align-items-center justify-content-between flex-wrap gap-3 mb-4" role="alert" id="unverifiedBanner">
        <div class="d-flex align-items-start gap-2 flex-grow-1">
            <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
            <div class="tc-alert-body">
                <strong><?= e($bannerTitle) ?></strong>
                <?= e($bannerText) ?>
            </div>
        </div>
        <a href="<?= e(url('tutor/verification')) ?>" class="btn btn-primary btn-sm flex-shrink-0">
            <i class="bi bi-patch-check me-1" aria-hidden="true"></i>Verification Center
        </a>
    </div>
<?php elseif (isset($studentExpiryDaysLeft) && $studentExpiryDaysLeft !== null): ?>
    <div class="alert tc-alert tc-alert-warning align-items-center justify-content-between flex-wrap gap-3 mb-4" role="alert" id="studentExpiryWarningBanner">
        <div class="d-flex align-items-start gap-2 flex-grow-1">
            <i class="bi bi-calendar-exclamation tc-alert-icon" aria-hidden="true"></i>
            <div class="tc-alert-body">
                <strong>Student verification expiring soon:</strong>
                Your student tutor status expires in
                <strong><?= (int) $studentExpiryDaysLeft ?> <?= (int) $studentExpiryDaysLeft === 1 ? 'day' : 'days' ?></strong>
                (<?= e((string) ($studentValidUntil ?? '')) ?>). Renew your student validity date and re-verify so your profile stays visible to students.
            </div>
        </div>
        <a href="<?= e(url('tutor/verification')) ?>" class="btn btn-primary btn-sm flex-shrink-0">
            <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Renew verification
        </a>
    </div>
<?php endif; ?>

<?php
$headerEyebrow = 'Tutor dashboard';
$headerTitle = $greeting . ', ' . $displayName;
$headerSubtitle = 'Review incoming requests, manage upcoming sessions, and track your teaching earnings.';
$headerActionHtml = '<a href="' . e(url('tutor/profile')) . '" class="btn btn-outline-primary">Edit profile</a>'
    . '<a href="' . e(url('tutor/availability')) . '" class="btn btn-primary"><i class="bi bi-calendar-plus" aria-hidden="true"></i><span>Manage availability</span></a>';
require dirname(__DIR__) . '/partials/page-header.php';

$nextSessionRole = 'tutor';
require dirname(__DIR__) . '/partials/next_session_hero.php';

$activeSubsList = is_array($activeSubscriptions ?? null) ? $activeSubscriptions : [];
?>

<!-- Tutor Active Monthly Subscriptions Card -->
<section class="tc-card p-4 mb-4" aria-labelledby="tutorMonthlySubsHeading" id="tutorMonthlySubsCard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="tc-eyebrow mb-1">Monthly plans</span>
            <h2 id="tutorMonthlySubsHeading" class="tc-section-serif h4 mb-0">
                Active monthly subscriptions (<?= count($activeSubsList) ?>)
            </h2>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= e(url('tutor/plans')) ?>" class="btn btn-sm btn-outline-secondary">Edit plans</a>
            <a href="<?= e(url('tutor/subscriptions')) ?>" class="btn btn-sm btn-outline-primary">
                <span>View all</span>
                <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    <?php if (empty($activeSubsList)): ?>
        <div class="p-3 rounded-3 tc-video-meta-box small text-body-secondary">
            No active monthly students yet. Make sure your <a href="<?= e(url('tutor/plans')) ?>">monthly plans</a> and <a href="<?= e(url('tutor/availability')) ?>">weekly hours</a> are set up.
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach (array_slice($activeSubsList, 0, 3) as $sub): ?>
                <?php $sNext = is_array($sub['next_session'] ?? null) ? $sub['next_session'] : null; ?>
                <div class="col-12 col-md-4">
                    <div class="tc-video-meta-box rounded-3 p-3 h-100 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <div class="fw-bold"><?= e((string) $sub['student_name']) ?></div>
                            <div class="small text-muted mb-2">
                                <?= (int) $sub['classes_completed'] ?> / <?= (int) $sub['classes_total'] ?> classes &middot; <?= (int) $sub['session_minutes'] ?> min
                            </div>
                            <div class="progress tc-sub-progress mb-2" role="progressbar" aria-valuenow="<?= (int) $sub['progress_pct'] ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar bg-primary" style="width: <?= (int) $sub['progress_pct'] ?>%"></div>
                            </div>
                        </div>
                        <div class="small text-body-secondary">
                            <?php if ($sNext): ?>
                                Next: <strong><?= e((string) $sNext['day_label']) ?></strong> at <?= e((string) $sNext['start_time']) ?>
                            <?php else: ?>
                                Ends <?= e((string) $sub['end_date']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Tutor Monthly Plan Earnings & 14-Day Revenue Chart -->
<?php
$subAna = is_array($subscriptionAnalytics ?? null) ? $subscriptionAnalytics : [];
$commPct = (int) ($subAna['commission_percent'] ?? (defined('COMMISSION_PERCENT') ? COMMISSION_PERCENT : 10));
$grossTotal = (float) ($subAna['gross_total'] ?? 0);
$netTotal = (float) ($subAna['net_total'] ?? 0);
$thisMonthNet = (float) ($subAna['this_month_net'] ?? 0);
$lastMonthNet = (float) ($subAna['last_month_net'] ?? 0);
$activeMonthlyStudents = (int) ($subAna['active_students'] ?? 0);
$revSeries = is_array($subAna['revenue_per_day'] ?? null) ? $subAna['revenue_per_day'] : [];
?>
<section
    class="tc-card p-4 mb-4"
    id="tutorMonthlyEarningsCard"
    data-revenue-series="<?= e((string) json_encode($revSeries, JSON_UNESCAPED_UNICODE)) ?>"
    data-commission-percent="<?= $commPct ?>"
    aria-labelledby="tutorMonthlyEarningsHeading"
>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="tc-eyebrow mb-1">Subscription revenue</span>
            <h2 id="tutorMonthlyEarningsHeading" class="tc-section-serif h4 mb-0">Monthly plan earnings</h2>
        </div>
        <span class="tc-chip-teal small">Platform fee: <?= $commPct ?>%</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="tc-video-meta-box rounded-3 p-3 h-100">
                <div class="small text-muted mb-1">Net earnings (after <?= $commPct ?>%)</div>
                <div class="h5 fw-bold mb-0 tc-currency" id="tutorSubNetTotal"><?= money_html($netTotal) ?></div>
                <div class="small text-muted mt-1">Gross: <?= money_html($grossTotal) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="tc-video-meta-box rounded-3 p-3 h-100">
                <div class="small text-muted mb-1">This month (net)</div>
                <div class="h5 fw-bold mb-0 tc-currency" id="tutorSubThisMonth"><?= money_html($thisMonthNet) ?></div>
                <div class="small text-muted mt-1">Last month: <?= money_html($lastMonthNet) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="tc-video-meta-box rounded-3 p-3 h-100">
                <div class="small text-muted mb-1">Active monthly students</div>
                <div class="h5 fw-bold mb-0" id="tutorSubActiveStudents"><?= $activeMonthlyStudents ?></div>
                <div class="small text-muted mt-1">Active plans</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="tc-video-meta-box rounded-3 p-3 h-100">
                <div class="small text-muted mb-1">Month-over-month</div>
                <?php
                if ($lastMonthNet > 0) {
                    $deltaPct = round((($thisMonthNet - $lastMonthNet) / $lastMonthNet) * 100);
                    $deltaLabel = ($deltaPct >= 0 ? '+' : '') . $deltaPct . '%';
                } elseif ($thisMonthNet > 0) {
                    $deltaLabel = '+100%';
                } else {
                    $deltaLabel = '0%';
                }
                ?>
                <div class="h5 fw-bold mb-0"><?= e($deltaLabel) ?></div>
                <div class="small text-muted mt-1">vs last month</div>
            </div>
        </div>
    </div>

    <div class="tc-chart-container" style="height: 220px;">
        <canvas id="tutorRevenueChart" role="img" aria-label="Bar chart of monthly subscription revenue per day for the last 14 days"></canvas>
    </div>
</section>
<?php

$profileStrength = $profileStrength ?? ['percent' => 100, 'completed' => 8, 'total' => 8, 'items' => []];
$strengthPercent = max(0, min(100, (int) ($profileStrength['percent'] ?? 100)));
$strengthItems = is_array($profileStrength['items'] ?? null) ? $profileStrength['items'] : [];
$strengthCompleted = (int) ($profileStrength['completed'] ?? 0);
$strengthTotal = (int) ($profileStrength['total'] ?? count($strengthItems));
?>

<?php if ($strengthPercent < 100 && !empty($strengthItems)): ?>
<?php
$ringCircumference = 175.93; // 2 * pi * 28
$ringDashOffset = number_format($ringCircumference * (1 - ($strengthPercent / 100)), 2, '.', '');
?>
<!-- 1c. Profile strength card (hidden automatically at 100%) -->
<section class="card tc-strength-card mb-4" id="profileStrengthCard" aria-labelledby="profileStrengthHeading">
    <div class="card-body p-4">
        <div class="tc-strength-header mb-3">
            <div class="tc-strength-ring-wrap" aria-hidden="true">
                <svg class="tc-strength-ring" viewBox="0 0 68 68" width="68" height="68">
                    <circle class="tc-strength-ring-track" cx="34" cy="34" r="28" fill="none" stroke-width="6"></circle>
                    <circle
                        class="tc-strength-ring-fill"
                        cx="34"
                        cy="34"
                        r="28"
                        fill="none"
                        stroke-width="6"
                        stroke-linecap="round"
                        stroke-dasharray="<?= e((string) $ringCircumference) ?>"
                        stroke-dashoffset="<?= e($ringDashOffset) ?>"
                    ></circle>
                </svg>
                <span class="tc-strength-ring-value"><?= $strengthPercent ?>%</span>
            </div>

            <div class="flex-grow-1 min-w-0">
                <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-1">
                    <h2 id="profileStrengthHeading" class="h5 fw-bold mb-0">Profile strength</h2>
                    <span class="small fw-semibold text-primary">
                        <?= $strengthCompleted ?> of <?= $strengthTotal ?> completed
                    </span>
                </div>
                <p class="small text-muted mb-2">
                    Complete the remaining steps so students can find, trust, and book you faster.
                </p>
                <div
                    class="progress tc-strength-bar"
                    role="progressbar"
                    aria-label="Profile strength"
                    aria-valuenow="<?= $strengthPercent ?>"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div class="progress-bar" style="width: <?= $strengthPercent ?>%;"></div>
                </div>
            </div>
        </div>

        <ul class="tc-strength-checklist" aria-label="Profile completion checklist">
            <?php foreach ($strengthItems as $sItem): ?>
                <?php $itemDone = !empty($sItem['done']); ?>
                <li>
                    <a
                        href="<?= e((string) ($sItem['href'] ?? url('tutor/profile'))) ?>"
                        class="tc-strength-item<?= $itemDone ? ' is-done' : '' ?>"
                        data-strength-key="<?= e((string) ($sItem['key'] ?? '')) ?>"
                    >
                        <span class="tc-strength-check" aria-hidden="true">
                            <i class="bi <?= $itemDone ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                        </span>
                        <span class="tc-strength-item-label"><?= e((string) ($sItem['label'] ?? '')) ?></span>
                        <?php if ($itemDone): ?>
                            <span class="tc-strength-item-badge">Done</span>
                        <?php else: ?>
                            <i class="bi bi-chevron-right tc-strength-item-arrow" aria-hidden="true"></i>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endif; ?>

<!-- 2. Four Stat Cards (.tc-stat with 28x4px top bar: teal, amber, green, coral) -->
<section class="row g-3 mb-4" aria-label="Teaching summary">
    <div class="col-6 col-lg-3">
        <div class="tc-stat h-100">
            <div class="tc-stat-value" id="statUpcomingCount"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
            <div class="tc-stat-label">Upcoming sessions</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-warning h-100">
            <div class="tc-stat-value" id="statPendingCount"><?= (int) ($stats['pending'] ?? 0) ?></div>
            <div class="tc-stat-label">Pending requests</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-success h-100">
            <div class="tc-stat-value" id="statCompletedCount"><?= (int) ($stats['completed'] ?? 0) ?></div>
            <div class="tc-stat-label">Completed sessions</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="tc-stat tc-stat-coral h-100">
            <div
                class="tc-stat-value"
                id="statTotalEarnings"
                data-total-earnings="<?= e(number_format($totalEarnings, 2, '.', '')) ?>"
            ><?= money_html($totalEarnings) ?></div>
            <div class="tc-stat-label">Total earnings</div>
        </div>
    </div>
</section>

<!-- 3. Pill Tabs: Upcoming / Pending / Past -->
<section class="mb-4" aria-label="Tutor sessions">
    <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll mb-3" id="tutorBookingsTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button
                class="nav-link active"
                id="tutor-upcoming-tab"
                data-bs-toggle="tab"
                data-bs-target="#tutor-upcoming-pane"
                type="button"
                role="tab"
                aria-controls="tutor-upcoming-pane"
                aria-selected="true"
            >
                <span>Upcoming</span>
                <span class="tc-pill-count" id="upcomingHeaderBadge"><?= count($upcoming) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link"
                id="tutor-pending-tab"
                data-bs-toggle="tab"
                data-bs-target="#tutor-pending-pane"
                type="button"
                role="tab"
                aria-controls="tutor-pending-pane"
                aria-selected="false"
            >
                <span>Pending</span>
                <span class="tc-pill-count" id="pendingHeaderBadge"><?= count($pending) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link"
                id="tutor-past-tab"
                data-bs-toggle="tab"
                data-bs-target="#tutor-past-pane"
                type="button"
                role="tab"
                aria-controls="tutor-past-pane"
                aria-selected="false"
            >
                <span>Past</span>
                <span class="tc-pill-count" id="pastHeaderBadge"><?= count($past) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="tutorBookingsTabContent">
        <!-- Upcoming Sessions Tab -->
        <div class="tab-pane fade show active" id="tutor-upcoming-pane" role="tabpanel" aria-labelledby="tutor-upcoming-tab" tabindex="0">
            <div class="card tc-state-card <?= empty($upcoming) ? '' : 'd-none' ?>" id="upcomingEmptyState">
                <?php
                $emptyVariant = 'calendar';
                $emptyTitle = 'No upcoming sessions';
                $emptyMessage = 'Confirmed bookings will show up here with meeting links and completion controls.';
                $emptyActionLabel = 'Manage availability';
                $emptyActionHref = url('tutor/availability');
                require dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            </div>

            <div class="vstack gap-3 <?= empty($upcoming) ? 'd-none' : '' ?>" id="upcomingSessionsTableBody">
                <?php foreach ($upcoming as $booking): ?>
                    <?php
                    $bookingId = (int) ($booking['id'] ?? 0);
                    $studentName = (string) ($booking['student_name'] ?? 'Student');
                    $startTs = strtotime((string) ($booking['start_time'] ?? 'now')) ?: $nowTs;
                    $endTs = strtotime((string) ($booking['end_time'] ?? 'now')) ?: $nowTs;
                    $price = (float) ($booking['price'] ?? 0);
                    $meetingLink = (string) ($booking['meeting_link'] ?? '');
                    $modeLabel = $meetingLink !== '' ? 'Online' : 'In-person';
                    $canComplete = $startTs <= $nowTs;
                    ?>
                    <article
                        class="card tc-booking-row-card"
                        data-booking-id="<?= $bookingId ?>"
                        data-price="<?= e(number_format($price, 2, '.', '')) ?>"
                        data-start-ts="<?= (int) $startTs ?>"
                    >
                        <div class="card-body tc-booking-row-body">
                            <div class="tc-date-block" aria-hidden="true">
                                <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                            </div>

                            <div class="tc-booking-info flex-grow-1 min-w-0">
                                <h2 class="tc-booking-person mb-1 text-truncate"><?= e($studentName) ?></h2>
                                <div class="tc-booking-meta js-datetime-cell">
                                    <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="js-mode-label"><?= e($modeLabel) ?></span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="fw-semibold text-body"><?= e($formatMoney($price)) ?></span>
                                </div>
                                <?php
                                $bVenue = (string) ($booking['venue_type'] ?? '');
                                $bArea = (string) ($booking['area_path'] ?? '');
                                $bPlace = (string) ($booking['meeting_place'] ?? '');
                                ?>
                                <?php if ($bVenue !== '' || $bArea !== '' || $bPlace !== ''): ?>
                                    <div class="small text-body-secondary mt-1 js-location-meta">
                                        <i class="bi bi-geo-alt-fill text-primary me-1" aria-hidden="true"></i>
                                        <?php if ($bVenue !== '' && isset($venueLabels[$bVenue])): ?>
                                            <span class="fw-semibold"><?= e($venueLabels[$bVenue]) ?></span>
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
                                <span class="js-status-cell">
                                    <span class="tc-status-chip tc-status-chip-done booking-status-badge"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Confirmed</span>
                                </span>

                                <div class="tc-booking-actions">
                                    <span class="js-meeting-cell">
                                        <?php if ($meetingLink !== ''): ?>
                                            <a
                                                href="<?= e($meetingLink) ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn btn-accent btn-sm"
                                            >
                                                <i class="bi bi-camera-video-fill" aria-hidden="true"></i>
                                                <span>Join meeting</span>
                                            </a>
                                        <?php endif; ?>
                                    </span>

                                    <a
                                        href="<?= e(url('bookings/' . $bookingId . '/calendar.ics')) ?>"
                                        class="btn btn-outline-secondary btn-sm js-add-calendar-btn"
                                        aria-label="Add session with <?= e($studentName) ?> to calendar"
                                    >
                                        <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                        <span>Add to calendar</span>
                                    </a>

                                    <span class="js-actions-cell">
                                        <?php if ($canComplete): ?>
                                            <button
                                                type="button"
                                                class="btn btn-primary btn-sm js-complete-booking-btn"
                                                data-booking-id="<?= $bookingId ?>"
                                            >
                                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                                <span>Mark completed</span>
                                            </button>
                                        <?php else: ?>
                                            <span
                                                class="d-inline-block"
                                                tabindex="0"
                                                data-bs-toggle="tooltip"
                                                title="Available after the session starts"
                                            >
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-secondary btn-sm js-complete-booking-btn"
                                                    data-booking-id="<?= $bookingId ?>"
                                                    disabled
                                                >
                                                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                                    <span>Mark completed</span>
                                                </button>
                                            </span>
                                        <?php endif; ?>
                                    </span>

                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary btn-sm js-report-booking-btn"
                                        data-booking-id="<?= $bookingId ?>"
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
        </div>

        <!-- Pending Requests Tab -->
        <div class="tab-pane fade" id="tutor-pending-pane" role="tabpanel" aria-labelledby="tutor-pending-tab" tabindex="0">
            <div class="card tc-state-card <?= empty($pending) ? '' : 'd-none' ?>" id="pendingEmptyState">
                <?php
                $emptyVariant = 'inbox';
                $emptyTitle = 'No pending requests';
                $emptyMessage = 'New student booking requests will appear here so you can accept or reject them.';
                $emptyActionLabel = 'Add open slots';
                $emptyActionHref = url('tutor/availability');
                $emptyActionClass = 'btn btn-outline-primary';
                require dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            </div>

            <div class="vstack gap-3 <?= empty($pending) ? 'd-none' : '' ?>" id="pendingRequestsTableBody">
                <?php foreach ($pending as $booking): ?>
                    <?php
                    $bookingId = (int) ($booking['id'] ?? 0);
                    $studentName = (string) ($booking['student_name'] ?? 'Student');
                    $startTs = strtotime((string) ($booking['start_time'] ?? 'now')) ?: $nowTs;
                    $endTs = strtotime((string) ($booking['end_time'] ?? 'now')) ?: $nowTs;
                    $price = (float) ($booking['price'] ?? 0);
                    $isInPersonReq = !empty($booking['location_id']) || !empty($booking['venue_type']);
                    $pendingArea = (string) ($booking['area_path'] ?? '');
                    ?>
                    <article
                        class="card tc-booking-row-card"
                        data-booking-id="<?= $bookingId ?>"
                        data-price="<?= e(number_format($price, 2, '.', '')) ?>"
                        data-start-ts="<?= (int) $startTs ?>"
                        data-is-in-person="<?= $isInPersonReq ? '1' : '0' ?>"
                    >
                        <div class="card-body tc-booking-row-body">
                            <div class="tc-date-block" aria-hidden="true">
                                <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                            </div>

                            <div class="tc-booking-info flex-grow-1 min-w-0">
                                <h2 class="tc-booking-person mb-1 text-truncate"><?= e($studentName) ?></h2>
                                <div class="tc-booking-meta js-datetime-cell">
                                    <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="js-mode-label"><?= $isInPersonReq ? 'In-person' : '1-on-1 session' ?></span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="fw-semibold text-body"><?= e($formatMoney($price)) ?></span>
                                </div>
                                <?php if ($pendingArea !== ''): ?>
                                    <div class="small text-body-secondary mt-1 js-location-meta">
                                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e($pendingArea) ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="tc-booking-right">
                                <span class="js-status-cell">
                                    <span class="tc-status-chip tc-status-chip-todo booking-status-badge"><i class="bi bi-hourglass-split" aria-hidden="true"></i>Pending</span>
                                </span>

                                <div class="tc-booking-actions">
                                    <span class="js-meeting-cell"></span>
                                    <span class="js-actions-cell d-inline-flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            class="btn btn-primary btn-sm js-accept-booking-btn"
                                            data-booking-id="<?= $bookingId ?>"
                                        >
                                            <i class="bi bi-check-lg" aria-hidden="true"></i>
                                            <span>Accept</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-reject-booking-btn"
                                            data-booking-id="<?= $bookingId ?>"
                                        >
                                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                                            <span>Reject</span>
                                        </button>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Past Sessions Tab -->
        <div class="tab-pane fade" id="tutor-past-pane" role="tabpanel" aria-labelledby="tutor-past-tab" tabindex="0">
            <div class="card tc-state-card <?= empty($past) ? '' : 'd-none' ?>" id="pastEmptyState">
                <?php
                $emptyVariant = 'calendar';
                $emptyTitle = 'No past sessions yet';
                $emptyMessage = 'Completed, rejected, and cancelled sessions will appear here for your records.';
                $emptyActionLabel = 'View schedule';
                $emptyActionHref = url('tutor/availability');
                $emptyActionClass = 'btn btn-outline-primary';
                require dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            </div>

            <div class="vstack gap-3 <?= empty($past) ? 'd-none' : '' ?>" id="pastSessionsList">
                <?php foreach ($past as $booking): ?>
                    <?php
                    $status = (string) ($booking['status'] ?? 'completed');
                    $badgeClass = match ($status) {
                        'completed' => 'tc-status-chip-done',
                        'rejected' => 'tc-status-chip-rejected',
                        'cancelled' => 'tc-status-chip-pending',
                        default => 'tc-status-chip-pending',
                    };
                    $startTs = strtotime((string) ($booking['start_time'] ?? 'now')) ?: $nowTs;
                    $endTs = strtotime((string) ($booking['end_time'] ?? 'now')) ?: $nowTs;
                    $price = (float) ($booking['price'] ?? 0);
                    ?>
                    <article class="card tc-booking-row-card">
                        <div class="card-body tc-booking-row-body">
                            <div class="tc-date-block" aria-hidden="true">
                                <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                                <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                            </div>

                            <div class="tc-booking-info flex-grow-1 min-w-0">
                                <h2 class="tc-booking-person mb-1 text-truncate"><?= e((string) ($booking['student_name'] ?? 'Student')) ?></h2>
                                <div class="tc-booking-meta">
                                    <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span>1-on-1 session</span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="fw-semibold text-body"><?= e($formatMoney($price)) ?></span>
                                </div>
                            </div>

                            <div class="tc-booking-right">
                                <span class="tc-status-chip <?= e($badgeClass) ?> text-capitalize booking-status-badge"><?= e($status) ?></span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../partials/booking_history.php'; ?>

<!-- Course Earnings Section (populated via GET /api/tutor/course-stats) -->
<?php $commissionPct = defined('COMMISSION_PERCENT') ? (int) COMMISSION_PERCENT : 10; ?>
<section id="tutorCourseEarningsSection" class="mt-5 mb-4" aria-labelledby="courseEarningsHeading">
    <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-2 mb-3">
        <div>
            <span class="tc-eyebrow mb-1">Recorded courses</span>
            <h2 id="courseEarningsHeading" class="tc-section-serif h4 mb-0">Course earnings</h2>
        </div>
        <a href="<?= e(url('tutor/courses')) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-collection-play me-1" aria-hidden="true"></i>Manage courses
        </a>
    </div>

    <!-- 3 Course Stat Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-4">
            <div class="tc-stat h-100">
                <div class="tc-stat-value" id="statCourseCount">
                    <span class="tc-skeleton tc-skeleton-stat"></span>
                </div>
                <div class="tc-stat-label">Courses</div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="tc-stat tc-stat-success h-100">
                <div class="tc-stat-value" id="statCourseStudents">
                    <span class="tc-skeleton tc-skeleton-stat"></span>
                </div>
                <div class="tc-stat-label">Students enrolled</div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="tc-stat tc-stat-coral h-100">
                <div class="tc-stat-value" id="statCourseGrossRevenue">
                    <span class="tc-skeleton tc-skeleton-stat tc-skeleton-stat-wide"></span>
                </div>
                <div class="tc-stat-label">Gross course revenue</div>
                <div id="statCourseNetEarnings" class="small text-body-secondary mt-1">
                    Your earnings (after <?= $commissionPct ?>% platform fee): &mdash;
                </div>
            </div>
        </div>
    </div>

    <!-- Bar Chart + Per-Course Sales Table -->
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <div class="card tc-card h-100">
                <div class="card-body p-4">
                    <div class="mb-3">
                        <h3 class="tc-section-serif h5 mb-1">Course revenue per day</h3>
                        <p class="small text-body-secondary mb-0">Last 14 days (UTC, gross sales)</p>
                    </div>
                    <div id="courseRevenueChartSkeleton" class="py-3" aria-hidden="true">
                        <span class="tc-skeleton w-100 d-block mb-2" style="height: 220px; border-radius: 14px;"></span>
                        <span class="tc-skeleton tc-skeleton-line tc-skeleton-sm w-50"></span>
                    </div>
                    <div id="courseRevenueChartWrap" class="tc-chart-container d-none">
                        <canvas id="tutorCourseRevenueChart" role="img" aria-label="Bar chart of course sales revenue per day over the last 14 days"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card tc-card h-100 overflow-hidden">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="mb-3">
                        <h3 class="tc-section-serif h5 mb-1">Per-course sales</h3>
                        <p class="small text-body-secondary mb-0">
                            Enrollments, gross revenue, and your net earnings (after <?= $commissionPct ?>% platform fee)
                        </p>
                    </div>

                    <div id="perCourseSalesEmpty" class="tc-empty-state text-center py-4 px-3 my-auto d-none">
                        <div class="tc-state-icon mx-auto mb-2" aria-hidden="true">
                            <i class="bi bi-collection-play"></i>
                        </div>
                        <p class="small text-body-secondary mb-3">You have not created any courses yet.</p>
                        <a href="<?= e(url('tutor/courses/create')) ?>" class="btn btn-sm btn-primary">Create a course</a>
                    </div>

                    <div id="perCourseSalesTableWrap" class="table-responsive">
                        <table class="table table-hover align-middle mb-0 tc-table">
                            <thead>
                                <tr>
                                    <th scope="col">Course</th>
                                    <th scope="col">Students</th>
                                    <th scope="col">Gross</th>
                                    <th scope="col">Your earnings</th>
                                </tr>
                            </thead>
                            <tbody id="perCourseSalesTbody">
                                <tr class="placeholder-glow">
                                    <td><span class="placeholder col-8"></span></td>
                                    <td><span class="placeholder col-4"></span></td>
                                    <td><span class="placeholder col-5"></span></td>
                                    <td><span class="placeholder col-5"></span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Confirm In-Person Booking Modal (requires meeting_place 3–255 chars) -->
<div class="modal fade" id="confirmInPersonModal" tabindex="-1" aria-labelledby="confirmInPersonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="confirmInPersonModalLabel">Confirm in-person session</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="confirmInPersonForm" novalidate>
                <div class="modal-body">
                    <p class="small text-body-secondary mb-3">
                        Enter the exact meeting place (visible only to you and the student once confirmed).
                    </p>
                    <div id="confirmInPersonError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>
                    <label for="meetingPlaceInput" class="form-label small fw-semibold">
                        Meeting place <span class="text-danger">*</span>
                    </label>
                    <input
                        type="text"
                        id="meetingPlaceInput"
                        class="form-control"
                        minlength="3"
                        maxlength="255"
                        placeholder="e.g. Central Library, 2nd floor"
                        required
                    >
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="confirmInPersonSubmitBtn" class="btn btn-primary">Confirm &amp; share place</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/partials/report_booking_modal.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/tutor-dashboard.js')) ?>"></script>
<script src="<?= e(asset('js/tutor-course-stats.js')) ?>" defer></script>
<script src="<?= e(asset('js/tutor-revenue-chart.js')) ?>" defer></script>
<script src="<?= e(asset('js/booking-report.js')) ?>" defer></script>
