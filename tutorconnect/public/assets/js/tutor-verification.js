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
                phoneStatusText.textContent = 'Done';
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
                badge.className = 'tc-badge ' + (
                    status === 'approved'
                        ? 'tc-badge-confirmed'
                        : (status === 'rejected' ? 'tc-badge-cancelled' : 'tc-badge-pending')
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
                chip.className = 'tc-badge tc-badge-required';
                chip.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1" aria-hidden="true"></i>Required';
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
