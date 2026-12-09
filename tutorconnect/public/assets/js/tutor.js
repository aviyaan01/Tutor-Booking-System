/**
 * Client-side validation & interactions for /tutor/profile and /tutor/availability:
 * - Tutor profile validation (bio, rate, mode, experience, education, subject chips)
 * - Availability form validation + live duration preview
 * - In-place Block / Unblock / Delete slot actions with tooltips & confirmation modal
 * Server-side PHP validation remains the source of truth.
 */

(function () {
    'use strict';

    const form = document.getElementById('tutorProfileFormPage');
    if (!form) return;

    const bioInput = document.getElementById('tutorBio');
    const bioErr = document.getElementById('tutorBioError');
    const rateInput = document.getElementById('tutorRate');
    const rateErr = document.getElementById('tutorRateError');
    const modeInput = document.getElementById('tutorMode');
    const modeErr = document.getElementById('tutorModeError');
    const expInput = document.getElementById('tutorExperience');
    const expErr = document.getElementById('tutorExperienceError');
    const eduInput = document.getElementById('tutorEducation');
    const eduErr = document.getElementById('tutorEducationError');
    const subjectsGroup = document.getElementById('tutorSubjectsGroup');
    const subjectsErr = document.getElementById('tutorSubjectsError');
    const toggleOtherBtn = document.getElementById('toggleOtherSubjectsBtn');
    const customSubjectsWrap = document.getElementById('customSubjectsWrap');
    const customSubjectsInput = document.getElementById('customSubjectsInput');
    const customSubjectsError = document.getElementById('customSubjectsError');
    const customSubjectsPreview = document.getElementById('customSubjectsPreview');
    const customSubjectsCounter = document.getElementById('customSubjectsCounter');
    const pendingList = document.getElementById('pendingCustomSubjectsList');
    const pendingSection = document.getElementById('pendingCustomSubjectsSection');

    const CUSTOM_SUBJECT_RE = /^[\p{L}\p{N} &\-\(\)]+$/u;
    const MAX_CUSTOM_SUBJECTS = 3;

    function setError(inputEl, errEl, msg) {
        if (!inputEl || !errEl) return true;
        const group = inputEl.closest('.tc-input-group');
        if (msg) {
            inputEl.classList.add('is-invalid');
            group?.classList.add('tc-input-group-invalid');
            errEl.textContent = msg;
            return false;
        }
        inputEl.classList.remove('is-invalid');
        group?.classList.remove('tc-input-group-invalid');
        errEl.textContent = '';
        return true;
    }

    function validateBio() {
        const val = (bioInput?.value || '').trim();
        if (!val) return setError(bioInput, bioErr, "Bio can't be empty.");
        if (val.length < 10) return setError(bioInput, bioErr, 'Bio must be at least 10 characters.');
        if (val.length > 2000) return setError(bioInput, bioErr, 'Bio must not exceed 2000 characters.');
        return setError(bioInput, bioErr, '');
    }

    function validateRate() {
        const raw = (rateInput?.value || '').trim();
        if (!raw) return setError(rateInput, rateErr, "Trial session rate can't be empty.");
        const num = Number(raw);
        const minRate = Number(rateInput?.getAttribute('min') || '100');
        const maxRate = Number(rateInput?.getAttribute('max') || '20000');
        if (Number.isNaN(num) || num < minRate || num > maxRate) {
            const fmt = window.formatMoney ? window.formatMoney : (n) => `৳${n}`;
            return setError(rateInput, rateErr, `Trial session rate must be between ${fmt(minRate)} and ${fmt(maxRate)}.`);
        }
        return setError(rateInput, rateErr, '');
    }

    function validateMode() {
        const val = modeInput?.value || '';
        if (!['online', 'offline', 'both'].includes(val)) {
            return setError(modeInput, modeErr, 'Please select a valid teaching mode.');
        }
        return setError(modeInput, modeErr, '');
    }

    function validateExperience() {
        const raw = (expInput?.value || '').trim();
        if (raw === '') return setError(expInput, expErr, "Experience years can't be empty.");
        const num = Number(raw);
        if (!Number.isInteger(num) || num < 0 || num > 60) {
            return setError(expInput, expErr, 'Experience years must be a whole number between 0 and 60.');
        }
        return setError(expInput, expErr, '');
    }

    function validateEducation() {
        const val = (eduInput?.value || '').trim();
        if (!val) return setError(eduInput, eduErr, "Education can't be empty.");
        if (val.length < 2) return setError(eduInput, eduErr, 'Education must be at least 2 characters.');
        if (val.length > 200) return setError(eduInput, eduErr, 'Education must not exceed 200 characters.');
        return setError(eduInput, eduErr, '');
    }

    function parseCustomSubjectsRaw(raw) {
        const parts = String(raw || '').split(',');
        const names = [];
        const seen = new Set();
        const errors = [];

        parts.forEach((part) => {
            const clean = part.trim().replace(/\s+/g, ' ');
            if (!clean) return;
            if (clean.length < 2 || clean.length > 40) {
                errors.push(`Custom subject "${clean}" must be between 2 and 40 characters.`);
                return;
            }
            if (!CUSTOM_SUBJECT_RE.test(clean)) {
                errors.push(`Custom subject "${clean}" may only contain letters, numbers, spaces, &, -, and parentheses.`);
                return;
            }
            const lower = clean.toLowerCase();
            if (!seen.has(lower)) {
                seen.add(lower);
                names.push(clean);
            }
        });

        if (names.length > MAX_CUSTOM_SUBJECTS) {
            errors.push(`You can add at most ${MAX_CUSTOM_SUBJECTS} custom subjects at a time.`);
        }
        return { names, errors };
    }

    function getPendingCount() {
        return form.querySelectorAll('.js-pending-subject-chip').length;
    }

    function renderCustomPreview() {
        if (!customSubjectsInput || !customSubjectsPreview) return;
        const parsed = parseCustomSubjectsRaw(customSubjectsInput.value);
        const count = parsed.names.length;

        if (customSubjectsCounter) {
            customSubjectsCounter.textContent = `${count} of ${MAX_CUSTOM_SUBJECTS}`;
        }

        customSubjectsPreview.replaceChildren();
        if (count === 0) {
            customSubjectsPreview.classList.add('d-none');
            return;
        }

        parsed.names.forEach((name, idx) => {
            const chip = document.createElement('span');
            chip.className = 'tc-subject-chip tc-custom-preview-chip';

            const checkIcon = document.createElement('i');
            checkIcon.className = 'bi bi-check-lg';
            checkIcon.setAttribute('aria-hidden', 'true');
            chip.appendChild(checkIcon);

            const label = document.createElement('span');
            label.textContent = name;
            chip.appendChild(label);

            const rmBtn = document.createElement('button');
            rmBtn.type = 'button';
            rmBtn.className = 'tc-chip-remove-btn';
            rmBtn.setAttribute('aria-label', `Remove ${name}`);
            rmBtn.setAttribute('data-remove-custom-idx', String(idx));
            const xIcon = document.createElement('i');
            xIcon.className = 'bi bi-x';
            xIcon.setAttribute('aria-hidden', 'true');
            rmBtn.appendChild(xIcon);
            chip.appendChild(rmBtn);

            customSubjectsPreview.appendChild(chip);
        });
        customSubjectsPreview.classList.remove('d-none');
    }

    function validateCustomSubjects() {
        if (!customSubjectsInput) return true;
        const raw = customSubjectsInput.value.trim();
        if (!raw) {
            setError(customSubjectsInput, customSubjectsError, '');
            return true;
        }
        const parsed = parseCustomSubjectsRaw(raw);
        if (parsed.errors.length > 0) {
            return setError(customSubjectsInput, customSubjectsError, parsed.errors[0]);
        }
        const pendingTotal = getPendingCount() + parsed.names.length;
        if (pendingTotal > MAX_CUSTOM_SUBJECTS) {
            return setError(
                customSubjectsInput,
                customSubjectsError,
                `You can have at most ${MAX_CUSTOM_SUBJECTS} pending custom subjects at a time (currently ${getPendingCount()} pending).`
            );
        }
        return setError(customSubjectsInput, customSubjectsError, '');
    }

    function validateSubjects() {
        const customOk = validateCustomSubjects();
        const checkedCount = form.querySelectorAll('.js-tutor-subject-cb:checked').length;
        const pendingCount = getPendingCount();
        const customParsed = customSubjectsInput ? parseCustomSubjectsRaw(customSubjectsInput.value) : { names: [], errors: [] };
        const validCustomCount = customParsed.errors.length === 0 ? customParsed.names.length : 0;

        if (checkedCount === 0 && pendingCount === 0 && validCustomCount === 0) {
            if (subjectsGroup) subjectsGroup.classList.add('border-danger');
            if (subjectsErr) {
                subjectsErr.textContent = 'Please select at least one subject or add a custom subject.';
                subjectsErr.classList.remove('d-none');
            }
            return false;
        }
        if (subjectsGroup) subjectsGroup.classList.remove('border-danger');
        if (subjectsErr) {
            subjectsErr.textContent = '';
            subjectsErr.classList.add('d-none');
        }
        return customOk;
    }

    if (toggleOtherBtn && customSubjectsWrap) {
        toggleOtherBtn.addEventListener('click', () => {
            const isHidden = customSubjectsWrap.classList.toggle('d-none');
            toggleOtherBtn.classList.toggle('is-open', !isHidden);
            toggleOtherBtn.setAttribute('aria-expanded', String(!isHidden));
            if (!isHidden && customSubjectsInput) {
                customSubjectsInput.focus();
            }
        });
    }

    if (customSubjectsInput) {
        customSubjectsInput.addEventListener('input', () => {
            renderCustomPreview();
            if (customSubjectsInput.classList.contains('is-invalid') || (subjectsErr && !subjectsErr.classList.contains('d-none'))) {
                validateSubjects();
            }
        });
        customSubjectsInput.addEventListener('blur', validateSubjects);
        renderCustomPreview();
    }

    if (customSubjectsPreview && customSubjectsInput) {
        customSubjectsPreview.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-remove-custom-idx]');
            if (!btn) return;
            const idx = Number(btn.getAttribute('data-remove-custom-idx'));
            const parsed = parseCustomSubjectsRaw(customSubjectsInput.value);
            if (!Number.isInteger(idx) || idx < 0 || idx >= parsed.names.length) return;
            parsed.names.splice(idx, 1);
            customSubjectsInput.value = parsed.names.join(', ');
            renderCustomPreview();
            validateSubjects();
        });
    }

    if (pendingList) {
        pendingList.addEventListener('click', (e) => {
            const rmBtn = e.target.closest('.js-remove-pending-subject');
            if (!rmBtn) return;
            const chip = rmBtn.closest('.js-pending-subject-chip');
            if (chip) chip.remove();
            if (pendingSection && pendingList.querySelectorAll('.js-pending-subject-chip').length === 0) {
                pendingSection.classList.add('d-none');
            }
            validateSubjects();
        });
    }

    bioInput?.addEventListener('blur', validateBio);
    rateInput?.addEventListener('blur', validateRate);
    modeInput?.addEventListener('change', validateMode);
    expInput?.addEventListener('blur', validateExperience);
    eduInput?.addEventListener('blur', validateEducation);

    bioInput?.addEventListener('input', () => { if (bioInput.classList.contains('is-invalid')) validateBio(); });
    rateInput?.addEventListener('input', () => { if (rateInput.classList.contains('is-invalid')) validateRate(); });
    expInput?.addEventListener('input', () => { if (expInput.classList.contains('is-invalid')) validateExperience(); });
    eduInput?.addEventListener('input', () => { if (eduInput.classList.contains('is-invalid')) validateEducation(); });
    form.querySelectorAll('.js-tutor-subject-cb').forEach((cb) => {
        cb.addEventListener('change', validateSubjects);
    });

    form.addEventListener('submit', (e) => {
        const checks = [
            validateBio(),
            validateRate(),
            validateMode(),
            validateExperience(),
            validateEducation(),
            validateSubjects(),
        ];
        if (checks.includes(false)) {
            e.preventDefault();
            e.stopPropagation();
        }
    });
})();

