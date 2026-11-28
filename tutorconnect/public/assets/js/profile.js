/**
 * Client-side validation for /profile (account details and Change Password forms).
 * Server-side PHP validation remains the source of truth.
 */

(function () {
    'use strict';

    function setFieldError(inputEl, errEl, msg) {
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

    function bindValidation(formEl, fields) {
        if (!formEl) return;

        function validateField(key) {
            const f = fields[key];
            if (!f || !f.input) return true;
            return setFieldError(f.input, f.error, f.validate(f.input.value));
        }

        Object.keys(fields).forEach((key) => {
            const f = fields[key];
            if (!f.input) return;
            f.input.addEventListener('blur', () => validateField(key));
            f.input.addEventListener('input', () => {
                if (f.input.classList.contains('is-invalid')) {
                    validateField(key);
                }
                if (key === 'new_password' && fields.new_password_confirm?.input?.classList.contains('is-invalid')) {
                    validateField('new_password_confirm');
                }
            });
        });

        formEl.addEventListener('submit', (e) => {
            let valid = true;
            Object.keys(fields).forEach((key) => {
                if (!validateField(key)) {
                    valid = false;
                }
            });
            if (!valid) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    // Avatar Upload Client-Side Validation
    const avatarForm = document.getElementById('avatarForm');
    if (avatarForm) {
        const avatarInput = document.getElementById('profileAvatar');
        const avatarError = document.getElementById('profileAvatarError');
        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        const maxBytes = 2 * 1024 * 1024;

        function validateAvatar() {
            const file = avatarInput?.files?.[0];
            if (!file) {
                return setFieldError(avatarInput, avatarError, 'Please choose an image file to upload.');
            }
            if (!allowedTypes.includes(file.type)) {
                return setFieldError(avatarInput, avatarError, 'Only JPG, PNG, and WEBP image files are allowed.');
            }
            if (file.size > maxBytes) {
                return setFieldError(avatarInput, avatarError, 'Image size must not exceed 2 MB.');
            }
            return setFieldError(avatarInput, avatarError, '');
        }

        avatarInput?.addEventListener('change', validateAvatar);
        avatarForm.addEventListener('submit', (e) => {
            if (!validateAvatar()) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    bindValidation(document.getElementById('profileForm'), {
        name: {
            input: document.getElementById('profileName'),
            error: document.getElementById('profileNameError'),
            validate(val) {
                const trimmed = val.trim();
                if (!trimmed) return "Name can't be empty.";
                if (trimmed.length < 2) return 'Name must be at least 2 characters.';
                if (trimmed.length > 100) return 'Name must not exceed 100 characters.';
                return '';
            },
        },
        email: {
            input: document.getElementById('profileEmail'),
            error: document.getElementById('profileEmailError'),
            validate(val) {
                const trimmed = val.trim();
                if (!trimmed) return "Email can't be empty.";
                if (!emailRegex.test(trimmed)) return 'Email must be a valid email address.';
                if (trimmed.length > 150) return 'Email must not exceed 150 characters.';
                return '';
            },
        },
    });

    const newPwInput = document.getElementById('newPassword');
    bindValidation(document.getElementById('changePasswordForm'), {
        current_password: {
            input: document.getElementById('currentPassword'),
            error: document.getElementById('currentPasswordError'),
            validate(val) {
                if (!val) return "Current password can't be empty.";
                return '';
            },
        },
        new_password: {
            input: newPwInput,
            error: document.getElementById('newPasswordError'),
            validate(val) {
                if (!val) return "New password can't be empty.";
                if (val.length < 8) return 'New password must be at least 8 characters.';
                return '';
            },
        },
        new_password_confirm: {
            input: document.getElementById('newPasswordConfirm'),
            error: document.getElementById('newPasswordConfirmError'),
            validate(val) {
                if (!val) return "Confirm password can't be empty.";
                if (val !== (newPwInput?.value || '')) return 'Confirm password must match New password.';
                return '';
            },
        },
    });
})();
