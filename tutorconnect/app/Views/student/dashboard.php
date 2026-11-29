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
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <span class="badge bg-primary-subtle text-primary mb-2">Student Account</span>
        <h1 class="h3 fw-bold mb-1">Welcome back, <?= e($user['name']) ?></h1>
        <p class="text-body-secondary small mb-0">Track upcoming sessions, monitor pending requests, and review past tutoring history.</p>
    </div>
    <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-sm align-self-start">
        <i class="bi bi-search me-1"></i>Find a Tutor
    </a>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Upcoming</span>
                    <span class="rounded-circle bg-primary-subtle text-primary p-2 d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi bi-calendar-check"></i>
                    </span>
                </div>
                <div class="h3 fw-bold mb-0 text-primary" id="statUpcomingCount"><?= (int) $stats['upcoming'] ?></div>
                <span class="small text-body-secondary">Confirmed sessions</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Pending</span>
                    <span class="rounded-circle bg-warning-subtle text-warning-emphasis p-2 d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi bi-hourglass-split"></i>
                    </span>
                </div>
                <div class="h3 fw-bold mb-0 text-warning-emphasis" id="statPendingCount"><?= (int) $stats['pending'] ?></div>
                <span class="small text-body-secondary">Awaiting tutor</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Completed</span>
                    <span class="rounded-circle bg-success-subtle text-success p-2 d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi bi-check2-circle"></i>
                    </span>
                </div>
                <div class="h3 fw-bold mb-0 text-success" id="statCompletedCount"><?= (int) $stats['completed'] ?></div>
                <span class="small text-body-secondary">Finished lessons</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-body-secondary small fw-medium">Total Spent</span>
                    <span class="rounded-circle bg-secondary-subtle text-body-secondary p-2 d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi bi-wallet2"></i>
                    </span>
                </div>
                <div class="h3 fw-bold mb-0" id="statTotalSpent">&#2547;<?= e(number_format((float) $stats['total_spent'], 2)) ?></div>
                <span class="small text-body-secondary">Completed sessions</span>
            </div>
        </div>
    </div>
</div>

