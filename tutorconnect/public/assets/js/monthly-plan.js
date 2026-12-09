/**
 * 4-step "Choose your monthly plan" configurator on /tutors/{id}.
 * - Server-authoritative preview (GET /api/tutors/{id}/subscription-preview)
 * - Atomic reservation (POST /api/subscriptions) with JSON.stringify payload
 * - Reusable actionable error renderer mapping server error_code -> icon + title + text + CTA button
 * - sessionStorage draft persistence (try/catch) across login/profile round-trips
 * Strict CSP: external JS only, zero innerHTML.
 */
(function () {
    'use strict';

    const card = document.getElementById('monthlyPlanCard');
    if (!card) return;

    const tutorId = Number(card.dataset.tutorId || 0);
    const previewUrl = card.dataset.previewUrl || '';
    const createUrl = card.dataset.createUrl || '/api/subscriptions';
    const loginUrl = card.dataset.loginUrl || '/login';
    const contactUrl = card.dataset.contactUrl || '/contact';
    const tutorsUrl = card.dataset.tutorsUrl || '/tutors';
    const dashboardUrl = card.dataset.dashboardUrl || '/tutor/dashboard';
    const isGuest = card.dataset.isGuest === '1';
    const isStudent = card.dataset.isStudent === '1';
    const isSelf = card.dataset.isSelf === '1';
    const minStart = card.dataset.minStart || '';
    const maxStart = card.dataset.maxStart || '';
    const draftStorageKey = `tc_monthly_draft_${tutorId}`;

    let plans = [];
    let weeklyTimesByPlan = {};
    try {
        plans = JSON.parse(card.dataset.plans || '[]');
    } catch (_) {
        plans = [];
    }
    try {
        weeklyTimesByPlan = JSON.parse(card.dataset.weeklyTimes || '{}');
    } catch (_) {
        weeklyTimesByPlan = {};
    }

    if (!Array.isArray(plans) || plans.length === 0) return;

    const DAY_ORDER = [6, 7, 1, 2, 3, 4, 5];
    const DAY_NAMES = {
        1: 'Monday',
        2: 'Tuesday',
        3: 'Wednesday',
        4: 'Thursday',
        5: 'Friday',
        6: 'Saturday',
        7: 'Sunday',
    };

    const errorHost = document.getElementById('planStepperError');
    const paceHintEl = document.getElementById('planPaceHint');
    const daysCountEl = document.getElementById('selectedDaysCountLabel');
    const weekdayChipsWrap = document.getElementById('planWeekdayChips');
    const noWeeklyAlert = document.getElementById('planNoWeeklyAlert');
    const dayTimesList = document.getElementById('selectedDayTimesList');
    const startDateInput = document.getElementById('planStartDateInput');

    const reviewLoading = document.getElementById('planReviewLoading');
    const reviewContent = document.getElementById('planReviewContent');
    const reviewAlert = document.getElementById('planReviewAlert');
    const reviewPlanSummary = document.getElementById('reviewPlanSummary');
    const reviewDateRange = document.getElementById('reviewDateRange');
    const reviewTotalPrice = document.getElementById('reviewTotalPrice');
    const reviewDatesList = document.getElementById('reviewDatesList');
    const reviewDatesToggleLabel = document.getElementById('reviewDatesToggleLabel');
    const reviewDatesDesktopLabel = document.getElementById('reviewDatesDesktopLabel');
    const reviewPolicyEl = document.getElementById('reviewCancellationPolicy');
    const continuePaymentBtn = document.getElementById('continueToPaymentBtn');

    const mobilePriceEl = document.getElementById('mobilePlanPrice');
    const mobileLabelEl = document.getElementById('mobilePlanLabel');
    const mobileContinueBtn = document.getElementById('mobilePlanContinueBtn');

    let currentStep = 1;
    const defaultPlanId = Number(card.dataset.defaultPlanId || 0);
    let selectedPlan = plans.find((p) => Number(p.id) === defaultPlanId) || plans[0];
    /** @type {Map<number, string>} */
    const selectedDayTimes = new Map();
    let lastPreview = null;
    let lastRetryFn = null;

    // -------------------------------------------------------------------------
    // sessionStorage draft persistence (try/catch safe)
    // -------------------------------------------------------------------------
    function saveDraft() {
        try {
            const days = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
            const times = days.map((d) => selectedDayTimes.get(d) || '');
            const draft = {
                planId: Number(selectedPlan?.id || 0),
                days,
                times,
                startDate: (startDateInput?.value || minStart).trim(),
                step: currentStep,
            };
            window.sessionStorage.setItem(draftStorageKey, JSON.stringify(draft));
        } catch (_) {}
    }

    function clearDraft() {
        try {
            window.sessionStorage.removeItem(draftStorageKey);
        } catch (_) {}
    }

    function restoreDraft() {
        let draft = null;
        try {
            const raw = window.sessionStorage.getItem(draftStorageKey);
            if (raw) draft = JSON.parse(raw);
        } catch (_) {
            draft = null;
        }
        if (!draft || typeof draft !== 'object') return false;

        if (draft.planId && !defaultPlanId) {
            const match = plans.find((p) => Number(p.id) === Number(draft.planId));
            if (match) selectedPlan = match;
        } else if (draft.planId) {
            const match = plans.find((p) => Number(p.id) === Number(draft.planId));
            if (match) selectedPlan = match;
        }

        // Sync selected plan radio UI
        card.querySelectorAll('.js-plan-option').forEach((btn) => {
            const active = Number(btn.dataset.planId || 0) === Number(selectedPlan.id);
            btn.classList.toggle('is-selected', active);
            btn.setAttribute('aria-checked', active ? 'true' : 'false');
        });

        const openByDay = getOpenTimesForPlan(selectedPlan.id);
        if (Array.isArray(draft.days) && Array.isArray(draft.times)) {
            selectedDayTimes.clear();
            draft.days.forEach((d, idx) => {
                const iso = Number(d);
                const t = String(draft.times[idx] || '');
                const validTimes = Array.isArray(openByDay[iso]) ? openByDay[iso] : [];
                if (validTimes.length > 0) {
                    selectedDayTimes.set(iso, validTimes.includes(t) ? t : validTimes[0]);
                }
            });
        }

        if (startDateInput && typeof draft.startDate === 'string' && draft.startDate) {
            if ((!minStart || draft.startDate >= minStart) && (!maxStart || draft.startDate <= maxStart)) {
                startDateInput.value = draft.startDate;
            }
        }

        refreshWeekdayChips();
        updateMobileBar();

        const targetStep = Number(draft.step || 1);
        if (targetStep >= 2 && selectedDayTimes.size >= 2) {
            setStep(Math.min(4, targetStep), false);
            return true;
        }
        return false;
    }

    // -------------------------------------------------------------------------
    // Reusable Actionable Error Component (DOM-safe, aria-live="polite")
    // -------------------------------------------------------------------------
    function clearActionError() {
        if (!errorHost) return;
        errorHost.replaceChildren();
        errorHost.classList.add('d-none');
    }

    /**
     * @param {{
     *   icon?: string,
     *   tone?: 'danger'|'warning'|'info',
     *   title: string,
     *   message: string,
     *   actionLabel?: string|null,
     *   actionUrl?: string|null,
     *   onAction?: (() => void)|null,
     *   secondaryLabel?: string|null,
     *   secondaryUrl?: string|null,
     * }} spec
     */
    function renderActionError(spec) {
        if (!errorHost) return;
        errorHost.replaceChildren();

        const tone = spec.tone || 'danger';
        const wrap = document.createElement('div');
        wrap.className = `tc-action-error tc-action-error-${tone}`;

        const row = document.createElement('div');
        row.className = 'd-flex align-items-start gap-3';

        const iconWrap = document.createElement('span');
        iconWrap.className = 'tc-action-error-icon flex-shrink-0';
        iconWrap.setAttribute('aria-hidden', 'true');
        const iconEl = document.createElement('i');
        iconEl.className = `bi ${spec.icon || 'bi-exclamation-circle-fill'}`;
        iconWrap.appendChild(iconEl);

        const body = document.createElement('div');
        body.className = 'min-w-0 flex-grow-1';

        const titleEl = document.createElement('div');
        titleEl.className = 'fw-bold tc-action-error-title mb-1';
        titleEl.textContent = spec.title || 'Action required';

        const msgEl = document.createElement('p');
        msgEl.className = 'small text-body-secondary mb-3';
        msgEl.textContent = spec.message || '';

        body.appendChild(titleEl);
        if (spec.message) body.appendChild(msgEl);

        if (spec.actionLabel || spec.secondaryLabel) {
            const actions = document.createElement('div');
            actions.className = 'd-flex flex-wrap align-items-center gap-2';

            if (spec.actionLabel) {
                if (spec.actionUrl && !spec.onAction) {
                    const linkBtn = document.createElement('a');
                    linkBtn.href = spec.actionUrl;
                    linkBtn.className = 'btn btn-primary btn-sm tc-touch-btn d-inline-flex align-items-center';
                    linkBtn.textContent = spec.actionLabel;
                    linkBtn.addEventListener('click', () => saveDraft());
                    actions.appendChild(linkBtn);
                } else {
                    const actBtn = document.createElement('button');
                    actBtn.type = 'button';
                    actBtn.className = 'btn btn-primary btn-sm tc-touch-btn';
                    actBtn.textContent = spec.actionLabel;
                    actBtn.addEventListener('click', () => {
                        if (typeof spec.onAction === 'function') {
                            spec.onAction();
                        } else if (spec.actionUrl) {
                            saveDraft();
                            window.location.href = spec.actionUrl;
                        }
                    });
                    actions.appendChild(actBtn);
                }
            }

            if (spec.secondaryLabel && spec.secondaryUrl) {
                const secLink = document.createElement('a');
                secLink.href = spec.secondaryUrl;
                secLink.className = 'btn btn-link btn-sm text-decoration-none px-1 tc-touch-btn d-inline-flex align-items-center';
                secLink.textContent = spec.secondaryLabel;
                actions.appendChild(secLink);
            }

            body.appendChild(actions);
        }

        row.appendChild(iconWrap);
        row.appendChild(body);
        wrap.appendChild(row);
        errorHost.appendChild(wrap);
        errorHost.classList.remove('d-none');
    }

    function focusFieldForError(field) {
        clearActionError();
        if (field === 'plan') {
            setStep(1, false);
            card.querySelector('.js-plan-option')?.focus();
        } else if (field === 'start_date') {
            setStep(3, false);
            if (startDateInput) {
                startDateInput.classList.add('is-invalid');
                startDateInput.focus();
                startDateInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        } else {
            setStep(2, false);
            weekdayChipsWrap?.querySelector('.js-weekday-chip:not(:disabled)')?.focus();
            weekdayChipsWrap?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    /**
     * Map structured server error payload ({error_code, action_url, action_label, conflicts, focus_field})
     * into a friendly, actionable error card.
     */
    function handleStructuredError(message, data, retryFn) {
        const d = (data && typeof data === 'object') ? data : {};
        const code = String(d.error_code || 'server_error');
        lastRetryFn = typeof retryFn === 'function' ? retryFn : null;

        switch (code) {
            case 'not_logged_in':
                renderActionError({
                    icon: 'bi-box-arrow-in-right',
                    tone: 'info',
                    title: 'Log in to continue',
                    message: message || 'Please log in as a student to reserve your monthly plan.',
                    actionLabel: d.action_label || 'Log in to continue',
                    actionUrl: d.action_url || loginUrl,
                });
                return;

            case 'wrong_role':
                renderActionError({
                    icon: 'bi-person-lock',
                    tone: 'info',
                    title: 'Only students can subscribe',
                    message: message || 'Switch to a student account to subscribe to a monthly plan.',
                    actionLabel: d.action_label || 'Go to my dashboard',
                    actionUrl: d.action_url || dashboardUrl,
                });
                return;

            case 'profile_incomplete':
                renderActionError({
                    icon: 'bi-person-exclamation',
                    tone: 'warning',
                    title: 'Complete your profile first',
                    message: message || 'Add your missing profile details before subscribing. Your choices will be waiting when you return.',
                    actionLabel: d.action_label || 'Complete profile',
                    actionUrl: d.action_url || '/profile',
                });
                return;

            case 'plan_not_found':
            case 'plan_disabled':
                renderActionError({
                    icon: 'bi-tag',
                    tone: 'warning',
                    title: 'This plan is no longer available',
                    message: message || 'The tutor updated or paused this plan. Reload to pick another active plan.',
                    actionLabel: d.action_label || 'Choose another plan',
                    onAction: () => {
                        clearDraft();
                        setStep(1, false);
                        window.location.reload();
                    },
                });
                return;

            case 'tutor_not_bookable':
                renderActionError({
                    icon: 'bi-calendar-x',
                    tone: 'warning',
                    title: 'This tutor is not accepting new students',
                    message: message || 'Explore other verified tutors teaching the same subject.',
                    actionLabel: d.action_label || 'Find other tutors',
                    actionUrl: d.action_url || tutorsUrl,
                });
                return;

            case 'own_profile':
                renderActionError({
                    icon: 'bi-person-badge',
                    tone: 'info',
                    title: 'This is your profile',
                    message: message || 'Manage your monthly plans from your tutor workspace.',
                    actionLabel: d.action_label || 'Edit plans',
                    actionUrl: d.action_url || '/tutor/plans',
                });
                return;

            case 'already_subscribed':
                renderActionError({
                    icon: 'bi-calendar2-check',
                    tone: 'info',
                    title: 'You already have an active plan',
                    message: message || 'Open your existing monthly subscription with this tutor.',
                    actionLabel: d.action_label || 'Open my subscription',
                    actionUrl: d.action_url || '/student/subscriptions',
                });
                return;

            case 'pending_payment_exists':
                renderActionError({
                    icon: 'bi-hourglass-split',
                    tone: 'warning',
                    title: 'Unpaid checkout already in progress',
                    message: message || 'Continue to payment to confirm your reserved slots before the 15-minute hold expires.',
                    actionLabel: d.action_label || 'Continue to payment',
                    actionUrl: d.action_url || '/student/subscriptions',
                });
                return;

            case 'slot_conflict': {
                const conflicts = Array.isArray(d.conflicts) ? d.conflicts : [];
                const conflictDates = conflicts
                    .map((c) => `${c.day_short || ''} ${c.date} (${c.start_time})`)
                    .join(', ');
                renderActionError({
                    icon: 'bi-calendar-event',
                    tone: 'danger',
                    title: 'Some dates are no longer available',
                    message: conflictDates
                        ? `Conflicts on: ${conflictDates}. Pick another day or start time — your other choices are kept.`
                        : (message || 'One or more chosen dates were just taken.'),
                    actionLabel: d.action_label || 'Change days/times',
                    onAction: () => {
                        clearActionError();
                        setStep(2, false);
                    },
                });
                if (continuePaymentBtn) continuePaymentBtn.disabled = true;
                return;
            }

            case 'validation_error':
                renderActionError({
                    icon: 'bi-pencil-square',
                    tone: 'warning',
                    title: 'Please check your selection',
                    message: message || 'One of your schedule choices needs adjustment.',
                    actionLabel: d.action_label || 'Fix this',
                    onAction: () => focusFieldForError(String(d.focus_field || 'days')),
                });
                return;

            default:
                renderActionError({
                    icon: 'bi-exclamation-triangle-fill',
                    tone: 'danger',
                    title: 'Something went wrong',
                    message: message || 'We could not process your request right now. Please try again.',
                    actionLabel: 'Try again',
                    onAction: () => {
                        clearActionError();
                        if (lastRetryFn) lastRetryFn();
                    },
                    secondaryLabel: 'Contact support',
                    secondaryUrl: contactUrl,
                });
        }
    }

    function getOpenTimesForPlan(planId) {
        return weeklyTimesByPlan[String(planId)] || {};
    }

    function updateMobileBar() {
        if (!selectedPlan) return;
        if (mobilePriceEl) {
            mobilePriceEl.textContent = selectedPlan.price_formatted || `৳${selectedPlan.price}`;
        }
        if (mobileLabelEl) {
            mobileLabelEl.textContent = `${selectedPlan.classes_per_month} classes / month`;
        }
        if (mobileContinueBtn) {
            if (currentStep === 4) {
                mobileContinueBtn.textContent = isGuest ? 'Log in' : 'Continue to payment';
            } else {
                mobileContinueBtn.textContent = 'Continue';
            }
        }
    }

    function updatePaceHint() {
        if (!paceHintEl || !selectedPlan) return;
        const cpm = Number(selectedPlan.classes_per_month || 12);
        const count = selectedDayTimes.size;
        if (count >= 2) {
            const approxWeeks = Math.ceil(cpm / count);
            paceHintEl.textContent = `${cpm} classes across ${count} days/week ≈ ${approxWeeks} weeks (max 42 days).`;
        } else {
            const suggested = cpm === 15 ? 4 : 3;
            paceHintEl.textContent = `${cpm} classes = about ${suggested} days a week for 4 weeks.`;
        }
    }

    function refreshWeekdayChips() {
        if (!weekdayChipsWrap || !selectedPlan) return;
        const openByDay = getOpenTimesForPlan(selectedPlan.id);
        let availableDayCount = 0;

        weekdayChipsWrap.querySelectorAll('.js-weekday-chip').forEach((btn) => {
            const iso = Number(btn.dataset.isoDay || 0);
            const times = Array.isArray(openByDay[iso]) ? openByDay[iso] : [];
            const hasTimes = times.length > 0;
            if (hasTimes) availableDayCount++;

            btn.disabled = !hasTimes;
            btn.setAttribute('aria-disabled', hasTimes ? 'false' : 'true');
            btn.classList.toggle('is-unavailable', !hasTimes);

            if (!hasTimes && selectedDayTimes.has(iso)) {
                selectedDayTimes.delete(iso);
            } else if (hasTimes && selectedDayTimes.has(iso)) {
                const chosen = selectedDayTimes.get(iso);
                if (!times.includes(chosen)) {
                    selectedDayTimes.set(iso, times[0]);
                }
            }

            const isSelected = selectedDayTimes.has(iso);
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        });

        if (noWeeklyAlert) {
            noWeeklyAlert.classList.toggle('d-none', availableDayCount > 0);
        }
        renderSelectedDayTimeSelects();
    }

    function renderSelectedDayTimeSelects() {
        if (!dayTimesList || !selectedPlan) return;
        const openByDay = getOpenTimesForPlan(selectedPlan.id);
        dayTimesList.replaceChildren();

        const orderedSelected = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
        if (daysCountEl) {
            daysCountEl.textContent = `${orderedSelected.length} selected`;
        }
        updatePaceHint();

        orderedSelected.forEach((iso) => {
            const times = Array.isArray(openByDay[iso]) ? openByDay[iso] : [];
            const currentVal = selectedDayTimes.get(iso) || times[0] || '';
            selectedDayTimes.set(iso, currentVal);

            const row = document.createElement('div');
            row.className = 'tc-day-time-row';

            const label = document.createElement('label');
            label.className = 'small fw-semibold mb-0';
            label.setAttribute('for', `dayTimeSelect_${iso}`);
            label.textContent = DAY_NAMES[iso] || `Day ${iso}`;

            const sel = document.createElement('select');
            sel.id = `dayTimeSelect_${iso}`;
            sel.className = 'form-select form-select-sm tc-day-time-select';
            sel.dataset.isoDay = String(iso);
            sel.setAttribute('aria-label', `${DAY_NAMES[iso] || 'Day'} start time (GMT+6)`);

            times.forEach((t) => {
                const opt = document.createElement('option');
                opt.value = t;
                opt.textContent = `${t} GMT+6`;
                if (t === currentVal) opt.selected = true;
                sel.appendChild(opt);
            });

            sel.addEventListener('change', () => {
                selectedDayTimes.set(iso, sel.value);
                lastPreview = null;
                saveDraft();
            });

            row.appendChild(label);
            row.appendChild(sel);
            dayTimesList.appendChild(row);
        });
    }

    function validateStep(step) {
        clearActionError();
        if (startDateInput) startDateInput.classList.remove('is-invalid');

        if (step === 1) {
            if (!selectedPlan || !selectedPlan.id) {
                handleStructuredError('Please choose a monthly plan first.', { error_code: 'validation_error', focus_field: 'plan' });
                return false;
            }
            return true;
        }
        if (step === 2) {
            if (selectedDayTimes.size < 2 || selectedDayTimes.size > 5) {
                handleStructuredError('Please pick between 2 and 5 weekly days.', { error_code: 'validation_error', focus_field: 'days' });
                return false;
            }
            for (const [, timeVal] of selectedDayTimes.entries()) {
                if (!timeVal) {
                    handleStructuredError('Please choose a start time for every selected day.', { error_code: 'validation_error', focus_field: 'days' });
                    return false;
                }
            }
            return true;
        }
        if (step === 3) {
            const val = (startDateInput?.value || '').trim();
            if (!val) {
                handleStructuredError('Please choose a start date.', { error_code: 'validation_error', focus_field: 'start_date' });
                return false;
            }
            if ((minStart && val < minStart) || (maxStart && val > maxStart)) {
                handleStructuredError(`Start date must be between ${minStart} and ${maxStart}.`, { error_code: 'validation_error', focus_field: 'start_date' });
                return false;
            }
            return true;
        }
        return true;
    }

    function setStep(targetStep, persist = true) {
        const clamped = Math.max(1, Math.min(4, targetStep));
        currentStep = clamped;
        clearActionError();

        card.querySelectorAll('[data-step-pane]').forEach((pane) => {
            const num = Number(pane.dataset.stepPane || 0);
            pane.classList.toggle('d-none', num !== currentStep);
        });

        card.querySelectorAll('[data-step-indicator]').forEach((li) => {
            const num = Number(li.dataset.stepIndicator || 0);
            li.classList.toggle('is-active', num === currentStep);
            li.classList.toggle('is-done', num < currentStep);
            const btn = li.querySelector('.js-step-jump');
            if (btn) {
                if (num === currentStep) {
                    btn.setAttribute('aria-current', 'step');
                } else {
                    btn.removeAttribute('aria-current');
                }
            }
        });

        updateMobileBar();
        if (persist) saveDraft();

        if (currentStep === 4) {
            loadServerPreview();
        }
    }

    function buildQueryParams() {
        const orderedDays = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
        const times = orderedDays.map((d) => selectedDayTimes.get(d) || '');
        return new URLSearchParams({
            plan: String(selectedPlan.id),
            days: orderedDays.join(','),
            times: times.join(','),
            start: (startDateInput?.value || minStart).trim(),
        });
    }

    async function loadServerPreview() {
        if (!previewUrl || !selectedPlan) return;
        lastPreview = null;
        clearActionError();

        if (reviewLoading) reviewLoading.classList.remove('d-none');
        if (reviewContent) reviewContent.classList.add('d-none');
        if (reviewAlert) {
            reviewAlert.textContent = '';
            reviewAlert.classList.add('d-none');
        }
        if (continuePaymentBtn) continuePaymentBtn.disabled = true;

        try {
            const params = buildQueryParams();
            const res = await fetch(`${previewUrl}?${params.toString()}`, {
                method: 'GET',
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const payload = await res.json().catch(() => null);
            if (!res.ok || !payload || !payload.success || !payload.data) {
                handleStructuredError(
                    payload?.message || 'Could not generate schedule preview.',
                    payload?.data || { error_code: 'server_error' },
                    loadServerPreview
                );
                return;
            }

            const data = payload.data;
            lastPreview = data;

            if (reviewPlanSummary) {
                reviewPlanSummary.textContent = `${data.plan.classes_per_month} classes · ${data.plan.session_minutes} min (${data.plan.per_class_formatted}/class)`;
            }
            if (reviewDateRange) {
                reviewDateRange.textContent = data.end_date_label
                    ? `${data.start_date_label} → ${data.end_date_label}`
                    : data.start_date_label;
            }
            if (reviewTotalPrice) {
                reviewTotalPrice.textContent = data.total_price_formatted;
            }
            if (reviewPolicyEl) {
                reviewPolicyEl.textContent = data.cancellation_policy || '';
            }

            if (reviewDatesList) {
                reviewDatesList.replaceChildren();
                const sessions = Array.isArray(data.sessions) ? data.sessions : [];
                sessions.forEach((s) => {
                    const li = document.createElement('li');
                    li.className = `tc-review-date-item${s.conflict ? ' is-conflict' : ''}`;

                    const left = document.createElement('div');
                    left.className = 'd-flex align-items-center gap-2 min-w-0';

                    const idxBadge = document.createElement('span');
                    idxBadge.className = 'tc-review-date-idx';
                    idxBadge.textContent = String(s.index);

                    const dateText = document.createElement('span');
                    dateText.className = 'text-truncate';
                    dateText.textContent = `${s.day_label} · ${s.start_time}–${s.end_time}`;

                    left.appendChild(idxBadge);
                    left.appendChild(dateText);
                    li.appendChild(left);

                    if (s.conflict) {
                        const badge = document.createElement('span');
                        badge.className = 'badge tc-badge-cancelled flex-shrink-0';
                        badge.textContent = 'Conflict';
                        badge.title = s.conflict_reason || 'Unavailable';
                        li.appendChild(badge);
                    }

                    reviewDatesList.appendChild(li);
                });

                const totalShown = sessions.length;
                const conflictLabel = data.conflict_count > 0 ? ` (${data.conflict_count} conflict${data.conflict_count > 1 ? 's' : ''})` : '';
                if (reviewDatesToggleLabel) {
                    reviewDatesToggleLabel.textContent = `View all ${totalShown} class dates${conflictLabel}`;
                }
                if (reviewDatesDesktopLabel) {
                    reviewDatesDesktopLabel.textContent = `Class dates (${totalShown} of ${data.classes_total}, GMT+6)`;
                }
            }

            if (data.span_exceeded) {
                handleStructuredError(
                    `Only ${data.generated_count} of ${data.classes_total} classes fit within ${data.max_span_days} days. Pick more weekly days to fit all classes.`,
                    { error_code: 'validation_error', focus_field: 'days', action_label: 'Change days/times' }
                );
            } else if (data.has_conflicts) {
                handleStructuredError(
                    'Some of your chosen dates have a schedule conflict.',
                    { error_code: 'slot_conflict', conflicts: data.conflicts || [], action_label: 'Change days/times' }
                );
            }

            const canProceed = Boolean(data.can_continue) && (isGuest || (isStudent && !isSelf));
            if (continuePaymentBtn) {
                continuePaymentBtn.disabled = !canProceed;
            }
            if (reviewContent) reviewContent.classList.remove('d-none');
        } catch (_) {
            handleStructuredError(
                'We could not check schedule availability right now.',
                { error_code: 'server_error' },
                loadServerPreview
            );
        } finally {
            if (reviewLoading) reviewLoading.classList.add('d-none');
        }
    }

    async function submitSubscription() {
        if (isGuest) {
            saveDraft();
            window.location.href = loginUrl;
            return;
        }
        if (!isStudent || isSelf) {
            handleStructuredError(
                isSelf ? 'This is your tutor profile.' : 'Only student accounts can subscribe to a monthly plan.',
                { error_code: isSelf ? 'own_profile' : 'wrong_role', action_url: isSelf ? '/tutor/plans' : dashboardUrl }
            );
            return;
        }
        if (!lastPreview || !lastPreview.can_continue) return;

        clearActionError();
        const orderedDays = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
        const times = orderedDays.map((d) => selectedDayTimes.get(d) || '');
        const startDate = (startDateInput?.value || minStart).trim();

        saveDraft();
        window.setButtonLoading?.(continuePaymentBtn, true, 'Reserving…');
        try {
            const res = await window.apiFetch(createUrl, {
                method: 'POST',
                body: JSON.stringify({
                    tutor_id: tutorId,
                    plan_id: Number(selectedPlan.id),
                    days: orderedDays,
                    times,
                    start_date: startDate,
                }),
                suppressErrorToast: true,
            });
            if (res?.data?.checkout_url) {
                clearDraft();
                window.location.href = res.data.checkout_url;
                return;
            }
            window.setButtonLoading?.(continuePaymentBtn, false);
        } catch (err) {
            window.setButtonLoading?.(continuePaymentBtn, false);
            const errData = err?.payload?.data || err?.data || { error_code: 'server_error' };
            handleStructuredError(err?.message || 'Could not reserve your schedule.', errData, submitSubscription);
        }
    }

    // Event bindings
    card.querySelectorAll('.js-plan-option').forEach((btn) => {
        btn.addEventListener('click', () => {
            const pid = Number(btn.dataset.planId || 0);
            const found = plans.find((p) => Number(p.id) === pid);
            if (!found) return;
            selectedPlan = found;
            lastPreview = null;

            card.querySelectorAll('.js-plan-option').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('is-selected', active);
                other.setAttribute('aria-checked', active ? 'true' : 'false');
            });

            refreshWeekdayChips();
            updateMobileBar();
            saveDraft();
        });
    });

    if (weekdayChipsWrap) {
        weekdayChipsWrap.addEventListener('click', (e) => {
            const btn = e.target.closest('.js-weekday-chip');
            if (!btn || btn.disabled) return;

            const iso = Number(btn.dataset.isoDay || 0);
            if (!iso) return;
            clearActionError();
            lastPreview = null;

            if (selectedDayTimes.has(iso)) {
                selectedDayTimes.delete(iso);
            } else {
                if (selectedDayTimes.size >= 5) {
                    handleStructuredError('You can pick at most 5 weekly days.', { error_code: 'validation_error', focus_field: 'days' });
                    return;
                }
                const openByDay = getOpenTimesForPlan(selectedPlan.id);
                const times = Array.isArray(openByDay[iso]) ? openByDay[iso] : [];
                if (times.length === 0) return;
                selectedDayTimes.set(iso, times[0]);
            }

            const isSelected = selectedDayTimes.has(iso);
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            renderSelectedDayTimeSelects();
            saveDraft();
        });
    }

    startDateInput?.addEventListener('change', () => {
        startDateInput.classList.remove('is-invalid');
        lastPreview = null;
        saveDraft();
    });

    card.querySelectorAll('.js-step-next').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = Number(btn.dataset.nextStep || currentStep + 1);
            if (!validateStep(currentStep)) return;
            setStep(next);
        });
    });

    card.querySelectorAll('.js-step-prev').forEach((btn) => {
        btn.addEventListener('click', () => {
            const prev = Number(btn.dataset.prevStep || currentStep - 1);
            setStep(prev);
        });
    });

    card.querySelectorAll('.js-step-jump').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = Number(btn.dataset.stepTarget || 1);
            if (target === currentStep) return;
            if (target < currentStep) {
                setStep(target);
                return;
            }
            for (let s = currentStep; s < target; s++) {
                if (!validateStep(s)) return;
            }
            setStep(target);
        });
    });

    if (continuePaymentBtn) {
        continuePaymentBtn.addEventListener('click', () => {
            if (continuePaymentBtn.disabled) return;
            submitSubscription();
        });
    }

    if (mobileContinueBtn) {
        mobileContinueBtn.addEventListener('click', () => {
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (currentStep < 4) {
                if (validateStep(currentStep)) {
                    setStep(currentStep + 1);
                }
            } else if (continuePaymentBtn && !continuePaymentBtn.disabled) {
                submitSubscription();
            }
        });
    }

    // Initialize & restore any saved draft from sessionStorage
    refreshWeekdayChips();
    updateMobileBar();
    restoreDraft();
})();