(function () {
    'use strict';

    const availForm = document.getElementById('tutorAvailabilityForm');
    if (!availForm) return;

    const dateInput = document.getElementById('slotDate');
    const dateErr = document.getElementById('slotDateError');
    const startInput = document.getElementById('slotStartTime');
    const startErr = document.getElementById('slotStartTimeError');
    const endInput = document.getElementById('slotEndTime');
    const endErr = document.getElementById('slotEndTimeError');
    const durationBadge = document.getElementById('slotDurationBadge');

    function initTooltips(root) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
        (root || document).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }

    initTooltips(document);

    function disposeTooltip(el) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip || !el) return;
        const inst = bootstrap.Tooltip.getInstance(el);
        if (inst) inst.dispose();
    }

    function setErr(inputEl, errEl, msg) {
        if (!inputEl || !errEl) return true;
        if (msg) {
            inputEl.classList.add('is-invalid');
            errEl.textContent = msg;
            return false;
        }
        inputEl.classList.remove('is-invalid');
        errEl.textContent = '';
        return true;
    }

    function formatDuration(mins) {
        const h = Math.floor(mins / 60);
        const m = mins % 60;
        if (h > 0 && m > 0) return `${h} hr ${m} min`;
        if (h > 0) return `${h} ${h === 1 ? 'hr' : 'hrs'}`;
        return `${m} min`;
    }

    function updateDurationPreview() {
        if (!durationBadge) return;
        const startVal = (startInput?.value || '').trim();
        const endVal = (endInput?.value || '').trim();

        if (!startVal || !endVal) {
            durationBadge.className = 'tc-chip';
            durationBadge.textContent = 'Select times';
            return;
        }

        const [sh, sm] = startVal.split(':').map(Number);
        const [eh, em] = endVal.split(':').map(Number);
        if ([sh, sm, eh, em].some(Number.isNaN)) {
            durationBadge.className = 'tc-chip';
            durationBadge.textContent = '—';
            return;
        }

        const diffMins = (eh * 60 + em) - (sh * 60 + sm);
        if (diffMins <= 0) {
            durationBadge.className = 'tc-chip-coral';
            durationBadge.textContent = 'End must be after start';
            return;
        }
        if (diffMins < 30) {
            durationBadge.className = 'tc-chip-coral';
            durationBadge.textContent = `${diffMins} min (min 30 min)`;
            return;
        }
        if (diffMins > 240) {
            durationBadge.className = 'tc-chip-coral';
            durationBadge.textContent = `${formatDuration(diffMins)} (max 4 hrs)`;
            return;
        }

        durationBadge.className = 'tc-chip-teal';
        durationBadge.textContent = formatDuration(diffMins);
    }

    function validateSlotForm() {
        updateDurationPreview();

        const dateVal = (dateInput?.value || '').trim();
        const startVal = (startInput?.value || '').trim();
        const endVal = (endInput?.value || '').trim();

        let ok = true;
        if (!dateVal) {
            ok = setErr(dateInput, dateErr, "Date can't be empty.") && ok;
        } else {
            setErr(dateInput, dateErr, '');
        }

        if (!startVal) {
            ok = setErr(startInput, startErr, "Start time can't be empty.") && ok;
        } else {
            setErr(startInput, startErr, '');
        }

        if (!endVal) {
            ok = setErr(endInput, endErr, "End time can't be empty.") && ok;
        } else {
            setErr(endInput, endErr, '');
        }

        if (!dateVal || !startVal || !endVal) {
            return false;
        }

        const startDt = new Date(`${dateVal}T${startVal}:00Z`);
        const endDt = new Date(`${dateVal}T${endVal}:00Z`);
        if (Number.isNaN(startDt.getTime()) || Number.isNaN(endDt.getTime())) {
            return setErr(dateInput, dateErr, 'Please provide a valid date and time.');
        }

        if (startDt.getTime() <= Date.now()) {
            ok = setErr(startInput, startErr, 'Slot start time must be in the future.') && ok;
        }

        if (endDt <= startDt) {
            ok = setErr(endInput, endErr, 'End time must be after start time.') && ok;
        } else {
            const mins = (endDt.getTime() - startDt.getTime()) / 60000;
            if (mins < 30) {
                ok = setErr(endInput, endErr, 'Slot duration must be at least 30 minutes.') && ok;
            } else if (mins > 240) {
                ok = setErr(endInput, endErr, 'Slot duration cannot exceed 4 hours.') && ok;
            }
        }

        return ok;
    }

    [dateInput, startInput, endInput].forEach((el) => {
        el?.addEventListener('change', validateSlotForm);
        el?.addEventListener('input', updateDurationPreview);
    });
    updateDurationPreview();

    availForm.addEventListener('submit', (e) => {
        if (!validateSlotForm()) {
            e.preventDefault();
            e.stopPropagation();
        }
    });

    // In-place Delete / Block / Unblock slot actions via Fetch + Confirmation Modal
    const slotsBody = document.getElementById('slotsTableBody');
    const totalBadge = document.getElementById('slotsTotalBadge');
    const confirmModalEl = document.getElementById('slotActionConfirmModal');
    const confirmTitleEl = document.getElementById('slotActionConfirmTitle');
    const confirmMsgEl = document.getElementById('slotActionConfirmMessage');
    const confirmDetailEl = document.getElementById('slotActionConfirmDetail');
    const confirmSubmitBtn = document.getElementById('slotActionConfirmBtn');

    let pendingAction = null;

    function getConfirmModal() {
        if (confirmModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(confirmModalEl);
        }
        return null;
    }

    function createIconActionBtn(action, slotId, title, iconClass, extraClass) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = `btn btn-sm tc-slot-icon-btn js-slot-action ${extraClass}`;
        b.dataset.action = action;
        b.dataset.slotId = String(slotId);
        b.setAttribute('data-bs-toggle', 'tooltip');
        b.setAttribute('title', title);
        b.setAttribute('aria-label', title);
        const icon = document.createElement('i');
        icon.className = `bi ${iconClass}`;
        icon.setAttribute('aria-hidden', 'true');
        b.appendChild(icon);
        return b;
    }

    function renderSlotActionsDom(slotId, status) {
        const frag = document.createDocumentFragment();
        if (status === 'open') {
            frag.appendChild(createIconActionBtn('block', slotId, 'Block slot', 'bi-slash-circle', 'btn-outline-secondary'));
            frag.appendChild(createIconActionBtn('delete', slotId, 'Delete slot', 'bi-trash3', 'btn-outline-secondary tc-btn-danger-outline'));
            return frag;
        }
        if (status === 'blocked') {
            frag.appendChild(createIconActionBtn('unblock', slotId, 'Unblock slot', 'bi-unlock', 'btn-outline-primary'));
            return frag;
        }
        const lockSpan = document.createElement('span');
        lockSpan.className = 'small text-muted px-2';
        lockSpan.title = 'Booked by a student';
        const icon = document.createElement('i');
        icon.className = 'bi bi-lock';
        icon.setAttribute('aria-hidden', 'true');
        lockSpan.appendChild(icon);
        frag.appendChild(lockSpan);
        return frag;
    }

    function renderStatusBadgeDom(status) {
        const cls = status === 'open'
            ? 'tc-badge-open'
            : (status === 'booked' ? 'tc-badge-confirmed' : 'tc-badge-cancelled');
        const badge = document.createElement('span');
        badge.className = `badge ${cls} text-capitalize`;
        badge.textContent = status;
        return badge;
    }

    async function executeSlotAction({ slotId, action, row, triggerBtn }) {
        if (!slotId || !action || !row) return;

        const rowButtons = row.querySelectorAll('.js-slot-action');
        const originalHtml = triggerBtn ? triggerBtn.innerHTML : '';
        rowButtons.forEach((b) => {
            disposeTooltip(b);
            b.disabled = true;
        });

        if (triggerBtn) {
            window.setButtonLoading?.(triggerBtn, true, '');
        }

        try {
            const res = await window.apiFetch(`api/slots/${slotId}/${action}`, {
                method: 'POST',
                body: JSON.stringify({}),
            });

            if (action === 'delete') {
                const dateGroup = row.closest('[data-avail-date-group]');
                row.remove();
                if (dateGroup && !dateGroup.querySelector('[data-slot-row]')) {
                    dateGroup.remove();
                }
                if (totalBadge) {
                    const nextTotal = Math.max(0, Number(totalBadge.dataset.total || 0) - 1);
                    totalBadge.dataset.total = String(nextTotal);
                    totalBadge.textContent = `${nextTotal} total`;
                }
                if (slotsBody && !slotsBody.querySelector('[data-slot-row]')) {
                    const emptyBox = document.createElement('div');
                    emptyBox.className = 'tc-review-empty text-center py-5 px-4';
                    const iconWrap = document.createElement('div');
                    iconWrap.className = 'tc-state-icon mx-auto mb-3';
                    const icon = document.createElement('i');
                    icon.className = 'bi bi-calendar-plus';
                    icon.setAttribute('aria-hidden', 'true');
                    iconWrap.appendChild(icon);
                    const heading = document.createElement('h3');
                    heading.className = 'tc-state-title h5 mb-1';
                    heading.textContent = 'No slots left on this page';
                    const sub = document.createElement('p');
                    sub.className = 'small text-muted mb-0';
                    sub.textContent = 'Add a new availability slot using the form on the left.';
                    emptyBox.appendChild(iconWrap);
                    emptyBox.appendChild(heading);
                    emptyBox.appendChild(sub);
                    slotsBody.replaceChildren(emptyBox);
                }
            } else {
                const newStatus = res.data?.status || (action === 'block' ? 'blocked' : 'open');
                const statusCell = row.querySelector('.js-slot-status-cell');
                const actionsCell = row.querySelector('.js-slot-actions-cell');
                if (statusCell) statusCell.replaceChildren(renderStatusBadgeDom(newStatus));
                if (actionsCell) {
                    actionsCell.replaceChildren(renderSlotActionsDom(slotId, newStatus));
                    initTooltips(actionsCell);
                }
            }

            window.showToast?.(res.message, 'success');
        } catch (_) {
            if (triggerBtn) window.setButtonLoading?.(triggerBtn, false);
            rowButtons.forEach((b) => { b.disabled = false; });
            initTooltips(row);
        }
    }

    if (slotsBody) {
        slotsBody.addEventListener('click', (event) => {
            const btn = event.target.closest('.js-slot-action');
            if (!btn || btn.disabled) return;

            const slotId = Number(btn.dataset.slotId);
            const action = btn.dataset.action;
            const row = btn.closest('[data-slot-row]');
            if (!slotId || !action || !row) return;

            const modal = getConfirmModal();
            if (!modal) {
                executeSlotAction({ slotId, action, row, triggerBtn: btn });
                return;
            }

            const copy = {
                delete: {
                    title: 'Delete open slot',
                    msg: 'This slot will be permanently removed from your schedule.',
                    btnLabel: 'Delete slot',
                    btnClass: 'btn btn-accent',
                },
                block: {
                    title: 'Block this slot',
                    msg: 'Students will not be able to book this slot while it is blocked.',
                    btnLabel: 'Block slot',
                    btnClass: 'btn btn-primary',
                },
                unblock: {
                    title: 'Unblock this slot',
                    msg: 'This slot will become open and bookable by students again.',
                    btnLabel: 'Unblock slot',
                    btnClass: 'btn btn-primary',
                },
            }[action];

            pendingAction = { slotId, action, row, triggerBtn: btn };
            if (confirmTitleEl && copy) confirmTitleEl.textContent = copy.title;
            if (confirmMsgEl && copy) confirmMsgEl.textContent = copy.msg;
            if (confirmDetailEl) confirmDetailEl.textContent = row.dataset.slotLabel || '';
            if (confirmSubmitBtn && copy) {
                confirmSubmitBtn.textContent = copy.btnLabel;
                confirmSubmitBtn.className = copy.btnClass;
            }
            modal.show();
        });
    }

    if (confirmSubmitBtn) {
        confirmSubmitBtn.addEventListener('click', () => {
            if (!pendingAction) return;
            const payload = pendingAction;
            pendingAction = null;
            getConfirmModal()?.hide();
            executeSlotAction(payload);
        });
    }
})();