<!-- Tabs Section -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent pt-3 pb-0 border-bottom-0">
        <ul class="nav nav-tabs card-header-tabs tc-tabs-scroll" id="studentBookingsTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link active fw-medium"
                    id="upcoming-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#upcoming-pane"
                    type="button"
                    role="tab"
                    aria-controls="upcoming-pane"
                    aria-selected="true"
                >
                    Upcoming
                    <span class="badge rounded-pill bg-primary ms-1" id="tabBadgeUpcoming"><?= count($upcoming) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link fw-medium"
                    id="pending-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#pending-pane"
                    type="button"
                    role="tab"
                    aria-controls="pending-pane"
                    aria-selected="false"
                >
                    Pending
                    <span class="badge rounded-pill bg-warning text-dark ms-1" id="tabBadgePending"><?= count($pending) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link fw-medium"
                    id="past-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#past-pane"
                    type="button"
                    role="tab"
                    aria-controls="past-pane"
                    aria-selected="false"
                >
                    Past
                    <span class="badge rounded-pill bg-secondary ms-1" id="tabBadgePast"><?= count($past) ?></span>
                </button>
            </li>
        </ul>
    </div>
    <div class="card-body p-4">
        <div class="tab-content" id="studentBookingsTabContent">
            <!-- 1. Upcoming Tab -->
            <div class="tab-pane fade show active" id="upcoming-pane" role="tabpanel" aria-labelledby="upcoming-tab" tabindex="0">
                <?php if (empty($upcoming)): ?>
                    <div class="text-center py-5 text-body-secondary" data-empty-state="upcoming">
                        <i class="bi bi-calendar-x fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="mb-2 fw-medium">No upcoming sessions scheduled.</p>
                        <p class="small mb-3">Browse our verified tutors to book your next lesson.</p>
                        <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-sm">Find a Tutor</a>
                    </div>
                <?php else: ?>
                    <div class="row g-3" id="upcomingCardsRow">
                        <?php foreach ($upcoming as $b): ?>
                            <?php
                                $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                                $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                                $hasMeetingLink = !empty($b['meeting_link']);
                            ?>
                            <div class="col-12 col-md-6" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="confirmed">
                                <div class="card border h-100 shadow-sm">
                                    <div class="card-body d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h2 class="h5 fw-bold mb-0 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                                <div class="small text-body-secondary">Booking #<?= (int) $b['id'] ?></div>
                                            </div>
                                            <span class="badge bg-success text-capitalize booking-status-badge">
                                                Confirmed
                                            </span>
                                        </div>

                                        <div class="small mb-3">
                                            <div><i class="bi bi-calendar-event me-1"></i><?= e(date('D, M j, Y', $startTs)) ?></div>
                                            <div><i class="bi bi-clock me-1"></i><?= e(date('H:i', $startTs)) ?> – <?= e(date('H:i', $endTs)) ?> UTC</div>
                                            <div><i class="bi bi-cash-coin me-1"></i>Price: &#2547;<?= e(number_format((float) ($b['price'] ?? 0), 2)) ?></div>
                                        </div>

                                        <?php if ($hasMeetingLink): ?>
                                            <div class="alert alert-success py-2 px-3 small mb-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 js-meeting-container">
                                                <div class="text-truncate">
                                                    <div class="fw-semibold">Online Meeting Room</div>
                                                    <a href="<?= e((string) $b['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="link-success text-break">
                                                        <?= e((string) $b['meeting_link']) ?>
                                                    </a>
                                                </div>
                                                <a href="<?= e((string) $b['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm flex-shrink-0">
                                                    <i class="bi bi-camera-video me-1"></i>Join
                                                </a>
                                            </div>
                                        <?php endif; ?>

                                        <div class="mt-auto d-flex justify-content-end action-container">
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm js-cancel-booking-btn"
                                                data-booking-id="<?= (int) $b['id'] ?>"
                                                data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                data-booking-time="<?= e(date('D, M j, Y H:i', $startTs) . ' UTC') ?>"
                                            >
                                                Cancel Booking
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. Pending Tab -->
            <div class="tab-pane fade" id="pending-pane" role="tabpanel" aria-labelledby="pending-tab" tabindex="0">
                <?php if (empty($pending)): ?>
                    <div class="text-center py-5 text-body-secondary" data-empty-state="pending">
                        <i class="bi bi-clock-history fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="mb-0 fw-medium">No pending booking requests.</p>
                        <p class="small">When you request a lesson, it will appear here until the tutor confirms.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3" id="pendingCardsRow">
                        <?php foreach ($pending as $b): ?>
                            <?php
                                $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                                $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                            ?>
                            <div class="col-12 col-md-6" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="pending">
                                <div class="card border h-100 shadow-sm">
                                    <div class="card-body d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h2 class="h5 fw-bold mb-0 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                                <div class="small text-body-secondary">Booking #<?= (int) $b['id'] ?></div>
                                            </div>
                                            <span class="badge bg-warning text-dark text-capitalize booking-status-badge">
                                                Pending
                                            </span>
                                        </div>

                                        <div class="small mb-3">
                                            <div><i class="bi bi-calendar-event me-1"></i><?= e(date('D, M j, Y', $startTs)) ?></div>
                                            <div><i class="bi bi-clock me-1"></i><?= e(date('H:i', $startTs)) ?> – <?= e(date('H:i', $endTs)) ?> UTC</div>
                                            <div><i class="bi bi-cash-coin me-1"></i>Price: &#2547;<?= e(number_format((float) ($b['price'] ?? 0), 2)) ?></div>
                                        </div>

                                        <div class="mt-auto d-flex justify-content-end action-container">
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm js-cancel-booking-btn"
                                                data-booking-id="<?= (int) $b['id'] ?>"
                                                data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                data-booking-time="<?= e(date('D, M j, Y H:i', $startTs) . ' UTC') ?>"
                                            >
                                                Cancel Request
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 3. Past Tab -->
            <div class="tab-pane fade" id="past-pane" role="tabpanel" aria-labelledby="past-tab" tabindex="0">
                <?php if (empty($past)): ?>
                    <div class="text-center py-5 text-body-secondary" data-empty-state="past">
                        <i class="bi bi-journal-x fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="mb-0 fw-medium">No past sessions found.</p>
                        <p class="small">Completed, cancelled, or rejected sessions will be kept here.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3" id="pastCardsRow">
                        <?php foreach ($past as $b): ?>
                            <?php
                                $status = (string) ($b['status'] ?? 'completed');
                                $badgeClass = match ($status) {
                                    'completed' => 'bg-primary',
                                    'rejected', 'cancelled' => 'bg-secondary',
                                    default => 'bg-secondary',
                                };
                                $startTs = strtotime((string) ($b['start_time'] ?? 'now'));
                                $endTs = strtotime((string) ($b['end_time'] ?? 'now'));
                            ?>
                            <div class="col-12 col-md-6" data-booking-card="<?= (int) $b['id'] ?>" data-booking-status="<?= e($status) ?>">
                                <div class="card border h-100 shadow-sm opacity-75">
                                    <div class="card-body d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h2 class="h5 fw-bold mb-0 text-truncate"><?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?></h2>
                                                <div class="small text-body-secondary">Booking #<?= (int) $b['id'] ?></div>
                                            </div>
                                            <span class="badge <?= $badgeClass ?> text-capitalize booking-status-badge">
                                                <?= e($status) ?>
                                            </span>
                                        </div>

                                        <div class="small mb-3">
                                            <div><i class="bi bi-calendar-event me-1"></i><?= e(date('D, M j, Y', $startTs)) ?></div>
                                            <div><i class="bi bi-clock me-1"></i><?= e(date('H:i', $startTs)) ?> – <?= e(date('H:i', $endTs)) ?> UTC</div>
                                            <div><i class="bi bi-cash-coin me-1"></i>Price: &#2547;<?= e(number_format((float) ($b['price'] ?? 0), 2)) ?></div>
                                        </div>

                                        <?php if (!empty($b['review_id'])): ?>
                                            <div class="mt-auto small text-warning fw-semibold">
                                                Rated <?= (int) $b['review_rating'] ?>/5 ★
                                            </div>
                                        <?php elseif ($status === 'completed'): ?>
                                            <div class="mt-auto d-flex justify-content-end review-action-container">
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-warning btn-sm js-leave-review-btn"
                                                    data-booking-id="<?= (int) $b['id'] ?>"
                                                    data-tutor-name="<?= e((string) ($b['tutor_name'] ?? 'Tutor')) ?>"
                                                >
                                                    <i class="bi bi-star me-1"></i>Leave review
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/booking_history.php'; ?>

