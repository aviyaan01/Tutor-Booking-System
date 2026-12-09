/**
 * Subscription management interactions (/student/subscriptions, /tutor/subscriptions, dashboards):
 * - Live countdowns for next subscription class
 * - Tutor "Mark completed" action
 * - Student/Tutor single-class reschedule modal (fetches open times from server)
 * - Student/Tutor cancel subscription modal (simulated refund display + required reason)
 */
(function () {
    'use strict';

    // 1. Live countdowns (updates every 30s)
    function updateCountdowns() {
        const nodes = document.querySelectorAll('.js-sub-countdown[data-start-iso]');
        const nowMs = Date.now();
        nodes.forEach((el) => {
            const iso = el.dataset.startIso || '';
            const startMs = Date.parse(iso);
            if (Number.isNaN(startMs)) return;
            const diffMin = Math.round((startMs - nowMs) / 60000);
            if (diffMin <= 0) {
                el.textContent = 'Starting now';
            } else if (diffMin < 60) {
                el.textContent = `Starts in ${diffMin} min`;
            } else if (diffMin < 1440) {
                const hrs = Math.floor(diffMin / 60);
                const rem = diffMin % 60;
                el.textContent = rem > 0 ? `Starts in ${hrs}h ${rem}m` : `Starts in ${hrs}h`;
            } else {
                const days = Math.floor(diffMin / 1440);
                const hrs = Math.floor((diffMin % 1440) / 60);
                el.textContent = hrs > 0 ? `Starts in ${days}d ${hrs}h` : `Starts in ${days}d`;
            }
        });
    }

    updateCountdowns();
    setInterval(updateCountdowns, 30000);

    const root = document.getElementById('subscriptionsManagerRoot');
    if (!root) return;

    const apiBase = root.dataset.apiBase || '/api/subscriptions';
    const openTimesBase = root.dataset.openTimesBase || '/api/tutors';

    // 2. Tutor "Mark completed" button
    root.addEventListener('click', async (e) => {
        const compBtn = e.target.closest('.js-complete-sub-session');
        if (!compBtn || compBtn.disabled) return;

        const subId = Number(compBtn.dataset.subId || 0);
        const bookingId = Number(compBtn.dataset.bookingId || 0);
        if (!subId || !bookingId) return;

        window.setButtonLoading?.(compBtn, true, 'Saving…');
        try {
            const res = await window.apiFetch(`${apiBase}/${subId}/sessions/${bookingId}/complete`, {
                method: 'POST',
                body: {},
                silentError: true,
            });
            window.showToast?.(res?.message || 'Class marked completed.', 'success');
            window.location.reload();
        } catch (err) {
            window.setButtonLoading?.(compBtn, false);
            window.showToast?.(err?.message || 'Could not mark class completed.', 'danger');
        }
    });

    // 3. Reschedule Modal
    const reschedModalEl = document.getElementById('subRescheduleModal');
    const reschedForm = document.getElementById('subRescheduleForm');
    const reschedDateInput = document.getElementById('rescheduleDateInput');
    const reschedTimeSelect = document.getElementById('rescheduleTimeSelect');
    const reschedTimesStatus = document.getElementById('rescheduleTimesStatus');
    const reschedContext = document.getElementById('subRescheduleContext');
    const reschedHint = document.getElementById('reschedulePeriodHint');
    const reschedErr = document.getElementById('subRescheduleError');
    const reschedSubmitBtn = document.getElementById('subRescheduleSubmitBtn');

    let activeResched = null;

    function setReschedError(msg) {
        if (!reschedErr) return;
        if (!msg) {
            reschedErr.textContent = '';
            reschedErr.classList.add('d-none');
            return;
        }
        reschedErr.textContent = msg;
        reschedErr.classList.remove('d-none');
    }

    async function loadOpenTimesForDate(dateVal) {
        if (!activeResched || !reschedTimeSelect) return;
        setReschedError('');
        reschedTimeSelect.disabled = true;
        if (reschedSubmitBtn) reschedSubmitBtn.disabled = true;
        reschedTimeSelect.replaceChildren();
        const loadingOpt = document.createElement('option');
        loadingOpt.value = '';
        loadingOpt.textContent = 'Loading open times…';
        reschedTimeSelect.appendChild(loadingOpt);
        if (reschedTimesStatus) reschedTimesStatus.textContent = '';

        try {
            const params = new URLSearchParams({
                date: dateVal,
                minutes: String(activeResched.minutes || 60),
            });
            const res = await fetch(`${openTimesBase}/${activeResched.tutorId}/open-times?${params.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const payload = await res.json().catch(() => null);
            const times = Array.isArray(payload?.data?.times) ? payload.data.times : [];

            reschedTimeSelect.replaceChildren();
            if (times.length === 0) {
                const noneOpt = document.createElement('option');
                noneOpt.value = '';
                noneOpt.textContent = 'No open times on this date';
                reschedTimeSelect.appendChild(noneOpt);
                if (reschedTimesStatus) reschedTimesStatus.textContent = 'Try another date inside the subscription period.';
                return;
            }

            times.forEach((t) => {
                const opt = document.createElement('option');
                opt.value = t;
                opt.textContent = `${t} GMT+6`;
                reschedTimeSelect.appendChild(opt);
            });
            reschedTimeSelect.disabled = false;
            if (reschedSubmitBtn) reschedSubmitBtn.disabled = false;
            if (reschedTimesStatus) reschedTimesStatus.textContent = `${times.length} open start time(s) available.`;
        } catch (_) {
            setReschedError('Could not load open times for that date.');
        }
    }

    root.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-open-reschedule');
        if (!btn || !reschedModalEl) return;

        activeResched = {
            subId: Number(btn.dataset.subId || 0),
            bookingId: Number(btn.dataset.bookingId || 0),
            tutorId: Number(btn.dataset.tutorId || 0),
            minutes: Number(btn.dataset.minutes || 60),
            startBound: btn.dataset.startBound || '',
            endBound: btn.dataset.endBound || '',
            currentLabel: btn.dataset.currentLabel || '',
        };

        setReschedError('');
        if (reschedContext) {
            reschedContext.textContent = `Moving class currently on ${activeResched.currentLabel} (GMT+6).`;
        }
        if (reschedHint) {
            reschedHint.textContent = `Allowed range: ${activeResched.startBound} to ${activeResched.endBound}.`;
        }
        if (reschedDateInput) {
            reschedDateInput.min = activeResched.startBound;
            reschedDateInput.max = activeResched.endBound;
            reschedDateInput.value = '';
        }
        if (reschedTimeSelect) {
            reschedTimeSelect.disabled = true;
            reschedTimeSelect.replaceChildren();
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Pick a date first…';
            reschedTimeSelect.appendChild(opt);
        }
        if (reschedTimesStatus) reschedTimesStatus.textContent = '';
        if (reschedSubmitBtn) reschedSubmitBtn.disabled = true;

        window.bootstrap?.Modal?.getOrCreateInstance(reschedModalEl).show();
    });

    reschedDateInput?.addEventListener('change', () => {
        const val = (reschedDateInput.value || '').trim();
        if (val) loadOpenTimesForDate(val);
    });

    reschedForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!activeResched) return;
        setReschedError('');

        const dateVal = (reschedDateInput?.value || '').trim();
        const timeVal = (reschedTimeSelect?.value || '').trim();
        if (!dateVal || !timeVal) {
            setReschedError('Please choose both a date and an open start time.');
            return;
        }

        window.setButtonLoading?.(reschedSubmitBtn, true, 'Rescheduling…');
        try {
            const res = await window.apiFetch(
                `${apiBase}/${activeResched.subId}/sessions/${activeResched.bookingId}/reschedule`,
                {
                    method: 'POST',
                    body: { date: dateVal, start_time: timeVal },
                    silentError: true,
                }
            );
            window.showToast?.(res?.message || 'Class rescheduled.', 'success');
            window.location.reload();
        } catch (err) {
            window.setButtonLoading?.(reschedSubmitBtn, false);
            setReschedError(err?.message || 'Could not reschedule this class.');
        }
    });

    // 4. Cancel Subscription Modal
    const cancelModalEl = document.getElementById('subCancelModal');
    const cancelForm = document.getElementById('subCancelForm');
    const cancelRemEl = document.getElementById('cancelRemainingClasses');
    const cancelRefEl = document.getElementById('cancelSimulatedRefund');
    const cancelReasonInput = document.getElementById('cancelReasonInput');
    const cancelErr = document.getElementById('subCancelError');
    const cancelSubmitBtn = document.getElementById('subCancelSubmitBtn');

    let activeCancelSubId = 0;

    function setCancelError(msg) {
        if (!cancelErr) return;
        if (!msg) {
            cancelErr.textContent = '';
            cancelErr.classList.add('d-none');
            return;
        }
        cancelErr.textContent = msg;
        cancelErr.classList.remove('d-none');
    }

    root.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-open-cancel-sub');
        if (!btn || !cancelModalEl) return;

        activeCancelSubId = Number(btn.dataset.subId || 0);
        setCancelError('');
        if (cancelRemEl) cancelRemEl.textContent = btn.dataset.remaining || '0';
        if (cancelRefEl) cancelRefEl.textContent = btn.dataset.refund || '৳0';
        if (cancelReasonInput) cancelReasonInput.value = '';

        window.bootstrap?.Modal?.getOrCreateInstance(cancelModalEl).show();
    });

    cancelForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!activeCancelSubId) return;
        setCancelError('');

        const reason = (cancelReasonInput?.value || '').trim();
        if (reason.length < 5) {
            setCancelError('Please provide a reason (at least 5 characters).');
            return;
        }

        window.setButtonLoading?.(cancelSubmitBtn, true, 'Cancelling…');
        try {
            const res = await window.apiFetch(`${apiBase}/${activeCancelSubId}/cancel`, {
                method: 'POST',
                body: { reason },
                silentError: true,
            });
            window.showToast?.(res?.message || 'Subscription cancelled.', 'success');
            window.location.reload();
        } catch (err) {
            window.setButtonLoading?.(cancelSubmitBtn, false);
            setCancelError(err?.message || 'Could not cancel subscription.');
        }
    });

    // 5. Completed Subscription Review Modal
    const reviewModalEl = document.getElementById('subReviewModal');
    const reviewForm = document.getElementById('subReviewForm');
    const reviewContext = document.getElementById('subReviewContext');
    const reviewRating = document.getElementById('subReviewRating');
    const reviewComment = document.getElementById('subReviewComment');
    const reviewErr = document.getElementById('subReviewError');
    const reviewSubmitBtn = document.getElementById('subReviewSubmitBtn');
    const reviewUrl = root.dataset.reviewUrl || '/api/reviews';
    let activeReviewSubId = 0;

    root.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-open-sub-review');
        if (!btn || !reviewModalEl) return;
        activeReviewSubId = Number(btn.dataset.subId || 0);
        if (reviewContext) {
            reviewContext.textContent = `Share your experience from your completed monthly plan with ${btn.dataset.tutorName || 'your tutor'}.`;
        }
        if (reviewErr) {
            reviewErr.textContent = '';
            reviewErr.classList.add('d-none');
        }
        if (reviewRating) reviewRating.value = '5';
        if (reviewComment) reviewComment.value = '';
        window.bootstrap?.Modal?.getOrCreateInstance(reviewModalEl).show();
    });

    reviewForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!activeReviewSubId) return;
        if (reviewErr) {
            reviewErr.textContent = '';
            reviewErr.classList.add('d-none');
        }

        window.setButtonLoading?.(reviewSubmitBtn, true, 'Submitting…');
        try {
            const res = await window.apiFetch(reviewUrl, {
                method: 'POST',
                body: {
                    subscription_id: activeReviewSubId,
                    rating: Number(reviewRating?.value || 5),
                    comment: (reviewComment?.value || '').trim(),
                },
                silentError: true,
            });
            window.showToast?.(res?.message || 'Thank you for your review!', 'success');
            window.location.reload();
        } catch (err) {
            window.setButtonLoading?.(reviewSubmitBtn, false);
            if (reviewErr) {
                reviewErr.textContent = err?.message || 'Could not submit review.';
                reviewErr.classList.remove('d-none');
            }
        }
    });
})();
