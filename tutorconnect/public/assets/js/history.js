/**
 * Booking History section for Student and Tutor dashboards.
 * Fetches GET /api/bookings/history?status=&page= (10 per page),
 * renders loading skeletons, safe DOM table rows, empty/error states, and Bootstrap pagination.
 */

(function () {
    'use strict';

    const section = document.getElementById('bookingHistorySection');
    const statusSelect = document.getElementById('historyStatusFilter');
    const contentEl = document.getElementById('historyContent');
    const countTextEl = document.getElementById('historyCountText');
    const paginationNav = document.getElementById('historyPaginationNav');
    const paginationList = document.getElementById('historyPaginationList');

    if (!section || !statusSelect || !contentEl || !paginationNav || !paginationList) {
        return;
    }

    const defaultRole = section.getAttribute('data-history-role') || 'student';
    let currentPage = 1;
    let activeAbort = null;

    function buildUrl(path) {
        if (typeof window.buildAppUrl === 'function') {
            return window.buildAppUrl(path);
        }
        const meta = document.querySelector('meta[name="app-base"]');
        const base = meta ? (meta.getAttribute('content') || '').replace(/\/+$/, '') : '';
        return `${base}/${String(path).replace(/^\/+/, '')}`;
    }

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function formatUtcDateRange(startStr, endStr) {
        if (!startStr) return '—';
        const startIso = String(startStr).replace(' ', 'T') + 'Z';
        const endIso = endStr ? String(endStr).replace(' ', 'T') + 'Z' : '';
        const startDate = new Date(startIso);
        if (Number.isNaN(startDate.getTime())) {
            return String(startStr);
        }

        const dateLabel = startDate.toLocaleDateString('en-US', {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const startTime = startDate.toISOString().slice(11, 16);
        let endTime = '';
        if (endIso) {
            const endDate = new Date(endIso);
            if (!Number.isNaN(endDate.getTime())) {
                endTime = endDate.toISOString().slice(11, 16);
            }
        }
        return endTime ? `${dateLabel} \u00B7 ${startTime}\u2013${endTime} UTC` : `${dateLabel} \u00B7 ${startTime} UTC`;
    }

    function statusBadgeClass(status) {
        switch (status) {
            case 'confirmed':
                return 'badge bg-success text-capitalize';
            case 'completed':
                return 'badge bg-primary text-capitalize';
            case 'pending':
                return 'badge bg-warning text-dark text-capitalize';
            case 'rejected':
            case 'cancelled':
            default:
                return 'badge bg-secondary text-capitalize';
        }
    }

    function renderLoading() {
        const wrap = createEl('div', 'table-responsive placeholder-glow');
        wrap.setAttribute('aria-hidden', 'true');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 5; i++) {
            const tr = createEl('tr');
            const widths = ['col-7', 'col-9', 'col-5', 'col-4', 'col-6'];
            widths.forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `placeholder ${w} rounded`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }

        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
        paginationNav.classList.add('d-none');
    }

    function renderEmptyState(status) {
        const box = createEl('div', 'text-center py-4 text-body-secondary');
        const icon = createEl('i', 'bi bi-journal-x fs-1 d-block mb-2 text-body-tertiary');
        icon.setAttribute('aria-hidden', 'true');
        box.appendChild(icon);

        const msg = status
            ? `No ${status} bookings found in your history.`
            : 'No booking history found yet.';
        box.appendChild(createEl('p', 'mb-2 fw-medium', msg));

        if (status) {
            const resetBtn = createEl('button', 'btn btn-outline-primary btn-sm', 'Show All Statuses');
            resetBtn.type = 'button';
            resetBtn.addEventListener('click', () => {
                statusSelect.value = '';
                loadHistory(1);
            });
            box.appendChild(resetBtn);
        }

        contentEl.replaceChildren(box);
        paginationNav.classList.add('d-none');
    }

    function renderErrorState(message) {
        const alert = createEl(
            'div',
            'alert alert-danger d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-0'
        );
        alert.setAttribute('role', 'alert');
        alert.appendChild(createEl('span', '', message || 'Unable to load booking history.'));

        const retryBtn = createEl('button', 'btn btn-outline-danger btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadHistory(currentPage));
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
        paginationNav.classList.add('d-none');
    }

    function renderTable(items, role) {
        const isTutor = role === 'tutor';
        const wrap = createEl('div', 'table-responsive');
        const table = createEl('table', 'table align-middle mb-0');

        const thead = createEl('thead');
        const headRow = createEl('tr');
        [
            isTutor ? 'Student' : 'Tutor',
            'Date & Time (UTC)',
            'Price',
            'Status',
            'Meeting Link',
        ].forEach((label) => {
            headRow.appendChild(createEl('th', '', label));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        const tbody = createEl('tbody');
        items.forEach((b) => {
            const tr = createEl('tr');
            const counterparty = isTutor
                ? (b.student_name || 'Student')
                : (b.tutor_name || 'Tutor');
            tr.appendChild(createEl('td', 'fw-medium', counterparty));
            tr.appendChild(createEl('td', 'small', formatUtcDateRange(b.start_time, b.end_time)));

            const priceNum = Number(b.price || 0).toFixed(2);
            tr.appendChild(createEl('td', 'small fw-medium', `\u09F3${priceNum}`));

            const statusTd = createEl('td');
            const statusStr = String(b.status || 'pending');
            statusTd.appendChild(createEl('span', statusBadgeClass(statusStr), statusStr));
            tr.appendChild(statusTd);

            const linkTd = createEl('td');
            if (statusStr === 'confirmed' && b.meeting_link) {
                const joinLink = createEl('a', 'btn btn-success btn-sm', 'Join');
                joinLink.href = String(b.meeting_link);
                joinLink.target = '_blank';
                joinLink.rel = 'noopener noreferrer';
                linkTd.appendChild(joinLink);
            } else {
                linkTd.appendChild(createEl('span', 'small text-body-secondary', '\u2014'));
            }
            tr.appendChild(linkTd);

            tbody.appendChild(tr);
        });

        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
    }

    function renderPagination(page, totalPages) {
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.replaceChildren();
            return;
        }

        const items = [];
        function makeItem(label, targetPage, disabled, active) {
            const li = createEl('li', `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`);
            if (active) {
                li.setAttribute('aria-current', 'page');
            }
            const btn = createEl('button', 'page-link', label);
            btn.type = 'button';
            btn.disabled = disabled;
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => {
                    loadHistory(targetPage);
                });
            }
            li.appendChild(btn);
            return li;
        }

        items.push(makeItem('Previous', Math.max(1, page - 1), page <= 1, false));

        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makeItem(String(p), p, false, p === page));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) {
                    items.push(makeItem('...', null, true, false));
                }
                items.push(makeItem(String(p), p, false, p === page));
                lastAdded = p;
            }
        }

        items.push(makeItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false));

        paginationList.replaceChildren(...items);
        paginationNav.classList.remove('d-none');
    }

    async function loadHistory(targetPage = 1) {
        currentPage = Math.max(1, targetPage);
        if (activeAbort) {
            activeAbort.abort();
        }
        activeAbort = new AbortController();

        const status = statusSelect.value || '';
        const params = new URLSearchParams();
        params.set('status', status);
        params.set('page', String(currentPage));

        renderLoading();

        try {
            const response = await fetch(buildUrl(`api/bookings/history?${params.toString()}`), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeAbort.signal,
            });

            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Unable to load booking history.');
            }

            const data = payload.data;
            const items = Array.isArray(data.items) ? data.items : [];
            const page = Number(data.page || 1);
            const total = Number(data.total || 0);
            const totalPages = Number(data.total_pages || 1);
            const role = String(data.role || defaultRole);

            if (countTextEl) {
                countTextEl.textContent = total === 0
                    ? '0 bookings found'
                    : `Showing ${items.length} of ${total} ${total === 1 ? 'booking' : 'bookings'}`;
            }

            if (items.length === 0) {
                renderEmptyState(status);
                return;
            }

            renderTable(items, role);
            renderPagination(page, totalPages);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (countTextEl) {
                countTextEl.textContent = 'Failed to load history';
            }
            renderErrorState((err && err.message) ? err.message : 'Unable to load booking history.');
        }
    }

    statusSelect.addEventListener('change', () => {
        loadHistory(1);
    });

    loadHistory(1);
})();
