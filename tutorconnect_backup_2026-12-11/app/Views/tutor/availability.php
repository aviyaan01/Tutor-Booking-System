<?php
$errors = $errors ?? [];
$pagination = $pagination ?? ['total' => 0, 'page' => 1, 'total_pages' => 1];
$slots = $slots ?? [];
$weeklyWindows = $weeklyWindows ?? [];
$oldDate = old('date', date('Y-m-d', strtotime('+1 day')));
$oldStart = old('start_time', '09:00');
$oldEnd = old('end_time', '10:00');

// Group weekly recurring windows by ISO day_of_week (1=Mon .. 7=Sun), displayed Sat..Fri for GMT+6
$weekDays = [
    6 => ['short' => 'Sat', 'full' => 'Saturday'],
    7 => ['short' => 'Sun', 'full' => 'Sunday'],
    1 => ['short' => 'Mon', 'full' => 'Monday'],
    2 => ['short' => 'Tue', 'full' => 'Tuesday'],
    3 => ['short' => 'Wed', 'full' => 'Wednesday'],
    4 => ['short' => 'Thu', 'full' => 'Thursday'],
    5 => ['short' => 'Fri', 'full' => 'Friday'],
];
$windowsByDay = [];
foreach ($weekDays as $isoDay => $_meta) {
    $windowsByDay[$isoDay] = [];
}
$activeWeeklyCount = 0;
foreach ($weeklyWindows as $win) {
    $d = (int) ($win['day_of_week'] ?? 0);
    if (isset($windowsByDay[$d])) {
        $windowsByDay[$d][] = $win;
        if (!empty($win['is_active'])) {
            $activeWeeklyCount++;
        }
    }
}

// Group slots by UTC date (Y-m-d) for clean chronological display
$groupedSlots = [];
foreach ($slots as $slot) {
    $ts = strtotime((string) ($slot['start_time'] ?? 'now'));
    $dateKey = $ts !== false ? date('Y-m-d', $ts) : 'unknown';
    $groupedSlots[$dateKey][] = $slot;
}

