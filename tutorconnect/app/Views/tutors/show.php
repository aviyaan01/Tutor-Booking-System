<div class="mb-3">
    <a href="<?= e(url('tutors')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Tutors
    </a>
</div>

<div class="row g-4">
    <!-- Left column: Tutor profile, weekly schedule & reviews -->
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 mb-3">
                    <?php if (!empty($tutor['avatar_path'])): ?>
                        <img src="<?= e(upload_url($tutor['avatar_path'])) ?>" alt="<?= e($tutor['name']) ?>" class="tc-avatar-lg rounded-circle object-fit-cover">
                    <?php else: ?>
                        <div class="tc-avatar-lg-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center fs-3">
                            <?= e(strtoupper(mb_substr($tutor['name'], 0, 1))) ?>
                        </div>
                    <?php endif; ?>
                    <div class="flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h1 class="h3 fw-bold mb-0"><?= e($tutor['name']) ?></h1>
                            <span class="badge bg-success-subtle text-success"><i class="bi bi-patch-check-fill me-1"></i>Verified</span>
                        </div>
                        <div class="small text-muted mb-1">
                            <span class="text-warning fw-semibold"><i class="bi bi-star-fill"></i> <?= e((string) $tutor['avg_rating']) ?></span>
                            (<?= (int) $tutor['review_count'] ?> reviews)
                            &middot; Mode: <strong class="text-capitalize"><?= e(str_replace('_', '-', $tutor['teaching_mode'])) ?></strong>
                            <?php if (!empty($tutor['location'])): ?>
                                &middot; <?= e($tutor['location']) ?>
                            <?php endif; ?>
                        </div>
                        <div class="fs-5 fw-bold text-primary">$<?= e(number_format((float) $tutor['hourly_rate'], 2)) ?> / hour</div>
                    </div>
                </div>

                <h2 class="h6 fw-bold text-uppercase text-muted">About</h2>
                <p class="mb-3"><?= nl2br(e((string) $tutor['bio'])) ?></p>

                <h2 class="h6 fw-bold text-uppercase text-muted">Subjects</h2>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?php if (empty($tutor['subjects'])): ?>
                        <span class="text-muted small">No active subjects assigned yet.</span>
                    <?php else: ?>
                        <?php foreach ($tutor['subjects'] as $subject): ?>
                            <span class="badge bg-primary-subtle text-primary fs-6 fw-normal"><?= e($subject['name']) ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <h2 class="h6 fw-bold text-uppercase text-muted">Weekly Availability</h2>
                <?php if (empty($availability)): ?>
                    <p class="text-muted small mb-0">No recurring weekly availability configured yet.</p>
                <?php else: ?>
                    <div class="row g-2">
                        <?php foreach ($availability as $window): ?>
                            <div class="col-12 col-sm-6">
                                <div class="border rounded px-3 py-2 small bg-body-tertiary d-flex justify-content-between">
                                    <span class="fw-semibold"><?= e(day_name((int) $window['day_of_week'])) ?></span>
                                    <span><?= e(date('g:i A', strtotime($window['start_time']))) ?> - <?= e(date('g:i A', strtotime($window['end_time']))) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Student Reviews (<?= count($reviews) ?>)</h2>
                <?php if (empty($reviews)): ?>
                    <p class="text-muted small mb-0">No reviews yet for this tutor.</p>
                <?php else: ?>
                    <?php foreach ($reviews as $review): ?>
                        <div class="border-bottom pb-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-semibold small"><?= e($review['student_name']) ?></span>
                                <span class="text-warning small fw-semibold">
                                    <?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?>
                                </span>
                            </div>
                            <?php if (!empty($review['comment'])): ?>
                                <p class="small mb-1"><?= e($review['comment']) ?></p>
                            <?php endif; ?>
                            <div class="text-muted" style="font-size: 0.75rem;"><?= e(date('M j, Y', strtotime($review['created_at']))) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right column: Live availability slot picker & booking form -->
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-0 sticky-lg-top" style="top: 5rem;">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Book a 1-Hour Session</h2>

                <div class="mb-3">
                    <label for="bookingDate" class="form-label fw-semibold">1. Select Date</label>
                    <input
                        type="date"
                        id="bookingDate"
                        class="form-control"
                        min="<?= e(date('Y-m-d')) ?>"
                        value="<?= e($defaultDate) ?>"
                        data-tutor-id="<?= (int) $tutor['user_id'] ?>"
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">2. Available Time Slots</label>
                    <div id="slotsContainer" class="d-flex flex-wrap gap-2">
                        <span class="text-muted small">Loading slots...</span>
                    </div>
                </div>

                <?php if ($currentUser && $currentUser['role'] === 'student'): ?>
                    <form id="bookingForm" class="needs-validation" novalidate>
                        <input type="hidden" id="bookTutorId" value="<?= (int) $tutor['user_id'] ?>">
                        <input type="hidden" id="bookStartTime" value="">

                        <div class="mb-3">
                            <label for="bookSubjectId" class="form-label fw-semibold">3. Subject</label>
                            <select id="bookSubjectId" class="form-select" required>
                                <option value="">Choose a subject...</option>
                                <?php foreach ($tutor['subjects'] as $subject): ?>
                                    <option value="<?= (int) $subject['id'] ?>"><?= e($subject['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please select a subject.</div>
                        </div>

                        <div class="mb-3">
                            <label for="bookMode" class="form-label fw-semibold">4. Session Mode</label>
                            <select id="bookMode" class="form-select" required>
                                <?php if ($tutor['teaching_mode'] === 'online' || $tutor['teaching_mode'] === 'both'): ?>
                                    <option value="online">Online</option>
                                <?php endif; ?>
                                <?php if ($tutor['teaching_mode'] === 'in_person' || $tutor['teaching_mode'] === 'both'): ?>
                                    <option value="in_person">In-Person</option>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="bookNotes" class="form-label fw-semibold">Notes (optional)</label>
                            <textarea id="bookNotes" class="form-control" rows="2" maxlength="500" placeholder="Topics you'd like to cover..."></textarea>
                        </div>

                        <div id="selectedSlotSummary" class="alert alert-light border small d-none mb-3"></div>

                        <button type="submit" id="bookSubmitBtn" class="btn btn-primary w-100" disabled>
                            Confirm Booking Request
                        </button>
                    </form>
                <?php elseif (!$currentUser): ?>
                    <div class="alert alert-info small mb-0">
                        <a href="<?= e(url('login')) ?>" class="fw-semibold">Log in</a> or
                        <a href="<?= e(url('register')) ?>" class="fw-semibold">create a student account</a> to book a slot.
                    </div>
                <?php else: ?>
                    <div class="alert alert-secondary small mb-0">
                        Switch to a student account to book tutoring sessions.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
