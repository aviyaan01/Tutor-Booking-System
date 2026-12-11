/**
 * Booking History section for Student and Tutor dashboards.
 * Fetches GET /api/bookings/history?status=&page= (10 per page),
 * renders loading skeletons, desktop table + mobile stacked cards,
 * pill status filters, empty/error states, and rounded pill pagination.
 */

(function () {
    'use strict';

    const section = document.getElementById('bookingHistorySection');
    const statusSelect = document.getElementById('historyStatusFilter');
    const statusPillsWrap = document.getElementById('historyStatusPills');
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
        const meta = document.querySelector('meta[name="base-url"], meta[name="app-base"]');
        const base = meta ? (meta.getAttribute('content') || '').replace(/\/+$/, '') : '';
        return `${base}/${String(path).replace(/^\/+/, '')}`;
    }

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function formatMoney(price) {
        if (window.formatMoney) return window.formatMoney(price);
        const num = Number(price || 0);
        const rounded = Math.round(num * 100) / 100;
        return `৳${Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2)}`;
    }

    function parseUtcDateParts(startStr, endStr) {
        if (!startStr) {
            return { day: '--', month: '---', full: '—', timeRange: '—' };
        }
        const startIso = String(startStr).includes('T')
            ? String(startStr)
            : String(startStr).replace(' ', 'T') + 'Z';
        const endIso = endStr
            ? (String(endStr).includes('T') ? String(endStr) : String(endStr).replace(' ', 'T') + 'Z')
            : '';
        const startDate = new Date(startIso);
        if (Number.isNaN(startDate.getTime())) {
            return { day: '--', month: '---', full: String(startStr), timeRange: String(startStr) };
        }

        const day = String(startDate.getUTCDate()).padStart(2, '0');
        const month = startDate.toLocaleDateString('en-US', { month: 'short', timeZone: 'UTC' }).toUpperCase();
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
        const timeRange = endTime ? `${startTime}\u2013${endTime} UTC` : `${startTime} UTC`;
        return {
            day,
            month,
            full: `${dateLabel} \u00B7 ${timeRange}`,
            timeRange,
        };
    }

    function statusBadgeClass(status) {
        switch (status) {
            case 'confirmed':
                return 'badge tc-badge-confirmed text-capitalize';
            case 'completed':
                return 'badge tc-badge-completed text-capitalize';
            case 'pending':
                return 'badge tc-badge-pending text-capitalize';
            case 'rejected':
                return 'badge tc-badge-rejected text-capitalize';
            case 'cancelled':
            default:
                return 'badge tc-badge-cancelled text-capitalize';
        }
    }

    function syncStatusPills(value) {
        if (!statusPillsWrap) return;
        statusPillsWrap.querySelectorAll('.tc-history-pill').forEach((btn) => {
            const isMatch = (btn.getAttribute('data-status') || '') === value;
            btn.classList.toggle('active', isMatch);
            btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });
    }

    function renderLoading() {
        const container = createEl('div');
        container.setAttribute('aria-hidden', 'true');

        // Desktop table skeleton
        const desktopWrap = createEl('div', 'd-none d-md-block table-responsive');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 4; i++) {
            const tr = createEl('tr');
            ['w-75', 'w-100', 'w-50', 'w-50', 'w-50'].forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `tc-skeleton tc-skeleton-line tc-skeleton-sm ${w}`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }
        table.appendChild(tbody);
        desktopWrap.appendChild(table);
        container.appendChild(desktopWrap);

        // Mobile stacked cards skeleton
        const mobileWrap = createEl('div', 'd-md-none vstack gap-3');
        for (let i = 0; i < 3; i++) {
            const card = createEl('div', 'tc-history-mobile-card');
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line w-50 mb-2'));
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line tc-skeleton-sm w-75 mb-2'));
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            mobileWrap.appendChild(card);
        }
        container.appendChild(mobileWrap);

        contentEl.replaceChildren(container);
        paginationNav.classList.add('d-none');
    }

    function renderEmptyState(status) {
        const box = createEl('div', 'tc-review-empty text-center py-5 px-3');
        const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
        const icon = createEl('i', 'bi bi-journal-x');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);
        box.appendChild(iconWrap);

        const title = status
            ? `No ${status} bookings`
            : 'No booking history yet';
        box.appendChild(createEl('h3', 'tc-state-title h5 mb-1', title));

        const msg = status
            ? `There are no ${status} bookings matching this filter.`
            : 'Completed, upcoming, and cancelled bookings will appear here.';
        box.appendChild(createEl('p', 'small text-muted mb-3', msg));

        if (status) {
            const resetBtn = createEl('button', 'btn btn-outline-primary btn-sm', 'Show all statuses');
            resetBtn.type = 'button';
            resetBtn.addEventListener('click', () => {
                statusSelect.value = '';
                syncStatusPills('');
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
            'alert tc-alert tc-alert-danger align-items-center justify-content-between flex-wrap gap-3 mb-0'
        );
        alert.setAttribute('role', 'alert');

        const left = createEl('div', 'd-flex align-items-start gap-2 flex-grow-1');
        const icon = createEl('i', 'bi bi-exclamation-triangle-fill tc-alert-icon');
        icon.setAttribute('aria-hidden', 'true');
        left.appendChild(icon);
        left.appendChild(createEl('div', 'tc-alert-body', message || 'Unable to load booking history.'));
        alert.appendChild(left);

        const retryBtn = createEl('button', 'btn btn-outline-secondary btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadHistory(currentPage));
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
        paginationNav.classList.add('d-none');
    }

    function createJoinButton(meetingLink) {
        const joinLink = createEl('a', 'btn btn-accent btn-sm');
        joinLink.href = String(meetingLink);
        joinLink.target = '_blank';
        joinLink.rel = 'noopener noreferrer';
        const icon = createEl('i', 'bi bi-camera-video-fill');
        icon.setAttribute('aria-hidden', 'true');
        joinLink.appendChild(icon);
        joinLink.appendChild(createEl('span', '', 'Join meeting'));
        return joinLink;
    }

    function renderResults(items, role) {
        const isTutor = role === 'tutor';
        const fragment = document.createDocumentFragment();

        // 1. Desktop Table (>= 768px)
        const desktopWrap = createEl('div', 'd-none d-md-block table-responsive');
        const table = createEl('table', 'table align-middle mb-0');

        const thead = createEl('thead');
        const headRow = createEl('tr');
        [
            isTutor ? 'Student' : 'Tutor',
            'Date & Time (UTC)',
            'Price',
            'Status',
            'Meeting',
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
            const dateParts = parseUtcDateParts(b.start_time, b.end_time);
            const statusStr = String(b.status || 'pending');

            tr.appendChild(createEl('td', 'fw-semibold', counterparty));
            tr.appendChild(createEl('td', 'small text-muted', dateParts.full));
            tr.appendChild(createEl('td', 'small fw-semibold', formatMoney(b.price)));

            const statusTd = createEl('td');
            statusTd.appendChild(createEl('span', statusBadgeClass(statusStr), statusStr));
            tr.appendChild(statusTd);

            const linkTd = createEl('td');
            if (statusStr === 'confirmed' && b.meeting_link) {
                linkTd.appendChild(createJoinButton(b.meeting_link));
            } else {
                linkTd.appendChild(createEl('span', 'small text-muted', '\u2014'));
            }
            tr.appendChild(linkTd);

            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        desktopWrap.appendChild(table);
        fragment.appendChild(desktopWrap);

        // 2. Mobile Stacked Cards (< 768px)
        const mobileWrap = createEl('div', 'd-md-none vstack gap-3');
        items.forEach((b) => {
            const counterparty = isTutor
                ? (b.student_name || 'Student')
                : (b.tutor_name || 'Tutor');
            const dateParts = parseUtcDateParts(b.start_time, b.end_time);
            const statusStr = String(b.status || 'pending');

            const card = createEl('article', 'tc-history-mobile-card');
            const top = createEl('div', 'd-flex align-items-start gap-3');

            const dateBlock = createEl('div', 'tc-date-block tc-date-block-sm');
            dateBlock.setAttribute('aria-hidden', 'true');
            dateBlock.appendChild(createEl('span', 'tc-date-day', dateParts.day));
            dateBlock.appendChild(createEl('span', 'tc-date-month', dateParts.month));
            top.appendChild(dateBlock);

            const info = createEl('div', 'flex-grow-1 min-w-0');
            const nameRow = createEl('div', 'd-flex align-items-center justify-content-between gap-2 mb-1');
            nameRow.appendChild(createEl('div', 'fw-bold text-truncate', counterparty));
            nameRow.appendChild(createEl('span', statusBadgeClass(statusStr), statusStr));
            info.appendChild(nameRow);

            info.appendChild(
                createEl('div', 'small text-muted', `${dateParts.timeRange} | ${formatMoney(b.price)}`)
            );
            top.appendChild(info);
            card.appendChild(top);

            if (statusStr === 'confirmed' && b.meeting_link) {
                const actionWrap = createEl('div', 'mt-3 pt-2 border-top');
                const joinBtn = createJoinButton(b.meeting_link);
                joinBtn.classList.add('w-100');
                actionWrap.appendChild(joinBtn);
                card.appendChild(actionWrap);
            }

            mobileWrap.appendChild(card);
        });
        fragment.appendChild(mobileWrap);

        contentEl.replaceChildren(fragment);
    }

    function renderPagination(page, totalPages) {
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.replaceChildren();
            return;
        }

        const items = [];
        function makeItem(label, targetPage, disabled, active, ariaLabel) {
            const li = createEl('li', `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`);
            if (active) {
                li.setAttribute('aria-current', 'page');
            }
            const btn = createEl('button', 'page-link', label);
            btn.type = 'button';
            btn.disabled = disabled;
            if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => {
                    loadHistory(targetPage);
                });
            }
            li.appendChild(btn);
            return li;
        }

        items.push(makeItem('Prev', Math.max(1, page - 1), page <= 1, false, 'Previous page'));

        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makeItem(String(p), p, false, p === page, `Page ${p}`));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) {
                    items.push(makeItem('...', null, true, false, null));
                }
                items.push(makeItem(String(p), p, false, p === page, `Page ${p}`));
                lastAdded = p;
            }
        }

        items.push(makeItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false, 'Next page'));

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

            renderResults(items, role);
            renderPagination(page, totalPages);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (countTextEl) {
                countTextEl.textContent = 'Failed to load history';
            }
            renderErrorState((err && err.message) ? err.message : 'Unable to load booking history.');
        }
    }

    if (statusPillsWrap) {
        statusPillsWrap.addEventListener('click', (e) => {
            const pill = e.target.closest('.tc-history-pill');
            if (!pill) return;
            const nextStatus = pill.getAttribute('data-status') || '';
            if (statusSelect.value === nextStatus) return;
            statusSelect.value = nextStatus;
            syncStatusPills(nextStatus);
            loadHistory(1);
        });
    }

    statusSelect.addEventListener('change', () => {
        syncStatusPills(statusSelect.value || '');
        loadHistory(1);
    });

    loadHistory(1);
})();
