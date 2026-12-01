/**
 * Tutor Verification client interactions (/tutor/verification & /verify/email/{token}):
 * - Sends one-time verification links via POST /api/verify/email/send with inline spinner
 * - Runs a 60-second resend cooldown timer
 * - Displays dev-only clickable link when returned in development mode
 * - Handles gentle auto-redirect on the email confirmation result page
 */

(function () {
    'use strict';

    // 1. Auto-redirect on /verify/email/{token} success page
    const resultRoot = document.getElementById('verifyEmailResultRoot');
    if (resultRoot) {
        const redirectUrl = resultRoot.dataset.autoRedirect || '';
        const secEl = document.getElementById('verifyRedirectSec');
        if (redirectUrl) {
            let remaining = 4;
            const timer = setInterval(() => {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(timer);
                    window.location.assign(redirectUrl);
                } else if (secEl) {
                    secEl.textContent = String(remaining);
                }
            }, 1000);
        }
    }

    // 2. Email Verification Card on /tutor/verification
    const form = document.getElementById('verifyEmailForm');
    if (!form) return;

    const emailInput = document.getElementById('verifyEmailInput');
    const emailError = document.getElementById('verifyEmailError');
    const sendBtn = document.getElementById('sendEmailVerifyBtn');
    const feedbackEl = document.getElementById('emailSentFeedback');
    const devLinkWrap = document.getElementById('devEmailLinkWrap');
    const devLinkAnchor = document.getElementById('devEmailLinkAnchor');

    let cooldownTimer = null;
    const origBtnHtml = sendBtn ? sendBtn.innerHTML : 'Send link';

    function startCooldown(seconds) {
        if (!sendBtn) return;
        let left = Math.max(1, Number(seconds || 60));
        clearInterval(cooldownTimer);
        sendBtn.disabled = true;
        sendBtn.textContent = `Resend in ${left}s`;

        cooldownTimer = setInterval(() => {
            left -= 1;
            if (left <= 0) {
                clearInterval(cooldownTimer);
                cooldownTimer = null;
                sendBtn.disabled = false;
                sendBtn.innerHTML = origBtnHtml;
            } else {
                sendBtn.textContent = `Resend in ${left}s`;
            }
        }, 1000);
    }

    emailInput?.addEventListener('input', () => {
        emailInput.classList.remove('is-invalid');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!emailInput || !sendBtn) return;

        const email = emailInput.value.trim();
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            emailInput.classList.add('is-invalid');
            if (emailError) emailError.textContent = 'Please enter a valid email address.';
            emailInput.focus();
            return;
        }

        emailInput.classList.remove('is-invalid');
        sendBtn.disabled = true;
        sendBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Sending...';

        try {
            const res = await window.apiFetch('/api/verify/email/send', {
                method: 'POST',
                body: JSON.stringify({ email }),
            });

            const data = res?.data || {};
            window.showToast(res.message || 'Verification link sent.', 'success');

            if (feedbackEl) {
                feedbackEl.textContent = res.message || 'Check your inbox for the one-time verification link.';
                feedbackEl.classList.remove('d-none');
            }

            if (devLinkWrap && devLinkAnchor && data.dev_verify_url) {
                devLinkAnchor.href = data.dev_verify_url;
                devLinkWrap.classList.remove('d-none');
            }

            startCooldown(data.cooldown_seconds || 60);
        } catch (err) {
            const retryAfter = err?.payload?.data?.retry_after;
            if (retryAfter && Number(retryAfter) > 0) {
                startCooldown(Number(retryAfter));
            } else {
                sendBtn.disabled = false;
                sendBtn.innerHTML = origBtnHtml;
            }
        }
    });

    // 3. Phone Verification (OTP) Card on /tutor/verification
    const sendPhoneForm = document.getElementById('sendPhoneOtpForm');
    const phoneInput = document.getElementById('verifyPhoneInput');
    const phoneError = document.getElementById('verifyPhoneError');
    const sendPhoneBtn = document.getElementById('sendPhoneOtpBtn');
    const devOtpBox = document.getElementById('devOtpBox');
    const devOtpText = document.getElementById('devOtpText');

    const confirmOtpForm = document.getElementById('confirmPhoneOtpForm');
    const otpDigits = Array.from(document.querySelectorAll('.tc-otp-digit'));
    const otpConfirmError = document.getElementById('otpConfirmError');
    const confirmOtpBtn = document.getElementById('confirmPhoneOtpBtn');
    const phoneStatusChip = document.getElementById('phoneVerifyStatusChip');
    const phoneStatusText = document.getElementById('phoneVerifyStatusText');
    const checklistPhoneIcon = document.getElementById('checklistPhoneIcon');

    let phoneCooldownTimer = null;
    const origPhoneBtnHtml = sendPhoneBtn ? sendPhoneBtn.innerHTML : 'Send code';

    function startPhoneCooldown(seconds) {
        if (!sendPhoneBtn) return;
        let left = Math.max(1, Number(seconds || 60));
        clearInterval(phoneCooldownTimer);
        sendPhoneBtn.disabled = true;
        sendPhoneBtn.textContent = `Resend in ${left}s`;

        phoneCooldownTimer = setInterval(() => {
            left -= 1;
            if (left <= 0) {
                clearInterval(phoneCooldownTimer);
                phoneCooldownTimer = null;
                sendPhoneBtn.disabled = false;
                sendPhoneBtn.innerHTML = origPhoneBtnHtml;
            } else {
                sendPhoneBtn.textContent = `Resend in ${left}s`;
            }
        }, 1000);
    }

    function readOtpCode() {
        return otpDigits.map((el) => (el.value || '').replace(/\D/g, '')).join('');
    }

    function clearOtpBoxes() {
        otpDigits.forEach((el) => { el.value = ''; });
    }

    // 6-box auto-advance, backspace, and paste support
    otpDigits.forEach((input, idx) => {
        input.addEventListener('input', () => {
            const digits = input.value.replace(/\D/g, '');
            if (digits.length > 1) {
                // Handle autofill or multi-char paste directly into input
                for (let i = 0; i < otpDigits.length; i++) {
                    otpDigits[i].value = digits[i] || '';
                }
                const nextFocus = Math.min(digits.length, otpDigits.length - 1);
                otpDigits[nextFocus]?.focus();
                return;
            }
            input.value = digits;
            otpConfirmError?.classList.add('d-none');
            if (digits.length === 1 && idx < otpDigits.length - 1) {
                otpDigits[idx + 1]?.focus();
            }
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && input.value === '' && idx > 0) {
                otpDigits[idx - 1]?.focus();
            } else if (event.key === 'ArrowLeft' && idx > 0) {
                otpDigits[idx - 1]?.focus();
            } else if (event.key === 'ArrowRight' && idx < otpDigits.length - 1) {
                otpDigits[idx + 1]?.focus();
            }
        });

        input.addEventListener('paste', (event) => {
            const pasted = (event.clipboardData || window.clipboardData)?.getData('text') || '';
            const digits = pasted.replace(/\D/g, '').slice(0, otpDigits.length);
            if (!digits) return;
            event.preventDefault();
            for (let i = 0; i < otpDigits.length; i++) {
                otpDigits[i].value = digits[i] || '';
            }
            otpConfirmError?.classList.add('d-none');
            const targetIdx = Math.min(digits.length, otpDigits.length - 1);
            otpDigits[targetIdx]?.focus();
        });
    });

    phoneInput?.addEventListener('input', () => {
        phoneInput.classList.remove('is-invalid');
    });

    sendPhoneForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!phoneInput || !sendPhoneBtn) return;

        const rawPhone = phoneInput.value.trim();
        if (!rawPhone) {
            phoneInput.classList.add('is-invalid');
            if (phoneError) phoneError.textContent = 'Please enter your Bangladesh mobile number.';
            phoneInput.focus();
            return;
        }

        phoneInput.classList.remove('is-invalid');
        sendPhoneBtn.disabled = true;
        sendPhoneBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Sending...';

        try {
            const res = await window.apiFetch('/api/verify/phone/send', {
                method: 'POST',
                body: JSON.stringify({ phone: rawPhone }),
            });

            const data = res?.data || {};
            if (data.phone) phoneInput.value = data.phone;

            window.showToast(res.message || 'Verification code sent.', 'success');

            if (devOtpBox && devOtpText) {
                if (data.dev_code) {
                    devOtpText.textContent = `Dev mode: your code is ${data.dev_code}`;
                    devOtpBox.classList.remove('d-none');
                } else {
                    devOtpBox.classList.add('d-none');
                }
            }

            if (confirmOtpForm) {
                clearOtpBoxes();
                otpConfirmError?.classList.add('d-none');
                confirmOtpForm.classList.remove('d-none');
                otpDigits[0]?.focus();
            }

            startPhoneCooldown(data.cooldown_seconds || 60);
        } catch (err) {
            const retryAfter = err?.payload?.data?.retry_after;
            if (retryAfter && Number(retryAfter) > 0) {
                startPhoneCooldown(Number(retryAfter));
            } else {
                sendPhoneBtn.disabled = false;
                sendPhoneBtn.innerHTML = origPhoneBtnHtml;
            }
        }
    });

    confirmOtpForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!confirmOtpBtn) return;

        const code = readOtpCode();
        if (!/^\d{6}$/.test(code)) {
            if (otpConfirmError) {
                otpConfirmError.textContent = 'Please enter all 6 digits of your verification code.';
                otpConfirmError.classList.remove('d-none');
            }
            otpDigits[0]?.focus();
            return;
        }

        const origConfirmHtml = confirmOtpBtn.innerHTML;
        confirmOtpBtn.disabled = true;
        confirmOtpBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Verifying...';
        otpConfirmError?.classList.add('d-none');

        try {
            const res = await window.apiFetch('/api/verify/phone/confirm', {
                method: 'POST',
                body: JSON.stringify({ code }),
            });

            window.showToast(res.message || 'Phone number verified!', 'success');

            if (phoneStatusChip && phoneStatusText) {
                phoneStatusChip.classList.remove('tc-badge-pending');
                phoneStatusChip.classList.add('tc-badge-confirmed');
                const icon = phoneStatusChip.querySelector('i');
                if (icon) icon.className = 'bi bi-check-circle-fill me-1';
                phoneStatusText.textContent = 'Verified';
            }
            if (checklistPhoneIcon) {
                checklistPhoneIcon.className = 'bi bi-check-circle-fill text-success';
            }

            confirmOtpForm.classList.add('d-none');
            devOtpBox?.classList.add('d-none');
            clearOtpBoxes();
        } catch (err) {
            if (otpConfirmError) {
                otpConfirmError.textContent = err?.message || 'Verification failed. Please try again.';
                otpConfirmError.classList.remove('d-none');
            }
        } finally {
            confirmOtpBtn.disabled = false;
            confirmOtpBtn.innerHTML = origConfirmHtml;
        }
    });
})();
