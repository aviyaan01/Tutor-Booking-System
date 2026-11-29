/**
 * Admin Dashboard: loads platform statistics from GET /api/admin/stats
 * with Bootstrap placeholder-glow loading states, responsive dark-mode-aware Chart.js charts
 * (14-day bookings per day line chart + bookings by status doughnut), error handling, and refresh support.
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

    const dailyCanvas = document.getElementById('bookingsPerDayChart');
    const dailySkeleton = document.getElementById('dailyChartSkeleton');
    const dailyWrap = document.getElementById('dailyChartWrap');

    const statusCanvas = document.getElementById('bookingsByStatusChart');
    const statusSkeleton = document.getElementById('statusChartSkeleton');
    const statusEmpty = document.getElementById('statusChartEmpty');
    const statusWrap = document.getElementById('statusChartWrap');

    const statElements = {
        total_students: document.getElementById('statTotalStudents'),
        total_tutors: document.getElementById('statTotalTutors'),
        pending_verifications: document.getElementById('statPendingVerifications'),
        active_bookings: document.getElementById('statActiveBookings'),
        completed_bookings: document.getElementById('statCompletedBookings'),
        total_revenue: document.getElementById('statTotalRevenue'),
    };

    const STATUS_META = {
        pending: { label: 'Pending', color: '#ffc107' },
        confirmed: { label: 'Confirmed', color: '#198754' },
        completed: { label: 'Completed', color: '#0d6efd' },
        rejected: { label: 'Rejected', color: '#dc3545' },
        cancelled: { label: 'Cancelled', color: '#6c757d' },
    };

    let isLoading = false;
    let dailyChart = null;
    let statusChart = null;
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

    function getThemePalette() {
        if (isDarkMode()) {
            return {
                textColor: '#e9ecef',
                mutedColor: '#adb5bd',
                gridColor: 'rgba(255, 255, 255, 0.12)',
                lineColor: '#6ea8fe',
                fillColor: 'rgba(110, 168, 254, 0.18)',
                surfaceBorder: '#212529',
                tooltipBg: '#2b3035',
                tooltipTitle: '#f8f9fa',
                tooltipBody: '#e9ecef',
                tooltipBorder: 'rgba(255, 255, 255, 0.18)',
            };
        }
        return {
            textColor: '#212529',
            mutedColor: '#6c757d',
            gridColor: 'rgba(0, 0, 0, 0.08)',
            lineColor: '#0d6efd',
            fillColor: 'rgba(13, 110, 253, 0.12)',
            surfaceBorder: '#ffffff',
            tooltipBg: '#212529',
            tooltipTitle: '#ffffff',
            tooltipBody: '#f8f9fa',
            tooltipBorder: 'rgba(0, 0, 0, 0.15)',
        };
    }

    function showPlaceholders() {
        Object.entries(statElements).forEach(([key, el]) => {
            if (!el) return;
            el.classList.add('placeholder-glow');
            const span = document.createElement('span');
            span.className = key === 'total_revenue'
                ? 'placeholder col-7 rounded'
                : 'placeholder col-5 rounded';
            el.replaceChildren(span);
        });

        if (dailySkeleton) dailySkeleton.classList.remove('d-none');
        if (dailyWrap) dailyWrap.classList.add('d-none');

        if (statusSkeleton) statusSkeleton.classList.remove('d-none');
        if (statusWrap) statusWrap.classList.add('d-none');
        if (statusEmpty) statusEmpty.classList.add('d-none');
    }

    function formatInteger(val) {
        const num = Number(val || 0);
        return Number.isFinite(num) ? num.toLocaleString('en-US') : '0';
    }

    function formatCurrency(val) {
        const num = Number(val || 0);
        const formatted = Number.isFinite(num)
            ? num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : '0.00';
        return `\u09F3${formatted}`;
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
        const theme = getThemePalette();

        if (dailySkeleton) dailySkeleton.classList.add('d-none');
        if (dailyWrap) dailyWrap.classList.remove('d-none');

        dailyChart = new window.Chart(dailyCanvas, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Bookings',
                        data: values,
                        borderColor: theme.lineColor,
                        backgroundColor: theme.fillColor,
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: theme.lineColor,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: theme.tooltipBg,
                        titleColor: theme.tooltipTitle,
                        bodyColor: theme.tooltipBody,
                        borderColor: theme.tooltipBorder,
                        borderWidth: 1,
                    },
                },
                scales: {
                    x: {
                        ticks: { color: theme.textColor, maxRotation: 45, autoSkip: true },
                        grid: { color: theme.gridColor },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { color: theme.textColor, precision: 0, stepSize: 1 },
                        grid: { color: theme.gridColor },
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

        const labels = [];
        const values = [];
        const colors = [];

        rows.forEach((r) => {
            const key = String(r.status || '').toLowerCase();
            const meta = STATUS_META[key] || { label: key || 'Other', color: '#adb5bd' };
            labels.push(meta.label);
            values.push(Number(r.count ?? r.total ?? 0));
            colors.push(meta.color);
        });

        const theme = getThemePalette();

        statusChart = new window.Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels,
                datasets: [
                    {
                        data: values,
                        backgroundColor: colors,
                        borderColor: theme.surfaceBorder,
                        borderWidth: 2,
                        hoverOffset: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: theme.textColor,
                            usePointStyle: true,
                            padding: 14,
                        },
                    },
                    tooltip: {
                        backgroundColor: theme.tooltipBg,
                        titleColor: theme.tooltipTitle,
                        bodyColor: theme.tooltipBody,
                        borderColor: theme.tooltipBorder,
                        borderWidth: 1,
                    },
                },
            },
        });
    }

    function renderStats(data) {
        lastStatsData = data;

        Object.entries(statElements).forEach(([key, el]) => {
            if (!el) return;
            el.classList.remove('placeholder-glow');
            el.textContent = key === 'total_revenue'
                ? formatCurrency(data[key])
                : formatInteger(data[key]);
        });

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

        renderDailyChart(data.bookings_per_day);
        renderStatusChart(data.bookings_by_status);
    }

    function renderFallbackDashes() {
        Object.values(statElements).forEach((el) => {
            if (!el) return;
            el.classList.remove('placeholder-glow');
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

    // Re-render charts with updated readable colors whenever dark/light theme toggles.
    if (typeof window.MutationObserver === 'function') {
        const themeObserver = new window.MutationObserver((mutations) => {
            if (!lastStatsData) return;
            const changed = mutations.some((m) => m.attributeName === 'data-bs-theme');
            if (changed) {
                renderDailyChart(lastStatsData.bookings_per_day);
                renderStatusChart(lastStatsData.bookings_by_status);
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
})();
