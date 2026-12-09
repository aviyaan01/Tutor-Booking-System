/**
 * Tutor Profile Setup & Gating (/tutor/profile):
 * - Validates every required field before allowing "Save and continue"
 * - Shows a top red alert banner listing every missing item with clickable jump links
 * - Marks invalid fields/groups with red borders, red helper text, and aria-invalid="true"
 * - Scrolls to and focuses the first invalid field automatically
 * - Clears errors live as the tutor fixes each field
 * - Handles "+ Other" custom subjects live preview & removable pending chips
 * - Preserves verification reset confirmation modal when verified tutors change identity
 */

(function () {
    'use strict';

    const form = document.getElementById('tutorProfileFormPage');
    if (!form) return;

    // Top red validation alert banner
    const banner = document.getElementById('profileValidationBanner');
    const bannerTitle = document.getElementById('profileValidationBannerTitle');
    const bannerList = document.getElementById('profileValidationBannerList');

    // Identity & eligibility controls
    const teacherRadio = document.getElementById('tutorTypeTeacher');
    const studentRadio = document.getElementById('tutorTypeStudent');
    const typeGroup = document.getElementById('tutorTypeGroup');
    const typeError = document.getElementById('tutorTypeError');

    const instSelect = document.getElementById('tutorInstitutionSelect');
    const instError = document.getElementById('tutorInstitutionError');
    const instOtherWrap = document.getElementById('tutorInstitutionOtherWrap');
    const instOtherInput = document.getElementById('tutorInstitutionOther');
    const instOtherError = document.getElementById('tutorInstitutionOtherError');

    const studentDateWrap = document.getElementById('studentValidUntilWrap');
    const studentDateInput = document.getElementById('studentValidUntil');
    const studentDateError = document.getElementById('studentValidUntilError');

    const adultCheckbox = document.getElementById('tutorAdultConfirm');
    const adultError = document.getElementById('tutorAdultConfirmError');

    // Core profile controls
    const bioInput = document.getElementById('tutorBio');
    const bioError = document.getElementById('tutorBioError');
    const eduInput = document.getElementById('tutorEducation');
    const eduError = document.getElementById('tutorEducationError');
    const modeInput = document.getElementById('tutorMode');
    const modeError = document.getElementById('tutorModeError');
    const expInput = document.getElementById('tutorExperience');
    const expError = document.getElementById('tutorExperienceError');
    const rateInput = document.getElementById('tutorRate');
    const rateError = document.getElementById('tutorRateError');

    // Subjects & "+ Other" custom subjects controls
    const subjectsGroup = document.getElementById('tutorSubjectsGroup');
    const subjectsError = document.getElementById('tutorSubjectsError');
    const toggleOtherBtn = document.getElementById('toggleOtherSubjectsBtn');
    const customSubjectsWrap = document.getElementById('customSubjectsWrap');
    const customSubjectsInput = document.getElementById('customSubjectsInput');
    const customSubjectsError = document.getElementById('customSubjectsError');
    const customSubjectsPreview = document.getElementById('customSubjectsPreview');
    const customSubjectsCounter = document.getElementById('customSubjectsCounter');
    const pendingList = document.getElementById('pendingCustomSubjectsList');
    const pendingSection = document.getElementById('pendingCustomSubjectsSection');

    // Teaching areas & venues controls
    const locationsRoot = document.getElementById('tutorLocationsPickerRoot');
    const venuesWrap = document.getElementById('tutorVenuesChipsWrap');
    const venuesError = document.getElementById('tutorVenuesError');
    const areasError = document.getElementById('tutorAreasError');
    const quickSearchInput = document.getElementById('locQuickSearchInput');

    // Verification reset modal (when already verified tutor edits identity)
    const resetModalEl = document.getElementById('resetVerificationModal');
    const confirmResetBtn = document.getElementById('confirmResetVerificationBtn');
    const resetModal = (resetModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal)
        ? bootstrap.Modal.getOrCreateInstance(resetModalEl)
        : null;

    const CUSTOM_SUBJECT_RE = /^[\p{L}\p{N} &\-\(\)]+$/u;
    const MAX_CUSTOM_SUBJECTS = 3;

    let hasAttemptedSubmit = !banner?.classList.contains('d-none');
    let resetConfirmed = false;

    function getSelectedType() {
        if (teacherRadio?.checked) return 'teacher';
        if (studentRadio?.checked) return 'student';
        return '';
    }

    function setFieldState(inputEl, errEl, msg) {
        if (!inputEl) return !msg;
        const group = inputEl.closest('.tc-input-group');
        if (msg) {
            inputEl.classList.add('is-invalid');
            inputEl.setAttribute('aria-invalid', 'true');
            group?.classList.add('tc-input-group-invalid');
            if (errEl) {
                errEl.textContent = msg;
                errEl.classList.remove('d-none');
            }
            return false;
        }
        inputEl.classList.remove('is-invalid');
        inputEl.removeAttribute('aria-invalid');
        group?.classList.remove('tc-input-group-invalid');
        if (errEl) {
            errEl.textContent = '';
            if (errEl.classList.contains('d-block')) {
                errEl.classList.add('d-none');
            }
        }
        return true;
    }

    function setGroupState(groupEl, errEl, msg, focusEls) {
        if (msg) {
            groupEl?.classList.add('tc-field-group-invalid', 'border', 'border-danger');
            (focusEls || []).forEach((el) => el?.setAttribute('aria-invalid', 'true'));
            if (errEl) {
                errEl.textContent = msg;
                errEl.classList.remove('d-none');
            }
            return false;
        }
        groupEl?.classList.remove('tc-field-group-invalid', 'border-danger');
        if (groupEl && groupEl.id === 'tutorTypeGroup') {
            groupEl.classList.remove('border');
        }
        (focusEls || []).forEach((el) => el?.removeAttribute('aria-invalid'));
        if (errEl) {
            errEl.textContent = '';
            errEl.classList.add('d-none');
        }
        return true;
    }

    function syncConditionalFields() {
        const type = getSelectedType();
        const isStudent = type === 'student';
        studentDateWrap?.classList.toggle('d-none', !isStudent);
        if (studentDateInput) {
            studentDateInput.required = isStudent;
            if (!isStudent) setFieldState(studentDateInput, studentDateError, '');
        }

        const isOther = (instSelect?.value || '') === 'other';
        instOtherWrap?.classList.toggle('d-none', !isOther);
        if (instOtherInput) {
            instOtherInput.required = isOther;
            if (!isOther) setFieldState(instOtherInput, instOtherError, '');
        }
    }

    // Custom subjects helpers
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

    // Individual field validators -> return null if valid, else { target, message, focusEl }
    function checkTutorType(applyUi) {
        const type = getSelectedType();
        const msg = type ? '' : 'Select your tutor type (Teacher or Student tutor).';
        if (applyUi) setGroupState(typeGroup, typeError, msg, [teacherRadio, studentRadio]);
        return msg ? { target: 'tutorTypeTeacher', message: msg, focusEl: teacherRadio } : null;
    }

    function checkInstitution(applyUi) {
        const val = instSelect?.value || '';
        const msg = val ? '' : 'Select your institution.';
        if (applyUi) setFieldState(instSelect, instError, msg);
        return msg ? { target: 'tutorInstitutionSelect', message: msg, focusEl: instSelect } : null;
    }

    function checkInstitutionOther(applyUi) {
        if ((instSelect?.value || '') !== 'other') {
            if (applyUi) setFieldState(instOtherInput, instOtherError, '');
            return null;
        }
        const val = (instOtherInput?.value || '').trim();
        let msg = '';
        if (val.length < 2) msg = 'Enter your institution name (at least 2 characters).';
        else if (val.length > 150) msg = 'Institution name must not exceed 150 characters.';
        if (applyUi) setFieldState(instOtherInput, instOtherError, msg);
        return msg ? { target: 'tutorInstitutionOther', message: msg, focusEl: instOtherInput } : null;
    }

    function checkStudentValidUntil(applyUi) {
        if (getSelectedType() !== 'student') {
            if (applyUi) setFieldState(studentDateInput, studentDateError, '');
            return null;
        }
        const val = (studentDateInput?.value || '').trim();
        let msg = '';
        if (!val) {
            msg = 'Enter a valid future "Student status valid until" date.';
        } else {
            const minDate = studentDateInput?.getAttribute('min') || '';
            const maxDate = studentDateInput?.getAttribute('max') || '';
            if (minDate && val < minDate) {
                msg = 'Student status valid-until date must be in the future.';
            } else if (maxDate && val > maxDate) {
                msg = `Student status valid-until date cannot be after ${maxDate}.`;
            }
        }
        if (applyUi) setFieldState(studentDateInput, studentDateError, msg);
        return msg ? { target: 'studentValidUntil', message: msg, focusEl: studentDateInput } : null;
    }

    function checkAdultConfirm(applyUi) {
        const msg = adultCheckbox && !adultCheckbox.checked ? 'Confirm that you are 18 years or older.' : '';
        if (applyUi) setFieldState(adultCheckbox, adultError, msg);
        return msg ? { target: 'tutorAdultConfirm', message: msg, focusEl: adultCheckbox } : null;
    }

    function checkBio(applyUi) {
        const val = (bioInput?.value || '').trim();
        let msg = '';
        if (!val) msg = 'Add a teaching bio (at least 10 characters).';
        else if (val.length < 10) msg = 'Teaching bio must be at least 10 characters.';
        else if (val.length > 2000) msg = 'Teaching bio must not exceed 2000 characters.';
        if (applyUi) setFieldState(bioInput, bioError, msg);
        return msg ? { target: 'tutorBio', message: msg, focusEl: bioInput } : null;
    }

    function checkEducation(applyUi) {
        const val = (eduInput?.value || '').trim();
        let msg = '';
        if (!val) msg = 'Enter your education or qualifications.';
        else if (val.length < 2) msg = 'Education must be at least 2 characters.';
        else if (val.length > 200) msg = 'Education must not exceed 200 characters.';
        if (applyUi) setFieldState(eduInput, eduError, msg);
        return msg ? { target: 'tutorEducation', message: msg, focusEl: eduInput } : null;
    }

    function checkMode(applyUi) {
        const val = modeInput?.value || '';
        const msg = ['online', 'offline', 'both'].includes(val) ? '' : 'Select a valid teaching mode.';
        if (applyUi) setFieldState(modeInput, modeError, msg);
        return msg ? { target: 'tutorMode', message: msg, focusEl: modeInput } : null;
    }

    function checkExperience(applyUi) {
        const raw = (expInput?.value || '').trim();
        let msg = '';
        if (raw === '') {
            msg = 'Enter your years of experience (0 or more).';
        } else {
            const num = Number(raw);
            if (!Number.isInteger(num) || num < 0 || num > 60) {
                msg = 'Experience years must be a whole number between 0 and 60.';
            }
        }
        if (applyUi) setFieldState(expInput, expError, msg);
        return msg ? { target: 'tutorExperience', message: msg, focusEl: expInput } : null;
    }

    function checkCustomSubjects(applyUi) {
        if (!customSubjectsInput) return null;
        const raw = customSubjectsInput.value.trim();
        if (!raw) {
            if (applyUi) setFieldState(customSubjectsInput, customSubjectsError, '');
            return null;
        }
        const parsed = parseCustomSubjectsRaw(raw);
        let msg = '';
        if (parsed.errors.length > 0) {
            msg = parsed.errors[0];
        } else if (getPendingCount() + parsed.names.length > MAX_CUSTOM_SUBJECTS) {
            msg = `You can have at most ${MAX_CUSTOM_SUBJECTS} pending custom subjects at a time.`;
        }
        if (applyUi) setFieldState(customSubjectsInput, customSubjectsError, msg);
        return msg ? { target: 'customSubjectsInput', message: msg, focusEl: customSubjectsInput } : null;
    }

    function checkSubjects(applyUi) {
        const checkedCount = form.querySelectorAll('.js-tutor-subject-cb:checked').length;
        const pendingCount = getPendingCount();
        const customParsed = customSubjectsInput ? parseCustomSubjectsRaw(customSubjectsInput.value) : { names: [], errors: [] };
        const validCustomCount = customParsed.errors.length === 0 ? customParsed.names.length : 0;

        const msg = (checkedCount === 0 && pendingCount === 0 && validCustomCount === 0)
            ? 'Select at least one subject (or add a custom subject).'
            : '';
        if (applyUi) setGroupState(subjectsGroup, subjectsError, msg, []);
        return msg ? { target: 'tutorSubjectsGroup', message: msg, focusEl: subjectsGroup } : null;
    }

    function checkRate(applyUi) {
        const raw = (rateInput?.value || '').trim();
        const minRate = Number(rateInput?.getAttribute('min') || '100');
        const maxRate = Number(rateInput?.getAttribute('max') || '20000');
        const fmt = window.formatMoney ? window.formatMoney : (n) => `৳${n}`;
        let msg = '';
        if (!raw) {
            msg = 'Set your optional 1-hour trial rate.';
        } else {
            const num = Number(raw);
            if (Number.isNaN(num) || num < minRate || num > maxRate) {
                msg = `Trial rate must be between ${fmt(minRate)} and ${fmt(maxRate)}.`;
            }
        }
        if (applyUi) setFieldState(rateInput, rateError, msg);
        return msg ? { target: 'tutorRate', message: msg, focusEl: rateInput } : null;
    }

    function isInPersonMode() {
        const m = modeInput?.value || 'online';
        return (m === 'offline' || m === 'both') && Boolean(locationsRoot);
    }

    function checkVenues(applyUi) {
        if (!isInPersonMode()) {
            if (applyUi) setGroupState(venuesWrap, venuesError, '', []);
            return null;
        }
        const checked = form.querySelectorAll('.js-tutor-venue-cb:checked').length;
        const msg = checked === 0 ? 'Select at least one meeting venue for in-person sessions.' : '';
        if (applyUi) setGroupState(venuesWrap, venuesError, msg, []);
        return msg ? { target: 'tutorVenuesChipsWrap', message: msg, focusEl: venuesWrap } : null;
    }

    function checkAreas(applyUi) {
        if (!isInPersonMode()) {
            if (applyUi) {
                setFieldState(quickSearchInput, null, '');
                if (areasError) {
                    areasError.textContent = '';
                    areasError.classList.add('d-none');
                }
            }
            return null;
        }
        const areaCount = form.querySelectorAll('input[name="location_ids[]"]').length;
        const msg = areaCount === 0 ? 'Select at least one teaching area for in-person sessions.' : '';
        if (applyUi) {
            if (msg) {
                quickSearchInput?.classList.add('is-invalid');
                quickSearchInput?.setAttribute('aria-invalid', 'true');
                if (areasError) {
                    areasError.textContent = msg;
                    areasError.classList.remove('d-none');
                }
            } else {
                quickSearchInput?.classList.remove('is-invalid');
                quickSearchInput?.removeAttribute('aria-invalid');
                if (areasError) {
                    areasError.textContent = '';
                    areasError.classList.add('d-none');
                }
            }
        }
        return msg ? { target: 'locQuickSearchInput', message: msg, focusEl: quickSearchInput } : null;
    }

    function collectErrors(applyUi) {
        const checks = [
            checkTutorType(applyUi),
            checkInstitution(applyUi),
            checkInstitutionOther(applyUi),
            checkStudentValidUntil(applyUi),
            checkAdultConfirm(applyUi),
            checkBio(applyUi),
            checkEducation(applyUi),
            checkMode(applyUi),
            checkExperience(applyUi),
            checkSubjects(applyUi),
            checkCustomSubjects(applyUi),
            checkRate(applyUi),
            checkVenues(applyUi),
            checkAreas(applyUi),
        ];
        return checks.filter(Boolean);
    }

    function renderBanner(issues) {
        if (!banner || !bannerTitle || !bannerList) return;
        if (!issues.length) {
            banner.classList.add('d-none');
            bannerList.replaceChildren();
            return;
        }

        const n = issues.length;
        bannerTitle.textContent = `Please complete ${n} required ${n === 1 ? 'item' : 'items'} before continuing`;
        bannerList.replaceChildren();

        issues.forEach((issue) => {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = `#${issue.target}`;
            a.className = 'tc-validation-jump-link js-validation-jump';
            a.dataset.targetId = issue.target;
            a.textContent = issue.message;
            li.appendChild(a);
            bannerList.appendChild(li);
        });

        banner.classList.remove('d-none');
    }

    function scrollAndFocus(targetId) {
        const el = document.getElementById(targetId);
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof el.focus === 'function') {
            setTimeout(() => {
                if (!el.hasAttribute('tabindex') && !['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON', 'A'].includes(el.tagName)) {
                    el.setAttribute('tabindex', '-1');
                }
                el.focus({ preventScroll: true });
            }, 220);
        }
    }

    function refreshLiveBanner() {
        if (!hasAttemptedSubmit) return;
        const remaining = collectErrors(false);
        renderBanner(remaining);
    }

    function willResetVerification() {
        if (form.dataset.wasVerified !== '1') return false;
        const origType = form.dataset.origType || '';
        const origInst = form.dataset.origInstitution || '';
        const origOther = (form.dataset.origOther || '').trim().toLowerCase();

        const currType = getSelectedType();
        const currInst = instSelect?.value || '';
        const currOther = (instOtherInput?.value || '').trim().toLowerCase();

        if (currType !== origType) return true;
        if (currInst !== origInst) return true;
        if (currInst === 'other' && currOther !== origOther) return true;
        return false;
    }

    // Banner jump-link click delegation (works for both server-rendered and JS-rendered links)
    banner?.addEventListener('click', (e) => {
        const link = e.target.closest('.js-validation-jump');
        if (!link) return;
        e.preventDefault();
        const targetId = link.getAttribute('data-target-id') || (link.getAttribute('href') || '').replace(/^#/, '');
        if (targetId) scrollAndFocus(targetId);
    });

    // Live error clearing on change / input
    [teacherRadio, studentRadio].forEach((r) => {
        r?.addEventListener('change', () => {
            syncConditionalFields();
            checkTutorType(true);
            refreshLiveBanner();
        });
    });

    instSelect?.addEventListener('change', () => {
        syncConditionalFields();
        checkInstitution(true);
        refreshLiveBanner();
    });

    instOtherInput?.addEventListener('input', () => {
        checkInstitutionOther(true);
        refreshLiveBanner();
    });

    studentDateInput?.addEventListener('change', () => {
        checkStudentValidUntil(true);
        refreshLiveBanner();
    });

    adultCheckbox?.addEventListener('change', () => {
        checkAdultConfirm(true);
        refreshLiveBanner();
    });

    bioInput?.addEventListener('input', () => {
        checkBio(true);
        refreshLiveBanner();
    });

    eduInput?.addEventListener('input', () => {
        checkEducation(true);
        refreshLiveBanner();
    });

    modeInput?.addEventListener('change', () => {
        checkMode(true);
        checkVenues(true);
        checkAreas(true);
        refreshLiveBanner();
    });

    expInput?.addEventListener('input', () => {
        checkExperience(true);
        refreshLiveBanner();
    });

    rateInput?.addEventListener('input', () => {
        checkRate(true);
        refreshLiveBanner();
    });

    form.querySelectorAll('.js-tutor-subject-cb').forEach((cb) => {
        cb.addEventListener('change', () => {
            checkSubjects(true);
            refreshLiveBanner();
        });
    });

    form.querySelectorAll('.js-tutor-venue-cb').forEach((cb) => {
        cb.addEventListener('change', () => {
            checkVenues(true);
            refreshLiveBanner();
        });
    });

    document.addEventListener('tc:tutor-locations-changed', () => {
        checkAreas(true);
        refreshLiveBanner();
    });

    // "+ Other" custom subjects drawer interactions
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
            checkCustomSubjects(true);
            checkSubjects(true);
            refreshLiveBanner();
        });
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
            checkCustomSubjects(true);
            checkSubjects(true);
            refreshLiveBanner();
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
            checkSubjects(true);
            checkCustomSubjects(true);
            refreshLiveBanner();
        });
    }

    // Main submit gate: validate EVERYTHING before submitting
    form.addEventListener('submit', (e) => {
        hasAttemptedSubmit = true;
        const issues = collectErrors(true);
        renderBanner(issues);

        if (issues.length > 0) {
            e.preventDefault();
            e.stopPropagation();
            scrollAndFocus(issues[0].target);
            return;
        }

        if (!resetConfirmed && willResetVerification() && resetModal) {
            e.preventDefault();
            e.stopPropagation();
            resetModal.show();
        }
    });

    confirmResetBtn?.addEventListener('click', () => {
        resetConfirmed = true;
        resetModal?.hide();
        form.submit();
    });

    syncConditionalFields();
})();