/* ==========================================================================
   Weekly Recurring Availability Grid (GMT+6) on /tutor/availability
   ========================================================================== */
(function () {
    'use strict';

    const grid = document.getElementById('weeklyAvailabilityGrid');
    const form = document.getElementById('weeklyWindowForm');
    if (!grid || !form) return;

    const apiBase = grid.dataset.apiBase || '/api/tutor/availability';
    const daySelect = document.getElementById('weeklyDaySelect');
    const startInput = document.getElementById('weeklyStartTime');
    const endInput = document.getElementById('weeklyEndTime');
    const addBtn = document.getElementById('weeklyAddBtn');
    const feedbackEl = document.getElementById('weeklyFormFeedback');
    const countBadge = document.getElementById('weeklyWindowCountBadge');

    const dayNames = {
        1: 'Mon',
        2: 'Tue',
        3: 'Wed',
        4: 'Thu',
        5: 'Fri',
        6: 'Sat',
        7: 'Sun',
    };

    function showFeedback(message, isError) {
        if (!feedbackEl) return;
        if (!message) {
            feedbackEl.textContent = '';
            feedbackEl.className = 'small mb-3 d-none';
            return;
        }
        feedbackEl.textContent = message;
        feedbackEl.className = isError
            ? 'alert alert-danger py-2 px-3 small mb-3'
            : 'alert alert-success py-2 px-3 small mb-3';
    }

    function updateActiveBadge() {
        if (!countBadge) return;
        const activeCount = grid.querySelectorAll('[data-weekly-window-id][data-weekly-active="1"]').length;
        countBadge.dataset.activeCount = String(activeCount);
        countBadge.textContent = `${activeCount} active ${activeCount === 1 ? 'window' : 'windows'}`;
    }

    function ensureDayEmptyState(dayList) {
        if (!dayList) return;
        const items = dayList.querySelectorAll('[data-weekly-window-id]');
        const emptyEl = dayList.querySelector('.tc-weekly-empty');
        if (items.length === 0 && !emptyEl) {
            const div = document.createElement('div');
            div.className = 'tc-weekly-empty';
            div.textContent = 'Unavailable';
            dayList.appendChild(div);
        } else if (items.length > 0 && emptyEl) {
            emptyEl.remove();
        }
    }

    function buildWindowNode(win) {
        const winId = Number(win.id);
        const day = Number(win.day_of_week);
        const startStr = String(win.start_time || '').slice(0, 5);
        const endStr = String(win.end_time || '').slice(0, 5);
        const isActive = Number(win.is_active) === 1 || win.is_active === true;
        const shortDay = dayNames[day] || 'Day';

        const card = document.createElement('div');
        card.className = `tc-weekly-window${isActive ? '' : ' is-paused'}`;
        card.dataset.weeklyWindowId = String(winId);
        card.dataset.weeklyActive = isActive ? '1' : '0';

        const timeWrap = document.createElement('div');
        timeWrap.className = 'tc-weekly-window-time';

        const rangeSpan = document.createElement('span');
        rangeSpan.className = 'fw-semibold';
        rangeSpan.textContent = `${startStr} – ${endStr}`;

        const statusDot = document.createElement('span');
        statusDot.className = `tc-weekly-status-dot${isActive ? ' is-active' : ''}`;
        statusDot.title = isActive ? 'Active' : 'Paused';
        statusDot.textContent = isActive ? 'Active' : 'Paused';

        timeWrap.appendChild(rangeSpan);
        timeWrap.appendChild(statusDot);

        const actionsWrap = document.createElement('div');
        actionsWrap.className = 'tc-weekly-window-actions';

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'btn btn-outline-secondary btn-sm tc-weekly-icon-btn js-weekly-toggle';
        toggleBtn.dataset.windowId = String(winId);
        toggleBtn.dataset.nextActive = isActive ? '0' : '1';
        toggleBtn.title = isActive ? 'Pause window' : 'Resume window';
        toggleBtn.setAttribute('aria-label', `${isActive ? 'Pause' : 'Resume'} ${shortDay} ${startStr} to ${endStr}`);
        const toggleIcon = document.createElement('i');
        toggleIcon.className = `bi ${isActive ? 'bi-pause-fill' : 'bi-play-fill'}`;
        toggleIcon.setAttribute('aria-hidden', 'true');
        toggleBtn.appendChild(toggleIcon);

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-outline-secondary btn-sm tc-weekly-icon-btn tc-btn-danger-outline js-weekly-delete';
        delBtn.dataset.windowId = String(winId);
        delBtn.title = 'Remove window';
        delBtn.setAttribute('aria-label', `Remove ${shortDay} ${startStr} to ${endStr}`);
        const delIcon = document.createElement('i');
        delIcon.className = 'bi bi-trash3';
        delIcon.setAttribute('aria-hidden', 'true');
        delBtn.appendChild(delIcon);

        actionsWrap.appendChild(toggleBtn);
        actionsWrap.appendChild(delBtn);

        card.appendChild(timeWrap);
        card.appendChild(actionsWrap);
        return card;
    }

    function renderAllWindows(windows) {
        const grouped = { 1: [], 2: [], 3: [], 4: [], 5: [], 6: [], 7: [] };
        (Array.isArray(windows) ? windows : []).forEach((w) => {
            const d = Number(w.day_of_week);
            if (grouped[d]) grouped[d].push(w);
        });

        Object.keys(grouped).forEach((dKey) => {
            const listEl = grid.querySelector(`[data-weekly-day-list="${dKey}"]`);
            if (!listEl) return;
            listEl.replaceChildren();
            grouped[dKey].forEach((win) => {
                listEl.appendChild(buildWindowNode(win));
            });
            ensureDayEmptyState(listEl);
        });
        updateActiveBadge();
    }

    function parseMinutes(hhmm) {
        const parts = String(hhmm || '').split(':');
        if (parts.length < 2) return null;
        const h = Number(parts[0]);
        const m = Number(parts[1]);
        if (!Number.isInteger(h) || !Number.isInteger(m)) return null;
        return h * 60 + m;
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        showFeedback('', false);

        const dayVal = Number(daySelect?.value || 0);
        const startVal = (startInput?.value || '').trim();
        const endVal = (endInput?.value || '').trim();

        if (dayVal < 1 || dayVal > 7) {
            showFeedback('Please choose a valid day of the week.', true);
            return;
        }
        const sMin = parseMinutes(startVal);
        const eMin = parseMinutes(endVal);
        if (sMin === null || eMin === null) {
            showFeedback('Please enter valid start and end times.', true);
            return;
        }
        if (eMin <= sMin) {
            showFeedback('End time must be after start time.', true);
            return;
        }
        if (eMin - sMin < 30) {
            showFeedback('Weekly availability window must be at least 30 minutes long.', true);
            return;
        }

        window.setButtonLoading?.(addBtn, true, 'Adding…');
        try {
            const res = await window.apiFetch(apiBase, {
                method: 'POST',
                body: {
                    day_of_week: dayVal,
                    start_time: startVal,
                    end_time: endVal,
                },
                silentError: true,
            });
            if (res && res.data && Array.isArray(res.data.availability)) {
                renderAllWindows(res.data.availability);
            }
            showFeedback(res?.message || 'Availability window added.', false);
            window.showToast?.(res?.message || 'Availability window added.', 'success');
        } catch (err) {
            const msg = err?.message || 'Could not add availability window.';
            showFeedback(msg, true);
            window.showToast?.(msg, 'danger');
        } finally {
            window.setButtonLoading?.(addBtn, false);
        }
    });

    grid.addEventListener('click', async (e) => {
        const quickBtn = e.target.closest('.js-weekly-quick-day');
        if (quickBtn) {
            const d = quickBtn.dataset.day;
            if (daySelect && d) {
                daySelect.value = d;
            }
            startInput?.focus();
            startInput?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }

        const toggleBtn = e.target.closest('.js-weekly-toggle');
        if (toggleBtn && !toggleBtn.disabled) {
            const winId = Number(toggleBtn.dataset.windowId);
            const nextActive = toggleBtn.dataset.nextActive === '1';
            const card = toggleBtn.closest('[data-weekly-window-id]');
            if (!winId || !card) return;

            window.setButtonLoading?.(toggleBtn, true);
            try {
                const res = await window.apiFetch(`${apiBase}/${winId}/toggle`, {
                    method: 'POST',
                    body: { is_active: nextActive ? 1 : 0 },
                    silentError: true,
                });
                card.classList.toggle('is-paused', !nextActive);
                card.dataset.weeklyActive = nextActive ? '1' : '0';
                toggleBtn.dataset.nextActive = nextActive ? '0' : '1';
                toggleBtn.title = nextActive ? 'Pause window' : 'Resume window';
                const statusDot = card.querySelector('.tc-weekly-status-dot');
                if (statusDot) {
                    statusDot.classList.toggle('is-active', nextActive);
                    statusDot.textContent = nextActive ? 'Active' : 'Paused';
                    statusDot.title = nextActive ? 'Active' : 'Paused';
                }
                window.setButtonLoading?.(toggleBtn, false);
                const icon = document.createElement('i');
                icon.className = `bi ${nextActive ? 'bi-pause-fill' : 'bi-play-fill'}`;
                icon.setAttribute('aria-hidden', 'true');
                toggleBtn.replaceChildren(icon);

                updateActiveBadge();
                window.showToast?.(res?.message || 'Availability updated.', 'success');
            } catch (err) {
                window.setButtonLoading?.(toggleBtn, false);
                const msg = err?.message || 'Could not update window.';
                showFeedback(msg, true);
                window.showToast?.(msg, 'danger');
            }
            return;
        }

        const delBtn = e.target.closest('.js-weekly-delete');
        if (delBtn && !delBtn.disabled) {
            const winId = Number(delBtn.dataset.windowId);
            const card = delBtn.closest('[data-weekly-window-id]');
            const dayList = card?.closest('[data-weekly-day-list]');
            if (!winId || !card) return;

            window.setButtonLoading?.(delBtn, true);
            try {
                const res = await window.apiFetch(`${apiBase}/${winId}/delete`, {
                    method: 'POST',
                    body: {},
                    silentError: true,
                });
                card.remove();
                ensureDayEmptyState(dayList);
                updateActiveBadge();
                showFeedback('', false);
                window.showToast?.(res?.message || 'Availability window removed.', 'success');
            } catch (err) {
                window.setButtonLoading?.(delBtn, false);
                const msg = err?.message || 'Could not remove window.';
                showFeedback(msg, true);
                window.showToast?.(msg, 'danger');
            }
        }
    });
})();
