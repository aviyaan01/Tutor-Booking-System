/**
 * Tutor Course Earnings (/tutor/dashboard):
 * - Loads GET /api/tutor/course-stats
 * - Populates 3 stat cards (Courses, Students enrolled, Gross revenue + Net earnings after platform fee)
 * - Renders a Paper & Ink palette Chart.js bar chart of revenue per day (last 14 days),
 *   reading CSS variables and re-rendering automatically on light/dark theme switch
 * - Renders the per-course sales table with empty state
 */

(function () {
    'use strict';

    const section = document.getElementById('tutorCourseEarningsSection');
    if (!section) return;

    const countEl = document.getElementById('statCourseCount');
    const studentsEl = document.getElementById('statCourseStudents');
    const grossEl = document.getElementById('statCourseGrossRevenue');
    const netEl = document.getElementById('statCourseNetEarnings');

    const chartSkeleton = document.getElementById('courseRevenueChartSkeleton');
    const chartWrap = document.getElementById('courseRevenueChartWrap');
    const chartCanvas = document.getElementById('tutorCourseRevenueChart');

    const tableWrap = document.getElementById('perCourseSalesTableWrap');
    const tbody = document.getElementById('perCourseSalesTbody');
    const emptyBox = document.getElementById('perCourseSalesEmpty');

    let revenueChart = null;
    let lastDailySeries = null;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatCurrency(val) {
        if (window.formatMoney) return window.formatMoney(val);
        const num = Number(val || 0);
        if (!Number.isFinite(num)) return '৳0';
        return `৳${num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    function formatShortDate(isoDate) {
        if (!isoDate) return '';
        const d = new Date(`${isoDate}T00:00:00Z`);
        if (Number.isNaN(d.getTime())) return isoDate;
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    function cssVar(name, fallback) {
        const val = window.getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return val || fallback;
    }

    function getChartPalette() {
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        return {
            teal: cssVar('--tc-primary', dark ? '#5CC2B5' : '#1F7A7A'),
            coral: cssVar('--tc-accent', dark ? '#FF9A76' : '#C75B3C'),
            textColor: cssVar('--tc-text', dark ? '#E8F1EF' : '#12343B'),
            mutedColor: cssVar('--tc-muted', dark ? '#8FB0AD' : '#5F7173'),
            surfaceColor: cssVar('--tc-surface', dark ? '#132B2E' : '#FFFFFF'),
            borderColor: cssVar('--tc-border', dark ? '#24474A' : '#E7DFD1'),
            gridColor: dark ? 'rgba(143, 176, 173, 0.14)' : 'rgba(18, 52, 59, 0.08)',
        };
    }

    function renderBarChart(series) {
        lastDailySeries = series;
        if (!chartCanvas || typeof Chart === 'undefined') {
            chartSkeleton?.classList.add('d-none');
            return;
        }

        const palette = getChartPalette();
        const labels = series.map((d) => formatShortDate(d.date));
        const values = series.map((d) => Number(d.revenue || 0));

        if (revenueChart) {
            revenueChart.destroy();
            revenueChart = null;
        }

        chartSkeleton?.classList.add('d-none');
        chartWrap?.classList.remove('d-none');

        revenueChart = new Chart(chartCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: `Gross revenue (${window.CURRENCY_SYMBOL || '৳'})`,
                        data: values,
                        backgroundColor: palette.teal,
                        hoverBackgroundColor: palette.coral,
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 28,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: palette.surfaceColor,
                        titleColor: palette.textColor,
                        bodyColor: palette.textColor,
                        borderColor: palette.borderColor,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                        callbacks: {
                            label: (ctx) => ` ${formatCurrency(ctx.parsed.y)}`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: palette.mutedColor, maxRotation: 45, minRotation: 0, font: { size: 11 } },
                        border: { color: palette.borderColor },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: palette.gridColor },
                        ticks: {
                            color: palette.mutedColor,
                            font: { size: 11 },
                            callback: (v) => formatCurrency(v),
                        },
                        border: { display: false },
                    },
                },
            },
        });
    }

    function renderTable(perCourse) {
        if (!tbody || !tableWrap || !emptyBox) return;
        if (!Array.isArray(perCourse) || perCourse.length === 0) {
            tableWrap.classList.add('d-none');
            emptyBox.classList.remove('d-none');
            return;
        }

        tableWrap.classList.remove('d-none');
        emptyBox.classList.add('d-none');

        const statusClass = (st) => ({
            published: 'tc-badge-confirmed',
            pending: 'tc-badge-pending',
            rejected: 'tc-badge-cancelled',
            draft: 'tc-badge-neutral',
        }[st] || 'tc-badge-neutral');

        tbody.innerHTML = perCourse.map((row) => `
            <tr>
                <td>
                    <div class="fw-semibold text-truncate" style="max-width: 210px;">${escapeHtml(row.title)}</div>
                    <span class="tc-badge ${statusClass(row.status)} mt-1">${escapeHtml(row.status)}</span>
                </td>
                <td>${Number(row.enrollments || 0)}</td>
                <td>${escapeHtml(formatCurrency(row.gross_revenue))}</td>
                <td class="fw-semibold text-success">${escapeHtml(formatCurrency(row.net_earnings))}</td>
            </tr>`).join('');
    }

    async function loadCourseStats() {
        try {
            const res = await window.apiFetch('/api/tutor/course-stats', {
                method: 'GET',
                suppressErrorToast: true,
            });
            const data = res?.data || {};
            const pct = Number(data.commission_percent ?? 10);

            if (countEl) countEl.textContent = String(data.total_courses ?? 0);
            if (studentsEl) studentsEl.textContent = String(data.total_enrollments ?? 0);
            if (grossEl) grossEl.textContent = formatCurrency(data.total_revenue ?? 0);
            if (netEl) {
                netEl.textContent = `Your earnings (after ${pct}% platform fee): ${formatCurrency(data.net_earnings ?? 0)}`;
            }

            renderBarChart(Array.isArray(data.revenue_per_day) ? data.revenue_per_day : []);
            renderTable(data.per_course || []);
        } catch (_) {
            if (countEl) countEl.textContent = '—';
            if (studentsEl) studentsEl.textContent = '—';
            if (grossEl) grossEl.textContent = '—';
            chartSkeleton?.classList.add('d-none');
        }
    }

    // Re-render chart when light/dark theme changes so axes and grid lines stay legible
    const themeObserver = new MutationObserver(() => {
        if (lastDailySeries) {
            renderBarChart(lastDailySeries);
        }
    });
    themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-bs-theme'],
    });

    loadCourseStats();
})();
