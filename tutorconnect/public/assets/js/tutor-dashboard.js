/**
 * Tutor Dashboard: Accept, Reject, and Mark Completed booking actions via Fetch
 * with spinners, in-place row updates, stat card updates, and toast feedback.
 */

(function () {
    'use strict';

    const pendingBody = document.getElementById('pendingRequestsTableBody');
    const upcomingBody = document.getElementById('upcomingSessionsTableBody');

    if (!pendingBody && !upcomingBody) return;

    function notify(type, message) {
        if (typeof window.showToast === 'function') {
            const toastType = type === 'error' ? 'danger' : type;
            window.showToast(message, toastType);
        }
    }

    function updateCounter(id, delta) {
        const el = document.getElementById(id);
        if (!el) return;
        const current = parseInt(el.textContent || '0', 10);
        const next = Math.max(0, (Number.isNaN(current) ? 0 : current) + delta);
        el.textContent = String(next);
    }

    function addEarnings(amount) {
        const el = document.getElementById('statTotalEarnings');
        if (!el || Number.isNaN(amount)) return;
        const current = parseFloat(el.getAttribute('data-total-earnings') || '0');
        const next = Math.max(0, (Number.isNaN(current) ? 0 : current) + amount);
        el.setAttribute('data-total-earnings', next.toFixed(2));
        el.textContent = '\u09F3' + next.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function syncEmptyStates() {
        const pendingRows = pendingBody ? pendingBody.querySelectorAll('tr[data-booking-id]').length : 0;
        const upcomingRows = upcomingBody ? upcomingBody.querySelectorAll('tr[data-booking-id]').length : 0;

        const pendingEmpty = document.getElementById('pendingEmptyState');
        const pendingWrap = document.getElementById('pendingTableWrapper');
        if (pendingEmpty && pendingWrap) {
            pendingEmpty.classList.toggle('d-none', pendingRows > 0);
            pendingWrap.classList.toggle('d-none', pendingRows === 0);
        }

        const upcomingEmpty = document.getElementById('upcomingEmptyState');
        const upcomingWrap = document.getElementById('upcomingTableWrapper');
        if (upcomingEmpty && upcomingWrap) {
            upcomingEmpty.classList.toggle('d-none', upcomingRows > 0);
            upcomingWrap.classList.toggle('d-none', upcomingRows === 0);
        }
    }

    function setRowBusy(row, activeBtn, labelText) {
        row.dataset.busy = '1';
        const buttons = row.querySelectorAll('button');
        buttons.forEach((btn) => {
            btn.dataset.prevDisabled = btn.disabled ? '1' : '0';
            btn.disabled = true;
        });

        if (activeBtn) {
            activeBtn.dataset.prevHtml = activeBtn.innerHTML;
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-1';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            activeBtn.replaceChildren(spinner, document.createTextNode(labelText));
        }
    }

    function restoreRowBusy(row, activeBtn) {
        delete row.dataset.busy;
        const buttons = row.querySelectorAll('button');
        buttons.forEach((btn) => {
            btn.disabled = btn.dataset.prevDisabled === '1';
            delete btn.dataset.prevDisabled;
        });

        if (activeBtn && typeof activeBtn.dataset.prevHtml === 'string') {
            activeBtn.innerHTML = activeBtn.dataset.prevHtml;
            delete activeBtn.dataset.prevHtml;
        }
    }

    function buildMeetingCellContent(meetingLink) {
        if (!meetingLink) {
            const dash = document.createElement('span');
            dash.className = 'small text-body-secondary';
            dash.textContent = '\u2014';
            return dash;
        }

        const wrap = document.createElement('div');
        wrap.className = 'd-flex align-items-center gap-2 flex-wrap';

        const joinBtn = document.createElement('a');
        joinBtn.href = meetingLink;
        joinBtn.target = '_blank';
        joinBtn.rel = 'noopener noreferrer';
        joinBtn.className = 'btn btn-success btn-sm';
        const icon = document.createElement('i');
        icon.className = 'bi bi-camera-video me-1';
        joinBtn.appendChild(icon);
        joinBtn.appendChild(document.createTextNode('Join'));

        const urlLink = document.createElement('a');
        urlLink.href = meetingLink;
        urlLink.target = '_blank';
        urlLink.rel = 'noopener noreferrer';
        urlLink.className = 'small text-break';
        urlLink.textContent = meetingLink;

        wrap.appendChild(joinBtn);
        wrap.appendChild(urlLink);
        return wrap;
    }

    function buildCompleteButton(bookingId, startTs) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-primary btn-sm js-complete-booking-btn';
        btn.setAttribute('data-booking-id', String(bookingId));

        const nowTs = Math.floor(Date.now() / 1000);
        if (!startTs || startTs > nowTs) {
            btn.disabled = true;
            btn.title = 'Available after session start time';
        }

        const icon = document.createElement('i');
        icon.className = 'bi bi-check2-circle me-1';
        btn.appendChild(icon);
        btn.appendChild(document.createTextNode('Mark Completed'));
        return btn;
    }

    function handleAcceptSuccess(row, bookingId, data) {
        delete row.dataset.busy;

        const statusCell = row.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge bg-success booking-status-badge';
            badge.textContent = 'Confirmed';
            statusCell.replaceChildren(badge);
        }

        const meetingLink = data && data.booking && data.booking.meeting_link ? String(data.booking.meeting_link) : '';
        let meetingCell = row.querySelector('.js-meeting-cell');
        if (!meetingCell) {
            meetingCell = document.createElement('td');
            meetingCell.className = 'js-meeting-cell';
            const actionsCell = row.querySelector('.js-actions-cell');
            if (actionsCell) {
                row.insertBefore(meetingCell, actionsCell);
            } else {
                row.appendChild(meetingCell);
            }
        }
        meetingCell.replaceChildren(buildMeetingCellContent(meetingLink));

        const actionsCell = row.querySelector('.js-actions-cell');
        if (actionsCell) {
            const startTs = parseInt(row.getAttribute('data-start-ts') || '0', 10);
            actionsCell.replaceChildren(buildCompleteButton(bookingId, startTs));
        }

        if (upcomingBody) {
            upcomingBody.appendChild(row);
        }

        updateCounter('statPendingCount', -1);
        updateCounter('pendingHeaderBadge', -1);
        updateCounter('statUpcomingCount', 1);
        updateCounter('upcomingHeaderBadge', 1);
        syncEmptyStates();
    }

    function handleRejectSuccess(row) {
        delete row.dataset.busy;
        row.classList.add('opacity-75');

        const statusCell = row.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge bg-secondary booking-status-badge';
            badge.textContent = 'Rejected';
            statusCell.replaceChildren(badge);
        }

        const actionsCell = row.querySelector('.js-actions-cell');
        if (actionsCell) {
            const label = document.createElement('span');
            label.className = 'small text-body-secondary';
            label.textContent = 'Rejected';
            actionsCell.replaceChildren(label);
        }

        updateCounter('statPendingCount', -1);
        updateCounter('pendingHeaderBadge', -1);
    }

    function handleCompleteSuccess(row) {
        delete row.dataset.busy;
        row.classList.add('opacity-75');

        const statusCell = row.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge bg-primary booking-status-badge';
            badge.textContent = 'Completed';
            statusCell.replaceChildren(badge);
        }

        const meetingCell = row.querySelector('.js-meeting-cell');
        if (meetingCell) {
            meetingCell.replaceChildren(buildMeetingCellContent(''));
        }

        const actionsCell = row.querySelector('.js-actions-cell');
        if (actionsCell) {
            const label = document.createElement('span');
            label.className = 'small text-body-secondary';
            label.textContent = 'Completed';
            actionsCell.replaceChildren(label);
        }

        const price = parseFloat(row.getAttribute('data-price') || '0');
        updateCounter('statUpcomingCount', -1);
        updateCounter('upcomingHeaderBadge', -1);
        updateCounter('statCompletedCount', 1);
        addEarnings(price);
    }

    async function performBookingAction(btn, action) {
        const row = btn.closest('tr[data-booking-id]');
        if (!row || row.dataset.busy === '1') return;

        const bookingId = row.getAttribute('data-booking-id');
        if (!bookingId) return;

        const config = {
            confirm: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/confirm`, label: 'Accepting...' },
            reject: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/reject`, label: 'Rejecting...' },
            complete: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/complete`, label: 'Completing...' },
        }[action];

        if (!config) return;

        setRowBusy(row, btn, config.label);

        try {
            const res = await window.apiFetch(config.endpoint, {
                method: 'POST',
                body: JSON.stringify({}),
            });

            if (action === 'confirm') {
                handleAcceptSuccess(row, bookingId, res.data || {});
                notify('success', res.message || 'Booking confirmed.');
            } else if (action === 'reject') {
                handleRejectSuccess(row);
                notify('success', res.message || 'Booking rejected and slot reopened.');
            } else if (action === 'complete') {
                handleCompleteSuccess(row);
                notify('success', res.message || 'Booking marked as completed.');
            }
        } catch (err) {
            restoreRowBusy(row, btn);
            notify('error', (err && err.message) ? err.message : 'Unable to update booking.');
        }
    }

    document.addEventListener('click', (event) => {
        const acceptBtn = event.target.closest('.js-accept-booking-btn');
        if (acceptBtn) {
            performBookingAction(acceptBtn, 'confirm');
            return;
        }

        const rejectBtn = event.target.closest('.js-reject-booking-btn');
        if (rejectBtn) {
            performBookingAction(rejectBtn, 'reject');
            return;
        }

        const completeBtn = event.target.closest('.js-complete-booking-btn');
        if (completeBtn && !completeBtn.disabled) {
            performBookingAction(completeBtn, 'complete');
        }
    });
})();
