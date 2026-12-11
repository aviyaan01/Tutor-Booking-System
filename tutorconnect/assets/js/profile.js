/**
 * Client-side validation & interactions for /profile:
 * - Avatar validation + live preview before upload
 * - Account details & Change Password inline validation
 * - Appearance dark mode toggle switch synced with navbar & POST /api/profile/dark-mode
 * Server-side PHP validation remains the source of truth.
 */

(function () {
    'use strict';

    function setFieldError(inputEl, errEl, msg) {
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

    // 1. Avatar Upload Client-Side Validation + Live Preview
    const avatarForm = document.getElementById('avatarForm');
    if (avatarForm) {
        const avatarInput = document.getElementById('profileAvatar');
        const avatarError = document.getElementById('profileAvatarError');
        const previewImg = document.getElementById('avatarPreviewImg');
        const previewPlaceholder = document.getElementById('avatarPreviewPlaceholder');
        const previewHint = document.getElementById('avatarPreviewHint');
        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        const maxBytes = 2 * 1024 * 1024;
        let currentObjectUrl = null;

        function clearLivePreview() {
            if (currentObjectUrl) {
                URL.revokeObjectURL(currentObjectUrl);
                currentObjectUrl = null;
            }
            if (previewHint) previewHint.classList.add('d-none');
        }

        function validateAvatar(showPreview) {
            const file = avatarInput?.files?.[0];
            if (!file) {
                clearLivePreview();
                return setFieldError(avatarInput, avatarError, 'Please choose an image file to upload.');
            }
            if (!allowedTypes.includes(file.type)) {
                clearLivePreview();
                return setFieldError(avatarInput, avatarError, 'Only JPG, PNG, and WEBP image files are allowed.');
            }
            if (file.size > maxBytes) {
                clearLivePreview();
                return setFieldError(avatarInput, avatarError, 'Image size must not exceed 2 MB.');
            }

            setFieldError(avatarInput, avatarError, '');
            if (showPreview && previewImg) {
                clearLivePreview();
                currentObjectUrl = URL.createObjectURL(file);
                previewImg.src = currentObjectUrl;
                previewImg.classList.remove('d-none');
                if (previewPlaceholder) previewPlaceholder.classList.add('d-none');
                if (previewHint) previewHint.classList.remove('d-none');
            }
            return true;
        }

        avatarInput?.addEventListener('change', () => validateAvatar(true));
        avatarForm.addEventListener('submit', (e) => {
            if (!validateAvatar(false)) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    // 2. Personal Info Form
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

    // 3. Change / Set Password Form
    const newPwInput = document.getElementById('newPassword');
    const currentPwInput = document.getElementById('currentPassword');
    const pwFields = {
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
    };
    if (currentPwInput) {
        pwFields.current_password = {
            input: currentPwInput,
            error: document.getElementById('currentPasswordError'),
            validate(val) {
                if (!val) return "Current password can't be empty.";
                return '';
            },
        };
    }
    bindValidation(document.getElementById('changePasswordForm'), pwFields);

    // 4. Appearance Dark Mode Toggle Switch (synced with navbar toggle & saved via API)
    const darkSwitch = document.getElementById('profileDarkModeSwitch');
    const darkIcon = document.getElementById('profileDarkModeIcon');
    const darkLabel = document.getElementById('profileDarkModeLabel');
    const navDarkIcon = document.getElementById('darkModeIcon');

    function syncAppearanceUI(theme) {
        const isDark = theme === 'dark';
        if (darkSwitch) darkSwitch.checked = isDark;
        if (darkIcon) darkIcon.className = isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
        if (darkLabel) darkLabel.textContent = isDark ? 'Dark mode on' : 'Dark mode off';
        if (navDarkIcon) navDarkIcon.className = isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
    }

    if (darkSwitch) {
        syncAppearanceUI(document.documentElement.getAttribute('data-bs-theme') || 'light');

        darkSwitch.addEventListener('change', async () => {
            const nextTheme = darkSwitch.checked ? 'dark' : 'light';
            const prevTheme = nextTheme === 'dark' ? 'light' : 'dark';

            document.documentElement.setAttribute('data-bs-theme', nextTheme);
            syncAppearanceUI(nextTheme);

            try {
                await window.apiFetch('api/profile/dark-mode', {
                    method: 'POST',
                    body: JSON.stringify({ dark_mode: nextTheme === 'dark' }),
                });
            } catch (_) {
                document.documentElement.setAttribute('data-bs-theme', prevTheme);
                syncAppearanceUI(prevTheme);
            }
        });

        // Keep switch in sync if user clicks the navbar dark mode toggle
        const observer = new MutationObserver(() => {
            const theme = document.documentElement.getAttribute('data-bs-theme') || 'light';
            syncAppearanceUI(theme);
        });
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-bs-theme'],
        });
    }

    // 5. Connected Google Account actions
    const feedbackEl = document.getElementById('connectedAccountFeedback');
    function showConnectedFeedback(msg, isError) {
        if (!feedbackEl) return;
        feedbackEl.textContent = msg;
        feedbackEl.className = 'small mt-3 ' + (isError ? 'text-danger' : 'text-success');
    }

    const connectBtn = document.getElementById('googleConnectBtn');
    if (connectBtn) {
        connectBtn.addEventListener('click', async () => {
            connectBtn.disabled = true;
            connectBtn.textContent = 'Redirecting to Google...';
            try {
                const res = await window.apiFetch('api/profile/google/link-start', {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                if (res?.success && res?.data?.auth_url) {
                    window.location.href = res.data.auth_url;
                    return;
                }
                showConnectedFeedback(res?.message || 'Could not start Google connection.', true);
            } catch (err) {
                showConnectedFeedback(err?.message || 'Could not start Google connection.', true);
            }
            connectBtn.disabled = false;
            connectBtn.textContent = 'Connect';
        });
    }

    const disconnectBtn = document.getElementById('googleDisconnectBtn');
    if (disconnectBtn) {
        disconnectBtn.addEventListener('click', async () => {
            disconnectBtn.disabled = true;
            disconnectBtn.textContent = 'Disconnecting...';
            try {
                const res = await window.apiFetch('api/profile/google/disconnect', {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                if (res?.success) {
                    window.location.reload();
                    return;
                }
                showConnectedFeedback(res?.message || 'Could not disconnect Google account.', true);
            } catch (err) {
                showConnectedFeedback(err?.message || 'Could not disconnect Google account.', true);
            }
            disconnectBtn.disabled = false;
            disconnectBtn.textContent = 'Disconnect';
        });
    }

    const scrollSetPwBtn = document.getElementById('scrollToSetPasswordBtn');
    if (scrollSetPwBtn) {
        scrollSetPwBtn.addEventListener('click', () => {
            const card = document.getElementById('passwordCard');
            card?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const targetInput = document.getElementById('newPassword') || document.getElementById('reauthGoogleBtn');
            targetInput?.focus({ preventScroll: true });
        });
    }
})();
