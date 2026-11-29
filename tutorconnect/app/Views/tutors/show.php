<?php
/** @var array $tutor */
/** @var array<string, array<int, array<string, mixed>>> $slotsByDate */
/** @var array<int, array<string, mixed>> $reviews */
$currentUser = $currentUser ?? auth();
$isGuest = !$currentUser;
$isStudent = $currentUser && ($currentUser['role'] ?? '') === 'student';

$tutorName = (string) ($tutor['name'] ?? 'Tutor');
$initials = '';
foreach (preg_split('/\s+/', trim($tutorName)) ?: [] as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    if (mb_strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'T';
}

$avatarUrl = !empty($tutor['avatar']) ? upload_url((string) $tutor['avatar']) : '';
$modeMap = [
    'online' => 'Online',
    'offline' => 'In-Person',
    'both' => 'Online & In-Person',
];
$modeLabel = $modeMap[(string) ($tutor['mode'] ?? '')] ?? 'Online';
$avgRating = (float) ($tutor['avg_rating'] ?? 0);
$reviewCount = (int) ($tutor['review_count'] ?? 0);
$experienceYears = (int) ($tutor['experience_years'] ?? 0);
$hourlyRate = (float) ($tutor['hourly_rate'] ?? 0);
$subjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];
?>
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0">
      <li class="breadcrumb-item"><a href="<?= e(url('tutors')) ?>">Tutors</a></li>
      <li class="breadcrumb-item active" aria-current="page"><?= e($tutorName) ?></li>
    </ol>
  </nav>

  <div class="row g-4">
    <!-- Left Column: Profile Details + Reviews -->
    <div class="col-12 col-lg-8">
      <div class="card shadow-sm mb-4">
        <div class="card-body p-4">
          <div class="d-flex flex-column flex-sm-row align-items-sm-start gap-3 mb-3">
            <?php if ($avatarUrl !== ''): ?>
              <img
                src="<?= e($avatarUrl) ?>"
                alt="<?= e($tutorName) ?> avatar"
                class="rounded-circle object-fit-cover flex-shrink-0 border"
                width="88"
                height="88"
              >
            <?php else: ?>
              <div
                class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fw-bold fs-3 flex-shrink-0"
                style="width: 88px; height: 88px;"
                aria-hidden="true"
              >
                <?= e($initials) ?>
              </div>
            <?php endif; ?>

            <div class="flex-grow-1">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="h3 mb-0"><?= e($tutorName) ?></h1>
                <span class="badge text-bg-success">Verified</span>
              </div>

              <div class="d-flex flex-wrap align-items-center gap-3 text-body-secondary small mb-2">
                <span>
                  <strong class="text-warning">&#9733; <?= e(number_format($avgRating, 1)) ?></strong>
                  (<?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?>)
                </span>
                <span>&#183;</span>
                <span><?= e($modeLabel) ?></span>
                <span>&#183;</span>
                <span class="fw-semibold text-body">&#2547;<?= e(number_format($hourlyRate, 2)) ?>/hr</span>
              </div>

              <?php if (!empty($subjects)): ?>
                <div class="d-flex flex-wrap gap-1 mt-2">
                  <?php foreach ($subjects as $sub): ?>
                    <span class="badge text-bg-secondary"><?= e((string) ($sub['name'] ?? '')) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <hr>

          <div class="mb-3">
            <h2 class="h6 text-uppercase text-body-secondary mb-2">About</h2>
            <?php if (trim((string) ($tutor['bio'] ?? '')) !== ''): ?>
              <p class="mb-0"><?= nl2br(e((string) $tutor['bio'])) ?></p>
            <?php else: ?>
              <p class="text-body-secondary mb-0">No bio provided yet.</p>
            <?php endif; ?>
          </div>

          <div class="row g-3 pt-2">
            <div class="col-12 col-sm-6">
              <div class="p-3 rounded border bg-body-tertiary h-100">
                <div class="small text-body-secondary mb-1">Education</div>
                <div class="fw-medium">
                  <?= trim((string) ($tutor['education'] ?? '')) !== '' ? e((string) $tutor['education']) : 'Not specified' ?>
                </div>
              </div>
            </div>
            <div class="col-12 col-sm-6">
              <div class="p-3 rounded border bg-body-tertiary h-100">
                <div class="small text-body-secondary mb-1">Experience</div>
                <div class="fw-medium">
                  <?= $experienceYears ?> <?= $experienceYears === 1 ? 'year' : 'years' ?>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Reviews Section -->
      <div class="card shadow-sm">
        <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
          <h2 class="h5 mb-0">Student Reviews</h2>
          <span class="badge text-bg-light border text-body">
            &#9733; <?= e(number_format($avgRating, 1)) ?> (<?= $reviewCount ?>)
          </span>
        </div>
        <div class="card-body">
          <?php if (empty($reviews)): ?>
            <p class="text-body-secondary mb-0">No reviews yet for this tutor.</p>
          <?php else: ?>
            <div class="vstack gap-3">
              <?php foreach ($reviews as $review): ?>
                <?php $rating = max(0, min(5, (int) ($review['rating'] ?? 0))); ?>
                <div class="border-bottom pb-3 last-border-0">
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong><?= e((string) ($review['student_name'] ?? 'Student')) ?></strong>
                    <small class="text-body-secondary">
                      <?= e(date('M j, Y', strtotime((string) ($review['created_at'] ?? 'now')))) ?>
                    </small>
                  </div>
                  <div class="text-warning small mb-1" aria-label="<?= $rating ?> out of 5 stars">
                    <?= str_repeat('&#9733;', $rating) . str_repeat('&#9734;', 5 - $rating) ?>
                  </div>
                  <?php if (trim((string) ($review['comment'] ?? '')) !== ''): ?>
                    <p class="mb-0"><?= nl2br(e((string) $review['comment'])) ?></p>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Right Column: Open Future Slots Grouped by Date -->
    <div class="col-12 col-lg-4">
      <div class="card shadow-sm">
        <div class="card-header bg-transparent py-3">
          <h2 class="h5 mb-0">Available Slots</h2>
          <p class="small text-body-secondary mb-0 mt-1">All times shown in UTC</p>
        </div>
        <div class="card-body">
          <?php if ($isGuest): ?>
            <div class="alert alert-info py-2 px-3 small d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
              <span>Sign in as a student to book a slot.</span>
              <a href="<?= e(url('login')) ?>" class="btn btn-sm btn-primary flex-shrink-0">Login to book</a>
            </div>
          <?php elseif (!$isStudent): ?>
            <div class="alert alert-secondary py-2 px-3 small mb-3">
              Only student accounts can book tutoring slots.
            </div>
          <?php endif; ?>

          <?php if (empty($slotsByDate)): ?>
            <p class="text-body-secondary mb-0">No upcoming open slots available right now.</p>
          <?php else: ?>
            <div class="vstack gap-3" id="slotsByDateList">
              <?php foreach ($slotsByDate as $dateKey => $daySlots): ?>
                <div data-date-group="<?= e($dateKey) ?>">
                  <h3 class="h6 text-body-secondary border-bottom pb-1 mb-2">
                    <?= e(date('D, M j, Y', strtotime($dateKey))) ?>
                  </h3>
                  <div class="vstack gap-2" data-date-slots>
                    <?php foreach ($daySlots as $slot): ?>
                      <?php
                        $startTs = strtotime((string) $slot['start_time']);
                        $endTs = strtotime((string) $slot['end_time']);
                        $timeLabel = date('H:i', $startTs) . ' - ' . date('H:i', $endTs) . ' UTC';
                        $dateLabel = date('D, M j, Y', $startTs);
                        $durationHours = max(0, ($endTs - $startTs) / 3600);
                        $slotPrice = round($hourlyRate * $durationHours, 2);
                      ?>
                      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded px-3 py-2" data-slot-row="<?= (int) $slot['id'] ?>">
                        <span class="fw-medium small"><?= e($timeLabel) ?></span>
                        <?php if ($isGuest): ?>
                          <a href="<?= e(url('login')) ?>" class="btn btn-outline-primary btn-sm">Login to book</a>
                        <?php elseif ($isStudent): ?>
                          <button
                            type="button"
                            class="btn btn-primary btn-sm js-book-slot"
                            data-slot-id="<?= (int) $slot['id'] ?>"
                            data-slot-date="<?= e($dateLabel) ?>"
                            data-slot-time="<?= e($timeLabel) ?>"
                            data-slot-price="<?= e(number_format($slotPrice, 2)) ?>"
                          >Book</button>
                        <?php else: ?>
                          <button type="button" class="btn btn-secondary btn-sm" disabled>Book</button>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

<?php if ($isStudent): ?>
<div class="modal fade" id="bookConfirmModal" tabindex="-1" aria-labelledby="bookConfirmModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="bookConfirmModalLabel">Confirm Booking</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-body-secondary small mb-3">
          Review the session details before sending your booking request to <strong><?= e($tutorName) ?></strong>.
        </p>
        <dl class="row mb-0 small">
          <dt class="col-4 text-body-secondary">Date</dt>
          <dd class="col-8 fw-medium" id="confirmBookingDate">—</dd>
          <dt class="col-4 text-body-secondary">Time</dt>
          <dd class="col-8 fw-medium" id="confirmBookingTime">—</dd>
          <dt class="col-4 text-body-secondary mb-0">Price</dt>
          <dd class="col-8 fw-bold text-primary mb-0" id="confirmBookingPrice">—</dd>
        </dl>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" id="cancelBookingModalBtn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm" id="confirmBookingBtn">Confirm Booking</button>
      </div>
    </div>
  </div>
</div>
<script src="<?= e(asset('js/booking.js')) ?>"></script>
<?php endif; ?>
