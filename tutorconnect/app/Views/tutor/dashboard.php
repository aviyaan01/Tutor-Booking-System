<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <span class="badge bg-success-subtle text-success mb-2">Tutor Account</span>
        <h1 class="h3 fw-bold mb-1">Welcome, <?= e($user['name']) ?></h1>
        <p class="text-muted small mb-0">This is your Tutor Dashboard placeholder. Profile editing, availability slots, and booking requests will appear here.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-person-badge me-2 text-primary"></i>Tutor Profile</h2>
                <p class="small text-muted mb-3">Manage your bio, hourly rate, mode, education, and subjects taught.</p>
                <a href="<?= e(url('tutor/profile')) ?>" class="btn btn-outline-primary btn-sm">Edit Tutor Profile</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-clock-history me-2 text-primary"></i>Availability Slots</h2>
                <p class="small text-muted mb-3">Publish open time slots for students to book.</p>
                <a href="<?= e(url('tutor/availability')) ?>" class="btn btn-outline-primary btn-sm">Manage Availability</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-inbox me-2 text-primary"></i>Booking Requests</h2>
                <p class="small text-muted mb-0">Confirm, reject, or mark scheduled tutoring sessions completed.</p>
            </div>
        </div>
    </div>
</div>
