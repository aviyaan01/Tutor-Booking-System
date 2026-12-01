/**
 * Tutor "Who are you?" identity form (/tutor/profile):
 * - Toggles Student status valid-until date for student tutors
 * - Toggles manual Institution input when "Other" is selected
 * - Shows a confirmation modal if a verified tutor changes their type or institution
 * - Submits via POST /api/tutor/type with spinner, toast, and in-place header/status update
 */

(function () {
    'use strict';

    const form = document.getElementById('tutorTypeForm');
    if (!form) return;

    const teacherRadio = document.getElementById('tutorTypeTeacher');
    const studentRadio = document.getElementById('tutorTypeStudent');
    const typeErrorEl = document.getElementById('tutorTypeError');

    const instSelect = document.getElementById('tutorInstitutionSelect');
    const instOtherWrap = document.getElementById('tutorInstitutionOtherWrap');
    const instOtherInput = document.getElementById('tutorInstitutionOther');

    const studentDateWrap = document.getElementById('studentValidUntilWrap');
    const studentDateInput = document.getElementById('studentValidUntil');

    const adultCheckbox = document.getElementById('tutorAdultConfirm');
    const saveBtn = document.getElementById('saveTutorTypeBtn');
    const headlineText = document.getElementById('tutorProfileHeadlineText');

    const resetModalEl = document.getElementById('resetVerificationModal');
    const confirmResetBtn = document.getElementById('confirmResetVerificationBtn');
    const resetModal = (resetModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal)
        ? new bootstrap.Modal(resetModalEl)
        : null;

    let pendingPayload = null;

    function getSelectedType() {
        if (teacherRadio?.checked) return 'teacher';
        if (studentRadio?.checked) return 'student';
        return '';
    }

    function syncConditionalFields() {
        const type = getSelectedType();
        const isStudent = type === 'student';
        studentDateWrap?.classList.toggle('d-none', !isStudent);
        if (studentDateInput) {
            studentDateInput.required = isStudent;
            if (!isStudent) studentDateInput.classList.remove('is-invalid');
        }

        const isOther = (instSelect?.value || '') === 'other';
        instOtherWrap?.classList.toggle('d-none', !isOther);
        if (instOtherInput) {
            instOtherInput.required = isOther;
            if (!isOther) instOtherInput.classList.remove('is-invalid');
        }
    }

    function setBtnSpinner(btn, loading, text) {
        if (!btn) return;
        if (loading) {
            if (!btn.dataset.origHtml) btn.dataset.origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${text || 'Saving...'}`;
        } else {
            btn.disabled = false;
            if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
        }
    }

    function clearValidation() {
        typeErrorEl?.classList.add('d-none');
        instSelect?.classList.remove('is-invalid');
        instOtherInput?.classList.remove('is-invalid');
        studentDateInput?.classList.remove('is-invalid');
        adultCheckbox?.classList.remove('is-invalid');
    }

    function validateClient() {
        clearValidation();
        let valid = true;

        const type = getSelectedType();
        if (!type) {
            if (typeErrorEl) {
                typeErrorEl.textContent = 'Please select Teacher or Student tutor.';
                typeErrorEl.classList.remove('d-none');
            }
            valid = false;
        }

        const instChoice = instSelect?.value || '';
        if (!instChoice) {
            instSelect?.classList.add('is-invalid');
            valid = false;
        } else if (instChoice === 'other') {
            const otherLen = (instOtherInput?.value || '').trim().length;
            if (otherLen < 2 || otherLen > 150) {
                instOtherInput?.classList.add('is-invalid');
                valid = false;
            }
        }

        if (type === 'student') {
            const val = (studentDateInput?.value || '').trim();
            if (!val) {
                studentDateInput?.classList.add('is-invalid');
                valid = false;
            }
        }

        if (adultCheckbox && !adultCheckbox.checked) {
            adultCheckbox.classList.add('is-invalid');
            valid = false;
        }

        return valid;
    }

    function buildPayload() {
        return {
            tutor_type: getSelectedType(),
            institution_choice: instSelect?.value || '',
            institution_other: (instOtherInput?.value || '').trim(),
            student_valid_until: (studentDateInput?.value || '').trim(),
            is_adult_confirmed: Boolean(adultCheckbox?.checked),
        };
    }

    function willResetVerification(payload) {
        const wasVerified = form.dataset.wasVerified === '1';
        if (!wasVerified) return false;

        const origType = form.dataset.origType || '';
        const origInst = form.dataset.origInstitution || '';
        const origOther = (form.dataset.origOther || '').trim().toLowerCase();

        if (payload.tutor_type !== origType) return true;
        if (payload.institution_choice !== origInst) return true;
        if (payload.institution_choice === 'other' && payload.institution_other.toLowerCase() !== origOther) {
            return true;
        }
        return false;
    }

    async function submitPayload(payload) {
        setBtnSpinner(saveBtn, true, 'Saving...');
        try {
            const res = await window.apiFetch('/api/tutor/type', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            const data = res?.data || {};
            if (headlineText && data.headline) {
                headlineText.textContent = data.headline;
            }

            // Update baseline dataset attributes so subsequent saves know the latest stored state
            form.dataset.origType = data.tutor_type || '';
            form.dataset.origInstitution = data.institution_id ? String(data.institution_id) : 'other';
            form.dataset.origOther = data.institution_other || '';
            form.dataset.wasVerified = data.verified === 1 ? '1' : '0';

            window.showToast(res.message || 'Tutor identity saved.', data.reset_occurred ? 'warning' : 'success');

            if (data.reset_occurred) {
                // Reload gently so the Verification Status card reflects Unverified cleanly
                setTimeout(() => window.location.reload(), 900);
            }
        } catch (_) {
            // apiFetch displays the error toast
        } finally {
            setBtnSpinner(saveBtn, false);
        }
    }

    teacherRadio?.addEventListener('change', syncConditionalFields);
    studentRadio?.addEventListener('change', syncConditionalFields);
    instSelect?.addEventListener('change', syncConditionalFields);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!validateClient()) {
            form.querySelector('.is-invalid')?.focus();
            return;
        }

        const payload = buildPayload();
        if (willResetVerification(payload) && resetModal) {
            pendingPayload = payload;
            resetModal.show();
            return;
        }

        submitPayload(payload);
    });

    confirmResetBtn?.addEventListener('click', () => {
        resetModal?.hide();
        if (pendingPayload) {
            const toSend = pendingPayload;
            pendingPayload = null;
            submitPayload(toSend);
        }
    });

    syncConditionalFields();
})();
