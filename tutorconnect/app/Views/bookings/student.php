<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h3 fw-bold mb-1">My Bookings</h1>
        <p class="text-muted small mb-0">Track booking requests, cancel upcoming slots, or rate completed sessions.</p>
    </div>
    <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-sm">Find a Tutor</a>
</div>

<?php if (empty($bookings)): ?>
    <div class="card shadow-sm border-0">
        <div class="card-body text-center py-5">
            <p class="text-muted mb-3">You have not booked any tutoring sessions yet.</p>
            <a href="<?= e(url('tutors')) ?>" class="btn btn-primary">Browse Tutors</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($bookings as $booking): ?>
            <?php
                $badgeClass = match ($booking['status']) {
                    'accepted' => 'bg-success',
                    'completed' => 'bg-primary',
                    'rejected', 'cancelled' => 'bg-secondary',
                    default => 'bg-warning text-dark',
                };
            ?>
            <div class="col-12 col-md-6">
                <div class="card shadow-sm border-0 h-100" data-booking-card="<?= (int) $booking['id'] ?>">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h2 class="h5 fw-bold mb-0"><?= e($booking['subject_name']) ?></h2>
                                <div class="small text-muted">with <?= e($booking['tutor_name']) ?></div>
                            </div>
                            <span class="badge <?= $badgeClass ?> text-capitalize booking-status-badge">
                                <?= e($booking['status']) ?>
                            </span>
                        </div>

                        <div class="small mb-2">
                            <div><i class="bi bi-calendar-event me-1"></i><?= e(date('D, M j, Y', strtotime($booking['booking_date']))) ?></div>
                            <div><i class="bi bi-clock me-1"></i><?= e(date('g:i A', strtotime($booking['start_time']))) ?> - <?= e(date('g:i A', strtotime($booking['end_time']))) ?></div>
                            <div><i class="bi bi-laptop me-1"></i>Mode: <span class="text-capitalize"><?= e(str_replace('_', '-', $booking['mode'])) ?></span> &middot; $<?= e(number_format((float) $booking['hourly_rate'], 2)) ?></div>
                        </div>

                        <?php if (!empty($booking['notes'])): ?>
                            <p class="small text-muted bg-body-tertiary rounded p-2 mb-3"><?= e($booking['notes']) ?></p>
                        <?php endif; ?>

                        <div class="mt-auto d-flex flex-wrap gap-2">
                            <?php if (in_array($booking['status'], ['pending', 'accepted'], true)): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm js-cancel-booking" data-booking-id="<?= (int) $booking['id'] ?>">
                                    Cancel Booking
                                </button>
                            <?php endif; ?>

                            <?php if ($booking['status'] === 'completed' && empty($booking['review_id'])): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm js-open-review"
                                    data-booking-id="<?= (int) $booking['id'] ?>"
                                    data-tutor-name="<?= e($booking['tutor_name']) ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#reviewModal"
                                >
                                    Leave Review
                                </button>
                            <?php elseif (!empty($booking['review_id'])): ?>
                                <span class="small text-warning fw-semibold align-self-center">
                                    Rated <?= (int) $booking['review_rating'] ?>/5 ★
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content needs-validation" id="reviewForm" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="reviewModalLabel">Rate Your Session</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="reviewBookingId" value="">
                <p class="small text-muted" id="reviewTutorLabel"></p>
                <div class="mb-3">
                    <label for="reviewRating" class="form-label fw-semibold">Rating (1 to 5)</label>
                    <select id="reviewRating" class="form-select" required>
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Good</option>
                        <option value="3">3 - Average</option>
                        <option value="2">2 - Fair</option>
                        <option value="1">1 - Poor</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="reviewComment" class="form-label fw-semibold">Comment (optional)</label>
                    <textarea id="reviewComment" class="form-control" rows="3" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Submit Review</button>
            </div>
        </form>
    </div>
</div>
