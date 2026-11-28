<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <span class="badge bg-dark mb-2">Administrator</span>
        <h1 class="h3 fw-bold mb-1">Welcome, <?= e($user['name']) ?></h1>
        <p class="text-muted small mb-0">This is your Admin Dashboard placeholder. Tutor verification, user/subject management, and platform charts will appear here.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-patch-check me-2 text-success"></i>Verify Tutors</h2>
                <p class="small text-muted mb-0">Approve or revoke tutor profiles before they appear in public search.</p>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-people me-2 text-primary"></i>Users &amp; Subjects</h2>
                <p class="small text-muted mb-0">Manage active/suspended user accounts and platform subjects.</p>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-2"><i class="bi bi-bar-chart me-2 text-info"></i>Analytics</h2>
                <p class="small text-muted mb-0">Inspect booking trends and platform statistics via Chart.js.</p>
            </div>
        </div>
    </div>
</div>
