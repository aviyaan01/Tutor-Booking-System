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
    return '$' . (fmod($amount, 1.0) === 0.0 ? number_format($amount, 0) : number_format($amount, 2));
};
?>

<?php if (!$isVerified): ?>
    <div class="alert tc-alert tc-alert-warning align-items-center justify-content-between flex-wrap gap-3 mb-4" role="alert" id="unverifiedBanner">
        <div class="d-flex align-items-start gap-2 flex-grow-1">
            <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
            <div class="tc-alert-body">
                <strong>Account pending verification:</strong>
                Your tutor profile is not verified yet. Students cannot find or book you until an administrator approves your profile.
            </div>
        </div>
        <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-outline-secondary btn-sm flex-shrink-0">Review profile</a>
    </div>
<?php endif; ?>

<?php
$headerEyebrow = 'Tutor dashboard';
$headerTitle = $greeting . ', ' . $displayName;
$headerSubtitle = 'Review incoming requests, manage upcoming sessions, and track your teaching earnings.';
$headerActionHtml = '<a href="' . e(url('tutor/profile')) . '" class="btn btn-outline-primary">Edit profile</a>'
    . '<a href="' . e(url('tutor/availability')) . '" class="btn btn-primary"><i class="bi bi-calendar-plus" aria-hidden="true"></i><span>Manage availability</span></a>';
require dirname(__DIR__) . '/partials/page-header.php';
?>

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
            >$<?= e($totalEarningsFormatted) ?></div>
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
            <div class="card tc-state-card text-center <?= empty($upcoming) ? '' : 'd-none' ?>" id="upcomingEmptyState">
                <div class="card-body py-5 px-4">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-calendar-check" aria-hidden="true"></i>
                    </div>
                    <h2 class="tc-state-title h4 mb-2">No upcoming sessions</h2>
                    <p class="small text-muted mb-4 mx-auto tc-state-desc">
                        Confirmed bookings will show up here with meeting links and completion controls.
                    </p>
                    <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-primary">Manage availability</a>
                </div>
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
                            </div>

                            <div class="tc-booking-right">
                                <span class="js-status-cell">
                                    <span class="badge tc-badge-confirmed booking-status-badge">Confirmed</span>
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
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Pending Requests Tab -->
        <div class="tab-pane fade" id="tutor-pending-pane" role="tabpanel" aria-labelledby="tutor-pending-tab" tabindex="0">
            <div class="card tc-state-card text-center <?= empty($pending) ? '' : 'd-none' ?>" id="pendingEmptyState">
                <div class="card-body py-5 px-4">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-inbox" aria-hidden="true"></i>
                    </div>
                    <h2 class="tc-state-title h4 mb-2">No pending requests</h2>
                    <p class="small text-muted mb-4 mx-auto tc-state-desc">
                        New student booking requests will appear here so you can accept or reject them.
                    </p>
                    <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-primary">Add open slots</a>
                </div>
            </div>

            <div class="vstack gap-3 <?= empty($pending) ? 'd-none' : '' ?>" id="pendingRequestsTableBody">
                <?php foreach ($pending as $booking): ?>
                    <?php
                    $bookingId = (int) ($booking['id'] ?? 0);
                    $studentName = (string) ($booking['student_name'] ?? 'Student');
                    $startTs = strtotime((string) ($booking['start_time'] ?? 'now')) ?: $nowTs;
                    $endTs = strtotime((string) ($booking['end_time'] ?? 'now')) ?: $nowTs;
                    $price = (float) ($booking['price'] ?? 0);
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
                                    <span class="js-mode-label">1-on-1 session</span>
                                    <span class="tc-meta-sep" aria-hidden="true">|</span>
                                    <span class="fw-semibold text-body"><?= e($formatMoney($price)) ?></span>
                                </div>
                            </div>

                            <div class="tc-booking-right">
                                <span class="js-status-cell">
                                    <span class="badge tc-badge-pending booking-status-badge">Pending</span>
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
            <div class="card tc-state-card text-center <?= empty($past) ? '' : 'd-none' ?>" id="pastEmptyState">
                <div class="card-body py-5 px-4">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                    </div>
                    <h2 class="tc-state-title h4 mb-2">No past sessions yet</h2>
                    <p class="small text-muted mb-4 mx-auto tc-state-desc">
                        Completed, rejected, and cancelled sessions will appear here for your records.
                    </p>
                    <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-primary">View schedule</a>
                </div>
            </div>

            <div class="vstack gap-3 <?= empty($past) ? 'd-none' : '' ?>" id="pastSessionsList">
                <?php foreach ($past as $booking): ?>
                    <?php
                    $status = (string) ($booking['status'] ?? 'completed');
                    $badgeClass = match ($status) {
                        'completed' => 'tc-badge-completed',
                        'rejected' => 'tc-badge-rejected',
                        'cancelled' => 'tc-badge-cancelled',
                        default => 'tc-badge-cancelled',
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
                                <span class="badge <?= e($badgeClass) ?> text-capitalize booking-status-badge"><?= e($status) ?></span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../partials/booking_history.php'; ?>

<script src="<?= e(url('assets/js/tutor-dashboard.js')) ?>"></script>