<!-- Cancel Confirm Modal -->
<div class="modal fade" id="cancelConfirmModal" tabindex="-1" aria-labelledby="cancelConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="cancelConfirmModalLabel">Confirm Cancellation</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to cancel your session with <strong id="cancelModalTutorName">Tutor</strong>?</p>
                <div class="small text-body-secondary p-2 bg-body-tertiary rounded mb-2" id="cancelModalTimeInfo"></div>
                <p class="small text-danger mb-0">
                    <i class="bi bi-exclamation-triangle me-1"></i>Note: Confirmed bookings can only be cancelled more than 12 hours before start time.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Keep Booking</button>
                <button type="button" class="btn btn-danger btn-sm" id="confirmCancelSubmitBtn">Confirm Cancellation</button>
            </div>
        </div>
    </div>
</div>

<!-- Leave Review Modal -->
<div class="modal fade" id="leaveReviewModal" tabindex="-1" aria-labelledby="leaveReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="leaveReviewModalLabel">Leave a Review</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">How was your session with <strong id="reviewModalTutorName">Tutor</strong>?</p>

                <div class="alert alert-danger py-2 px-3 small d-none" id="reviewModalError" role="alert"></div>

                <div class="mb-3">
                    <label class="form-label small fw-medium d-block">Rating <span class="text-danger">*</span></label>
                    <div class="d-flex align-items-center gap-1" id="reviewStarGroup" role="radiogroup" aria-label="Star rating">
                        <?php for ($star = 1; $star <= 5; $star++): ?>
                            <button
                                type="button"
                                class="btn btn-link p-1 text-decoration-none fs-4 js-review-star-btn"
                                data-rating="<?= $star ?>"
                                aria-label="Rate <?= $star ?> out of 5 stars"
                                aria-checked="false"
                                role="radio"
                            >
                                <i class="bi bi-star text-body-secondary"></i>
                            </button>
                        <?php endfor; ?>
                    </div>
                    <input type="hidden" id="reviewRatingInput" value="0">
                </div>

                <div class="mb-1">
                    <label for="reviewCommentInput" class="form-label small fw-medium">Comment (optional)</label>
                    <textarea
                        id="reviewCommentInput"
                        class="form-control"
                        rows="3"
                        maxlength="500"
                        placeholder="Share your experience with this tutor (max 500 characters)..."
                    ></textarea>
                    <div class="d-flex justify-content-end mt-1">
                        <span class="small text-body-secondary" id="reviewCommentCount">0 / 500</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="submitReviewBtn">Submit Review</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/student-dashboard.js')) ?>"></script>
