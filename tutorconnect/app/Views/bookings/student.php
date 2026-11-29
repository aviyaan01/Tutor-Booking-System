<?php
/** @var array<int, array<string, mixed>> $bookings */
?>
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">My Bookings</h1>
        <p class="text-body-secondary small mb-0">Track booking requests, join confirmed online sessions, or manage upcoming slots.</p>
    </div>
    <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-sm align-self-start align-self-sm-center">Find a Tutor</a>
</div>

<?php if (empty($bookings)): ?>
    <div class="card shadow-sm border-0">
        <div class="card-body text-center py-5">
            <p class="text-body-secondary mb-3">You have not booked any tutoring sessions yet.</p>
            <a href="<?= e(url('tutors')) ?>" class="btn btn-primary">Browse Tutors</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($bookings as $booking): ?>
            <?php
                $status = (string) ($booking['status'] ?? 'pending');
                $badgeClass = match ($status) {
                    'confirmed' => 'bg-success',
                    'completed' => 'bg-primary',
                    'rejected', 'cancelled' => 'bg-secondary',
                    default => 'bg-warning text-dark',
                };
                $startTs = strtotime((string) ($booking['start_time'] ?? 'now'));
                $endTs = strtotime((string) ($booking['end_time'] ?? 'now'));
                $isConfirmedWithLink = $status === 'confirmed' && !empty($booking['meeting_link']);
            ?>
            <div class="col-12 col-md-6">
                <div class="card shadow-sm border-0 h-100" data-booking-card="<?= (int) $booking['id'] ?>">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h2 class="h5 fw-bold mb-0"><?= e((string) ($booking['tutor_name'] ?? 'Tutor')) ?></h2>
                                <div class="small text-body-secondary">Booking #<?= (int) $booking['id'] ?></div>
                            </div>
                            <span class="badge <?= $badgeClass ?> text-capitalize booking-status-badge">
                                <?= e($status) ?>
                            </span>
                        </div>

                        <div class="small mb-3">
                            <div><i class="bi bi-calendar-event me-1"></i><?= e(date('D, M j, Y', $startTs)) ?></div>
                            <div><i class="bi bi-clock me-1"></i><?= e(date('H:i', $startTs)) ?> – <?= e(date('H:i', $endTs)) ?> UTC</div>
                            <div><i class="bi bi-cash-coin me-1"></i>Price: &#2547;<?= e(number_format((float) ($booking['price'] ?? 0), 2)) ?></div>
                        </div>

                        <?php if ($isConfirmedWithLink): ?>
                            <div class="alert alert-success py-2 px-3 small mb-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                                <div class="text-truncate">
                                    <div class="fw-semibold">Online Meeting Room</div>
                                    <a href="<?= e((string) $booking['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="link-success text-break">
                                        <?= e((string) $booking['meeting_link']) ?>
                                    </a>
                                </div>
                                <a href="<?= e((string) $booking['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm flex-shrink-0">
                                    <i class="bi bi-camera-video me-1"></i>Join
                                </a>
                            </div>
                        <?php endif; ?>

                        <div class="mt-auto d-flex flex-wrap gap-2">
                            <?php if (in_array($status, ['pending', 'confirmed'], true)): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm js-cancel-booking" data-booking-id="<?= (int) $booking['id'] ?>">
                                    Cancel Booking
                                </button>
                            <?php endif; ?>

                            <?php if ($status === 'completed' && empty($booking['review_id'])): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm js-open-review"
                                    data-booking-id="<?= (int) $booking['id'] ?>"
                                    data-tutor-name="<?= e((string) ($booking['tutor_name'] ?? 'Tutor')) ?>"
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
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content needs-validation" id="reviewForm" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="reviewModalLabel">Rate Your Session</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="reviewBookingId" value="">
                <p class="small text-body-secondary" id="reviewTutorLabel"></p>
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
