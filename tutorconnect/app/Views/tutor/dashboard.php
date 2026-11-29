<?php
/** @var array $user */
/** @var array<int, array<string, mixed>> $bookings */
$bookings = $bookings ?? [];
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <span class="badge bg-success-subtle text-success mb-2">Tutor Account</span>
        <h1 class="h3 fw-bold mb-1">Welcome, <?= e($user['name']) ?></h1>
        <p class="text-body-secondary small mb-0">Manage your tutor profile, open availability slots, and student booking requests.</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-person-badge me-2 text-primary"></i>Tutor Profile</h2>
                <p class="small text-body-secondary mb-3">Manage your bio, hourly rate, mode, education, and subjects taught.</p>
                <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-outline-primary btn-sm">Edit Tutor Profile</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-clock-history me-2 text-primary"></i>Availability Slots</h2>
                <p class="small text-body-secondary mb-3">Publish open time slots for students to book.</p>
                <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-primary btn-sm">Manage Availability</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-inbox me-2 text-primary"></i>Booking Requests</h2>
                <p class="small text-body-secondary mb-0">View incoming requests and join confirmed online sessions below.</p>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent py-3">
        <h2 class="h5 mb-0">My Bookings</h2>
    </div>
    <div class="card-body">
        <?php if (empty($bookings)): ?>
            <p class="text-body-secondary mb-0">No student bookings yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Date &amp; Time (UTC)</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Meeting Link</th>
                        </tr>
                    </thead>
                    <tbody>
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
                            <tr>
                                <td class="fw-medium"><?= e((string) ($booking['student_name'] ?? 'Student')) ?></td>
                                <td class="small">
                                    <?= e(date('D, M j, Y', $startTs)) ?> ·
                                    <?= e(date('H:i', $startTs)) ?>–<?= e(date('H:i', $endTs)) ?>
                                </td>
                                <td class="small">&#2547;<?= e(number_format((float) ($booking['price'] ?? 0), 2)) ?></td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> text-capitalize"><?= e($status) ?></span>
                                </td>
                                <td>
                                    <?php if ($isConfirmedWithLink): ?>
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <a href="<?= e((string) $booking['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
                                                <i class="bi bi-camera-video me-1"></i>Join
                                            </a>
                                            <a href="<?= e((string) $booking['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="small text-break">
                                                <?= e((string) $booking['meeting_link']) ?>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="small text-body-secondary">—</span>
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
