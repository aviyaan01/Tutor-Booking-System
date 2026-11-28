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
