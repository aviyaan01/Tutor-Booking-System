/**
 * Student Dashboard: Cancel booking with Bootstrap confirm modal, spinner,
 * in-place DOM updates, and toast feedback.
 */

(function () {
    'use strict';

    const modalEl = document.getElementById('cancelConfirmModal');
    const tutorNameEl = document.getElementById('cancelModalTutorName');
    const timeInfoEl = document.getElementById('cancelModalTimeInfo');
    const confirmBtn = document.getElementById('confirmCancelSubmitBtn');

    if (!modalEl || !confirmBtn) return;

    let targetBookingId = null;
    let targetCard = null;
    let isSubmitting = false;
    const defaultBtnText = confirmBtn.textContent || 'Confirm Cancellation';

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function setButtonLoading(loading) {
        confirmBtn.disabled = loading;
        if (loading) {
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-1';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            confirmBtn.replaceChildren(spinner, document.createTextNode('Cancelling...'));
        } else {
            confirmBtn.textContent = defaultBtnText;
        }
    }

    function handleInPlaceCancellation(card, bookingId) {
        if (!card) return;

        // 1. Update status badge
        const badge = card.querySelector('.booking-status-badge');
        if (badge) {
            badge.className = 'badge bg-secondary text-capitalize booking-status-badge';
            badge.textContent = 'Cancelled';
        }

        // 2. Remove meeting link container if present
        const meetingContainer = card.querySelector('.js-meeting-container');
        if (meetingContainer) {
            meetingContainer.remove();
        }

        // 3. Remove cancel action button
        const actionContainer = card.querySelector('.action-container');
        if (actionContainer) {
            actionContainer.remove();
        }

        // 4. Dim card styling
        const innerCard = card.querySelector('.card');
        if (innerCard) {
            innerCard.classList.add('opacity-75');
        }
        card.setAttribute('data-booking-status', 'cancelled');

        // 5. Update stat counters and tab badges
        const upcomingStat = document.getElementById('statUpcomingCount');
        const pendingStat = document.getElementById('statPendingCount');
        const upcomingBadge = document.getElementById('tabBadgeUpcoming');
        const pendingBadge = document.getElementById('tabBadgePending');
        const pastBadge = document.getElementById('tabBadgePast');

        const wasConfirmed = card.closest('#upcoming-pane') !== null;
        const wasPending = card.closest('#pending-pane') !== null;

        if (wasConfirmed && upcomingStat) {
            const cur = parseInt(upcomingStat.textContent || '0', 10);
            upcomingStat.textContent = String(Math.max(0, cur - 1));
            if (upcomingBadge) {
                upcomingBadge.textContent = String(Math.max(0, cur - 1));
            }
        } else if (wasPending && pendingStat) {
            const cur = parseInt(pendingStat.textContent || '0', 10);
            pendingStat.textContent = String(Math.max(0, cur - 1));
            if (pendingBadge) {
                pendingBadge.textContent = String(Math.max(0, cur - 1));
            }
        }

        if (pastBadge) {
            const cur = parseInt(pastBadge.textContent || '0', 10);
            pastBadge.textContent = String(cur + 1);
        }

        // 6. Move card to Past tab or append it
        const pastRow = document.getElementById('pastCardsRow');
        const pastPane = document.getElementById('past-pane');
        const parentPane = card.closest('.tab-pane');

        if (pastRow) {
            pastRow.prepend(card);
        } else if (pastPane) {
            const emptyPast = pastPane.querySelector('[data-empty-state="past"]');
            if (emptyPast) emptyPast.remove();
            const newRow = document.createElement('div');
            newRow.className = 'row g-3';
            newRow.id = 'pastCardsRow';
            newRow.appendChild(card);
            pastPane.appendChild(newRow);
        }

        // 7. Check if origin pane is now empty and show empty state if so
        if (parentPane && parentPane !== pastPane) {
            const remainingCards = parentPane.querySelectorAll('[data-booking-card]');
            if (remainingCards.length === 0) {
                const isUpcoming = parentPane.id === 'upcoming-pane';
                const emptyEl = document.createElement('div');
                emptyEl.className = 'text-center py-5 text-body-secondary';
                emptyEl.setAttribute('data-empty-state', isUpcoming ? 'upcoming' : 'pending');

                if (isUpcoming) {
                    emptyEl.innerHTML = `
                        <i class="bi bi-calendar-x fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="mb-2 fw-medium">No upcoming sessions scheduled.</p>
                        <p class="small mb-3">Browse our verified tutors to book your next lesson.</p>
                        <a href="tutors" class="btn btn-primary btn-sm">Find a Tutor</a>
                    `;
                } else {
                    emptyEl.innerHTML = `
                        <i class="bi bi-clock-history fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                        <p class="mb-0 fw-medium">No pending booking requests.</p>
                        <p class="small">When you request a lesson, it will appear here until the tutor confirms.</p>
                    `;
                }
                const cardsRow = parentPane.querySelector('#upcomingCardsRow, #pendingCardsRow');
                if (cardsRow) cardsRow.remove();
                parentPane.appendChild(emptyEl);
            }
        }
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-cancel-booking-btn');
        if (!btn || isSubmitting) return;

        targetBookingId = btn.dataset.bookingId;
        targetCard = btn.closest('[data-booking-card]');

        if (tutorNameEl) {
            tutorNameEl.textContent = btn.dataset.tutorName || 'Tutor';
        }
        if (timeInfoEl) {
            timeInfoEl.textContent = btn.dataset.bookingTime ? `Session: ${btn.dataset.bookingTime}` : '';
        }

        const modal = getModalInstance();
        if (modal) modal.show();
    });

    confirmBtn.addEventListener('click', async () => {
        if (isSubmitting || !targetBookingId) return;
        isSubmitting = true;
        setButtonLoading(true);

        const bookingId = targetBookingId;
        const card = targetCard;

        try {
            const res = await window.apiFetch(`api/bookings/${bookingId}/cancel`, {
                method: 'POST',
                body: JSON.stringify({}),
                suppressErrorToast: true,
            });

            getModalInstance()?.hide();
            handleInPlaceCancellation(card, bookingId);

            if (typeof window.showToast === 'function') {
                window.showToast(res?.message || 'Booking cancelled and slot reopened.', 'success');
            }
            targetBookingId = null;
            targetCard = null;
        } catch (err) {
            getModalInstance()?.hide();
            const errorMsg = err?.message || 'Could not cancel booking. Please try again.';
            if (typeof window.showToast === 'function') {
                window.showToast(errorMsg, 'danger');
            }
        } finally {
            setButtonLoading(false);
            isSubmitting = false;
        }
    });
})();
