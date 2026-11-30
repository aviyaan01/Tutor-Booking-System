/**
 * Student Dashboard:
 * 1. Cancel booking with Bootstrap confirm modal, spinner, in-place DOM updates, and toast feedback.
 * 2. Leave Review modal with large clickable stars, hover preview, character counter, and POST /api/reviews.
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
    const defaultBtnText = confirmBtn.textContent || 'Confirm cancellation';

    function getBaseUrl() {
        const meta = document.querySelector('meta[name="base-url"]');
        return (meta?.getAttribute('content') || '').replace(/\/+$/, '');
    }

    function appUrl(path) {
        const clean = String(path || '').replace(/^\/+/, '');
        const base = getBaseUrl();
        return base ? `${base}/${clean}` : `/${clean}`;
    }

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function setButtonLoading(loading) {
        confirmBtn.disabled = loading;
        if (loading) {
            const spinner = createEl('span', 'spinner-border spinner-border-sm me-1');
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            confirmBtn.replaceChildren(spinner, document.createTextNode('Cancelling...'));
        } else {
            confirmBtn.textContent = defaultBtnText;
        }
    }

    function buildEmptyTabCard(isUpcoming) {
        const card = createEl('div', 'card tc-state-card text-center');
        card.setAttribute('data-empty-state', isUpcoming ? 'upcoming' : 'pending');

        const body = createEl('div', 'card-body py-5 px-4');
        const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
        const icon = createEl('i', isUpcoming ? 'bi bi-calendar-check' : 'bi bi-hourglass-split');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);
        body.appendChild(iconWrap);

        body.appendChild(createEl('h2', 'tc-state-title h4 mb-2', isUpcoming ? 'No upcoming sessions' : 'No pending requests'));
        body.appendChild(
            createEl(
                'p',
                'small text-muted mb-4 mx-auto tc-state-desc',
                isUpcoming
                    ? 'Browse verified tutors and pick an open time slot to schedule your next 1-on-1 class.'
                    : 'When you request an open slot, it stays here until your tutor confirms it.'
            )
        );

        const cta = createEl('a', isUpcoming ? 'btn btn-primary' : 'btn btn-outline-primary', isUpcoming ? 'Find a tutor' : 'Browse tutors');
        cta.href = appUrl('tutors');
        body.appendChild(cta);

        card.appendChild(body);
        return card;
    }

    function handleInPlaceCancellation(card) {
        if (!card) return;

        // 1. Update status pill
        const badge = card.querySelector('.booking-status-badge');
        if (badge) {
            badge.className = 'badge tc-badge-cancelled text-capitalize booking-status-badge';
            badge.textContent = 'Cancelled';
        }

        // 2. Remove meeting button & cancel button
        const meetingContainer = card.querySelector('.js-meeting-container');
        if (meetingContainer) meetingContainer.remove();

        const actionContainer = card.querySelector('.action-container');
        if (actionContainer) actionContainer.remove();

        card.setAttribute('data-booking-status', 'cancelled');

        // 3. Update stat counters and tab badges
        const upcomingStat = document.getElementById('statUpcomingCount');
        const pendingStat = document.getElementById('statPendingCount');
        const upcomingBadge = document.getElementById('tabBadgeUpcoming');
        const pendingBadge = document.getElementById('tabBadgePending');
        const pastBadge = document.getElementById('tabBadgePast');

        const wasConfirmed = card.closest('#upcoming-pane') !== null;
        const wasPending = card.closest('#pending-pane') !== null;

        if (wasConfirmed && upcomingStat) {
            const next = Math.max(0, parseInt(upcomingStat.textContent || '0', 10) - 1);
            upcomingStat.textContent = String(next);
            if (upcomingBadge) upcomingBadge.textContent = String(next);
        } else if (wasPending && pendingStat) {
            const next = Math.max(0, parseInt(pendingStat.textContent || '0', 10) - 1);
            pendingStat.textContent = String(next);
            if (pendingBadge) pendingBadge.textContent = String(next);
        }

        if (pastBadge) {
            const cur = parseInt(pastBadge.textContent || '0', 10);
            pastBadge.textContent = String(cur + 1);
        }

        // 4. Move card to Past tab
        const pastRow = document.getElementById('pastCardsRow');
        const pastPane = document.getElementById('past-pane');
        const parentPane = card.closest('.tab-pane');

        if (pastRow) {
            pastRow.prepend(card);
        } else if (pastPane) {
            const emptyPast = pastPane.querySelector('[data-empty-state="past"]');
            if (emptyPast) emptyPast.remove();
            const newRow = createEl('div', 'vstack gap-3');
            newRow.id = 'pastCardsRow';
            newRow.appendChild(card);
            pastPane.appendChild(newRow);
        }

        // 5. Render designed empty state if origin pane is now empty
        if (parentPane && parentPane !== pastPane) {
            const remainingCards = parentPane.querySelectorAll('[data-booking-card]');
            if (remainingCards.length === 0) {
                const isUpcoming = parentPane.id === 'upcoming-pane';
                const cardsRow = parentPane.querySelector('#upcomingCardsRow, #pendingCardsRow');
                if (cardsRow) cardsRow.remove();
                parentPane.appendChild(buildEmptyTabCard(isUpcoming));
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
            handleInPlaceCancellation(card);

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
 * Leave Review Modal: large clickable stars with hover preview, character counter,
 * Fetch submission to POST /api/reviews, and in-place card update.
 */
