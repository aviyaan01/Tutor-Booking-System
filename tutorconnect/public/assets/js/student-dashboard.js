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

/**
 * Leave Review Modal: star rating selection, comment character counter,
 * Fetch submission to POST /api/reviews, and in-place card update.
 */
(function () {
    'use strict';

    const reviewModalEl = document.getElementById('leaveReviewModal');
    const tutorNameEl = document.getElementById('reviewModalTutorName');
    const ratingInput = document.getElementById('reviewRatingInput');
    const commentInput = document.getElementById('reviewCommentInput');
    const commentCountEl = document.getElementById('reviewCommentCount');
    const errorEl = document.getElementById('reviewModalError');
    const submitBtn = document.getElementById('submitReviewBtn');
    const starBtns = document.querySelectorAll('.js-review-star-btn');

    if (!reviewModalEl || !ratingInput || !submitBtn) return;

    let targetBookingId = null;
    let targetCard = null;
    let isSubmitting = false;
    const defaultSubmitText = submitBtn.textContent || 'Submit Review';

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(reviewModalEl);
        }
        return null;
    }

    function setRating(value) {
        ratingInput.value = String(value);
        starBtns.forEach((btn) => {
            const starVal = parseInt(btn.getAttribute('data-rating') || '0', 10);
            const active = starVal <= value;
            btn.setAttribute('aria-checked', starVal === value ? 'true' : 'false');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = active
                    ? 'bi bi-star-fill text-warning'
                    : 'bi bi-star text-body-secondary';
            }
        });
    }

    function showModalError(msg) {
        if (!errorEl) return;
        errorEl.textContent = msg;
        errorEl.classList.remove('d-none');
    }

    function clearModalError() {
        if (!errorEl) return;
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }

    function setSubmitLoading(loading) {
        submitBtn.disabled = loading;
        if (loading) {
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-1';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            submitBtn.replaceChildren(spinner, document.createTextNode('Submitting...'));
        } else {
            submitBtn.textContent = defaultSubmitText;
        }
    }

    starBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const val = parseInt(btn.getAttribute('data-rating') || '0', 10);
            if (val >= 1 && val <= 5) {
                setRating(val);
                clearModalError();
            }
        });
    });

    if (commentInput && commentCountEl) {
        commentInput.addEventListener('input', () => {
            commentCountEl.textContent = `${commentInput.value.length} / 500`;
        });
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-leave-review-btn');
        if (!btn || isSubmitting) return;

        targetBookingId = btn.dataset.bookingId;
        targetCard = btn.closest('[data-booking-card]');

        if (tutorNameEl) {
            tutorNameEl.textContent = btn.dataset.tutorName || 'Tutor';
        }
        setRating(0);
        clearModalError();
        if (commentInput) {
            commentInput.value = '';
        }
        if (commentCountEl) {
            commentCountEl.textContent = '0 / 500';
        }

        const modal = getModalInstance();
        if (modal) modal.show();
    });

    submitBtn.addEventListener('click', async () => {
        if (isSubmitting || !targetBookingId) return;

        const rating = parseInt(ratingInput.value || '0', 10);
        if (rating < 1 || rating > 5) {
            showModalError('Please select a rating from 1 to 5 stars.');
            return;
        }

        const comment = commentInput ? commentInput.value.trim() : '';
        if (comment.length > 500) {
            showModalError('Comment must be 500 characters or fewer.');
            return;
        }

        isSubmitting = true;
        clearModalError();
        setSubmitLoading(true);

        const card = targetCard;
        const bookingId = parseInt(targetBookingId, 10);

        try {
            const res = await window.apiFetch('api/reviews', {
                method: 'POST',
                body: JSON.stringify({
                    booking_id: bookingId,
                    rating,
                    comment,
                }),
                suppressErrorToast: true,
            });

            getModalInstance()?.hide();

            if (card) {
                const container = card.querySelector('.review-action-container');
                if (container) {
                    const ratedDiv = document.createElement('div');
                    ratedDiv.className = 'mt-auto small text-warning fw-semibold';
                    ratedDiv.textContent = `Rated ${rating}/5 \u2605`;
                    container.replaceWith(ratedDiv);
                }
            }

            if (typeof window.showToast === 'function') {
                window.showToast(res?.message || 'Thank you for your review!', 'success');
            }
            targetBookingId = null;
            targetCard = null;
        } catch (err) {
            const msg = err?.message || 'Could not submit review. Please try again.';
            showModalError(msg);
            if (typeof window.showToast === 'function') {
                window.showToast(msg, 'danger');
            }
        } finally {
            setSubmitLoading(false);
            isSubmitting = false;
        }
    });
})();
