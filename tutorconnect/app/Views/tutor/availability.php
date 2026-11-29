<?php
$errors = $errors ?? [];
$pagination = $pagination ?? ['total' => 0, 'page' => 1, 'total_pages' => 1];
$oldDate = old('date', date('Y-m-d', strtotime('+1 day')));
$oldStart = old('start_time', '09:00');
$oldEnd = old('end_time', '10:00');
?>
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Manage Availability Slots</h1>
        <p class="text-muted small mb-0">Add future open tutoring slots (30 min – 4 hours, UTC). Overlapping slots are prevented automatically.</p>
    </div>
    <a href="<?= e(url('tutor/dashboard')) ?>" class="btn btn-outline-secondary btn-sm align-self-start">Back to Dashboard</a>
</div>

<div class="row g-4">
    <!-- Add Slot Form -->
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent fw-bold">Add Availability Slot</div>
            <div class="card-body">
                <form method="POST" action="<?= e(url('tutor/availability')) ?>" id="tutorAvailabilityForm" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="slotDate" class="form-label fw-semibold">Date (UTC)</label>
                        <input
                            type="date"
                            class="form-control <?= isset($errors['date']) ? 'is-invalid' : '' ?>"
                            id="slotDate"
                            name="date"
                            value="<?= e($oldDate) ?>"
                            min="<?= e(date('Y-m-d')) ?>"
                            required
                        >
                        <div class="invalid-feedback" id="slotDateError"><?= e($errors['date'] ?? '') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="slotStartTime" class="form-label fw-semibold">Start Time (UTC)</label>
                        <input
                            type="time"
                            class="form-control <?= isset($errors['start_time']) ? 'is-invalid' : '' ?>"
                            id="slotStartTime"
                            name="start_time"
                            value="<?= e($oldStart) ?>"
                            required
                        >
                        <div class="invalid-feedback" id="slotStartTimeError"><?= e($errors['start_time'] ?? '') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="slotEndTime" class="form-label fw-semibold">End Time (UTC)</label>
                        <input
                            type="time"
                            class="form-control <?= isset($errors['end_time']) ? 'is-invalid' : '' ?>"
                            id="slotEndTime"
                            name="end_time"
                            value="<?= e($oldEnd) ?>"
                            required
                        >
                        <div class="invalid-feedback" id="slotEndTimeError"><?= e($errors['end_time'] ?? '') ?></div>
                        <div class="form-text">Duration must be between 30 minutes and 4 hours.</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Add Slot</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Upcoming Slots Paginated Table -->
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                <span class="fw-bold">Upcoming Slots</span>
                <span class="badge bg-primary-subtle text-primary" id="slotsTotalBadge" data-total="<?= (int) $pagination['total'] ?>">
                    <?= (int) $pagination['total'] ?> total
                </span>
            </div>
            <div class="card-body">
                <?php if (empty($slots)): ?>
                    <div class="text-center py-4 text-body-secondary">
                        <i class="bi bi-calendar-plus fs-2 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="small mb-0">No upcoming slots scheduled yet. Add your first open slot using the form.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time (UTC)</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="slotsTableBody">
                                <?php foreach ($slots as $slot): ?>
                                    <?php
                                        $startTs = strtotime($slot['start_time']);
                                        $endTs = strtotime($slot['end_time']);
                                        $mins = (int) round(($endTs - $startTs) / 60);
                                        $badgeClass = match ($slot['status']) {
                                            'open' => 'bg-success',
                                            'booked' => 'bg-primary',
                                            default => 'bg-secondary',
                                        };
                                    ?>
                                    <tr data-slot-row="<?= (int) $slot['id'] ?>">
                                        <td class="fw-semibold"><?= e(date('D, M j, Y', $startTs)) ?></td>
                                        <td><?= e(date('H:i', $startTs)) ?> – <?= e(date('H:i', $endTs)) ?></td>
                                        <td class="small text-muted"><?= $mins ?> min</td>
                                        <td class="js-slot-status-cell">
                                            <span class="badge <?= $badgeClass ?> text-capitalize">
                                                <?= e($slot['status']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-nowrap js-slot-actions-cell">
                                            <?php if ($slot['status'] === 'open'): ?>
                                                <button type="button" class="btn btn-outline-warning btn-sm js-slot-action" data-action="block" data-slot-id="<?= (int) $slot['id'] ?>">
                                                    Block
                                                </button>
                                                <button type="button" class="btn btn-outline-danger btn-sm js-slot-action" data-action="delete" data-slot-id="<?= (int) $slot['id'] ?>">
                                                    Delete
                                                </button>
                                            <?php elseif ($slot['status'] === 'blocked'): ?>
                                                <button type="button" class="btn btn-outline-success btn-sm js-slot-action" data-action="unblock" data-slot-id="<?= (int) $slot['id'] ?>">
                                                    Unblock
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted small">Booked</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ((int) $pagination['total_pages'] > 1): ?>
                        <?php
                            $currentPage = (int) $pagination['page'];
                            $totalPages = (int) $pagination['total_pages'];
                        ?>
                        <nav class="mt-3" aria-label="Upcoming slots pagination">
                            <ul class="pagination pagination-sm flex-wrap justify-content-center justify-content-sm-end mb-0">
                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('tutor/availability?page=' . max(1, $currentPage - 1))) ?>">Previous</a>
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

<script src="<?= e(asset('js/tutor.js')) ?>"></script>
