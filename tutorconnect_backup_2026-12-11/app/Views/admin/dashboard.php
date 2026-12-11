<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'dashboard';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Platform overview</h1>
                <p class="tc-page-subtitle mb-0">Monitor students, tutors, verifications, bookings, and completed revenue.</p>
            </div>
            <div class="tc-page-actions">
                <button type="button" id="refreshAdminStatsBtn" class="btn btn-outline-primary">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    <span>Refresh stats</span>
                </button>
            </div>
        </header>

        <div id="adminStatsError" class="alert tc-alert tc-alert-danger d-none align-items-center justify-content-between flex-wrap gap-3 mb-4" role="alert">
            <div class="d-flex align-items-start gap-2 flex-grow-1">
                <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body" id="adminStatsErrorMsg">Unable to load admin statistics.</div>
            </div>
            <button type="button" id="retryAdminStatsBtn" class="btn btn-outline-secondary btn-sm flex-shrink-0">Retry</button>
        </div>

        <!-- 2. Stat Cards using .tc-stat (populated via GET /api/admin/stats) -->
        <div class="row g-3 mb-4" id="adminStatsGrid">
            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value" id="statTotalStudents" data-stat-key="total_students">
                        <span class="tc-skeleton tc-skeleton-stat"></span>
                    </div>
                    <div class="tc-stat-label">Total students</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat tc-stat-success h-100">
                    <div class="tc-stat-value" id="statTotalTutors" data-stat-key="total_tutors">
                        <span class="tc-skeleton tc-skeleton-stat"></span>
                    </div>
                    <div class="tc-stat-label">Total tutors</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <a href="<?= e(url('admin/verification')) ?>" class="text-decoration-none d-block h-100">
                    <div class="tc-stat tc-stat-warning h-100">
                        <div class="tc-stat-value" id="statPendingVerifications" data-stat-key="pending_verifications">
                            <span class="tc-skeleton tc-skeleton-stat"></span>
                        </div>
                        <div class="tc-stat-label">Pending verifications</div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value" id="statActiveBookings" data-stat-key="active_bookings">
                        <span class="tc-skeleton tc-skeleton-stat"></span>
                    </div>
                    <div class="tc-stat-label">Active bookings</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat tc-stat-success h-100">
                    <div class="tc-stat-value" id="statCompletedBookings" data-stat-key="completed_bookings">
                        <span class="tc-skeleton tc-skeleton-stat"></span>
                    </div>
                    <div class="tc-stat-label">Completed bookings</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat tc-stat-coral h-100">
                    <div class="tc-stat-value" id="statTotalRevenue" data-stat-key="total_revenue">
                        <span class="tc-skeleton tc-skeleton-stat tc-skeleton-stat-wide"></span>
                    </div>
                    <div class="tc-stat-label">Completed revenue</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <a href="<?= e(url('admin/courses')) ?>" class="text-decoration-none d-block h-100">
                    <div class="tc-stat tc-stat-warning h-100">
                        <div class="tc-stat-value" id="statPendingCourses" data-stat-key="pending_courses">
                            <span class="tc-skeleton tc-skeleton-stat"></span>
                        </div>
                        <div class="tc-stat-label">Pending courses</div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4">
                <a href="<?= e(url('admin/courses')) ?>" class="text-decoration-none d-block h-100">
                    <div class="tc-stat tc-stat-success h-100">
                        <div class="tc-stat-value" id="statCourseRevenue" data-stat-key="total_course_revenue">
                            <span class="tc-skeleton tc-skeleton-stat tc-skeleton-stat-wide"></span>
                        </div>
                        <div class="tc-stat-label">Course revenue</div>
                        <div class="small text-body-secondary mt-1" id="statCourseEnrollments">&mdash; enrollments</div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat tc-stat-coral h-100">
                    <div class="tc-stat-value" id="statSubRevenue" data-stat-key="total_subscription_revenue">
                        <span class="tc-skeleton tc-skeleton-stat tc-skeleton-stat-wide"></span>
                    </div>
                    <div class="tc-stat-label">Subscription revenue</div>
                </div>
            </div>

            <div class="col-6 col-md-4">
                <div class="tc-stat h-100">
                    <div class="tc-stat-value" id="statActiveSubs" data-stat-key="active_subscriptions">
                        <span class="tc-skeleton tc-skeleton-stat"></span>
                    </div>
                    <div class="tc-stat-label">Active subscriptions</div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-4 mb-4">
            <div class="col-12 col-xl-7">
                <div class="card h-100">
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <h2 class="tc-section-serif h5 mb-1">Bookings per day</h2>
                            <p class="small text-muted mb-0">Last 14 days (UTC)</p>
                        </div>

                        <div id="dailyChartSkeleton" class="py-3" aria-hidden="true">
                            <span class="tc-skeleton w-100 d-block mb-2" style="height: 210px; border-radius: 14px;"></span>
                            <span class="tc-skeleton tc-skeleton-line tc-skeleton-sm w-50"></span>
                        </div>
                        <div id="dailyChartWrap" class="tc-chart-container d-none">
                            <canvas id="bookingsPerDayChart" role="img" aria-label="Bar chart of bookings per day for the last 14 days"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="card h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="mb-3">
                            <h2 class="tc-section-serif h5 mb-1">Bookings by status</h2>
                            <p class="small text-muted mb-0">Distribution across all bookings</p>
                        </div>

                        <div id="statusChartSkeleton" class="text-center py-4 my-auto" aria-hidden="true">
                            <span class="tc-skeleton rounded-circle d-inline-block mb-3" style="width: 156px; height: 156px;"></span>
                            <span class="tc-skeleton tc-skeleton-line tc-skeleton-sm w-75 d-block mx-auto"></span>
                        </div>
                        <div id="statusChartEmpty" class="tc-review-empty text-center py-5 px-3 my-auto d-none">
                            <div class="tc-state-icon mx-auto mb-2">
                                <i class="bi bi-pie-chart" aria-hidden="true"></i>
                            </div>
                            <p class="small text-muted mb-0">No bookings recorded yet.</p>
                        </div>
                        <div id="statusChartWrap" class="tc-chart-container my-auto d-none">
                            <canvas id="bookingsByStatusChart" role="img" aria-label="Doughnut chart of bookings by status"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <h2 class="tc-section-serif h5 mb-1">New monthly subscriptions per day</h2>
                            <p class="small text-muted mb-0">Last 14 days (UTC)</p>
                        </div>
                        <div id="subsChartSkeleton" class="py-3" aria-hidden="true">
                            <span class="tc-skeleton w-100 d-block mb-2" style="height: 200px; border-radius: 14px;"></span>
                        </div>
                        <div id="subsChartWrap" class="tc-chart-container d-none" style="height: 220px;">
                            <canvas id="subsPerDayChart" role="img" aria-label="Bar chart of new monthly subscriptions per day for the last 14 days"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Navigation Cards -->
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <div class="card tc-card-hover h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true"><i class="bi bi-patch-check"></i></span>
                        <h2 class="tc-benefit-title mb-1">Verify tutors</h2>
                        <p class="small text-muted mb-3 flex-grow-1">Review tutor profiles and approve or reject applications.</p>
                        <a href="<?= e(url('admin/tutors')) ?>" class="btn btn-outline-primary btn-sm align-self-start stretched-link">Review tutors</a>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card tc-card-hover h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true"><i class="bi bi-people"></i></span>
                        <h2 class="tc-benefit-title mb-1">Manage users</h2>
                        <p class="small text-muted mb-3 flex-grow-1">Search accounts and suspend or reactivate users.</p>
                        <a href="<?= e(url('admin/users')) ?>" class="btn btn-outline-primary btn-sm align-self-start stretched-link">Open users</a>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card tc-card-hover h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <span class="tc-icon-square tc-icon-square-sm mb-3" aria-hidden="true"><i class="bi bi-book"></i></span>
                        <h2 class="tc-benefit-title mb-1">Manage subjects</h2>
                        <p class="small text-muted mb-3 flex-grow-1">Add, rename, toggle, or remove platform subjects.</p>
                        <a href="<?= e(url('admin/subjects')) ?>" class="btn btn-outline-primary btn-sm align-self-start stretched-link">Open subjects</a>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <h2 class="tc-section-serif h5 mb-1">New monthly subscriptions per day</h2>
                            <p class="small text-muted mb-0">Last 14 days (UTC)</p>
                        </div>
                        <div id="subsChartSkeleton" class="py-3" aria-hidden="true">
                            <span class="tc-skeleton w-100 d-block mb-2" style="height: 200px; border-radius: 14px;"></span>
                        </div>
                        <div id="subsChartWrap" class="tc-chart-container d-none" style="height: 220px;">
                            <canvas id="subsPerDayChart" role="img" aria-label="Bar chart of new monthly subscriptions per day for the last 14 days"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(asset('js/admin-dashboard.js')) ?>"></script>
