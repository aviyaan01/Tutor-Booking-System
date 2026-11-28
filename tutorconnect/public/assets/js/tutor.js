/**
 * Client-side validation for /tutor/profile.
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
        if (msg) {
            inputEl.classList.add('is-invalid');
            errEl.textContent = msg;
            return false;
        }
        inputEl.classList.remove('is-invalid');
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

    function validateSlotForm() {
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
    });

    availForm.addEventListener('submit', (e) => {
        if (!validateSlotForm()) {
            e.preventDefault();
            e.stopPropagation();
        }
    });

    // In-place Delete / Block / Unblock slot actions via Fetch
    const slotsBody = document.getElementById('slotsTableBody');
    const totalBadge = document.getElementById('slotsTotalBadge');

    function renderSlotActions(slotId, status) {
        if (status === 'open') {
            return `
                <button type="button" class="btn btn-outline-warning btn-sm js-slot-action" data-action="block" data-slot-id="${slotId}">Block</button>
                <button type="button" class="btn btn-outline-danger btn-sm js-slot-action" data-action="delete" data-slot-id="${slotId}">Delete</button>`;
        }
        if (status === 'blocked') {
            return `<button type="button" class="btn btn-outline-success btn-sm js-slot-action" data-action="unblock" data-slot-id="${slotId}">Unblock</button>`;
        }
        return '<span class="text-muted small">Booked</span>';
    }

    function renderStatusBadge(status) {
        const cls = status === 'open' ? 'bg-success' : (status === 'booked' ? 'bg-primary' : 'bg-secondary');
        const label = status.charAt(0).toUpperCase() + status.slice(1);
        return `<span class="badge ${cls} text-capitalize">${label}</span>`;
    }

    if (slotsBody) {
        slotsBody.addEventListener('click', async (event) => {
            const btn = event.target.closest('.js-slot-action');
            if (!btn) return;

            const slotId = Number(btn.dataset.slotId);
            const action = btn.dataset.action;
            const row = btn.closest('tr');
            if (!slotId || !action || !row) return;

            const rowButtons = row.querySelectorAll('.js-slot-action');
            const originalHtml = btn.innerHTML;
            rowButtons.forEach((b) => { b.disabled = true; });
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Working...';

            try {
                const res = await window.apiFetch(`api/slots/${slotId}/${action}`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });

                if (action === 'delete') {
                    row.remove();
                    if (totalBadge) {
                        const nextTotal = Math.max(0, Number(totalBadge.dataset.total || 0) - 1);
                        totalBadge.dataset.total = String(nextTotal);
                        totalBadge.textContent = `${nextTotal} total`;
                    }
                    if (slotsBody.querySelectorAll('tr').length === 0) {
                        slotsBody.innerHTML = '<tr><td colspan="5" class="text-muted small">No slots left on this page.</td></tr>';
                    }
                } else {
                    const newStatus = res.data?.status || (action === 'block' ? 'blocked' : 'open');
                    const statusCell = row.querySelector('.js-slot-status-cell');
                    const actionsCell = row.querySelector('.js-slot-actions-cell');
                    if (statusCell) statusCell.innerHTML = renderStatusBadge(newStatus);
                    if (actionsCell) actionsCell.innerHTML = renderSlotActions(slotId, newStatus);
                }

                window.showToast?.(res.message, 'success');
            } catch (_) {
                btn.innerHTML = originalHtml;
                rowButtons.forEach((b) => { b.disabled = false; });
            }
        });
    }
})();
