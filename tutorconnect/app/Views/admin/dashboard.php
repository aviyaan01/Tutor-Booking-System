<?php
$totalBookings = 0;
foreach ($stats['bookings_by_status'] as $row) {
    $totalBookings += (int) $row['total'];
}
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Admin Panel</h1>
        <p class="text-muted small mb-0">Verify tutors, manage users and subjects, and monitor platform statistics.</p>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="small text-muted">Verified Tutors</div>
                <div class="h3 fw-bold text-success mb-0"><?= (int) $stats['verified_tutors'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="small text-muted">Pending Verification</div>
                <div class="h3 fw-bold text-warning mb-0"><?= (int) $stats['pending_tutors'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="small text-muted">Total Bookings</div>
                <div class="h3 fw-bold text-primary mb-0"><?= $totalBookings ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="small text-muted">Booked Value</div>
                <div class="h3 fw-bold text-dark mb-0">$<?= e(number_format((float) $stats['estimated_revenue'], 2)) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js Charts -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold">Bookings by Status</div>
            <div class="card-body">
                <canvas id="bookingStatusChart" height="220"></canvas>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold">Bookings by Subject</div>
            <div class="card-body">
                <canvas id="bookingsBySubjectChart" height="220"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Tutor Verification -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white fw-bold">Tutor Verification</div>
    <div class="card-body table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Tutor</th>
                    <th>Subjects</th>
                    <th>Rate / Mode</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tutors as $tutor): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($tutor['name']) ?></div>
                            <div class="small text-muted"><?= e($tutor['email']) ?></div>
                        </td>
                        <td class="small"><?= e($tutor['subject_names'] ?: 'None') ?></td>
                        <td class="small">$<?= e(number_format((float) $tutor['hourly_rate'], 2)) ?> / <span class="text-capitalize"><?= e(str_replace('_', '-', $tutor['teaching_mode'])) ?></span></td>
                        <td>
                            <span class="badge <?= (int) $tutor['is_verified'] === 1 ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <?= (int) $tutor['is_verified'] === 1 ? 'Verified' : 'Unverified' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <button
                                type="button"
                                class="btn btn-sm <?= (int) $tutor['is_verified'] === 1 ? 'btn-outline-secondary' : 'btn-success' ?> js-admin-verify-tutor"
                                data-tutor-id="<?= (int) $tutor['user_id'] ?>"
                                data-next-verified="<?= (int) $tutor['is_verified'] === 1 ? '0' : '1' ?>"
                            >
                                <?= (int) $tutor['is_verified'] === 1 ? 'Revoke' : 'Verify Tutor' ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Subject Management -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white fw-bold">Manage Subjects</div>
    <div class="card-body">
        <form id="adminCreateSubjectForm" class="row g-2 mb-4 needs-validation" novalidate>
            <div class="col-12 col-md-4">
                <input type="text" id="newSubjectName" class="form-control" placeholder="New subject name (e.g. Biology)" required minlength="2" maxlength="100">
            </div>
            <div class="col-12 col-md-6">
                <input type="text" id="newSubjectDesc" class="form-control" placeholder="Short description (optional)" maxlength="255">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary w-100">Add Subject</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table align-middle mb-0" id="adminSubjectsTable">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
                        <th>Tutors</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $subject): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($subject['name']) ?></td>
                            <td class="small text-muted"><?= e((string) $subject['description']) ?></td>
                            <td><?= (int) $subject['tutor_count'] ?></td>
                            <td>
                                <span class="badge <?= (int) $subject['is_active'] === 1 ? 'bg-success' : 'bg-secondary' ?>">
                                    <?= (int) $subject['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm js-admin-toggle-subject"
                                    data-id="<?= (int) $subject['id'] ?>"
                                    data-name="<?= e($subject['name']) ?>"
                                    data-desc="<?= e((string) $subject['description']) ?>"
                                    data-next-active="<?= (int) $subject['is_active'] === 1 ? '0' : '1' ?>"
                                >
                                    <?= (int) $subject['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-danger btn-sm js-admin-delete-subject"
                                    data-id="<?= (int) $subject['id'] ?>"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- User Management -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white fw-bold">Manage Users</div>
    <div class="card-body table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($u['name']) ?></td>
                        <td class="small"><?= e($u['email']) ?></td>
                        <td><span class="badge bg-light text-dark border text-capitalize"><?= e($u['role']) ?></span></td>
                        <td>
                            <span class="badge <?= (int) $u['is_active'] === 1 ? 'bg-success' : 'bg-danger' ?>">
                                <?= (int) $u['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                                <button
                                    type="button"
                                    class="btn btn-sm <?= (int) $u['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?> js-admin-toggle-user"
                                    data-user-id="<?= (int) $u['id'] ?>"
                                    data-next-active="<?= (int) $u['is_active'] === 1 ? '0' : '1' ?>"
                                >
                                    <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            <?php else: ?>
                                <span class="small text-muted">Current Admin</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
window.TUTORCONNECT_ADMIN_STATS = <?= json_encode($stats, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
