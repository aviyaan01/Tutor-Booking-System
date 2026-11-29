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
$nowTs = time();
?>

<?php if (!$isVerified): ?>
    <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4 shadow-sm" role="alert" id="unverifiedBanner">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div>
                <strong>Account Pending Verification:</strong>
                Your tutor profile is not verified yet. Students cannot find or book you until an administrator verifies your account.
            </div>
        </div>
        <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-sm btn-warning fw-medium">Review Profile</a>
    </div>
<?php endif; ?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <span class="badge bg-success-subtle text-success mb-2">Tutor Account</span>
        <h1 class="h3 fw-bold mb-1">Welcome, <?= e((string) ($user['name'] ?? 'Tutor')) ?></h1>
        <p class="text-body-secondary small mb-0">Review incoming requests, manage upcoming sessions, and track your earnings.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-person-badge me-1"></i>Edit Profile
        </a>
        <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-calendar-plus me-1"></i>Manage Availability
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Pending Requests</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill"><i class="bi bi-hourglass-split"></i></span>
                </div>
                <div class="h3 fw-bold mb-0" id="statPendingCount"><?= (int) ($stats['pending'] ?? 0) ?></div>
                <div class="small text-body-secondary mt-1">Awaiting response</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Upcoming Sessions</span>
                    <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-calendar-check"></i></span>
                </div>
                <div class="h3 fw-bold mb-0" id="statUpcomingCount"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
                <div class="small text-body-secondary mt-1">Confirmed bookings</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Completed Sessions</span>
                    <span class="badge bg-primary-subtle text-primary rounded-pill"><i class="bi bi-check2-all"></i></span>
                </div>
                <div class="h3 fw-bold mb-0" id="statCompletedCount"><?= (int) ($stats['completed'] ?? 0) ?></div>
                <div class="small text-body-secondary mt-1">Finished lessons</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Total Earnings</span>
                    <span class="badge bg-info-subtle text-info-emphasis rounded-pill"><i class="bi bi-wallet2"></i></span>
                </div>
                <div class="h3 fw-bold mb-0" id="statTotalEarnings" data-total-earnings="<?= e(number_format($totalEarnings, 2, '.', '')) ?>">&#2547;<?= e(number_format($totalEarnings, 2)) ?></div>
                <div class="small text-body-secondary mt-1">From completed sessions</div>
            </div>
        </div>
    </div>
</div>

