/**
 * Tutor Dashboard: Accept, Reject, and Mark Completed booking actions via Fetch
 * with inline spinners, in-place card moves across Upcoming/Pending/Past tabs,
 * stat & tab counter updates, Bootstrap tooltips on disabled buttons, and toasts.
 */

(function () {
    'use strict';

    const pendingList = document.getElementById('pendingRequestsTableBody');
    const upcomingList = document.getElementById('upcomingSessionsTableBody');
    const pastList = document.getElementById('pastSessionsList');

    if (!pendingList && !upcomingList) return;

    function initTooltips(root) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
        (root || document).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }

    initTooltips(document);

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
        if (window.formatMoney) {
            el.textContent = window.formatMoney(next);
        } else {
            const rounded = Math.round(next * 100) / 100;
            el.textContent = '৳' + (Number.isInteger(rounded)
                ? rounded.toLocaleString('en-US', { maximumFractionDigits: 0 })
                : rounded.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        }
    }

    function syncEmptyStates() {
        const pendingCount = pendingList ? pendingList.querySelectorAll('[data-booking-id]').length : 0;
        const upcomingCount = upcomingList ? upcomingList.querySelectorAll('[data-booking-id]').length : 0;
        const pastCount = pastList ? pastList.querySelectorAll('.tc-booking-row-card').length : 0;

        const pendingEmpty = document.getElementById('pendingEmptyState');
        if (pendingEmpty && pendingList) {
            pendingEmpty.classList.toggle('d-none', pendingCount > 0);
            pendingList.classList.toggle('d-none', pendingCount === 0);
        }

        const upcomingEmpty = document.getElementById('upcomingEmptyState');
        if (upcomingEmpty && upcomingList) {
            upcomingEmpty.classList.toggle('d-none', upcomingCount > 0);
            upcomingList.classList.toggle('d-none', upcomingCount === 0);
        }

        const pastEmpty = document.getElementById('pastEmptyState');
        if (pastEmpty && pastList) {
            pastEmpty.classList.toggle('d-none', pastCount > 0);
            pastList.classList.toggle('d-none', pastCount === 0);
        }
    }

    function setCardBusy(card, activeBtn, labelText) {
        card.dataset.busy = '1';
        const buttons = card.querySelectorAll('button');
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

    function restoreCardBusy(card, activeBtn) {
        delete card.dataset.busy;
        const buttons = card.querySelectorAll('button');
        buttons.forEach((btn) => {
            btn.disabled = btn.dataset.prevDisabled === '1';
            delete btn.dataset.prevDisabled;
        });

        if (activeBtn && typeof activeBtn.dataset.prevHtml === 'string') {
            activeBtn.innerHTML = activeBtn.dataset.prevHtml;
            delete activeBtn.dataset.prevHtml;
        }
    }

    function buildMeetingButton(meetingLink) {
        if (!meetingLink) return null;

        const joinBtn = document.createElement('a');
        joinBtn.href = meetingLink;
        joinBtn.target = '_blank';
        joinBtn.rel = 'noopener noreferrer';
        joinBtn.className = 'btn btn-accent btn-sm';

        const icon = document.createElement('i');
        icon.className = 'bi bi-camera-video-fill';
        icon.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = 'Join meeting';
        joinBtn.appendChild(icon);
        joinBtn.appendChild(label);
        return joinBtn;
    }

    function buildCompleteControl(bookingId, startTs) {
        const nowTs = Math.floor(Date.now() / 1000);
        const canComplete = Boolean(startTs && startTs <= nowTs);

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = canComplete
            ? 'btn btn-primary btn-sm js-complete-booking-btn'
            : 'btn btn-outline-secondary btn-sm js-complete-booking-btn';
        btn.setAttribute('data-booking-id', String(bookingId));

        const icon = document.createElement('i');
        icon.className = 'bi bi-check2-circle';
        icon.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = 'Mark completed';
        btn.appendChild(icon);
        btn.appendChild(label);

        if (canComplete) {
            return btn;
        }

        btn.disabled = true;
        const wrap = document.createElement('span');
        wrap.className = 'd-inline-block';
        wrap.tabIndex = 0;
        wrap.setAttribute('data-bs-toggle', 'tooltip');
        wrap.setAttribute('title', 'Available after the session starts');
        wrap.appendChild(btn);
        return wrap;
    }

    function handleAcceptSuccess(card, bookingId, data) {
        delete card.dataset.busy;

        const statusCell = card.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge tc-badge-confirmed booking-status-badge';
            badge.textContent = 'Confirmed';
            statusCell.replaceChildren(badge);
        }

        const meetingLink = data && data.booking && data.booking.meeting_link ? String(data.booking.meeting_link) : '';
        const meetingPlace = data && data.booking && data.booking.meeting_place ? String(data.booking.meeting_place) : '';
        const modeLabel = card.querySelector('.js-mode-label');
        if (modeLabel) {
            modeLabel.textContent = meetingLink ? 'Online' : 'In-person';
        }

        if (meetingPlace) {
            let locEl = card.querySelector('.js-location-meta');
            if (!locEl) {
                locEl = document.createElement('div');
                locEl.className = 'small text-body-secondary mt-1 js-location-meta';
                card.querySelector('.tc-booking-info')?.appendChild(locEl);
            }
            const placeDiv = document.createElement('div');
            placeDiv.className = 'mt-1';
            const strong = document.createElement('strong');
            strong.textContent = 'Meeting place: ';
            placeDiv.appendChild(strong);
            placeDiv.appendChild(document.createTextNode(meetingPlace));
            locEl.appendChild(placeDiv);
        }

        const meetingCell = card.querySelector('.js-meeting-cell');
        if (meetingCell) {
            const joinBtn = buildMeetingButton(meetingLink);
            if (joinBtn) {
                meetingCell.replaceChildren(joinBtn);
            } else {
                meetingCell.replaceChildren();
            }
        }

        const actionsCell = card.querySelector('.js-actions-cell');
        if (actionsCell) {
            const startTs = parseInt(card.getAttribute('data-start-ts') || '0', 10);
            actionsCell.replaceChildren(buildCompleteControl(bookingId, startTs));
            initTooltips(actionsCell);
        }

        if (upcomingList) {
            upcomingList.prepend(card);
        }

        updateCounter('statPendingCount', -1);
        updateCounter('pendingHeaderBadge', -1);
        updateCounter('statUpcomingCount', 1);
        updateCounter('upcomingHeaderBadge', 1);
        syncEmptyStates();
    }

    function handleRejectSuccess(card) {
        delete card.dataset.busy;

        const statusCell = card.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge tc-badge-rejected booking-status-badge';
            badge.textContent = 'Rejected';
            statusCell.replaceChildren(badge);
        }

        const meetingCell = card.querySelector('.js-meeting-cell');
        if (meetingCell) meetingCell.replaceChildren();

        const actionsCell = card.querySelector('.js-actions-cell');
        if (actionsCell) actionsCell.replaceChildren();

        if (pastList) {
            pastList.prepend(card);
            updateCounter('pastHeaderBadge', 1);
        }

        updateCounter('statPendingCount', -1);
        updateCounter('pendingHeaderBadge', -1);
        syncEmptyStates();
    }

    function handleCompleteSuccess(card) {
        delete card.dataset.busy;

        const statusCell = card.querySelector('.js-status-cell');
        if (statusCell) {
            const badge = document.createElement('span');
            badge.className = 'badge tc-badge-completed booking-status-badge';
            badge.textContent = 'Completed';
            statusCell.replaceChildren(badge);
        }

        const meetingCell = card.querySelector('.js-meeting-cell');
        if (meetingCell) meetingCell.replaceChildren();

        const actionsCell = card.querySelector('.js-actions-cell');
        if (actionsCell) actionsCell.replaceChildren();

        if (pastList) {
            pastList.prepend(card);
            updateCounter('pastHeaderBadge', 1);
        }

        const price = parseFloat(card.getAttribute('data-price') || '0');
        updateCounter('statUpcomingCount', -1);
        updateCounter('upcomingHeaderBadge', -1);
        updateCounter('statCompletedCount', 1);
        addEarnings(price);
        syncEmptyStates();
    }

    // In-person confirmation modal (requires meeting_place 3–255 chars)
    const confirmInPersonModalEl = document.getElementById('confirmInPersonModal');
    const confirmInPersonForm = document.getElementById('confirmInPersonForm');
    const meetingPlaceInput = document.getElementById('meetingPlaceInput');
    const confirmInPersonError = document.getElementById('confirmInPersonError');
    const confirmInPersonSubmitBtn = document.getElementById('confirmInPersonSubmitBtn');
    let pendingInPersonBtn = null;
    let bsInPersonModal = null;

    function getInPersonModal() {
        if (!bsInPersonModal && confirmInPersonModalEl && window.bootstrap && window.bootstrap.Modal) {
            bsInPersonModal = window.bootstrap.Modal.getOrCreateInstance(confirmInPersonModalEl);
        }
        return bsInPersonModal;
    }

    confirmInPersonForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!pendingInPersonBtn || !meetingPlaceInput) return;

        const place = meetingPlaceInput.value.trim();
        if (place.length < 3 || place.length > 255) {
            if (confirmInPersonError) {
                confirmInPersonError.textContent = 'Please enter a meeting place between 3 and 255 characters.';
                confirmInPersonError.classList.remove('d-none');
            }
            meetingPlaceInput.focus();
            return;
        }
        confirmInPersonError?.classList.add('d-none');
        const btnRef = pendingInPersonBtn;
        pendingInPersonBtn = null;
        getInPersonModal()?.hide();
        await performBookingAction(btnRef, 'confirm', { meeting_place: place });
    });

    async function performBookingAction(btn, action, extraBody = {}) {
        const card = btn.closest('[data-booking-id]');
        if (!card || card.dataset.busy === '1') return;

        const bookingId = card.getAttribute('data-booking-id');
        if (!bookingId) return;

        const config = {
            confirm: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/confirm`, label: 'Accepting...' },
            reject: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/reject`, label: 'Rejecting...' },
            complete: { endpoint: `/api/bookings/${encodeURIComponent(bookingId)}/complete`, label: 'Completing...' },
        }[action];

        if (!config) return;

        setCardBusy(card, btn, config.label);

        try {
            const res = await window.apiFetch(config.endpoint, {
                method: 'POST',
                body: JSON.stringify(extraBody),
            });

            if (action === 'confirm') {
                handleAcceptSuccess(card, bookingId, res.data || {});
                notify('success', res.message || 'Booking confirmed.');
            } else if (action === 'reject') {
                handleRejectSuccess(card);
                notify('success', res.message || 'Booking rejected and slot reopened.');
            } else if (action === 'complete') {
                handleCompleteSuccess(card);
                notify('success', res.message || 'Booking marked as completed.');
            }
        } catch (err) {
            restoreCardBusy(card, btn);
            notify('error', (err && err.message) ? err.message : 'Unable to update booking.');
        }
    }

    document.addEventListener('click', (event) => {
        const acceptBtn = event.target.closest('.js-accept-booking-btn');
        if (acceptBtn) {
            const card = acceptBtn.closest('[data-booking-id]');
            if (card && card.getAttribute('data-is-in-person') === '1' && confirmInPersonModalEl) {
                pendingInPersonBtn = acceptBtn;
                if (meetingPlaceInput) meetingPlaceInput.value = '';
                confirmInPersonError?.classList.add('d-none');
                getInPersonModal()?.show();
                setTimeout(() => meetingPlaceInput?.focus(), 180);
                return;
            }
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