$headerEyebrow = 'Tutor schedule';
$headerTitle = 'Manage availability';
$headerSubtitle = 'Set your weekly recurring hours (GMT+6) for monthly plans, or add individual one-off slots below.';
$headerActionLabel = 'Back to dashboard';
$headerActionUrl = url('tutor/dashboard');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-arrow-left';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<!-- Weekly Recurring Availability (7-column week grid, GMT+6) -->
<section class="card mb-4" aria-labelledby="weeklyAvailHeading" id="weeklyAvailabilitySection">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3 pb-3 border-bottom">
            <div>
                <span class="tc-eyebrow mb-1">Weekly recurring schedule</span>
                <h2 class="tc-section-serif h4 mb-1" id="weeklyAvailHeading">Weekly availability</h2>
                <p class="small text-muted mb-0">
                    Define recurring teaching windows for monthly plans. Overlapping windows on the same day are prevented automatically.
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="tc-tz-badge" title="All weekly windows use Bangladesh Standard Time (GMT+6)">
                    <i class="bi bi-globe2" aria-hidden="true"></i>
                    <span>Timezone: GMT+6 (Asia/Dhaka)</span>
                </span>
                <span class="tc-chip-teal" id="weeklyWindowCountBadge" data-active-count="<?= $activeWeeklyCount ?>">
                    <?= $activeWeeklyCount ?> active <?= $activeWeeklyCount === 1 ? 'window' : 'windows' ?>
                </span>
            </div>
        </div>

        <!-- Add Weekly Window Form -->
        <form id="weeklyWindowForm" class="tc-weekly-form mb-4" novalidate>
            <div class="tc-weekly-form-field">
                <label for="weeklyDaySelect" class="form-label small fw-semibold mb-1">Day</label>
                <select id="weeklyDaySelect" name="day_of_week" class="form-select tc-touch-input" required>
                    <?php foreach ($weekDays as $isoDay => $meta): ?>
                        <option value="<?= $isoDay ?>"><?= e($meta['full']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="tc-weekly-form-field">
                <label for="weeklyStartTime" class="form-label small fw-semibold mb-1">Start (GMT+6)</label>
                <input type="time" id="weeklyStartTime" name="start_time" class="form-control tc-touch-input" value="17:00" required>
            </div>
            <div class="tc-weekly-form-field">
                <label for="weeklyEndTime" class="form-label small fw-semibold mb-1">End (GMT+6)</label>
                <input type="time" id="weeklyEndTime" name="end_time" class="form-control tc-touch-input" value="21:00" required>
            </div>
            <div class="tc-weekly-form-action">
                <button type="submit" class="btn btn-primary w-100 tc-touch-btn" id="weeklyAddBtn">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Add window</span>
                </button>
            </div>
        </form>

        <div id="weeklyFormFeedback" class="small mb-3 d-none" role="status" aria-live="polite"></div>

        <!-- 7-Column Week Grid -->
        <div class="tc-week-grid" id="weeklyAvailabilityGrid" data-api-base="<?= e(url('api/tutor/availability')) ?>">
            <?php foreach ($weekDays as $isoDay => $meta): ?>
                <?php $dayWins = $windowsByDay[$isoDay] ?? []; ?>
                <div class="tc-week-day-col" data-weekly-day-col="<?= $isoDay ?>">
                    <div class="tc-week-day-header">
                        <div>
                            <h3 class="tc-week-day-title mb-0"><?= e($meta['short']) ?></h3>
                            <span class="tc-week-day-sub"><?= e($meta['full']) ?></span>
                        </div>
                        <button
                            type="button"
                            class="btn btn-outline-primary btn-sm tc-week-quick-add js-weekly-quick-day"
                            data-day="<?= $isoDay ?>"
                            title="Add window on <?= e($meta['full']) ?>"
                            aria-label="Add window on <?= e($meta['full']) ?>"
                        >
                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="tc-week-day-list" data-weekly-day-list="<?= $isoDay ?>">
                        <?php if (empty($dayWins)): ?>
                            <div class="tc-weekly-empty">Unavailable</div>
                        <?php else: ?>
                            <?php foreach ($dayWins as $win): ?>
                                <?php
                                $winId = (int) $win['id'];
                                $winStart = substr((string) ($win['start_time'] ?? ''), 0, 5);
                                $winEnd = substr((string) ($win['end_time'] ?? ''), 0, 5);
                                $isActive = !empty($win['is_active']);
                                ?>
                                <div
                                    class="tc-weekly-window<?= $isActive ? '' : ' is-paused' ?>"
                                    data-weekly-window-id="<?= $winId ?>"
                                    data-weekly-active="<?= $isActive ? '1' : '0' ?>"
                                >
                                    <div class="tc-weekly-window-time">
                                        <span class="fw-semibold"><?= e($winStart) ?> – <?= e($winEnd) ?></span>
                                        <span class="tc-weekly-status-dot<?= $isActive ? ' is-active' : '' ?>" title="<?= $isActive ? 'Active' : 'Paused' ?>">
                                            <?= $isActive ? 'Active' : 'Paused' ?>
                                        </span>
                                    </div>
                                    <div class="tc-weekly-window-actions">
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm tc-weekly-icon-btn js-weekly-toggle"
                                            data-window-id="<?= $winId ?>"
                                            data-next-active="<?= $isActive ? '0' : '1' ?>"
                                            title="<?= $isActive ? 'Pause window' : 'Resume window' ?>"
                                            aria-label="<?= $isActive ? 'Pause' : 'Resume' ?> <?= e($meta['short'] . ' ' . $winStart . ' to ' . $winEnd) ?>"
                                        >
                                            <i class="bi <?= $isActive ? 'bi-pause-fill' : 'bi-play-fill' ?>" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm tc-weekly-icon-btn tc-btn-danger-outline js-weekly-delete"
                                            data-window-id="<?= $winId ?>"
                                            title="Remove window"
                                            aria-label="Remove <?= e($meta['short'] . ' ' . $winStart . ' to ' . $winEnd) ?>"
                                        >
                                            <i class="bi bi-trash3" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Existing One-Off Slot Manager (coexists with weekly recurring schedule) -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <span class="tc-eyebrow mb-0">Single &amp; trial sessions</span>
        <h2 class="tc-section-serif h4 mb-0">One-off availability slots</h2>
    </div>
    <span class="small text-muted">Optional specific date slots (30 min – 4 hours, UTC)</span>
</div>

<div class="row g-4 align-items-start">
    <!-- 1. Add Slot Card -->
    <div class="col-12 col-lg-4">
        <div class="card tc-booking-sticky">
            <div class="card-body p-4">
                <span class="tc-eyebrow mb-1">New slot</span>
                <h2 class="tc-section-serif h4 mb-3">Add availability slot</h2>

                <form method="POST" action="<?= e(url('tutor/availability')) ?>" id="tutorAvailabilityForm" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="slotDate" class="form-label small fw-semibold">Date (UTC)</label>
                        <input
                            type="date"
                            class="form-control<?= isset($errors['date']) ? ' is-invalid' : '' ?>"
                            id="slotDate"
                            name="date"
                            value="<?= e($oldDate) ?>"
                            min="<?= e(date('Y-m-d')) ?>"
                            required
                        >
                        <div class="invalid-feedback" id="slotDateError"><?= e($errors['date'] ?? '') ?></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="slotStartTime" class="form-label small fw-semibold">Start (UTC)</label>
                            <input
                                type="time"
                                class="form-control<?= isset($errors['start_time']) ? ' is-invalid' : '' ?>"
                                id="slotStartTime"
                                name="start_time"
                                value="<?= e($oldStart) ?>"
                                required
                            >
                            <div class="invalid-feedback" id="slotStartTimeError"><?= e($errors['start_time'] ?? '') ?></div>
                        </div>

                        <div class="col-6">
                            <label for="slotEndTime" class="form-label small fw-semibold">End (UTC)</label>
                            <input
                                type="time"
                                class="form-control<?= isset($errors['end_time']) ? ' is-invalid' : '' ?>"
                                id="slotEndTime"
                                name="end_time"
                                value="<?= e($oldEnd) ?>"
                                required
                            >
                            <div class="invalid-feedback" id="slotEndTimeError"><?= e($errors['end_time'] ?? '') ?></div>
                        </div>
                    </div>

                    <!-- Live duration preview -->
                    <div class="tc-duration-preview mb-3" id="slotDurationPreview" aria-live="polite">
                        <span class="small text-muted">
                            <i class="bi bi-clock me-1" aria-hidden="true"></i>Duration
                        </span>
                        <span class="tc-chip-teal" id="slotDurationBadge">60 min</span>
                    </div>

                    <div class="form-text mb-3">Allowed length: 30 minutes to 4 hours.</div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Add slot</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Upcoming Slots Grouped by Date -->
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <div>
                        <h2 class="tc-section-serif h4 mb-0">Upcoming slots</h2>
                        <p class="small text-muted mb-0">All times shown in UTC</p>
                    </div>
                    <span class="tc-chip-teal" id="slotsTotalBadge" data-total="<?= (int) $pagination['total'] ?>">
                        <?= (int) $pagination['total'] ?> total
                    </span>
                </div>

                <?php if (empty($groupedSlots)): ?>
                    <?php
                    $emptyId = 'slotsEmptyState';
                    $emptyClass = 'tc-review-empty';
                    $emptyVariant = 'calendar';
                    $emptyHeadingTag = 'h3';
                    $emptyTitle = 'No upcoming slots yet';
                    $emptyMessage = 'Add your first open time slot on the left so students can book 1-on-1 sessions with you.';
                    $emptyActionLabel = 'Add a slot';
                    $emptyActionHref = '#slotStartTime';
                    $emptyActionClass = 'btn btn-outline-primary btn-sm';
                    require dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                <?php else: ?>
                    <div class="vstack gap-4" id="slotsTableBody">
                        <?php foreach ($groupedSlots as $dateKey => $daySlots): ?>
                            <div class="tc-avail-date-group" data-avail-date-group="<?= e($dateKey) ?>">
                                <h3 class="tc-slot-date-heading mb-2">
                                    <?= e(date('D, M j, Y', strtotime($dateKey))) ?>
                                </h3>
                                <div class="vstack gap-2">
                                    <?php foreach ($daySlots as $slot): ?>
                                        <?php
                                        $slotId = (int) $slot['id'];
                                        $startTs = strtotime((string) $slot['start_time']);
                                        $endTs = strtotime((string) $slot['end_time']);
                                        $mins = (int) round(($endTs - $startTs) / 60);
                                        $status = (string) ($slot['status'] ?? 'open');
                                        $badgeClass = match ($status) {
                                            'open' => 'tc-badge-open',
                                            'booked' => 'tc-badge-confirmed',
                                            default => 'tc-badge-cancelled',
                                        };
                                        $timeLabel = date('H:i', $startTs) . ' – ' . date('H:i', $endTs) . ' UTC';
                                        ?>
                                        <div
                                            class="tc-avail-slot-row"
                                            data-slot-row="<?= $slotId ?>"
                                            data-slot-label="<?= e(date('D, M j', $startTs) . ' · ' . $timeLabel) ?>"
                                        >
                                            <div class="d-flex align-items-center gap-3 flex-wrap flex-grow-1 min-w-0">
                                                <span class="fw-semibold tc-avail-time"><?= e($timeLabel) ?></span>
                                                <span class="small text-muted"><?= $mins ?> min</span>
                                            </div>

                                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                                <span class="js-slot-status-cell">
                                                    <span class="badge <?= e($badgeClass) ?> text-capitalize"><?= e($status) ?></span>
                                                </span>

                                                <span class="js-slot-actions-cell d-inline-flex align-items-center gap-1">
                                                    <?php if ($status === 'open'): ?>
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline-secondary btn-sm tc-slot-icon-btn js-slot-action"
                                                            data-action="block"
                                                            data-slot-id="<?= $slotId ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Block slot"
                                                            aria-label="Block slot"
                                                        >
                                                            <i class="bi bi-slash-circle" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline-secondary btn-sm tc-slot-icon-btn tc-btn-danger-outline js-slot-action"
                                                            data-action="delete"
                                                            data-slot-id="<?= $slotId ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Delete slot"
                                                            aria-label="Delete slot"
                                                        >
                                                            <i class="bi bi-trash3" aria-hidden="true"></i>
                                                        </button>
                                                    <?php elseif ($status === 'blocked'): ?>
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline-primary btn-sm tc-slot-icon-btn js-slot-action"
                                                            data-action="unblock"
                                                            data-slot-id="<?= $slotId ?>"
                                                            data-bs-toggle="tooltip"
                                                            title="Unblock slot"
                                                            aria-label="Unblock slot"
                                                        >
                                                            <i class="bi bi-unlock" aria-hidden="true"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="small text-muted px-2" title="Booked by a student">
                                                            <i class="bi bi-lock" aria-hidden="true"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ((int) $pagination['total_pages'] > 1): ?>
                        <?php
                        $currentPage = (int) $pagination['page'];
                        $totalPages = (int) $pagination['total_pages'];
                        ?>
                        <nav class="mt-4" aria-label="Upcoming slots pagination">
                            <ul class="pagination justify-content-center justify-content-sm-end mb-0 tc-pagination">
                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('tutor/availability?page=' . max(1, $currentPage - 1))) ?>">Prev</a>
                                </li>
                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= e(url('tutor/availability?page=' . $p)) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('tutor/availability?page=' . min($totalPages, $currentPage + 1))) ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Slot Action Confirmation Modal -->
<div class="modal fade" id="slotActionConfirmModal" tabindex="-1" aria-labelledby="slotActionConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="slotActionConfirmTitle">Confirm action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="slotActionConfirmMessage">Are you sure you want to update this slot?</p>
                <div class="tc-confirm-summary small" id="slotActionConfirmDetail"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="slotActionConfirmBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/tutor.js')) ?>"></script>
