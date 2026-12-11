/**
 * Dark-mode-aware Chart.js 14-day bar chart for tutor monthly subscription revenue (/tutor/dashboard).
 */
(function () {
    'use strict';

    const card = document.getElementById('tutorMonthlyEarningsCard');
    const canvas = document.getElementById('tutorRevenueChart');
    if (!card || !canvas || typeof window.Chart !== 'function') return;

    let series = [];
    try {
        series = JSON.parse(card.dataset.revenueSeries || '[]');
    } catch (_) {
        series = [];
    }
    if (!Array.isArray(series)) series = [];

    let chartInstance = null;

    function isDark() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark';
    }

    function cssVar(name, fallback) {
        const val = window.getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return val || fallback;
    }

    function formatShortDay(dateStr) {
        const d = new Date(`${dateStr}T00:00:00Z`);
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    function renderChart() {
        if (chartInstance) {
            chartInstance.destroy();
            chartInstance = null;
        }

        const dark = isDark();
        const teal = cssVar('--tc-primary', dark ? '#5CC2B5' : '#1F7A7A');
        const muted = cssVar('--tc-muted', dark ? '#8FB0AD' : '#5F7173');
        const gridColor = dark ? 'rgba(143, 176, 173, 0.14)' : 'rgba(18, 52, 59, 0.08)';
        const tooltipBg = dark ? '#0C1D20' : '#12343B';

        const labels = series.map((item) => formatShortDay(item.date));
        const netValues = series.map((item) => Number(item.net || 0));

        chartInstance = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Net revenue (৳)',
                        data: netValues,
                        backgroundColor: teal,
                        borderRadius: 6,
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
                        backgroundColor: tooltipBg,
                        titleColor: '#FFFFFF',
                        bodyColor: '#E8F1EF',
                        callbacks: {
                            label(ctx) {
                                const val = Number(ctx.parsed.y || 0);
                                return `Net: ৳${val.toLocaleString('en-US')}`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: muted, font: { size: 11 } },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: gridColor },
                        ticks: {
                            color: muted,
                            font: { size: 11 },
                            callback(v) {
                                return `৳${Number(v).toLocaleString('en-US')}`;
                            },
                        },
                    },
                },
            },
        });
    }

    renderChart();

    if (typeof window.MutationObserver === 'function') {
        const observer = new window.MutationObserver((mutations) => {
            if (mutations.some((m) => m.attributeName === 'data-bs-theme')) {
                renderChart();
            }
        });
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-bs-theme'],
        });
    }
})();
