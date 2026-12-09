/**
 * Client-side authentication UI helpers (Login & Signup):
 * - Inline field validation (danger & success borders + friendly messages)
 * - Show/hide password toggle buttons
 * - Client-side password strength meter (weak / ok / strong)
 * - Submit button inline spinner & disabled state while submitting
 * Server-side PHP validation remains the source of truth.
 */

(function () {
    'use strict';

    function setInputGroupState(inputEl, state) {
        const group = inputEl?.closest('.tc-input-group');
        if (!group) return;
        group.classList.remove('tc-input-group-invalid', 'tc-input-group-valid');
        if (state === 'invalid') {
            group.classList.add('tc-input-group-invalid');
        } else if (state === 'valid') {
            group.classList.add('tc-input-group-valid');
        }
    }

    function setFieldState(fieldObj, message, markValid) {
        if (!fieldObj?.error) return true;

        // Radio group field (e.g. signup role cards)
        if (fieldObj.radios && fieldObj.radios.length > 0) {
            if (message) {
                fieldObj.error.textContent = message;
                return false;
            }
            fieldObj.error.textContent = '';
            return true;
        }

        if (!fieldObj.input) return true;

        if (message) {
            fieldObj.input.classList.remove('is-valid');
            fieldObj.input.classList.add('is-invalid');
            setInputGroupState(fieldObj.input, 'invalid');
            fieldObj.error.textContent = message;
            return false;
        }

        fieldObj.input.classList.remove('is-invalid');
        if (markValid && String(fieldObj.input.value || '').trim() !== '') {
            fieldObj.input.classList.add('is-valid');
            setInputGroupState(fieldObj.input, 'valid');
        } else {
            fieldObj.input.classList.remove('is-valid');
            setInputGroupState(fieldObj.input, '');
        }
        fieldObj.error.textContent = '';
        return true;
    }

    function setSubmitLoading(formEl, isLoading) {
        const btn = formEl?.querySelector('button[type="submit"]');
        if (!btn) return;
        const spinner = btn.querySelector('.tc-btn-spinner');
        const label = btn.querySelector('.tc-btn-label');

        if (isLoading) {
            if (label && !btn.dataset.originalLabel) {
                btn.dataset.originalLabel = label.textContent || '';
            }
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            if (spinner) spinner.classList.remove('d-none');
            if (label && btn.dataset.loadingText) {
                label.textContent = btn.dataset.loadingText;
            }
        } else {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            if (spinner) spinner.classList.add('d-none');
            if (label && btn.dataset.originalLabel) {
                label.textContent = btn.dataset.originalLabel;
            }
        }
    }

    function bindFormValidation(formEl, fields) {
        if (!formEl) return;

        function getFieldValue(f) {
            if (f.radios && f.radios.length > 0) {
                const checked = Array.from(f.radios).find((r) => r.checked);
                return checked ? checked.value : '';
            }
            return f.input ? f.input.value : '';
        }

        function validateField(key, markValid = true) {
            const f = fields[key];
            if (!f) return true;
            if (!f.input && (!f.radios || f.radios.length === 0)) return true;
            return setFieldState(f, f.validate(getFieldValue(f)), markValid);
        }

        Object.keys(fields).forEach((key) => {
            const f = fields[key];

            if (f.radios && f.radios.length > 0) {
                f.radios.forEach((radio) => {
                    radio.addEventListener('change', () => validateField(key, true));
                });
                return;
            }

            if (!f.input) return;

            f.input.addEventListener('blur', () => validateField(key, true));
            f.input.addEventListener('input', () => {
                if (f.input.classList.contains('is-invalid') || f.input.classList.contains('is-valid')) {
                    validateField(key, true);
                }
                if (
                    key === 'password' &&
                    fields.password_confirm?.input &&
                    (fields.password_confirm.input.classList.contains('is-invalid') ||
                        fields.password_confirm.input.classList.contains('is-valid'))
                ) {
                    validateField('password_confirm', true);
                }
            });
        });

        formEl.addEventListener('submit', (event) => {
            let allValid = true;
            let firstInvalid = null;

            Object.keys(fields).forEach((key) => {
                const valid = validateField(key, true);
                if (!valid) {
                    allValid = false;
                    if (!firstInvalid) {
                        firstInvalid = fields[key].input || fields[key].radios?.[0] || null;
                    }
                }
            });

            if (!allValid) {
                event.preventDefault();
                event.stopPropagation();
                firstInvalid?.focus();
                return;
            }

            setSubmitLoading(formEl, true);
        });

        // Reset button if browser restores the page from bfcache (Back button)
        window.addEventListener('pageshow', () => setSubmitLoading(formEl, false));
    }

    // Show / Hide password buttons
    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');

            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    });

    // Client-side password strength indicator (weak / ok / strong)
    function evaluatePasswordStrength(password) {
        if (!password) {
            return { level: '', label: '' };
        }
        let classes = 0;
        if (/[a-z]/.test(password)) classes++;
        if (/[A-Z]/.test(password)) classes++;
        if (/\d/.test(password)) classes++;
        if (/[^A-Za-z0-9]/.test(password)) classes++;

        if (password.length < 8 || classes <= 1) {
            return { level: 'weak', label: 'Weak' };
        }
        if ((password.length >= 10 && classes >= 3) || (password.length >= 12 && classes >= 2)) {
            return { level: 'strong', label: 'Strong' };
        }
        return { level: 'ok', label: 'Okay' };
    }

    const pwStrengthBox = document.getElementById('passwordStrengthHint');
    const pwStrengthLabel = document.getElementById('passwordStrengthLabel');
    const signupPwInput = document.getElementById('signupPassword');
    const resetPwInput = document.getElementById('resetPassword');
    const strengthSourceInput = signupPwInput || resetPwInput;

    if (strengthSourceInput && pwStrengthBox && pwStrengthLabel) {
        const updateStrength = () => {
            const result = evaluatePasswordStrength(strengthSourceInput.value);
            if (result.level) {
                pwStrengthBox.setAttribute('data-strength', result.level);
            } else {
                pwStrengthBox.removeAttribute('data-strength');
            }
            pwStrengthLabel.textContent = result.label;
        };

        strengthSourceInput.addEventListener('input', updateStrength);
        updateStrength();
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    // Signup form validation
    const signupForm = document.getElementById('signupForm');
    if (signupForm) {
        const roleRadios = signupForm.querySelectorAll('input[name="role"][type="radio"]');
        const roleSelect = document.getElementById('signupRole');

        bindFormValidation(signupForm, {
            name: {
                input: document.getElementById('signupName'),
                error: document.getElementById('signupNameError'),
                validate(val) {
                    const trimmed = val.trim();
                    if (!trimmed) return "Name can't be empty.";
                    if (trimmed.length < 2) return 'Name must be at least 2 characters.';
                    if (trimmed.length > 100) return 'Name must not exceed 100 characters.';
                    return '';
                },
            },
            email: {
                input: document.getElementById('signupEmail'),
                error: document.getElementById('signupEmailError'),
                validate(val) {
                    const trimmed = val.trim();
                    if (!trimmed) return "Email can't be empty.";
                    if (!emailRegex.test(trimmed)) return 'Email must be a valid email address.';
                    if (trimmed.length > 150) return 'Email must not exceed 150 characters.';
                    return '';
                },
            },
            role: {
                input: roleRadios.length > 0 ? null : roleSelect,
                radios: roleRadios.length > 0 ? roleRadios : null,
                error: document.getElementById('signupRoleError'),
                validate(val) {
                    if (val !== 'student' && val !== 'tutor') return 'Role must be student or tutor.';
                    return '';
                },
            },
            password: {
                input: signupPwInput,
                error: document.getElementById('signupPasswordError'),
                validate(val) {
                    if (!val) return "Password can't be empty.";
                    if (val.length < 8) return 'Password must be at least 8 characters.';
                    return '';
                },
            },
            password_confirm: {
                input: document.getElementById('signupPasswordConfirm'),
                error: document.getElementById('signupPasswordConfirmError'),
                validate(val) {
                    if (!val) return "Password confirm can't be empty.";
                    if (val !== (signupPwInput?.value || '')) return 'Password confirm must match Password.';
                    return '';
                },
            },
        });

        // Show & enforce 18+ confirmation checkbox when Tutor role is selected
        const adultWrap = document.getElementById('signupAdultConfirmWrap');
        const adultCheckbox = document.getElementById('signupAdultConfirm');
        const roleInputs = signupForm.querySelectorAll('input[name="role"]');

        function syncAdultConfirmVisibility() {
            const isTutor = Array.from(roleInputs).some((r) => r.checked && r.value === 'tutor');
            adultWrap?.classList.toggle('d-none', !isTutor);
            if (adultCheckbox && !isTutor) {
                adultCheckbox.classList.remove('is-invalid');
            }
        }

        roleInputs.forEach((r) => r.addEventListener('change', syncAdultConfirmVisibility));
        adultCheckbox?.addEventListener('change', () => {
            if (adultCheckbox.checked) adultCheckbox.classList.remove('is-invalid');
        });
        signupForm.addEventListener('submit', (event) => {
            const isTutor = Array.from(roleInputs).some((r) => r.checked && r.value === 'tutor');
            if (isTutor && adultCheckbox && !adultCheckbox.checked) {
                event.preventDefault();
                event.stopPropagation();
                adultCheckbox.classList.add('is-invalid');
                adultCheckbox.focus();
                setSubmitLoading(signupForm, false);
            }
        });
        syncAdultConfirmVisibility();
    }

    // Login form validation
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        bindFormValidation(loginForm, {
            email: {
                input: document.getElementById('loginEmail'),
                error: document.getElementById('loginEmailError'),
                validate(val) {
                    const trimmed = val.trim();
                    if (!trimmed) return "Email can't be empty.";
                    if (!emailRegex.test(trimmed)) return 'Email must be a valid email address.';
                    return '';
                },
            },
            password: {
                input: document.getElementById('loginPassword'),
                error: document.getElementById('loginPasswordError'),
                validate(val) {
                    if (!val) return "Password can't be empty.";
                    return '';
                },
            },
        });
    }

    // Forgot password form validation
    const forgotForm = document.getElementById('forgotPasswordForm');
    if (forgotForm) {
        bindFormValidation(forgotForm, {
            email: {
                input: document.getElementById('forgotEmail'),
                error: document.getElementById('forgotEmailError'),
                validate(val) {
                    const trimmed = val.trim();
                    if (!trimmed) return "Email can't be empty.";
                    if (!emailRegex.test(trimmed)) return 'Email must be a valid email address.';
                    if (trimmed.length > 150) return 'Email must not exceed 150 characters.';
                    return '';
                },
            },
        });
    }

    // Reset password form validation (same password rules as signup)
    const resetForm = document.getElementById('resetPasswordForm');
    if (resetForm) {
        bindFormValidation(resetForm, {
            password: {
                input: resetPwInput,
                error: document.getElementById('resetPasswordError'),
                validate(val) {
                    if (!val) return "Password can't be empty.";
                    if (val.length < 8) return 'Password must be at least 8 characters.';
                    return '';
                },
            },
            password_confirm: {
                input: document.getElementById('resetPasswordConfirm'),
                error: document.getElementById('resetPasswordConfirmError'),
                validate(val) {
                    if (!val) return "Password confirm can't be empty.";
                    if (val !== (resetPwInput?.value || '')) return 'Password confirm must match Password.';
                    return '';
                },
            },
        });
    }
})();


// DEMO_MODE one-click login fill on /login
(function () {
    'use strict';
    const dropdown = document.getElementById('demoLoginDropdown');
    if (!dropdown) return;
    const emailInput = document.getElementById('loginEmail');
    const passInput = document.getElementById('loginPassword');
    dropdown.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-demo-login-fill');
        if (!btn) return;
        const email = btn.dataset.demoEmail || '';
        const pass = btn.dataset.demoPassword || '';
        if (emailInput) {
            emailInput.value = email;
            emailInput.classList.remove('is-invalid');
        }
        if (passInput) {
            passInput.value = pass;
            passInput.classList.remove('is-invalid');
        }
        emailInput?.focus();
    });
})();
