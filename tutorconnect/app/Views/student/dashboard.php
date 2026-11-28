<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <span class="badge bg-primary-subtle text-primary mb-2">Student Account</span>
        <h1 class="h3 fw-bold mb-1">Welcome, <?= e($user['name']) ?></h1>
        <p class="text-muted small mb-0">This is your Student Dashboard placeholder. Search verified tutors and manage upcoming sessions from here.</p>
    </div>
    <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-sm align-self-start">Browse Tutors</a>
</div>

<div class="row g-3">
    <div class="col-12 col-md-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h5 fw-bold mb-2"><i class="bi bi-search me-2 text-primary"></i>Find a Tutor</h2>
                <p class="small text-muted mb-3">Search verified tutors by subject, hourly rate, rating, and teaching mode.</p>
                <a href="<?= e(url('tutors')) ?>" class="btn btn-outline-primary btn-sm">Open Tutor Search</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h5 fw-bold mb-2"><i class="bi bi-calendar-check me-2 text-primary"></i>My Bookings</h2>
                <p class="small text-muted mb-3">View booking requests, confirmed sessions, and completed reviews.</p>
                <a href="<?= e(url('bookings')) ?>" class="btn btn-outline-primary btn-sm">View Bookings</a>
            </div>
        </div>
    </div>
</div>