<!-- Pending Requests -->
<div class="card shadow-sm border-0 mb-4" id="pendingRequestsCard">
    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 fw-bold mb-0"><i class="bi bi-inbox me-2 text-warning"></i>Pending Requests</h2>
        <span class="badge bg-warning text-dark" id="pendingHeaderBadge"><?= count($pending) ?></span>
    </div>
    <div class="card-body">
        <div class="text-center py-4 <?= empty($pending) ? '' : 'd-none' ?>" id="pendingEmptyState">
            <i class="bi bi-inbox fs-2 text-body-secondary d-block mb-2"></i>
            <p class="text-body-secondary mb-0">No pending booking requests right now.</p>
        </div>

        <div class="table-responsive <?= empty($pending) ? 'd-none' : '' ?>" id="pendingTableWrapper">
            <table class="table align-middle mb-0" id="pendingRequestsTable">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Date &amp; Time (UTC)</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="pendingRequestsTableBody">
                    <?php foreach ($pending as $booking): ?>
                        <?php
                            $bookingId = (int) ($booking['id'] ?? 0);
                            $studentName = (string) ($booking['student_name'] ?? 'Student');
                            $startTs = strtotime((string) ($booking['start_time'] ?? 'now'));
                            $endTs = strtotime((string) ($booking['end_time'] ?? 'now'));
                            $price = (float) ($booking['price'] ?? 0);
                        ?>
                        <tr data-booking-id="<?= $bookingId ?>"
                            data-price="<?= e(number_format($price, 2, '.', '')) ?>"
                            data-start-ts="<?= $startTs !== false ? (int) $startTs : 0 ?>">
                            <td class="fw-medium"><?= e($studentName) ?></td>
                            <td class="small js-datetime-cell">
                                <?= e(date('D, M j, Y', $startTs !== false ? $startTs : $nowTs)) ?> &middot;
                                <?= e(date('H:i', $startTs !== false ? $startTs : $nowTs)) ?>&ndash;<?= e(date('H:i', $endTs !== false ? $endTs : $nowTs)) ?>
                            </td>
                            <td class="small fw-medium">&#2547;<?= e(number_format($price, 2)) ?></td>
                            <td class="js-status-cell">
                                <span class="badge bg-warning text-dark booking-status-badge">Pending</span>
                            </td>
                            <td class="text-end js-actions-cell">
                                <div class="d-inline-flex gap-2">
                                    <button type="button"
                                            class="btn btn-success btn-sm js-accept-booking-btn"
                                            data-booking-id="<?= $bookingId ?>">
                                        <i class="bi bi-check-lg me-1"></i>Accept
                                    </button>
                                    <button type="button"
                                            class="btn btn-outline-danger btn-sm js-reject-booking-btn"
                                            data-booking-id="<?= $bookingId ?>">
                                        <i class="bi bi-x-lg me-1"></i>Reject
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Upcoming Sessions -->
<div class="card shadow-sm border-0 mb-4" id="upcomingSessionsCard">
    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 fw-bold mb-0"><i class="bi bi-calendar-check me-2 text-success"></i>Upcoming Sessions</h2>
        <span class="badge bg-success" id="upcomingHeaderBadge"><?= count($upcoming) ?></span>
    </div>
    <div class="card-body">
        <div class="text-center py-4 <?= empty($upcoming) ? '' : 'd-none' ?>" id="upcomingEmptyState">
            <i class="bi bi-calendar-x fs-2 text-body-secondary d-block mb-2"></i>
            <p class="text-body-secondary mb-0">No upcoming confirmed sessions.</p>
        </div>

        <div class="table-responsive <?= empty($upcoming) ? 'd-none' : '' ?>" id="upcomingTableWrapper">
            <table class="table align-middle mb-0" id="upcomingSessionsTable">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Date &amp; Time (UTC)</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Meeting Link</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="upcomingSessionsTableBody">
                    <?php foreach ($upcoming as $booking): ?>
                        <?php
                            $bookingId = (int) ($booking['id'] ?? 0);
                            $studentName = (string) ($booking['student_name'] ?? 'Student');
                            $startTs = strtotime((string) ($booking['start_time'] ?? 'now'));
                            $endTs = strtotime((string) ($booking['end_time'] ?? 'now'));
                            $price = (float) ($booking['price'] ?? 0);
                            $meetingLink = (string) ($booking['meeting_link'] ?? '');
                            $canComplete = $startTs !== false && $startTs <= $nowTs;
                        ?>
                        <tr data-booking-id="<?= $bookingId ?>"
                            data-price="<?= e(number_format($price, 2, '.', '')) ?>"
                            data-start-ts="<?= $startTs !== false ? (int) $startTs : 0 ?>">
                            <td class="fw-medium"><?= e($studentName) ?></td>
                            <td class="small js-datetime-cell">
                                <?= e(date('D, M j, Y', $startTs !== false ? $startTs : $nowTs)) ?> &middot;
                                <?= e(date('H:i', $startTs !== false ? $startTs : $nowTs)) ?>&ndash;<?= e(date('H:i', $endTs !== false ? $endTs : $nowTs)) ?>
                            </td>
                            <td class="small fw-medium">&#2547;<?= e(number_format($price, 2)) ?></td>
                            <td class="js-status-cell">
                                <span class="badge bg-success booking-status-badge">Confirmed</span>
                            </td>
                            <td class="js-meeting-cell">
                                <?php if ($meetingLink !== ''): ?>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <a href="<?= e($meetingLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
                                            <i class="bi bi-camera-video me-1"></i>Join
                                        </a>
                                        <a href="<?= e($meetingLink) ?>" target="_blank" rel="noopener noreferrer" class="small text-break">
                                            <?= e($meetingLink) ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <span class="small text-body-secondary">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end js-actions-cell">
                                <button type="button"
                                        class="btn btn-primary btn-sm js-complete-booking-btn"
                                        data-booking-id="<?= $bookingId ?>"
                                        <?= $canComplete ? '' : 'disabled title="Available after session start time"' ?>>
                                    <i class="bi bi-check2-circle me-1"></i>Mark Completed
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (!empty($past)): ?>
    <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent py-3">
            <h2 class="h5 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-secondary"></i>Past Sessions</h2>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Date &amp; Time (UTC)</th>
                            <th>Price</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($past as $booking): ?>
                            <?php
                                $status = (string) ($booking['status'] ?? 'completed');
                                $badgeClass = $status === 'completed' ? 'bg-primary' : 'bg-secondary';
                                $startTs = strtotime((string) ($booking['start_time'] ?? 'now'));
                                $endTs = strtotime((string) ($booking['end_time'] ?? 'now'));
                            ?>
                            <tr class="opacity-75">
                                <td class="fw-medium"><?= e((string) ($booking['student_name'] ?? 'Student')) ?></td>
                                <td class="small">
                                    <?= e(date('D, M j, Y', $startTs !== false ? $startTs : $nowTs)) ?> &middot;
                                    <?= e(date('H:i', $startTs !== false ? $startTs : $nowTs)) ?>&ndash;<?= e(date('H:i', $endTs !== false ? $endTs : $nowTs)) ?>
                                </td>
                                <td class="small">&#2547;<?= e(number_format((float) ($booking['price'] ?? 0), 2)) ?></td>
                                <td><span class="badge <?= $badgeClass ?> text-capitalize"><?= e($status) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/booking_history.php'; ?>

<script src="<?= e(url('assets/js/tutor-dashboard.js')) ?>"></script>
