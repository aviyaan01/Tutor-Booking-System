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
            let remaining = 1;
            const timer = setInterval(() => {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(timer);
                    window.location.assign(redirectUrl);
                } else if (secEl) {
                    secEl.textContent = String(remaining);
                }
            }, 900);
        }
        return;
    }

    const verifyPageRoot = document.getElementById('verificationProgressHeader');
    if (!verifyPageRoot) return;

    function setStatusChip(el, state, customLabel) {
        if (!el) return;
        const map = {
            done: { cls: 'tc-status-chip-done', icon: 'bi-check-circle-fill', label: 'Done' },
            pending: { cls: 'tc-status-chip-pending', icon: 'bi-hourglass-split', label: 'Pending' },
            required: { cls: 'tc-status-chip-required', icon: 'bi-exclamation-circle-fill', label: 'Required' },
            rejected: { cls: 'tc-status-chip-rejected', icon: 'bi-x-circle-fill', label: 'Rejected' },
            todo: { cls: 'tc-status-chip-todo', icon: 'bi-circle', label: 'To do' },
        };
        const meta = map[state] || map.todo;
        el.className = `tc-status-chip ${meta.cls}`;
        el.innerHTML = `<i class="bi ${meta.icon}" aria-hidden="true"></i><span>${customLabel || meta.label}</span>`;
    }

    function applyStatusSnapshot(st) {
        if (!st || typeof st !== 'object') return;
        const steps = st.steps || {};

        // Progress header
        const doneText = document.getElementById('verifyStepsDoneText');
        const pctText = document.getElementById('verifyProgressPctText');
        const pctBar = document.getElementById('verifyProgressBar');
        if (doneText && st.done_count !== undefined && st.total_steps !== undefined) {
            doneText.textContent = `${st.done_count} of ${st.total_steps} steps done`;
        }
        if (pctText && st.progress_pct !== undefined) {
            pctText.textContent = `${st.progress_pct}% complete`;
        }
        if (pctBar && st.progress_pct !== undefined) {
            pctBar.style.width = `${st.progress_pct}%`;
            pctBar.setAttribute('aria-valuenow', String(st.progress_pct));
        }

        // Email card live update
        if (steps.email) {
            setStatusChip(document.getElementById('stepEmailStatusChip'), steps.email);
            if (steps.email === 'done') {
                document.getElementById('emailVerifyCard')?.classList.remove('tc-card-incomplete');
                document.getElementById('emailVerifyFormWrap')?.classList.add('d-none');
                const sum = document.getElementById('emailVerifiedSummary');
                const txt = document.getElementById('emailVerifiedMaskedText');
                if (txt && (st.inst_email_masked || st.masked_email)) {
                    txt.textContent = st.inst_email_masked || st.masked_email;
                }
                sum?.classList.remove('d-none');
            }
        }

        // Phone card live update
        if (steps.phone) {
            setStatusChip(document.getElementById('phoneVerifyStatusChip'), steps.phone);
            if (steps.phone === 'done') {
                document.getElementById('phoneVerifyCard')?.classList.remove('tc-card-incomplete');
                document.getElementById('phoneVerifyFormWrap')?.classList.add('d-none');
                const sum = document.getElementById('phoneVerifiedSummary');
                const txt = document.getElementById('phoneVerifiedMaskedText');
                if (txt && st.masked_phone) {
                    txt.textContent = st.masked_phone;
                }
                sum?.classList.remove('d-none');
            }
        }

        // Proof card live update
        if (steps.proof) {
            setStatusChip(document.getElementById('stepProofStatusChip'), steps.proof);
            if (steps.proof === 'done' || steps.proof === 'pending') {
                document.getElementById('docUploadCard')?.classList.remove('tc-card-incomplete');
            }
            if (st.has_path_a) {
                document.getElementById('pathAFormWrap')?.classList.add('d-none');
                document.getElementById('pathAVerifiedPendingBox')?.classList.add('d-none');
                const emailEl = document.getElementById('pathAVerifiedEmailAuto');
                if (emailEl && st.inst_email_masked) emailEl.textContent = st.inst_email_masked;
                document.getElementById('pathAVerifiedAutoBox')?.classList.remove('d-none');
            } else if (st.has_path_a_pending) {
                document.getElementById('pathAFormWrap')?.classList.add('d-none');
                document.getElementById('pathAVerifiedAutoBox')?.classList.add('d-none');
                const emailEl = document.getElementById('pathAVerifiedEmailPending');
                if (emailEl && st.inst_email_masked) emailEl.textContent = st.inst_email_masked;
                document.getElementById('pathAVerifiedPendingBox')?.classList.remove('d-none');
            }
        }

        // Areas card live update
        if (steps.areas) {
            setStatusChip(document.getElementById('stepAreasStatusChip'), steps.areas);
            if (steps.areas === 'done') {
                document.getElementById('stepAreasCard')?.classList.remove('tc-card-incomplete');
            }
        }

        // Checklist icons
        const setCheckIcon = (id, ok) => {
            const el = document.getElementById(id);
            if (el) el.className = ok ? 'bi bi-check-circle-fill text-success' : 'bi bi-circle text-body-secondary';
        };
        setCheckIcon('checklistProfileIcon', steps.profile === 'done');
        setCheckIcon('checklistEmailIcon', steps.email === 'done');
        setCheckIcon('checklistPhoneIcon', steps.phone === 'done');
        setCheckIcon('checklistProofIcon', steps.proof === 'done' || steps.proof === 'pending');
        setCheckIcon('checklistAreasIcon', steps.areas === 'done');

        // Submit button live state
        const submitBtn = document.getElementById('submitVerificationBtn');
        if (submitBtn && !submitBtn.disabled) {
            const inc = Array.isArray(st.incomplete_steps) ? st.incomplete_steps : [];
            submitBtn.dataset.canSubmit = st.can_submit ? '1' : '0';
            submitBtn.dataset.incompleteSteps = JSON.stringify(inc);
            if (st.can_submit) {
                submitBtn.classList.remove('tc-btn-submit-warning');
                submitBtn.classList.add('btn-primary');
                submitBtn.innerHTML = `<i class="bi bi-send-check me-1" aria-hidden="true"></i>${st.has_path_a ? 'Complete instant verification' : 'Submit for review'}`;
                document.getElementById('verifyIncompleteBanner')?.classList.add('d-none');
                document.getElementById('submitMissingBox')?.classList.add('d-none');
            } else if (inc.length > 0) {
                submitBtn.classList.remove('btn-primary');
                submitBtn.classList.add('tc-btn-submit-warning');
                submitBtn.innerHTML = `<i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Submit for review (${inc.length} ${inc.length === 1 ? 'step' : 'steps'} left)`;
            }
        }
    }

    // Poll GET /api/verify/status every 5s while page is visible (for cross-tab email confirmation)
    let statusPollTimer = null;
    async function pollVerificationStatus() {
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await window.apiFetch('/api/verify/status', {
                method: 'GET',
                suppressErrorToast: true,
            });
            if (res?.data) {
                applyStatusSnapshot(res.data);
                if (res.data.verification_status === 'verified' && statusPollTimer) {
                    clearInterval(statusPollTimer);
                    statusPollTimer = null;
                }
            }
        } catch (_) {
            // Silent background poll
        }
    }
    statusPollTimer = setInterval(pollVerificationStatus, 5000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pollVerificationStatus();
        }
    });

    // Reusable email-send form binder (used by Step 2 Email card & Step 4 Path A card)
    function bindEmailVerifyForm(opts) {
        const f = document.getElementById(opts.formId);
        if (!f) return;
        const input = document.getElementById(opts.inputId);
        const errEl = document.getElementById(opts.errorId);
        const btn = document.getElementById(opts.btnId);
        const fbEl = document.getElementById(opts.feedbackId);
        const devWrap = document.getElementById(opts.devWrapId);
        const devAnchor = document.getElementById(opts.devAnchorId);

        let cdTimer = null;
        const origHtml = btn ? btn.innerHTML : 'Send link';

        function startCd(seconds) {
            if (!btn) return;
            let left = Math.max(1, Number(seconds || 60));
            clearInterval(cdTimer);
            btn.disabled = true;
            btn.textContent = `Resend in ${left}s`;
            cdTimer = setInterval(() => {
                left -= 1;
                if (left <= 0) {
                    clearInterval(cdTimer);
                    cdTimer = null;
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                } else {
                    btn.textContent = `Resend in ${left}s`;
                }
            }, 1000);
        }

        input?.addEventListener('input', () => {
            input.classList.remove('is-invalid');
        });

        f.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!input || !btn) return;

            const email = input.value.trim();
            if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                input.classList.add('is-invalid');
                if (errEl) errEl.textContent = 'Please enter a valid email address.';
                input.focus();
                return;
            }

            input.classList.remove('is-invalid');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Sending...';

            try {
                const payloadBody = { email };
                if (opts.scope) payloadBody.scope = opts.scope;
                const res = await window.apiFetch('/api/verify/email/send', {
                    method: 'POST',
                    body: JSON.stringify(payloadBody),
                });

                const data = res?.data || {};
                window.showToast(res.message || 'Verification link sent.', 'success');

                if (fbEl) {
                    fbEl.innerHTML = `<i class="bi bi-check-circle-fill tc-alert-icon" aria-hidden="true"></i><div class="tc-alert-body"></div>`;
                    fbEl.querySelector('.tc-alert-body').textContent = res.message || `Verification link sent to ${data.masked_email || email}.`;
                    fbEl.classList.remove('d-none');
                }

                if (devWrap && devAnchor && data.dev_verify_url) {
                    devAnchor.href = data.dev_verify_url;
                    devWrap.classList.remove('d-none');
                }

                startCd(data.cooldown_seconds || 60);
            } catch (err) {
                const retryAfter = err?.payload?.data?.retry_after;
                if (err?.message && errEl) {
                    input.classList.add('is-invalid');
                    errEl.textContent = err.message;
                }
                if (retryAfter && Number(retryAfter) > 0) {
                    startCd(Number(retryAfter));
                } else {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
        });
    }

    // 2. Step 2 Account Email & Step 4 Path A Email Forms
    bindEmailVerifyForm({
        formId: 'verifyEmailForm',
        inputId: 'verifyEmailInput',
        errorId: 'verifyEmailError',
        btnId: 'sendEmailVerifyBtn',
        feedbackId: 'emailSentFeedback',
        devWrapId: 'devEmailLinkWrap',
        devAnchorId: 'devEmailLinkAnchor',
        scope: 'auto',
    });

    bindEmailVerifyForm({
        formId: 'verifyPathAEmailForm',
        inputId: 'verifyPathAEmailInput',
        errorId: 'verifyPathAEmailError',
        btnId: 'sendPathAEmailBtn',
        feedbackId: 'pathASentFeedback',
        devWrapId: 'devPathALinkWrap',
        devAnchorId: 'devPathALinkAnchor',
        scope: 'institution',
    });

    // Remember Path A / Path B tab choice in localStorage
    const PROOF_TAB_KEY = 'tc_verify_proof_tab';
    const proofTabBtns = document.querySelectorAll('#proofTabs button[data-bs-toggle="tab"]');
    if (proofTabBtns.length > 0) {
        try {
            const savedTabId = window.localStorage.getItem(PROOF_TAB_KEY);
            if (savedTabId) {
                const savedBtn = document.getElementById(savedTabId);
                if (savedBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(savedBtn).show();
                }
            }
        } catch (_) {
            // ignore storage errors
        }
        proofTabBtns.forEach((btn) => {
            btn.addEventListener('shown.bs.tab', () => {
                try {
                    window.localStorage.setItem(PROOF_TAB_KEY, btn.id);
                } catch (_) {
                    // ignore
                }
            });
        });
    }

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

    function syncOtpBtnState() {
        if (!confirmOtpBtn) return;
        confirmOtpBtn.disabled = readOtpCode().length !== 6;
    }

    function clearOtpBoxes() {
        otpDigits.forEach((el) => { el.value = ''; });
        syncOtpBtnState();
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
                syncOtpBtnState();
                const nextFocus = Math.min(digits.length, otpDigits.length - 1);
                otpDigits[nextFocus]?.focus();
                return;
            }
            input.value = digits;
            otpConfirmError?.classList.add('d-none');
            syncOtpBtnState();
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
            syncOtpBtnState();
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

            if (res?.data?.status) {
                applyStatusSnapshot(res.data.status);
            } else {
                setStatusChip(phoneStatusChip, 'done');
                if (checklistPhoneIcon) {
                    checklistPhoneIcon.className = 'bi bi-check-circle-fill text-success';
                }
                const txt = document.getElementById('phoneVerifiedMaskedText');
                if (txt && res?.data?.masked_phone) txt.textContent = res.data.masked_phone;
                document.getElementById('phoneVerifyFormWrap')?.classList.add('d-none');
                document.getElementById('phoneVerifiedSummary')?.classList.remove('d-none');
            }

            confirmOtpForm.classList.add('d-none');
            devOtpBox?.classList.add('d-none');
            clearOtpBoxes();
        } catch (err) {
            if (otpConfirmError) {
                otpConfirmError.textContent = err?.message || 'Verification failed. Please try again.';
                otpConfirmError.classList.remove('d-none');
            }
            if (err?.payload?.data?.locked) {
                clearOtpBoxes();
            }
        } finally {
            confirmOtpBtn.innerHTML = origConfirmHtml;
            syncOtpBtnState();
        }
    });

    // 4. Identity Document Upload Card (Path B) on /tutor/verification
    const docForm = document.getElementById('docUploadForm');
    if (docForm) {
        const docTypeSelect = document.getElementById('docTypeSelect');
        const docIdNumberInput = document.getElementById('docIdNumberInput');
        const docDropZone = document.getElementById('docDropZone');
        const docFileInput = document.getElementById('docFileInput');
        const docDropPrompt = document.getElementById('docDropPrompt');
        const docPreviewWrap = document.getElementById('docPreviewWrap');
        const docPreviewImg = document.getElementById('docPreviewImg');
        const docPreviewPdfBadge = document.getElementById('docPreviewPdfBadge');
        const docPreviewName = document.getElementById('docPreviewName');
        const docPreviewMeta = document.getElementById('docPreviewMeta');
        const docClearFileBtn = document.getElementById('docClearFileBtn');
        const docFileError = document.getElementById('docFileError');
        const docConsentCheck = document.getElementById('docConsentCheck');
        const docConsentError = document.getElementById('docConsentError');
        const docProgressWrap = document.getElementById('docUploadProgressWrap');
        const docProgressBar = document.getElementById('docUploadProgressBar');
        const docProgressPct = document.getElementById('docUploadProgressPct');
        const docProgressLabel = document.getElementById('docUploadProgressLabel');
        const docFormError = document.getElementById('docFormError');
        const docUploadBtn = document.getElementById('docUploadBtn');
        const docListContainer = document.getElementById('docListContainer');

        const MAX_DOC_BYTES = 5 * 1024 * 1024;
        const ALLOWED_DOC_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];
        const DOC_TYPE_LABELS = {
            teacher_id: 'Teacher ID card',
            student_id: 'Student ID card',
            selfie: 'Selfie with ID',
            certificate: 'Institution certificate / appointment letter',
        };

        let selectedFile = null;
        let previewObjectUrl = null;
        let isUploading = false;
        const origUploadBtnHtml = docUploadBtn ? docUploadBtn.innerHTML : 'Upload document';

        function formatBytes(bytes) {
            if (bytes < 1024) return `${bytes} B`;
            if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
            return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
        }

        function showError(el, msg) {
            if (!el) return;
            el.textContent = msg;
            el.classList.remove('d-none');
        }

        function hideError(el) {
            if (!el) return;
            el.textContent = '';
            el.classList.add('d-none');
        }

        function clearSelectedFile() {
            selectedFile = null;
            if (previewObjectUrl) {
                URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = null;
            }
            if (docFileInput) docFileInput.value = '';
            if (docPreviewImg) {
                docPreviewImg.src = '';
                docPreviewImg.classList.add('d-none');
            }
            docPreviewPdfBadge?.classList.add('d-none');
            docPreviewWrap?.classList.add('d-none');
            docDropPrompt?.classList.remove('d-none');
            hideError(docFileError);
        }

        function selectFile(file) {
            hideError(docFileError);
            hideError(docFormError);

            if (!file) {
                clearSelectedFile();
                return;
            }

            const ext = (file.name.split('.').pop() || '').toLowerCase();
            const mimeOk = ALLOWED_DOC_TYPES.includes(file.type)
                || (file.type === '' && ['jpg', 'jpeg', 'png', 'pdf'].includes(ext));

            if (!mimeOk) {
                clearSelectedFile();
                showError(docFileError, 'Only JPG, PNG, and PDF files are allowed.');
                return;
            }

            if (file.size <= 0 || file.size > MAX_DOC_BYTES) {
                clearSelectedFile();
                showError(docFileError, 'File size must be between 1 byte and 5 MB.');
                return;
            }

            if (previewObjectUrl) {
                URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = null;
            }

            selectedFile = file;
            if (docPreviewName) docPreviewName.textContent = file.name;
            if (docPreviewMeta) {
                const kind = file.type === 'application/pdf' || ext === 'pdf' ? 'PDF document' : 'Image preview (local only)';
                docPreviewMeta.textContent = `${kind} · ${formatBytes(file.size)}`;
            }

            if (file.type === 'application/pdf' || ext === 'pdf') {
                docPreviewImg?.classList.add('d-none');
                docPreviewPdfBadge?.classList.remove('d-none');
            } else {
                previewObjectUrl = URL.createObjectURL(file);
                if (docPreviewImg) {
                    docPreviewImg.src = previewObjectUrl;
                    docPreviewImg.classList.remove('d-none');
                }
                docPreviewPdfBadge?.classList.add('d-none');
            }

            docDropPrompt?.classList.add('d-none');
            docPreviewWrap?.classList.remove('d-none');
        }

        docDropZone?.addEventListener('click', (event) => {
            if (event.target === docClearFileBtn || docClearFileBtn?.contains(event.target)) {
                return;
            }
            docFileInput?.click();
        });

        docDropZone?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                docFileInput?.click();
            }
        });

        docClearFileBtn?.addEventListener('click', (event) => {
            event.stopPropagation();
            clearSelectedFile();
        });

        docFileInput?.addEventListener('change', () => {
            const file = docFileInput.files && docFileInput.files[0] ? docFileInput.files[0] : null;
            selectFile(file);
        });

        ['dragenter', 'dragover'].forEach((evtName) => {
            docDropZone?.addEventListener(evtName, (event) => {
                event.preventDefault();
                event.stopPropagation();
                docDropZone.classList.add('tc-dropzone-active');
            });
        });

        ['dragleave', 'drop'].forEach((evtName) => {
            docDropZone?.addEventListener(evtName, (event) => {
                event.preventDefault();
                event.stopPropagation();
                docDropZone.classList.remove('tc-dropzone-active');
            });
        });

        docDropZone?.addEventListener('drop', (event) => {
            const file = event.dataTransfer?.files?.[0] || null;
            selectFile(file);
        });

        docConsentCheck?.addEventListener('change', () => {
            if (docConsentCheck.checked) hideError(docConsentError);
        });

        function formatDocDate(iso) {
            if (!iso) return '';
            const d = new Date(iso.replace(' ', 'T') + 'Z');
            if (Number.isNaN(d.getTime())) return iso;
            return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        }

        function renderDocumentList(documents) {
            if (!docListContainer) return;
            docListContainer.innerHTML = '';

            if (!Array.isArray(documents) || documents.length === 0) {
                const p = document.createElement('p');
                p.className = 'small text-body-secondary mb-0';
                p.textContent = 'No verification documents uploaded yet.';
                docListContainer.appendChild(p);
                return;
            }

            const stack = document.createElement('div');
            stack.className = 'vstack gap-2';

            documents.forEach((doc) => {
                const row = document.createElement('div');
                row.className = 'tc-doc-row';

                const top = document.createElement('div');
                top.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

                const left = document.createElement('div');
                const title = document.createElement('div');
                title.className = 'fw-semibold small';
                title.textContent = DOC_TYPE_LABELS[doc.doc_type] || String(doc.doc_type || 'Document');

                const meta = document.createElement('div');
                meta.className = 'small text-body-secondary';
                const dateText = formatDocDate(doc.created_at);
                meta.appendChild(document.createTextNode(dateText ? `Uploaded ${dateText}` : 'Uploaded'));
                if (doc.id_last4) {
                    meta.appendChild(document.createTextNode(' · ID ending in '));
                    const code = document.createElement('code');
                    code.textContent = String(doc.id_last4);
                    meta.appendChild(code);
                }

                left.appendChild(title);
                left.appendChild(meta);

                const right = document.createElement('div');
                right.className = 'd-flex align-items-center gap-2';

                const status = String(doc.status || 'pending').toLowerCase();
                const badge = document.createElement('span');
                badge.className = 'tc-status-chip ' + (
                    status === 'approved'
                        ? 'tc-status-chip-done'
                        : (status === 'rejected' ? 'tc-status-chip-rejected' : 'tc-status-chip-pending')
                );
                badge.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                right.appendChild(badge);

                if (status !== 'approved') {
                    const reBtn = document.createElement('button');
                    reBtn.type = 'button';
                    reBtn.className = 'btn btn-sm btn-outline-primary tc-doc-reupload-btn';
                    reBtn.dataset.docType = String(doc.doc_type || '');
                    reBtn.textContent = 'Re-upload';
                    right.appendChild(reBtn);
                }

                top.appendChild(left);
                top.appendChild(right);
                row.appendChild(top);

                if (status === 'rejected' && doc.reject_reason) {
                    const reasonDiv = document.createElement('div');
                    reasonDiv.className = 'small text-danger mt-2';
                    const icon = document.createElement('i');
                    icon.className = 'bi bi-exclamation-circle me-1';
                    icon.setAttribute('aria-hidden', 'true');
                    const strong = document.createElement('strong');
                    strong.textContent = 'Reason: ';
                    reasonDiv.appendChild(icon);
                    reasonDiv.appendChild(strong);
                    reasonDiv.appendChild(document.createTextNode(String(doc.reject_reason)));
                    row.appendChild(reasonDiv);
                }

                stack.appendChild(row);
            });

            docListContainer.appendChild(stack);
        }

        // Delegate Re-upload button clicks to pre-select doc_type and focus upload area
        docListContainer?.addEventListener('click', (event) => {
            const btn = event.target.closest('.tc-doc-reupload-btn');
            if (!btn) return;
            const targetType = btn.dataset.docType || '';
            if (docTypeSelect && targetType) {
                const hasOpt = Array.from(docTypeSelect.options).some((opt) => opt.value === targetType);
                if (hasOpt) {
                    docTypeSelect.value = targetType;
                }
            }
            clearSelectedFile();
            docForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
            docDropZone?.focus();
            window.showToast('Choose a new file to replace this document.', 'info');
        });

        function setProgress(pct, label) {
            if (docProgressBar) {
                docProgressBar.style.width = `${pct}%`;
                docProgressBar.setAttribute('aria-valuenow', String(pct));
            }
            if (docProgressPct) docProgressPct.textContent = `${pct}%`;
            if (docProgressLabel && label) docProgressLabel.textContent = label;
        }

        docForm.addEventListener('submit', (event) => {
            event.preventDefault();
            if (isUploading) return;

            hideError(docFileError);
            hideError(docConsentError);
            hideError(docFormError);

            if (!selectedFile) {
                showError(docFileError, 'Please choose a JPG, PNG, or PDF file to upload.');
                docDropZone?.focus();
                return;
            }

            if (!docConsentCheck?.checked) {
                showError(docConsentError, 'Please confirm consent before uploading verification documents.');
                docConsentCheck?.focus();
                return;
            }

            const uploadUrl = docForm.dataset.uploadUrl || '/api/verify/documents';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const formData = new FormData();
            formData.append('doc_type', docTypeSelect ? docTypeSelect.value : '');
            formData.append('consent', '1');
            if (docIdNumberInput && docIdNumberInput.value.trim() !== '') {
                formData.append('id_number', docIdNumberInput.value.trim());
            }
            formData.append('file', selectedFile);
            formData.append('_csrf', csrfToken);

            isUploading = true;
            if (docUploadBtn) {
                docUploadBtn.disabled = true;
                docUploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Uploading...';
            }
            docProgressWrap?.classList.remove('d-none');
            setProgress(0, 'Uploading document...');

            const xhr = new XMLHttpRequest();
            xhr.open('POST', uploadUrl, true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            if (csrfToken) {
                xhr.setRequestHeader('X-CSRF-Token', csrfToken);
            }

            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable && e.total > 0) {
                    const pct = Math.min(100, Math.round((e.loaded / e.total) * 100));
                    setProgress(pct, pct >= 100 ? 'Processing document...' : 'Uploading document...');
                }
            });

            xhr.addEventListener('load', () => {
                isUploading = false;
                if (docUploadBtn) {
                    docUploadBtn.disabled = false;
                    docUploadBtn.innerHTML = origUploadBtnHtml;
                }

                let payload = null;
                try {
                    payload = JSON.parse(xhr.responseText);
                } catch (_) {
                    payload = null;
                }

                if (xhr.status >= 200 && xhr.status < 300 && payload && payload.success) {
                    setProgress(100, 'Upload complete');
                    window.showToast(payload.message || 'Document uploaded for review.', 'success');
                    clearSelectedFile();
                    if (docIdNumberInput) docIdNumberInput.value = '';
                    if (Array.isArray(payload.data?.documents)) {
                        renderDocumentList(payload.data.documents);
                    }
                    setTimeout(() => {
                        docProgressWrap?.classList.add('d-none');
                    }, 900);
                } else {
                    docProgressWrap?.classList.add('d-none');
                    const errMsg = payload?.message || 'Could not upload your document. Please try again.';
                    showError(docFormError, errMsg);
                    window.showToast(errMsg, 'error');
                }
            });

            xhr.addEventListener('error', () => {
                isUploading = false;
                if (docUploadBtn) {
                    docUploadBtn.disabled = false;
                    docUploadBtn.innerHTML = origUploadBtnHtml;
                }
                docProgressWrap?.classList.add('d-none');
                showError(docFormError, 'Network error while uploading. Please try again.');
                window.showToast('Network error while uploading.', 'error');
            });

            xhr.send(formData);
        });
    }

    // 5. Verification Center Submit Button (POST /api/verify/submit + incomplete-steps gating)
    const submitVerifyBtn = document.getElementById('submitVerificationBtn');
    const submitVerifyError = document.getElementById('submitVerifyError');
    const incompleteBanner = document.getElementById('verifyIncompleteBanner');
    const incompleteBannerTitle = document.getElementById('verifyIncompleteBannerTitle');
    const incompleteBannerList = document.getElementById('verifyIncompleteBannerList');

    function scrollToStepCard(cardId) {
        const card = document.getElementById(cardId);
        if (!card) return;
        card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        const focusable = card.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), button:not([disabled]), a.btn');
        if (focusable && typeof focusable.focus === 'function') {
            setTimeout(() => focusable.focus({ preventScroll: true }), 260);
        }
    }

    function showIncompleteFeedback(steps) {
        if (!Array.isArray(steps) || steps.length === 0) return;

        // Highlight every incomplete card with a red border and red "Required" status chip
        steps.forEach((step) => {
            const card = step.card_id ? document.getElementById(step.card_id) : null;
            if (card) {
                card.classList.add('tc-card-incomplete');
            }
            const chip = step.chip_id ? document.getElementById(step.chip_id) : null;
            if (chip) {
                setStatusChip(chip, 'required', 'Required');
            }
        });

        if (incompleteBanner && incompleteBannerTitle && incompleteBannerList) {
            const count = steps.length;
            incompleteBannerTitle.textContent = `Please finish ${count} required ${count === 1 ? 'step' : 'steps'} before submitting for review`;
            incompleteBannerList.replaceChildren();

            steps.forEach((step) => {
                const li = document.createElement('li');
                li.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

                const textSpan = document.createElement('span');
                textSpan.textContent = step.message || step.label || 'Incomplete step';

                const goLink = document.createElement('a');
                goLink.href = `#${step.card_id || ''}`;
                goLink.className = 'tc-validation-jump-link js-verify-go-step flex-shrink-0';
                goLink.dataset.cardId = String(step.card_id || '');
                goLink.textContent = 'Go to step \u2192';

                li.appendChild(textSpan);
                li.appendChild(goLink);
                incompleteBannerList.appendChild(li);
            });

            incompleteBanner.classList.remove('d-none');
            incompleteBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
            incompleteBanner.focus({ preventScroll: true });
        }
    }

    incompleteBanner?.addEventListener('click', (event) => {
        const link = event.target.closest('.js-verify-go-step');
        if (!link) return;
        event.preventDefault();
        const cardId = link.getAttribute('data-card-id') || (link.getAttribute('href') || '').replace(/^#/, '');
        if (cardId) scrollToStepCard(cardId);
    });

    if (submitVerifyBtn) {
        const origSubmitHtml = submitVerifyBtn.innerHTML;
        submitVerifyBtn.addEventListener('click', async () => {
            if (submitVerifyBtn.disabled) return;

            const canSubmit = submitVerifyBtn.dataset.canSubmit === '1';
            if (!canSubmit) {
                let incompleteSteps = [];
                try {
                    incompleteSteps = JSON.parse(submitVerifyBtn.dataset.incompleteSteps || '[]');
                } catch (_) {
                    incompleteSteps = [];
                }
                if (incompleteSteps.length > 0) {
                    showIncompleteFeedback(incompleteSteps);
                    window.showToast(`Complete ${incompleteSteps.length} remaining step(s) before submitting.`, 'warning');
                    return;
                }
            }

            submitVerifyBtn.disabled = true;
            submitVerifyBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Submitting...';
            if (submitVerifyError) {
                submitVerifyError.textContent = '';
                submitVerifyError.classList.add('d-none');
            }

            try {
                const res = await window.apiFetch('/api/verify/submit', {
                    method: 'POST',
                    body: JSON.stringify({}),
                });

                window.showToast(res.message || 'Verification submitted!', 'success');
                setTimeout(() => {
                    window.location.reload();
                }, 700);
            } catch (err) {
                submitVerifyBtn.disabled = false;
                submitVerifyBtn.innerHTML = origSubmitHtml;
                if (submitVerifyError) {
                    const missing = err?.payload?.data?.missing;
                    if (Array.isArray(missing) && missing.length > 0) {
                        submitVerifyError.textContent = missing.join(' ');
                    } else {
                        submitVerifyError.textContent = err?.message || 'Could not submit verification.';
                    }
                    submitVerifyError.classList.remove('d-none');
                }
            }
        });
    }
})();
