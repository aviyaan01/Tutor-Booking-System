/**
 * 4-step "Choose your monthly plan" configurator on /tutors/{id}.
 * Strict CSP: external JS only, safe DOM construction, server-authoritative preview.
 */
(function () {
    'use strict';

    const card = document.getElementById('monthlyPlanCard');
    if (!card) return;

    const tutorId = Number(card.dataset.tutorId || 0);
    const previewUrl = card.dataset.previewUrl || '';
    const createUrl = card.dataset.createUrl || '/api/subscriptions';
    const loginUrl = card.dataset.loginUrl || '/login';
    const isGuest = card.dataset.isGuest === '1';
    const isStudent = card.dataset.isStudent === '1';
    const isSelf = card.dataset.isSelf === '1';
    const minStart = card.dataset.minStart || '';
    const maxStart = card.dataset.maxStart || '';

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

    // Sat..Fri display order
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

    const errorEl = document.getElementById('planStepperError');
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
    /** @type {Map<number, string>} isoDay => HH:MM */
    const selectedDayTimes = new Map();
    let lastPreview = null;

    function showError(msg) {
        if (!errorEl) return;
        if (!msg) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
            return;
        }
        errorEl.textContent = msg;
        errorEl.classList.remove('d-none');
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
            });

            row.appendChild(label);
            row.appendChild(sel);
            dayTimesList.appendChild(row);
        });
    }

    function validateStep(step) {
        showError('');
        if (step === 1) {
            if (!selectedPlan || !selectedPlan.id) {
                showError('Please choose a monthly plan.');
                return false;
            }
            return true;
        }
        if (step === 2) {
            if (selectedDayTimes.size < 2 || selectedDayTimes.size > 5) {
                showError('Please pick between 2 and 5 weekly days.');
                return false;
            }
            for (const [, timeVal] of selectedDayTimes.entries()) {
                if (!timeVal) {
                    showError('Please choose a start time for every selected day.');
                    return false;
                }
            }
            return true;
        }
        if (step === 3) {
            const val = (startDateInput?.value || '').trim();
            if (!val) {
                showError('Please choose a start date.');
                return false;
            }
            if ((minStart && val < minStart) || (maxStart && val > maxStart)) {
                showError(`Start date must be between ${minStart} and ${maxStart}.`);
                return false;
            }
            return true;
        }
        return true;
    }

    function setStep(targetStep) {
        const clamped = Math.max(1, Math.min(4, targetStep));
        currentStep = clamped;
        showError('');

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

        if (currentStep === 4) {
            loadServerPreview();
        }
    }

    function buildQueryParams() {
        const orderedDays = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
        const times = orderedDays.map((d) => selectedDayTimes.get(d) || '');
        const params = new URLSearchParams({
            plan: String(selectedPlan.id),
            days: orderedDays.join(','),
            times: times.join(','),
            start: (startDateInput?.value || minStart).trim(),
        });
        return params;
    }

    async function loadServerPreview() {
        if (!previewUrl || !selectedPlan) return;
        lastPreview = null;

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
                throw new Error(payload?.message || 'Could not generate schedule preview.');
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

            // Render exact chronological dates list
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

            // Conflict or 42-day span warnings
            const warnings = [];
            if (data.span_exceeded) {
                warnings.push(
                    `Only ${data.generated_count} of ${data.classes_total} classes fit within ${data.max_span_days} days. Please pick more weekly days in Step 2.`
                );
            }
            if (data.has_conflicts) {
                const cDates = (data.conflicts || []).map((c) => `${c.day_short} ${c.date} (${c.start_time})`).join(', ');
                warnings.push(`Schedule conflict on: ${cDates}. Pick a different day, time, or start date.`);
            }

            if (warnings.length > 0 && reviewAlert) {
                reviewAlert.textContent = warnings.join(' ');
                reviewAlert.classList.remove('d-none');
            }

            const canProceed = Boolean(data.can_continue) && (isGuest || (isStudent && !isSelf));
            if (continuePaymentBtn) {
                continuePaymentBtn.disabled = !canProceed;
            }
            if (reviewContent) reviewContent.classList.remove('d-none');
        } catch (err) {
            showError(err?.message || 'Could not load schedule preview.');
        } finally {
            if (reviewLoading) reviewLoading.classList.add('d-none');
        }
    }

    // Plan option card click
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
        });
    });

    // Weekday chip click (2-5 days)
    if (weekdayChipsWrap) {
        weekdayChipsWrap.addEventListener('click', (e) => {
            const btn = e.target.closest('.js-weekday-chip');
            if (!btn || btn.disabled) return;

            const iso = Number(btn.dataset.isoDay || 0);
            if (!iso) return;
            showError('');
            lastPreview = null;

            if (selectedDayTimes.has(iso)) {
                selectedDayTimes.delete(iso);
            } else {
                if (selectedDayTimes.size >= 5) {
                    showError('You can pick at most 5 weekly days.');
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
        });
    }

    // Stepper next / prev / jump buttons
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
            // Validate every intermediate step when jumping forward
            for (let s = currentStep; s < target; s++) {
                if (!validateStep(s)) return;
            }
            setStep(target);
        });
    });

    // Continue to payment (calls POST /api/subscriptions -> /subscribe/checkout/{id}; or login for guests)
    if (continuePaymentBtn) {
        continuePaymentBtn.addEventListener('click', async () => {
            if (continuePaymentBtn.disabled) return;
            if (isGuest) {
                window.location.href = loginUrl;
                return;
            }
            if (!isStudent || isSelf || !lastPreview || !lastPreview.can_continue) return;

            showError('');
            const orderedDays = DAY_ORDER.filter((d) => selectedDayTimes.has(d));
            const times = orderedDays.map((d) => selectedDayTimes.get(d) || '');
            const startDate = (startDateInput?.value || minStart).trim();

            window.setButtonLoading?.(continuePaymentBtn, true, 'Reserving…');
            try {
                const res = await window.apiFetch(createUrl, {
                    method: 'POST',
                    body: {
                        tutor_id: tutorId,
                        plan_id: Number(selectedPlan.id),
                        days: orderedDays,
                        times,
                        start_date: startDate,
                    },
                    silentError: true,
                });
                if (res?.data?.checkout_url) {
                    window.location.href = res.data.checkout_url;
                    return;
                }
                window.setButtonLoading?.(continuePaymentBtn, false);
            } catch (err) {
                window.setButtonLoading?.(continuePaymentBtn, false);
                const conflicts = Array.isArray(err?.data?.conflicts) ? err.data.conflicts : [];
                if (conflicts.length > 0 && reviewAlert) {
                    const cList = conflicts.map((c) => `${c.day_short || ''} ${c.date} (${c.start_time})`).join(', ');
                    reviewAlert.textContent = `Schedule conflict on: ${cList}. Go back to Step 2 or 3 to change days or times.`;
                    reviewAlert.classList.remove('d-none');
                    continuePaymentBtn.disabled = true;
                } else {
                    showError(err?.message || 'Could not reserve your schedule. Please try again.');
                }
                window.showToast?.(err?.message || 'Could not reserve schedule.', 'danger');
            }
        });
    }

    // Mobile sticky bottom bar button
    if (mobileContinueBtn) {
        mobileContinueBtn.addEventListener('click', () => {
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (currentStep < 4) {
                if (validateStep(currentStep)) {
                    setStep(currentStep + 1);
                }
            } else if (continuePaymentBtn && !continuePaymentBtn.disabled) {
                continuePaymentBtn.click();
            }
        });
    }

    // Initialize
    refreshWeekdayChips();
    updateMobileBar();
})();
