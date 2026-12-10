<?php
/**
 * Tutor Monthly Subscriptions Page (GET /tutor/subscriptions).
 * @var array<int, array<string, mixed>> $subscriptions
 */
$subscriptions = is_array($subscriptions ?? null) ? $subscriptions : [];

$headerEyebrow = 'Tutor monthly plans';
$headerTitle = 'Monthly subscriptions';
$headerSubtitle = 'Track student progress, mark completed classes after start time, reschedule, or manage active plans.';
$headerActionLabel = 'Edit monthly plans';
$headerActionUrl = url('tutor/plans');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-sliders';
require dirname(__DIR__) . '/partials/page-header.php';

$statusBadgeMap = [
    'active' => 'tc-badge-confirmed',
    'completed' => 'tc-badge-open',
    'cancelled' => 'tc-badge-cancelled',
    'expired' => 'tc-badge-neutral',
];
$sessionBadgeMap = [
    'upcoming' => ['tc-badge-open', 'Upcoming'],
    'completed' => ['tc-badge-confirmed', 'Completed'],
    'missed' => ['tc-badge-warning', 'Missed'],
    'rescheduled' => ['tc-badge-info', 'Rescheduled'],
    'cancelled' => ['tc-badge-cancelled', 'Cancelled'],
];
?>

<div
    id="subscriptionsManagerRoot"
    data-role="tutor"
    data-api-base="<?= e(url('api/subscriptions')) ?>"
    data-open-times-base="<?= e(url('api/tutors')) ?>"
