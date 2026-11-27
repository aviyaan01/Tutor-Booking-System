<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Tutor Dashboard</h1>
        <p class="text-muted small mb-0">Manage your profile, weekly recurring availability, and booking requests.</p>
    </div>
    <div>
        <?php if ((int) $profile['is_verified'] === 1): ?>
            <span class="badge bg-success fs-6"><i class="bi bi-patch-check-fill me-1"></i>Verified Tutor</span>
        <?php else: ?>
            <span class="badge bg-warning text-dark fs-6"><i class="bi bi-hourglass-split me-1"></i>Pending Admin Verification</span>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Profile Form -->
    <div class="col-12 col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold">Profile &amp; Subjects</div>
            <div class="card-body">
                <form id="tutorProfileForm" class="needs-validation" enctype="multipart/form-data" novalidate>
                    <div class="mb-3">
                        <label for="profName" class="form-label fw-semibold">Full Name</label>
                        <input type="text" class="form-control" id="profName" name="name" value="<?= e($profile['name']) ?>" required minlength="2" maxlength="100">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="profRate" class="form-label fw-semibold">Hourly Rate ($)</label>
                            <input type="number" class="form-control" id="profRate" name="hourly_rate" value="<?= e((string) $profile['hourly_rate']) ?>" min="5" max="500" step="0.5" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="profMode" class="form-label fw-semibold">Teaching Mode</label>
                            <select class="form-select" id="profMode" name="teaching_mode" required>
                                <option value="online" <?= $profile['teaching_mode'] === 'online' ? 'selected' : '' ?>>Online Only</option>
                                <option value="in_person" <?= $profile['teaching_mode'] === 'in_person' ? 'selected' : '' ?>>In-Person Only</option>
                                <option value="both" <?= $profile['teaching_mode'] === 'both' ? 'selected' : '' ?>>Both Online &amp; In-Person</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="profLocation" class="form-label fw-semibold">Location (for in-person or timezone)</label>
                        <input type="text" class="form-control" id="profLocation" name="location" value="<?= e((string) $profile['location']) ?>" maxlength="120">
                    </div>

                    <div class="mb-3">
                        <label for="profBio" class="form-label fw-semibold">Bio</label>
                        <textarea class="form-control" id="profBio" name="bio" rows="3" required minlength="10" maxlength="2000"><?= e((string) $profile['bio']) ?></textarea>
                        <div class="invalid-feedback">Please write at least 10 characters about your teaching background.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subjects You Teach</label>
                        <div class="row g-2">
                            <?php foreach ($subjects as $subject): ?>
                                <?php $checked = in_array((int) $subject['id'], $profile['subject_ids'], true); ?>
                                <div class="col-6">
                                    <div class="form-check">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="subject_ids[]"
                                            value="<?= (int) $subject['id'] ?>"
                                            id="subj_<?= (int) $subject['id'] ?>"
                                            <?= $checked ? 'checked' : '' ?>
                                        >
                                        <label class="form-check-label small" for="subj_<?= (int) $subject['id'] ?>">
                                            <?= e($subject['name']) ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="profAvatar" class="form-label fw-semibold">Profile Photo (optional, JPG/PNG/WEBP max 2MB)</label>
                        <input type="file" class="form-control" id="profAvatar" name="avatar" accept="image/jpeg,image/png,image/webp">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Save Profile</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Weekly Availability Manager -->
    <div class="col-12 col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold">Weekly Recurring Availability</div>
            <div class="card-body">
                <form id="availabilityForm" class="row g-2 align-items-end mb-4 needs-validation" novalidate>
                    <div class="col-12 col-sm-4">
                        <label for="availDay" class="form-label small fw-semibold">Day</label>
                        <select id="availDay" class="form-select" required>
                            <?php for ($d = 1; $d <= 7; $d++): ?>
                                <option value="<?= $d ?>"><?= e(day_name($d)) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label for="availStart" class="form-label small fw-semibold">Start</label>
                        <input type="time" id="availStart" class="form-control" value="09:00" required>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label for="availEnd" class="form-label small fw-semibold">End</label>
                        <input type="time" id="availEnd" class="form-control" value="12:00" required>
                    </div>
                    <div class="col-12 col-sm-2">
                        <button type="submit" class="btn btn-primary w-100">Add</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" id="availabilityTable">
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Time Window</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($availability)): ?>
                                <tr><td colspan="4" class="text-muted small">No availability windows added yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($availability as $window): ?>
                                    <tr data-avail-id="<?= (int) $window['id'] ?>">
                                        <td class="fw-semibold"><?= e(day_name((int) $window['day_of_week'])) ?></td>
                                        <td><?= e(date('g:i A', strtotime($window['start_time']))) ?> - <?= e(date('g:i A', strtotime($window['end_time']))) ?></td>
                                        <td>
                                            <span class="badge <?= (int) $window['is_active'] === 1 ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= (int) $window['is_active'] === 1 ? 'Active' : 'Paused' ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm js-toggle-avail"
                                                data-id="<?= (int) $window['id'] ?>"
                                                data-next-active="<?= (int) $window['is_active'] === 1 ? '0' : '1' ?>"
                                            >
                                                <?= (int) $window['is_active'] === 1 ? 'Pause' : 'Enable' ?>
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm js-delete-avail"
                                                data-id="<?= (int) $window['id'] ?>"
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Incoming Bookings -->
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-bold">Booking Requests &amp; Sessions</div>
            <div class="card-body">
                <?php if (empty($bookings)): ?>
                    <p class="text-muted small mb-0">No booking requests yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Subject</th>
                                    <th>Date &amp; Time</th>
                                    <th>Mode</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <?php
                                        $badgeClass = match ($booking['status']) {
                                            'accepted' => 'bg-success',
                                            'completed' => 'bg-primary',
                                            'rejected', 'cancelled' => 'bg-secondary',
                                            default => 'bg-warning text-dark',
                                        };
                                    ?>
                                    <tr data-tutor-booking-row="<?= (int) $booking['id'] ?>">
                                        <td>
                                            <div class="fw-semibold"><?= e($booking['student_name']) ?></div>
                                            <div class="small text-muted"><?= e($booking['student_email']) ?></div>
                                            <?php if (!empty($booking['notes'])): ?>
                                                <div class="small text-muted fst-italic">"<?= e($booking['notes']) ?>"</div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($booking['subject_name']) ?></td>
                                        <td>
                                            <div><?= e(date('M j, Y', strtotime($booking['booking_date']))) ?></div>
                                            <div class="small text-muted"><?= e(date('g:i A', strtotime($booking['start_time']))) ?> - <?= e(date('g:i A', strtotime($booking['end_time']))) ?></div>
                                        </td>
                                        <td class="text-capitalize"><?= e(str_replace('_', '-', $booking['mode'])) ?></td>
                                        <td><span class="badge <?= $badgeClass ?> text-capitalize booking-status-badge"><?= e($booking['status']) ?></span></td>
                                        <td class="text-end text-nowrap booking-actions-cell">
                                            <?php if ($booking['status'] === 'pending'): ?>
                                                <button type="button" class="btn btn-success btn-sm js-tutor-booking-status" data-id="<?= (int) $booking['id'] ?>" data-status="accepted">Accept</button>
                                                <button type="button" class="btn btn-outline-danger btn-sm js-tutor-booking-status" data-id="<?= (int) $booking['id'] ?>" data-status="rejected">Reject</button>
                                            <?php elseif ($booking['status'] === 'accepted'): ?>
                                                <button type="button" class="btn btn-primary btn-sm js-tutor-booking-status" data-id="<?= (int) $booking['id'] ?>" data-status="completed">Mark Completed</button>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