(function () {
    'use strict';

    const reviewModalEl = document.getElementById('leaveReviewModal');
    const tutorNameEl = document.getElementById('reviewModalTutorName');
    const starGroupEl = document.getElementById('reviewStarGroup');
    const ratingCaptionEl = document.getElementById('reviewRatingCaption');
    const ratingInput = document.getElementById('reviewRatingInput');
    const commentInput = document.getElementById('reviewCommentInput');
    const commentCountEl = document.getElementById('reviewCommentCount');
    const errorEl = document.getElementById('reviewModalError');
    const submitBtn = document.getElementById('submitReviewBtn');
    const starBtns = document.querySelectorAll('.js-review-star-btn');

    if (!reviewModalEl || !ratingInput || !submitBtn) return;

    const RATING_LABELS = {
        0: 'Select a rating',
        1: '1 / 5 — Poor',
        2: '2 / 5 — Fair',
        3: '3 / 5 — Good',
        4: '4 / 5 — Very good',
        5: '5 / 5 — Excellent',
    };

    let selectedRating = 0;
    let targetBookingId = null;
    let targetCard = null;
    let isSubmitting = false;
    const defaultSubmitText = submitBtn.textContent || 'Submit review';

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(reviewModalEl);
        }
        return null;
    }

    function paintStars(displayValue) {
        starBtns.forEach((btn) => {
            const starVal = parseInt(btn.getAttribute('data-rating') || '0', 10);
            const active = starVal <= displayValue;
            btn.classList.toggle('is-active', active);
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = active ? 'bi bi-star-fill tc-star' : 'bi bi-star tc-star-empty';
            }
        });
        if (ratingCaptionEl) {
            ratingCaptionEl.textContent = RATING_LABELS[displayValue] || RATING_LABELS[0];
        }
    }

    function setRating(value) {
        selectedRating = value;
        ratingInput.value = String(value);
        starBtns.forEach((btn) => {
            const starVal = parseInt(btn.getAttribute('data-rating') || '0', 10);
            btn.setAttribute('aria-checked', starVal === value ? 'true' : 'false');
        });
        paintStars(value);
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
        const val = parseInt(btn.getAttribute('data-rating') || '0', 10);

        btn.addEventListener('mouseenter', () => {
            if (val >= 1 && val <= 5) paintStars(val);
        });

        btn.addEventListener('focus', () => {
            if (val >= 1 && val <= 5) paintStars(val);
        });

        btn.addEventListener('click', () => {
            if (val >= 1 && val <= 5) {
                setRating(val);
                clearModalError();
            }
        });
    });

    if (starGroupEl) {
        starGroupEl.addEventListener('mouseleave', () => paintStars(selectedRating));
        starGroupEl.addEventListener('focusout', (e) => {
            if (!starGroupEl.contains(e.relatedTarget)) {
                paintStars(selectedRating);
            }
        });
    }

    if (commentInput && commentCountEl) {
        commentInput.addEventListener('input', () => {
            const len = commentInput.value.length;
            commentCountEl.textContent = `${len} / 500`;
            commentCountEl.classList.toggle('text-danger', len >= 450);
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
        if (commentInput) commentInput.value = '';
        if (commentCountEl) {
            commentCountEl.textContent = '0 / 500';
            commentCountEl.classList.remove('text-danger');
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
                    const pill = document.createElement('span');
                    pill.className = 'tc-rated-pill';
                    const star = document.createElement('i');
                    star.className = 'bi bi-star-fill tc-star';
                    star.setAttribute('aria-hidden', 'true');
                    const text = document.createElement('span');
                    text.textContent = `Rated ${rating}/5`;
                    pill.appendChild(star);
                    pill.appendChild(text);
                    container.replaceWith(pill);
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