>
    <?php if (empty($subscriptions)): ?>
        <?php
        $emptyVariant = 'calendar';
        $emptyHeadingTag = 'h2';
        $emptyTitle = 'No monthly subscriptions yet';
        $emptyMessage = 'Once students subscribe to your 12 or 15 class monthly plans, their schedules and progress will appear here.';
        $emptyActionLabel = 'Manage my plans';
        $emptyActionHref = url('tutor/plans');
        $emptyActionClass = 'btn btn-primary';
        require dirname(__DIR__) . '/partials/empty-state.php';
        ?>
    <?php else: ?>
        <div class="vstack gap-4">
            <?php foreach ($subscriptions as $sub): ?>
                <?php
                $subId = (int) $sub['id'];
                $tutorId = (int) $sub['tutor_id'];
                $subStatus = (string) $sub['status'];
                $done = (int) $sub['classes_completed'];
                $total = (int) $sub['classes_total'];
                $pct = (int) $sub['progress_pct'];
                $next = is_array($sub['next_session'] ?? null) ? $sub['next_session'] : null;
                $sessions = is_array($sub['sessions'] ?? null) ? $sub['sessions'] : [];
                ?>
                <section class="tc-card p-4" data-subscription-card="<?= $subId ?>">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h2 class="tc-section-serif h4 mb-0"><?= e((string) $sub['student_name']) ?></h2>
                                <span class="badge <?= e($statusBadgeMap[$subStatus] ?? 'tc-badge-neutral') ?> text-capitalize">
                                    <?= e($subStatus) ?>
                                </span>
                            </div>
                            <div class="small text-muted">
                                <?= $total ?> classes / month &middot; <?= (int) $sub['session_minutes'] ?> min each &middot;
                                <strong class="tc-currency"><?= money_html((float) $sub['price']) ?></strong> &middot;
                                <?= e((string) $sub['start_date']) ?> &rarr; <?= e((string) $sub['end_date']) ?>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="student_id" value="<?= (int) $sub['student_id'] ?>">
                                <button type="submit" class="btn btn-outline-primary btn-sm tc-touch-btn">
                                    <i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Message student
                                </button>
                            </form>
                            <?php if ($subStatus === 'active'): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-danger btn-sm tc-touch-btn js-open-cancel-sub"
                                    data-sub-id="<?= $subId ?>"
                                    data-remaining="<?= (int) $sub['remaining_classes'] ?>"
                                    data-refund="<?= e(money((float) $sub['simulated_refund'])) ?>"
                                >Cancel subscription</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row g-3 align-items-center mb-3">
                        <div class="col-12 col-md-7">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold"><?= $done ?> / <?= $total ?> classes completed</span>
                                <span class="text-muted">Reschedules used: <?= (int) $sub['reschedules_used'] ?> / 2</span>
                            </div>
                            <div class="progress tc-sub-progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar bg-primary" style="width: <?= $pct ?>%"></div>
                            </div>
                            <?php if (!empty($sub['cancelled_reason'])): ?>
                                <div class="small text-danger mt-2">
                                    Cancelled reason: <?= e((string) $sub['cancelled_reason']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 col-md-5">
                            <?php if ($next): ?>
                                <div class="tc-video-meta-box rounded-3 p-3 d-flex justify-content-between align-items-center gap-2">
                                    <div class="min-w-0">
                                        <div class="small text-muted">Next class</div>
                                        <div class="fw-semibold small text-truncate">
                                            <?= e((string) $next['day_label']) ?> &middot; <?= e((string) $next['start_time']) ?>
                                        </div>
                                        <div class="small text-primary fw-semibold js-sub-countdown" data-start-iso="<?= e((string) $next['start_iso']) ?>"></div>
                                    </div>
                                    <?php if (!empty($next['meeting_link'])): ?>
                                        <a
                                            href="<?= e((string) $next['meeting_link']) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="btn btn-primary btn-sm flex-shrink-0<?= !empty($next['can_join']) ? '' : ' disabled' ?>"
                                            <?= !empty($next['can_join']) ? '' : 'aria-disabled="true" tabindex="-1"' ?>
                                        >Join</a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="tc-video-meta-box rounded-3 p-3 small text-muted">
                                    No upcoming classes remaining.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Class-by-class Schedule + Study Plan Review -->
                    <div class="row g-4 align-items-start">
                        <div class="col-12 col-lg-7">
                            <div class="vstack gap-2">
                        <?php foreach ($sessions as $s): ?>
                            <?php
                            $disp = (string) ($s['display_status'] ?? 'upcoming');
                            [$bClass, $bLabel] = $sessionBadgeMap[$disp] ?? ['tc-badge-neutral', ucfirst($disp)];
                            ?>
                            <div class="tc-avail-slot-row" data-session-booking-id="<?= (int) $s['booking_id'] ?>">
                                <div class="d-flex align-items-center gap-2 flex-wrap flex-grow-1 min-w-0">
                                    <span class="tc-review-date-idx"><?= (int) $s['index'] ?></span>
                                    <span class="fw-semibold small">
                                        <?= e((string) $s['day_label']) ?> &middot; <?= e((string) $s['start_time']) ?>&ndash;<?= e((string) $s['end_time']) ?> GMT+6
                                    </span>
                                    <span class="badge <?= e($bClass) ?>"><?= e($bLabel) ?></span>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <?php if (!empty($s['can_complete'])): ?>
                                        <button
                                            type="button"
                                            class="btn btn-primary btn-sm js-complete-sub-session"
                                            data-sub-id="<?= $subId ?>"
                                            data-booking-id="<?= (int) $s['booking_id'] ?>"
                                        >Mark completed</button>
                                    <?php endif; ?>
                                    <?php if (!empty($s['can_reschedule'])): ?>
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm js-open-reschedule"
                                            data-sub-id="<?= $subId ?>"
                                            data-booking-id="<?= (int) $s['booking_id'] ?>"
                                            data-tutor-id="<?= $tutorId ?>"
                                            data-minutes="<?= (int) $sub['session_minutes'] ?>"
                                            data-start-bound="<?= e((string) $sub['start_date']) ?>"
                                            data-end-bound="<?= e((string) $sub['end_date']) ?>"
                                            data-current-label="<?= e((string) $s['day_label'] . ' ' . (string) $s['start_time']) ?>"
                                        >Reschedule</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12 col-lg-5">
                            <?php
                            $studyPlanRole = 'tutor';
                            require __DIR__ . '/_study_plan.php';
                            ?>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/_modals.php'; ?>
<script src="<?= e(asset('js/subscriptions.js')) ?>"></script>
<script src="<?= e(asset('js/study-plan.js')) ?>"></script>
