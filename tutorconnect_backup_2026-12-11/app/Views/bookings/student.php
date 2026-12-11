<?php
/** @var array<int, array<string, mixed>> $bookings */
$bookings = $bookings ?? [];

$formatMoney = static function (float $amount): string {
    return money($amount);
};

$headerEyebrow = 'Student schedule';
$headerTitle = 'My bookings';
$headerSubtitle = 'Track booking requests, join confirmed online sessions, or leave reviews after class.';
$headerActionLabel = 'Find a tutor';
$headerActionUrl = url('tutors');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-search';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<?php if (empty($bookings)): ?>
    <?php
    $emptyClass = 'card tc-state-card';
    $emptyVariant = 'calendar';
    $emptyTitle = 'No bookings yet';
    $emptyMessage = 'You have not booked any tutoring sessions yet. Browse verified tutors to schedule your first class.';
    $emptyActionLabel = 'Browse tutors';
    $emptyActionHref = url('tutors');
    $emptyActionIcon = 'bi-search';
    require dirname(__DIR__) . '/partials/empty-state.php';
    ?>
<?php else: ?>
    <div class="vstack gap-3">
        <?php foreach ($bookings as $booking): ?>
            <?php
            $status = (string) ($booking['status'] ?? 'pending');
            $badgeClass = match ($status) {
                'confirmed' => 'tc-badge-confirmed',
                'completed' => 'tc-badge-completed',
                'rejected' => 'tc-badge-rejected',
                'cancelled' => 'tc-badge-cancelled',
                default => 'tc-badge-pending',
            };
            $startTs = strtotime((string) ($booking['start_time'] ?? 'now'));
            $endTs = strtotime((string) ($booking['end_time'] ?? 'now'));
            $isConfirmedWithLink = $status === 'confirmed' && !empty($booking['meeting_link']);
            $modeLabel = $isConfirmedWithLink ? 'Online' : ($status === 'confirmed' ? 'In-person' : '1-on-1 session');
            $priceLabel = $formatMoney((float) ($booking['price'] ?? 0));
            ?>
            <article class="card tc-booking-row-card" data-booking-card="<?= (int) $booking['id'] ?>">
                <div class="card-body tc-booking-row-body">
                    <div class="tc-date-block" aria-hidden="true">
                        <span class="tc-date-day"><?= e(date('d', $startTs)) ?></span>
                        <span class="tc-date-month"><?= e(strtoupper(date('M', $startTs))) ?></span>
                    </div>

                    <div class="tc-booking-info flex-grow-1 min-w-0">
                        <h2 class="tc-booking-person mb-1 text-truncate"><?= e((string) ($booking['tutor_name'] ?? 'Tutor')) ?></h2>
                        <div class="tc-booking-meta">
                            <span><?= e(date('H:i', $startTs) . '–' . date('H:i', $endTs) . ' UTC') ?></span>
                            <span class="tc-meta-sep" aria-hidden="true">|</span>
                            <span><?= e($modeLabel) ?></span>
                            <span class="tc-meta-sep" aria-hidden="true">|</span>
                            <span class="fw-semibold text-body"><?= e($priceLabel) ?></span>
                        </div>
                        <?php
                        $bVenueLabels = [
                            'student_home' => "Student's home",
                            'tutor_place' => "Tutor's place",
                            'public_place' => 'Public place',
                            'campus' => 'Campus',
                        ];
                        $bVenue = (string) ($booking['venue_type'] ?? '');
                        $bArea = (string) ($booking['area_path'] ?? '');
                        $bPlace = (string) ($booking['meeting_place'] ?? '');
                        $showFullLoc = in_array($status, ['confirmed', 'completed'], true);
                        ?>
                        <?php if ($showFullLoc && ($bVenue !== '' || $bArea !== '' || $bPlace !== '')): ?>
                            <div class="small text-body-secondary mt-1">
                                <i class="bi bi-geo-alt-fill text-primary me-1" aria-hidden="true"></i>
                                <?php if ($bVenue !== '' && isset($bVenueLabels[$bVenue])): ?>
                                    <span class="fw-semibold"><?= e($bVenueLabels[$bVenue]) ?></span>
                                <?php endif; ?>
                                <?php if ($bArea !== ''): ?>
                                    <span><?= $bVenue !== '' ? ' · ' : '' ?><?= e($bArea) ?></span>
                                <?php endif; ?>
                                <?php if ($bPlace !== ''): ?>
                                    <div class="mt-1"><strong>Meeting place:</strong> <?= e($bPlace) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($status === 'pending' && $bArea !== ''): ?>
                            <div class="small text-body-secondary mt-1">
                                <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e($bArea) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="tc-booking-right">
                        <span class="badge <?= e($badgeClass) ?> text-capitalize booking-status-badge"><?= e($status) ?></span>

                        <div class="tc-booking-actions">
                            <?php if ($isConfirmedWithLink): ?>
                                <a
                                    href="<?= e((string) $booking['meeting_link']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-accent btn-sm"
                                >
                                    <i class="bi bi-camera-video-fill" aria-hidden="true"></i>
                                    <span>Join meeting</span>
                                </a>
                            <?php endif; ?>

                            <?php if (in_array($status, ['pending', 'confirmed', 'completed'], true)): ?>
                                <form method="POST" action="<?= e(url('messages/start')) ?>" class="d-inline m-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="tutor_id" value="<?= (int) ($booking['tutor_id'] ?? 0) ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-outline-primary btn-sm js-message-tutor-btn"
                                        aria-label="Message <?= e((string) ($booking['tutor_name'] ?? 'Tutor')) ?>"
                                    >
                                        <i class="bi bi-chat-dots" aria-hidden="true"></i>
                                        <span>Message tutor</span>
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (in_array($status, ['pending', 'confirmed'], true)): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-cancel-booking"
                                    data-booking-id="<?= (int) $booking['id'] ?>"
                                >Cancel</button>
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
                                    <i class="bi bi-star" aria-hidden="true"></i>
                                    <span>Leave review</span>
                                </button>
                            <?php elseif (!empty($booking['review_id'])): ?>
                                <span class="tc-rated-pill">
                                    <i class="bi bi-star-fill tc-star" aria-hidden="true"></i>
                                    <span>Rated <?= (int) $booking['review_rating'] ?>/5</span>
                                </span>
                            <?php endif; ?>

                            <button
                                type="button"
                                class="btn btn-outline-secondary btn-sm js-report-booking-btn"
                                data-booking-id="<?= (int) $booking['id'] ?>"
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

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content needs-validation" id="reviewForm" novalidate>
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="reviewModalLabel">Rate your session</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="reviewBookingId" value="">
                <p class="small text-muted mb-3" id="reviewTutorLabel"></p>
                <div class="mb-3">
                    <label for="reviewRating" class="form-label small fw-semibold">Rating (1 to 5)</label>
                    <select id="reviewRating" class="form-select" required>
                        <option value="5">5 — Excellent</option>
                        <option value="4">4 — Good</option>
                        <option value="3">3 — Average</option>
                        <option value="2">2 — Fair</option>
                        <option value="1">1 — Poor</option>
                    </select>
                </div>
                <div class="mb-1">
                    <label for="reviewComment" class="form-label small fw-semibold">Comment (optional)</label>
                    <textarea id="reviewComment" class="form-control" rows="3" maxlength="500" placeholder="Share your experience..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Submit review</button>
            </div>
        </form>
    </div>
</div>

<?php require dirname(__DIR__) . '/partials/report_booking_modal.php'; ?>
<script src="<?= e(asset('js/booking-report.js')) ?>" defer></script>
