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
        if (!raw) return setError(rateInput, rateErr, "Hourly rate can't be empty.");
        const num = Number(raw);
        if (Number.isNaN(num) || num <= 0 || num > 1000) {
            return setError(rateInput, rateErr, 'Hourly rate must be greater than 0 and at most 1000.');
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

    function validateSubjects() {
        const checkedCount = form.querySelectorAll('.js-tutor-subject-cb:checked').length;
        if (checkedCount === 0) {
            if (subjectsGroup) subjectsGroup.classList.add('border-danger');
            if (subjectsErr) {
                subjectsErr.textContent = 'Please select at least one active subject.';
                subjectsErr.classList.remove('d-none');
            }
            return false;
        }
        if (subjectsGroup) subjectsGroup.classList.remove('border-danger');
        if (subjectsErr) {
            subjectsErr.textContent = '';
            subjectsErr.classList.add('d-none');
        }
        return true;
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
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            triggerBtn.replaceChildren(spinner);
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
            if (triggerBtn) triggerBtn.innerHTML = originalHtml;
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
