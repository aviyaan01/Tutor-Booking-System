<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
?>
<div class="row g-4">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 gap-2">
            <div>
                <span class="badge bg-dark mb-2">Administrator</span>
                <h1 class="h3 fw-bold mb-1">Welcome, <?= e((string) ($user['name'] ?? 'Admin')) ?></h1>
                <p class="text-body-secondary small mb-0">Platform-wide overview of students, tutors, verifications, bookings, and completed revenue.</p>
            </div>
            <button type="button" id="refreshAdminStatsBtn" class="btn btn-outline-primary btn-sm align-self-start align-self-sm-center">
                <i class="bi bi-arrow-clockwise me-1"></i>Refresh Stats
            </button>
        </div>

        <div id="adminStatsError" class="alert alert-danger d-none d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-4" role="alert">
            <span id="adminStatsErrorMsg">Unable to load admin statistics.</span>
            <button type="button" id="retryAdminStatsBtn" class="btn btn-outline-danger btn-sm flex-shrink-0">Retry</button>
        </div>

        <!-- Stat Cards (populated via GET /api/admin/stats with loading placeholders) -->
        <div class="row g-3 mb-4" id="adminStatsGrid">
            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Total Students</span>
                            <span class="badge bg-primary-subtle text-primary rounded-pill"><i class="bi bi-mortarboard"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statTotalStudents" data-stat-key="total_students">
                            <span class="placeholder col-5 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">Registered learners</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Total Tutors</span>
                            <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-person-workspace"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statTotalTutors" data-stat-key="total_tutors">
                            <span class="placeholder col-5 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">Registered instructors</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Pending Verifications</span>
                            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill"><i class="bi bi-patch-exclamation"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statPendingVerifications" data-stat-key="pending_verifications">
                            <span class="placeholder col-5 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">Tutors awaiting approval</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Active Bookings</span>
                            <span class="badge bg-info-subtle text-info-emphasis rounded-pill"><i class="bi bi-calendar-event"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statActiveBookings" data-stat-key="active_bookings">
                            <span class="placeholder col-5 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">Pending &amp; confirmed</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Completed Bookings</span>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill"><i class="bi bi-check2-all"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statCompletedBookings" data-stat-key="completed_bookings">
                            <span class="placeholder col-5 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">Finished sessions</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-body-secondary small fw-medium">Total Revenue</span>
                            <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-cash-stack"></i></span>
                        </div>
                        <div class="h3 fw-bold mb-0 placeholder-glow" id="statTotalRevenue" data-stat-key="total_revenue">
                            <span class="placeholder col-7 rounded"></span>
                        </div>
                        <div class="small text-body-secondary mt-1">From completed bookings</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-8">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-graph-up me-2 text-primary"></i>Bookings per Day (Last 14 Days)</h2>
                    </div>
                    <div class="card-body">
                        <div id="dailyChartSkeleton" class="placeholder-glow py-4" aria-hidden="true">
                            <span class="placeholder col-12 rounded mb-2" style="height: 180px;"></span>
                            <span class="placeholder col-6 rounded"></span>
                        </div>
                        <div id="dailyChartWrap" class="position-relative d-none" style="height: 280px;">
                            <canvas id="bookingsPerDayChart" role="img" aria-label="Line chart of bookings per day for the last 14 days"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-pie-chart me-2 text-success"></i>Bookings by Status</h2>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        <div id="statusChartSkeleton" class="placeholder-glow text-center py-4" aria-hidden="true">
                            <span class="placeholder rounded-circle d-inline-block mb-3" style="width: 160px; height: 160px;"></span>
                            <span class="placeholder col-8 rounded d-block mx-auto"></span>
                        </div>
                        <div id="statusChartEmpty" class="text-center py-5 text-body-secondary small d-none">
                            <i class="bi bi-pie-chart fs-2 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                            No bookings recorded yet.
                        </div>
                        <div id="statusChartWrap" class="position-relative d-none" style="height: 280px;">
                            <canvas id="bookingsByStatusChart" role="img" aria-label="Doughnut chart of bookings by status"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Navigation Cards -->
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-patch-check me-2 text-success"></i>Verify Tutors</h2>
                        <p class="small text-body-secondary mb-3 flex-grow-1">Review and approve tutor profiles before they appear in search.</p>
                        <a href="<?= e(url('admin/tutors')) ?>" class="btn btn-outline-primary btn-sm align-self-start">Go to Tutors</a>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-people me-2 text-primary"></i>Manage Users</h2>
                        <p class="small text-body-secondary mb-3 flex-grow-1">Inspect accounts and manage active or suspended user statuses.</p>
                        <a href="<?= e(url('admin/users')) ?>" class="btn btn-outline-primary btn-sm align-self-start">Go to Users</a>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-book me-2 text-info"></i>Manage Subjects</h2>
                        <p class="small text-body-secondary mb-3 flex-grow-1">Maintain the active catalog of subjects tutors can teach.</p>
                        <a href="<?= e(url('admin/subjects')) ?>" class="btn btn-outline-primary btn-sm align-self-start">Go to Subjects</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(asset('js/admin-dashboard.js')) ?>"></script>
