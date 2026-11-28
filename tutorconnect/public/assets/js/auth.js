/**
 * Client-side authentication form validation with inline field messages.
 * Server-side PHP validation remains the source of truth.
 */

(function () {
    'use strict';

    const signupForm = document.getElementById('signupForm');
    if (!signupForm) return;

    const fields = {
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
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(trimmed)) return 'Email must be a valid email address.';
                if (trimmed.length > 150) return 'Email must not exceed 150 characters.';
                return '';
            },
        },
        role: {
            input: document.getElementById('signupRole'),
            error: document.getElementById('signupRoleError'),
            validate(val) {
                if (val !== 'student' && val !== 'tutor') return 'Role must be student or tutor.';
                return '';
            },
        },
        password: {
            input: document.getElementById('signupPassword'),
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
                const pw = fields.password.input?.value || '';
                if (val !== pw) return 'Password confirm must match Password.';
                return '';
            },
        },
    };

    function setFieldState(fieldObj, message) {
        if (!fieldObj?.input || !fieldObj?.error) return true;
        if (message) {
            fieldObj.input.classList.add('is-invalid');
            fieldObj.error.textContent = message;
            return false;
        }
        fieldObj.input.classList.remove('is-invalid');
        fieldObj.error.textContent = '';
        return true;
    }

    function validateField(key) {
        const f = fields[key];
        if (!f || !f.input) return true;
        const msg = f.validate(f.input.value);
        return setFieldState(f, msg);
    }

    Object.keys(fields).forEach((key) => {
        const f = fields[key];
        if (!f.input) return;
        f.input.addEventListener('blur', () => validateField(key));
        f.input.addEventListener('input', () => {
            if (f.input.classList.contains('is-invalid')) {
                validateField(key);
            }
            if (key === 'password' && fields.password_confirm.input?.classList.contains('is-invalid')) {
                validateField('password_confirm');
            }
        });
    });

    signupForm.addEventListener('submit', (event) => {
        let allValid = true;
        Object.keys(fields).forEach((key) => {
            if (!validateField(key)) {
                allValid = false;
            }
        });

        if (!allValid) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
})();
