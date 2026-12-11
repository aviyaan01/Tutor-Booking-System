/**
 * Admin Dashboard: loads platform statistics from GET /api/admin/stats
 * with Paper & Ink skeleton loading states and theme-aware Chart.js charts
 * reading colors from CSS variables (palette-only, rounded bars, soft grid lines).
 */

(function () {
    'use strict';

    const grid = document.getElementById('adminStatsGrid');
    if (!grid) return;

    const refreshBtn = document.getElementById('refreshAdminStatsBtn');
    const retryBtn = document.getElementById('retryAdminStatsBtn');
    const errorBox = document.getElementById('adminStatsError');
    const errorMsgEl = document.getElementById('adminStatsErrorMsg');
    const sidebarPendingBadge = document.getElementById('sidebarPendingBadge');
    const sidebarPendingCoursesBadge = document.getElementById('sidebarPendingCoursesBadge');
    const sidebarPendingSubjectsBadge = document.getElementById('sidebarPendingSubjectsBadge');

    const dailyCanvas = document.getElementById('bookingsPerDayChart');
    const dailySkeleton = document.getElementById('dailyChartSkeleton');
    const dailyWrap = document.getElementById('dailyChartWrap');

    const statusCanvas = document.getElementById('bookingsByStatusChart');
    const statusSkeleton = document.getElementById('statusChartSkeleton');
    const statusEmpty = document.getElementById('statusChartEmpty');
    const statusWrap = document.getElementById('statusChartWrap');

    const subsCanvas = document.getElementById('subsPerDayChart');
    const subsSkeleton = document.getElementById('subsChartSkeleton');
    const subsWrap = document.getElementById('subsChartWrap');

    const statElements = {
        total_students: document.getElementById('statTotalStudents'),
        total_tutors: document.getElementById('statTotalTutors'),
        pending_verifications: document.getElementById('statPendingVerifications'),
        active_bookings: document.getElementById('statActiveBookings'),
        completed_bookings: document.getElementById('statCompletedBookings'),
        total_revenue: document.getElementById('statTotalRevenue'),
        pending_courses: document.getElementById('statPendingCourses'),
        total_course_revenue: document.getElementById('statCourseRevenue'),
        total_subscription_revenue: document.getElementById('statSubRevenue'),
        active_subscriptions: document.getElementById('statActiveSubs'),
    };
    const statCourseEnrollmentsEl = document.getElementById('statCourseEnrollments');

    let isLoading = false;
    let dailyChart = null;
    let statusChart = null;
    let subsChart = null;
    let lastStatsData = null;

    function getBaseUrl() {
        const meta = document.querySelector('meta[name="base-url"]');
        return (meta?.getAttribute('content') || '').replace(/\/+$/, '');
    }

    function buildUrl(path) {
        const clean = String(path).replace(/^\/+/, '');
        const base = getBaseUrl();
        return base ? `${base}/${clean}` : `/${clean}`;
    }

    function isDarkMode() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark';
    }

    function cssVar(name, fallback) {
        const val = window.getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return val || fallback;
    }

    /**
     * Read chart colors directly from active CSS variables so light & dark modes stay crisp.
     * Palette: teal #1F7A7A, coral #C75B3C, amber #C98A1B, ink #12343B, sand-gray #CFC6B4.
     */
    function getChartPalette() {
        const dark = isDarkMode();
        const textColor = cssVar('--tc-text', dark ? '#E8F1EF' : '#12343B');
        const mutedColor = cssVar('--tc-muted', dark ? '#8FB0AD' : '#5F7173');
        const surfaceColor = cssVar('--tc-surface', dark ? '#132B2E' : '#FFFFFF');
        const borderColor = cssVar('--tc-border', dark ? '#24474A' : '#E7DFD1');
        const teal = cssVar('--tc-primary', dark ? '#5CC2B5' : '#1F7A7A');
        const coral = cssVar('--tc-accent', dark ? '#FF9A76' : '#C75B3C');
        const amber = cssVar('--tc-star', dark ? '#E6AD45' : '#C98A1B');

        return {
            textColor,
            mutedColor,
            surfaceColor,
            gridColor: dark ? 'rgba(143, 176, 173, 0.14)' : 'rgba(18, 52, 59, 0.08)',
            barColor: teal,
            barHoverColor: cssVar('--tc-primary-hover', dark ? '#74CFC3' : '#155E5E'),
            tooltipBg: dark ? '#0C1D20' : '#12343B',
            tooltipTitle: '#FFFFFF',
            tooltipBody: '#E8F1EF',
            tooltipBorder: borderColor,
            statusColors: {
                confirmed: { label: 'Confirmed', color: teal },
                pending: { label: 'Pending', color: amber },
                completed: { label: 'Completed', color: dark ? '#9FE6DB' : '#12343B' },
                rejected: { label: 'Rejected', color: coral },
                cancelled: { label: 'Cancelled', color: dark ? '#7F9B98' : '#CFC6B4' },
            },
        };
    }

    function showPlaceholders() {
        Object.entries(statElements).forEach(([key, el]) => {
            if (!el) return;
            const span = document.createElement('span');
            span.className = key === 'total_revenue'
                ? 'tc-skeleton tc-skeleton-stat tc-skeleton-stat-wide'
                : 'tc-skeleton tc-skeleton-stat';
            el.replaceChildren(span);
        });

        if (dailySkeleton) dailySkeleton.classList.remove('d-none');
        if (dailyWrap) dailyWrap.classList.add('d-none');

        if (statusSkeleton) statusSkeleton.classList.remove('d-none');
        if (statusWrap) statusWrap.classList.add('d-none');
        if (statusEmpty) statusEmpty.classList.add('d-none');

        if (subsSkeleton) subsSkeleton.classList.remove('d-none');
        if (subsWrap) subsWrap.classList.add('d-none');
    }

    function formatInteger(val) {
        const num = Number(val || 0);
        return Number.isFinite(num) ? num.toLocaleString('en-US') : '0';
    }

    function formatCurrency(val) {
        if (window.formatMoney) return window.formatMoney(val);
        const num = Number(val || 0);
        if (!Number.isFinite(num)) return '৳0';
        const rounded = Math.round(num * 100) / 100;
        const formatted = Number.isInteger(rounded)
            ? rounded.toLocaleString('en-US', { maximumFractionDigits: 0 })
            : rounded.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return `৳${formatted}`;
    }

    function formatShortDay(dateStr) {
        const d = new Date(`${dateStr}T00:00:00Z`);
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    function renderDailyChart(bookingsPerDay) {
        if (!dailyCanvas || typeof window.Chart !== 'function') return;

        if (dailyChart) {
            dailyChart.destroy();
            dailyChart = null;
        }

        const series = Array.isArray(bookingsPerDay) ? bookingsPerDay : [];
        const labels = series.map((item) => formatShortDay(item.date));
        const values = series.map((item) => Number(item.count || 0));
        const palette = getChartPalette();

        if (dailySkeleton) dailySkeleton.classList.add('d-none');
        if (dailyWrap) dailyWrap.classList.remove('d-none');

        dailyChart = new window.Chart(dailyCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Bookings',
                        data: values,
                        backgroundColor: palette.barColor,
                        hoverBackgroundColor: palette.barHoverColor,
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 28,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: palette.tooltipBg,
                        titleColor: palette.tooltipTitle,
                        bodyColor: palette.tooltipBody,
                        borderColor: palette.tooltipBorder,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                    },
                },
                scales: {
                    x: {
                        ticks: { color: palette.mutedColor, maxRotation: 40, autoSkip: true },
                        grid: { display: false },
                        border: { display: false },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { color: palette.mutedColor, precision: 0, stepSize: 1 },
                        grid: { color: palette.gridColor },
                        border: { display: false },
                    },
                },
            },
        });
    }

    function renderStatusChart(bookingsByStatus) {
        if (!statusCanvas || typeof window.Chart !== 'function') return;

        if (statusChart) {
            statusChart.destroy();
            statusChart = null;
        }

        const rows = Array.isArray(bookingsByStatus) ? bookingsByStatus : [];
        const totalAll = rows.reduce((sum, r) => sum + Number(r.count ?? r.total ?? 0), 0);

        if (statusSkeleton) statusSkeleton.classList.add('d-none');

        if (totalAll === 0) {
            if (statusWrap) statusWrap.classList.add('d-none');
            if (statusEmpty) statusEmpty.classList.remove('d-none');
            return;
        }

        if (statusEmpty) statusEmpty.classList.add('d-none');
        if (statusWrap) statusWrap.classList.remove('d-none');

        const palette = getChartPalette();
        const labels = [];
        const values = [];
        const colors = [];

        rows.forEach((r) => {
            const key = String(r.status || '').toLowerCase();
            const meta = palette.statusColors[key] || { label: key || 'Other', color: '#CFC6B4' };
            labels.push(meta.label);
            values.push(Number(r.count ?? r.total ?? 0));
            colors.push(meta.color);
        });

        statusChart = new window.Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels,
                datasets: [
                    {
                        data: values,
                        backgroundColor: colors,
                        borderColor: palette.surfaceColor,
                        borderWidth: 3,
                        hoverOffset: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: palette.textColor,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 14,
                            font: { size: 12 },
                        },
                    },
                    tooltip: {
                        backgroundColor: palette.tooltipBg,
                        titleColor: palette.tooltipTitle,
                        bodyColor: palette.tooltipBody,
                        borderColor: palette.tooltipBorder,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                    },
                },
            },
        });
    }

    function renderStats(data) {
        lastStatsData = data;

        Object.entries(statElements).forEach(([key, el]) => {
            if (!el) return;
            el.textContent = (key === 'total_revenue' || key === 'total_course_revenue' || key === 'total_subscription_revenue')
                ? formatCurrency(data[key])
                : formatInteger(data[key]);
        });

        if (statCourseEnrollmentsEl) {
            const enr = Number(data.total_course_enrollments || 0);
            statCourseEnrollmentsEl.textContent = `${formatInteger(enr)} ${enr === 1 ? 'enrollment' : 'enrollments'}`;
        }

        if (sidebarPendingBadge) {
            const pending = Number(data.pending_verifications || 0);
            if (pending > 0) {
                sidebarPendingBadge.textContent = String(pending);
                sidebarPendingBadge.classList.remove('d-none');
            } else {
                sidebarPendingBadge.textContent = '0';
                sidebarPendingBadge.classList.add('d-none');
            }
        }

        if (sidebarPendingCoursesBadge) {
            const pendingCourses = Number(data.pending_courses || 0);
            if (pendingCourses > 0) {
                sidebarPendingCoursesBadge.textContent = String(pendingCourses);
                sidebarPendingCoursesBadge.classList.remove('d-none');
            } else {
                sidebarPendingCoursesBadge.textContent = '0';
                sidebarPendingCoursesBadge.classList.add('d-none');
            }
        }

        if (sidebarPendingSubjectsBadge && data.pending_subjects !== undefined) {
            const pendingSubjects = Number(data.pending_subjects || 0);
            if (pendingSubjects > 0) {
                sidebarPendingSubjectsBadge.textContent = String(pendingSubjects);
                sidebarPendingSubjectsBadge.classList.remove('d-none');
            } else {
                sidebarPendingSubjectsBadge.textContent = '0';
                sidebarPendingSubjectsBadge.classList.add('d-none');
            }
        }

        renderDailyChart(data.bookings_per_day);
        renderStatusChart(data.bookings_by_status);
        renderSubsChart(data.new_subscriptions_per_day);
    }

    function renderSubsChart(subsPerDay) {
        if (!subsCanvas || typeof window.Chart !== 'function') return;
        if (subsChart) {
            subsChart.destroy();
            subsChart = null;
        }
        const series = Array.isArray(subsPerDay) ? subsPerDay : [];
        const labels = series.map((item) => formatShortDay(item.date));
        const values = series.map((item) => Number(item.count || 0));
        const palette = getChartPalette();

        if (subsSkeleton) subsSkeleton.classList.add('d-none');
        if (subsWrap) subsWrap.classList.remove('d-none');

        subsChart = new window.Chart(subsCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'New subscriptions',
                    data: values,
                    backgroundColor: palette.barColor,
                    hoverBackgroundColor: palette.barHoverColor,
                    borderRadius: 6,
                    maxBarThickness: 28,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: palette.tooltipBg,
                        titleColor: palette.tooltipTitle,
                        bodyColor: palette.tooltipBody,
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: palette.mutedColor, font: { size: 11 } },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: palette.gridColor },
                        ticks: { color: palette.mutedColor, stepSize: 1, precision: 0, font: { size: 11 } },
                    },
                },
            },
        });
    }

    function renderFallbackDashes() {
        Object.values(statElements).forEach((el) => {
            if (!el) return;
            el.textContent = '\u2014';
        });
        if (dailySkeleton) dailySkeleton.classList.add('d-none');
        if (statusSkeleton) statusSkeleton.classList.add('d-none');
    }

    async function loadAdminStats() {
        if (isLoading) return;
        isLoading = true;

        if (refreshBtn) refreshBtn.disabled = true;
        if (errorBox) errorBox.classList.add('d-none');
        showPlaceholders();

        try {
            const response = await fetch(buildUrl('api/admin/stats'), {
                method: 'GET',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Unable to load admin statistics.');
            }

            renderStats(payload.data);
        } catch (err) {
            renderFallbackDashes();
            if (errorMsgEl) {
                errorMsgEl.textContent = (err && err.message) ? err.message : 'Unable to load admin statistics.';
            }
            if (errorBox) {
                errorBox.classList.remove('d-none');
            }
        } finally {
            isLoading = false;
            if (refreshBtn) refreshBtn.disabled = false;
        }
    }

    // Re-render charts with updated CSS variable colors whenever light/dark theme toggles.
    if (typeof window.MutationObserver === 'function') {
        const themeObserver = new window.MutationObserver((mutations) => {
            if (!lastStatsData) return;
            const changed = mutations.some((m) => m.attributeName === 'data-bs-theme');
            if (changed) {
                renderDailyChart(lastStatsData.bookings_per_day);
                renderStatusChart(lastStatsData.bookings_by_status);
                renderSubsChart(lastStatsData.new_subscriptions_per_day);
            }
        });
        themeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-bs-theme'],
        });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', loadAdminStats);
    }
    if (retryBtn) {
        retryBtn.addEventListener('click', loadAdminStats);
    }

    loadAdminStats();

    // Live sync: refresh stats when returning to tab or every 15s while visible
    const syncStats = () => {
        if (document.visibilityState !== 'visible') return;
        loadAdminStats();
    };
    setInterval(syncStats, 15000);
    document.addEventListener('visibilitychange', syncStats);
    window.addEventListener('focus', syncStats);
})();
