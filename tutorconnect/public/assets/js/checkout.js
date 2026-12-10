/**
 * Shared checkout client script for BOTH /checkout/{courseId} and /subscribe/checkout/{id},
 * plus the receipt pages (Download receipt -> print dialog).
 *
 * - Card inputs have NO name attribute and are validated locally only; they are never sent to the server.
 * - Fields start empty with zero errors. A field is validated on blur and on submit (after it was "touched"),
 *   and its error clears the moment it becomes valid.
 * - Payment stays server-authoritative: only an optional coupon_code is sent; the server recomputes the price
 *   from the database and the endpoints are idempotent, so retrying never double charges.
 */
(function () {
    'use strict';

    /* ------------------------------------------------------------------ */
    /* Pure helpers (also exported for tests/checkout_validation_test.js)  */
    /* ------------------------------------------------------------------ */

    function digitsOnly(value) {
        return String(value == null ? '' : value).replace(/\D/g, '');
    }

    function formatCardNumber(value) {
        return digitsOnly(value).slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
    }

    function luhn(digits) {
        const d = digitsOnly(digits);
        if (!d.length) return false;
        let sum = 0;
        let alt = false;
        for (let i = d.length - 1; i >= 0; i--) {
            let n = d.charCodeAt(i) - 48;
            if (alt) {
                n *= 2;
                if (n > 9) n -= 9;
            }
            sum += n;
            alt = !alt;
        }
        return sum % 10 === 0;
    }

    function formatExpiry(value, isDeleting) {
        let d = digitsOnly(value).slice(0, 4);
        if (d.length === 1 && d > '1') d = '0' + d;
        if (d.length >= 3) return d.slice(0, 2) + '/' + d.slice(2);
        if (d.length === 2 && !isDeleting) return d + '/';
        return d;
    }

    function formatCvc(value) {
        return digitsOnly(value).slice(0, 4);
    }

    function validateName(value) {
        const t = String(value || '').trim();
        if (!t) return 'Enter the name on your card.';
        if (t.length < 2 || t.length > 60) return 'Name must be 2 to 60 characters.';
        return '';
    }

    function validateNumber(value) {
        const d = digitsOnly(value);
        if (!d.length) return 'Enter your card number.';
        if (d.length < 13 || d.length > 19) return 'Card numbers have 13 to 19 digits.';
        if (!luhn(d)) return 'This card number does not look valid. Please check it.';
        return '';
    }

    function validateExpiry(value, now) {
        const t = String(value || '').trim();
        if (!t) return 'Enter the expiry date.';
        const m = /^(\d{2})\/(\d{2})$/.exec(t);
        if (!m) return 'Use the format MM/YY.';
        const month = parseInt(m[1], 10);
        const year = 2000 + parseInt(m[2], 10);
        if (month < 1 || month > 12) return 'Month must be between 01 and 12.';
        const ref = now instanceof Date ? now : new Date();
        const nowIndex = ref.getFullYear() * 12 + ref.getMonth();
        const cardIndex = year * 12 + (month - 1);
        if (cardIndex < nowIndex) return 'This card has expired.';
        if (year > ref.getFullYear() + 20) return 'Check the expiry year.';
        return '';
    }

    function validateCvc(value) {
        const d = digitsOnly(value);
        if (!d.length) return 'Enter the security code.';
        if (!/^\d{3,4}$/.test(d)) return 'Security code is 3 or 4 digits.';
        return '';
    }

    function normalizeWalletNumber(value) {
        let clean = String(value == null ? '' : value).replace(/[\s-]+/g, '').trim();
        if (clean.startsWith('+88')) {
            clean = clean.slice(3);
        }
        return clean;
    }

    function validateWalletNumber(method, value) {
        const cleanMethod = String(method || '').toLowerCase().trim();
        const normalized = normalizeWalletNumber(value);
        if (!normalized) {
            return 'Enter your mobile wallet number.';
        }
        if (cleanMethod === 'rocket') {
            // Rocket wallet numbers can have 12 digits (extra trailing check digit).
            if (!/^01[3-9]\d{8,9}$/.test(normalized)) {
                return 'Enter a valid 11-digit (or 12-digit) Rocket number starting with 01.';
            }
            return '';
        }
        if (!/^01[3-9]\d{8}$/.test(normalized)) {
            const label = cleanMethod === 'bkash' ? 'bKash' : (cleanMethod === 'upay' ? 'Upay' : 'mobile');
            return `Enter a valid 11-digit ${label} number starting with 01.`;
        }
        return '';
    }

    const api = {
        digitsOnly, formatCardNumber, luhn, formatExpiry, formatCvc,
        validateName, validateNumber, validateExpiry, validateCvc,
        normalizeWalletNumber, validateWalletNumber,
    };
    if (typeof module === 'object' && module && module.exports) {
        module.exports = api;
    }
    if (typeof window !== 'undefined') {
        window.TCCheckout = api;
    }
    if (typeof document === 'undefined') return;

    /* ------------------------------------------------------------------ */
    /* Receipt pages: "Download receipt" opens the print dialog (Save PDF) */
    /* ------------------------------------------------------------------ */
    document.querySelectorAll('[data-print-receipt]').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });

    /* ------------------------------------------------------------------ */
    /* Checkout form                                                       */
    /* ------------------------------------------------------------------ */
    const form = document.getElementById('checkoutForm');
    if (!form) return;

    const mode = form.dataset.mode === 'subscription' ? 'subscription' : 'course';
    const payPath = form.dataset.payPath || '';
    const couponPath = form.dataset.couponPath || '';
    const restartUrl = form.dataset.restartUrl || '';
    const restartLabel = form.dataset.restartLabel || 'Start over';
    const originalFormatted = form.dataset.originalFormatted || '';

    const alertEl = document.getElementById('checkoutAlert');
    const payBtn = document.getElementById('payNowBtn');
    const payIcon = document.getElementById('payNowIcon');
    const paySpinner = document.getElementById('payNowSpinner');
    const payLabel = document.getElementById('payNowBtnLabel');
    const methodWrap = document.getElementById('paymentMethodWrap');
    const methodBtns = Array.from(document.querySelectorAll('.tc-method-btn'));
    const cardWrap = document.getElementById('cardFieldsWrap');
    const walletWrap = document.getElementById('walletFieldsWrap');
    const walletLabel = document.getElementById('walletNumberLabel');
    const walletHint = document.getElementById('walletNumberHint');
    const freeNotice = document.getElementById('freeCouponNotice');
    const brandIcon = document.getElementById('ccBrandIcon');

    const cardFields = [
        { id: 'ccName', label: 'Name on card', validate: validateName },
        { id: 'ccNumber', label: 'Card number', validate: validateNumber },
        { id: 'ccExp', label: 'Expiry date', validate: (v) => validateExpiry(v) },
        { id: 'ccCvc', label: 'Security code', validate: validateCvc },
    ].map((f) => ({
        ...f,
        el: document.getElementById(f.id),
        err: document.getElementById(f.id + 'Error'),
        touched: false,
    })).filter((f) => f.el);

    const walletField = {
        id: 'walletNumber',
        label: 'Mobile number',
        el: document.getElementById('walletNumber'),
        err: document.getElementById('walletNumberError'),
        touched: false,
        validate: (v) => validateWalletNumber(selectedMethod, v),
    };

    const fields = walletField.el ? [...cardFields, walletField] : cardFields;

    let selectedMethod = (form.dataset.selectedMethod || 'card').toLowerCase();
    let isSubmitting = false;
    let isFree = false;
    let appliedCouponCode = '';

    const METHOD_LABELS = { card: 'Card', bkash: 'bKash', rocket: 'Rocket', upay: 'Upay' };

    function syncMethodVisibility() {
        if (methodWrap) methodWrap.classList.toggle('d-none', isFree);
        if (isFree) {
            cardWrap?.classList.add('d-none');
            walletWrap?.classList.add('d-none');
            return;
        }
        const isCard = selectedMethod === 'card';
        cardWrap?.classList.toggle('d-none', !isCard);
        walletWrap?.classList.toggle('d-none', isCard);
    }

    function selectMethod(method) {
        const clean = String(method || 'card').toLowerCase();
        selectedMethod = clean;
        form.dataset.selectedMethod = clean;
        methodBtns.forEach((btn) => {
            const active = btn.dataset.method === clean;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-checked', active ? 'true' : 'false');
        });
        if (walletLabel) {
            const labelText = METHOD_LABELS[clean] || 'Mobile';
            walletLabel.textContent = clean === 'rocket' ? 'Rocket wallet number' : `${labelText} mobile number`;
        }
        if (walletHint) {
            walletHint.textContent = clean === 'rocket'
                ? 'Enter your 11-digit (or 12-digit) Rocket number starting with 01. No PIN or OTP is required.'
                : 'Enter your 11-digit Bangladesh mobile number starting with 01. No PIN or OTP is required.';
        }
        clearAlert();
        fields.forEach((f) => showFieldError(f, ''));
        syncMethodVisibility();
    }

    methodBtns.forEach((btn, idx) => {
        btn.addEventListener('click', () => selectMethod(btn.dataset.method || 'card'));
        btn.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                e.preventDefault();
                const next = methodBtns[(idx + 1) % methodBtns.length];
                next?.focus();
                selectMethod(next?.dataset.method || 'card');
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                e.preventDefault();
                const prev = methodBtns[(idx - 1 + methodBtns.length) % methodBtns.length];
                prev?.focus();
                selectMethod(prev?.dataset.method || 'card');
            }
        });
    });

    function setPayLabel(prefix, amountText) {
        if (!payLabel) return;
        payLabel.replaceChildren();
        payLabel.appendChild(document.createTextNode(prefix));
        if (amountText) {
            const span = document.createElement('span');
            span.className = 'tc-money';
            span.textContent = amountText;
            payLabel.appendChild(span);
        }
    }

    function setMoney(id, text) {
        const el = document.getElementById(id);
        if (el && text) el.textContent = text;
    }

    /* ---------- field validation ---------- */
    function showFieldError(f, message) {
        f.el.classList.toggle('is-invalid', Boolean(message));
        if (message) {
            f.el.setAttribute('aria-invalid', 'true');
        } else {
            f.el.removeAttribute('aria-invalid');
        }
        if (f.err) {
            f.err.textContent = message || '';
            f.err.classList.toggle('is-visible', Boolean(message));
        }
    }

    function checkField(f, force) {
        if (!force && !f.touched) return '';
        const message = f.validate(f.el.value);
        showFieldError(f, message);
        return message;
    }

    function updateBrandIcon() {
        if (!brandIcon) return;
        const d = digitsOnly(document.getElementById('ccNumber')?.value);
        brandIcon.classList.remove('bi-credit-card', 'bi-credit-card-2-front', 'bi-credit-card-2-front-fill');
        if (!d.length) {
            brandIcon.classList.add('bi-credit-card');
            brandIcon.removeAttribute('data-valid');
        } else if (d.length >= 13 && luhn(d)) {
            brandIcon.classList.add('bi-credit-card-2-front-fill');
            brandIcon.setAttribute('data-valid', 'true');
        } else {
            brandIcon.classList.add('bi-credit-card-2-front');
            brandIcon.removeAttribute('data-valid');
        }
    }

    fields.forEach((f) => {
        f.el.addEventListener('blur', () => {
            f.touched = true;
            checkField(f, true);
        });

        f.el.addEventListener('input', (event) => {
            if (f.id === 'ccNumber') {
                const raw = f.el.value;
                const caret = f.el.selectionStart == null ? raw.length : f.el.selectionStart;
                const digitsBefore = digitsOnly(raw.slice(0, caret)).length;
                const formatted = formatCardNumber(raw);
                f.el.value = formatted;
                let pos = 0;
                let seen = 0;
                while (pos < formatted.length && seen < digitsBefore) {
                    if (/\d/.test(formatted[pos])) seen++;
                    pos++;
                }
                try { f.el.setSelectionRange(pos, pos); } catch (_) { /* unsupported input type */ }
                updateBrandIcon();
            } else if (f.id === 'ccExp') {
                const deleting = String(event.inputType || '').startsWith('delete');
                f.el.value = formatExpiry(f.el.value, deleting);
            } else if (f.id === 'ccCvc') {
                f.el.value = formatCvc(f.el.value);
            }
            // Live re-validation only after the field was touched, so errors clear as soon as they are fixed.
            if (f.touched) checkField(f, true);
        });
    });

    /* ---------- alert region (aria-live) ---------- */
    function clearAlert() {
        if (alertEl) alertEl.replaceChildren();
    }

    function renderAlert({ title, message, list, actions, tone }) {
        if (!alertEl) return;
        const box = document.createElement('div');
        box.className = `alert tc-alert tc-alert-${tone || 'danger'} mb-3`;

        const icon = document.createElement('i');
        icon.className = 'bi bi-exclamation-circle-fill tc-alert-icon';
        icon.setAttribute('aria-hidden', 'true');

        const body = document.createElement('div');
        body.className = 'tc-alert-body';

        const strong = document.createElement('div');
        strong.className = 'fw-semibold';
        strong.textContent = title;
        body.appendChild(strong);

        if (message) {
            const p = document.createElement('p');
            p.className = 'small mb-0 mt-1';
            p.textContent = message;
            body.appendChild(p);
        }

        if (list && list.length) {
            const ul = document.createElement('ul');
            ul.className = 'small mb-0 mt-1 ps-3';
            list.forEach((item) => {
                const li = document.createElement('li');
                li.textContent = item;
                ul.appendChild(li);
            });
            body.appendChild(ul);
        }

        if (actions && actions.length) {
            const row = document.createElement('div');
            row.className = 'd-flex flex-wrap gap-2 mt-2';
            actions.forEach((a) => {
                const el = document.createElement(a.href ? 'a' : 'button');
                el.className = 'btn btn-sm btn-outline-secondary tc-touch-btn d-inline-flex align-items-center';
                el.textContent = a.label;
                if (a.href) {
                    el.href = a.href;
                } else {
                    el.type = 'button';
                    el.addEventListener('click', a.onClick);
                }
                row.appendChild(el);
            });
            body.appendChild(row);
        }

        box.append(icon, body);
        alertEl.replaceChildren(box);
    }

    /* ---------- busy state ---------- */
    function setBusy(busy) {
        if (!payBtn) return;
        payBtn.disabled = busy;
        if (busy) {
            payBtn.setAttribute('aria-busy', 'true');
        } else {
            payBtn.removeAttribute('aria-busy');
        }
        paySpinner?.classList.toggle('d-none', !busy);
        payIcon?.classList.toggle('d-none', busy);
        if (busy) {
            setPayLabel('Processing...', '');
        } else {
            restorePayLabel();
        }
    }

    let currentPayAmountText = originalFormatted;
    function restorePayLabel() {
        if (isFree) {
            setPayLabel('Enroll for free', '');
        } else {
            setPayLabel('Pay ', currentPayAmountText);
        }
    }

    /* ---------- payment ---------- */
    function handleFailure(err) {
        const status = Number(err?.status || 0);
        const actions = [];
        let title = 'We could not complete your payment';
        let message = err?.message || 'Something went wrong. Please try again.';

        if (!status) {
            message = 'We could not reach the server. Please check your connection and try again.';
        }

        if (status === 419 || status === 401) {
            title = 'Your session expired';
            message = 'Reload the page to continue. Your order has not been charged.';
            actions.push({ label: 'Reload page', onClick: () => window.location.reload() });
        } else if (!status || status >= 500 || status === 429) {
            actions.push({
                label: 'Try again',
                onClick: () => {
                    clearAlert();
                    payBtn?.click();
                },
            });
            message += ' Your order is safe: retrying will never charge you twice.';
        } else if (restartUrl) {
            actions.push({ label: restartLabel, href: restartUrl });
        }

        renderAlert({ title, message, actions, tone: 'danger' });
        alertEl?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    async function submitPayment() {
        isSubmitting = true;
        setBusy(true);
        clearAlert();
        try {
            // Card inputs are NEVER transmitted. Only method, optional wallet_number, and optional coupon_code are sent.
            const payload = { method: selectedMethod };
            if (!isFree && selectedMethod !== 'card' && walletField.el) {
                payload.wallet_number = walletField.el.value.trim();
            }
            if (mode === 'course' && appliedCouponCode) {
                payload.coupon_code = appliedCouponCode;
            }
            const res = await window.apiFetch(payPath, {
                method: 'POST',
                body: JSON.stringify(payload),
                suppressErrorToast: true,
            });
            const target = res?.data?.redirect_url;
            // Stay busy/disabled while the browser navigates (prevents any double submit).
            if (target) {
                window.location.assign(target);
            } else {
                window.location.reload();
            }
        } catch (err) {
            isSubmitting = false;
            setBusy(false);
            handleFailure(err);
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (isSubmitting) return;

        if (!isFree) {
            const activeFields = selectedMethod === 'card'
                ? cardFields
                : (walletField.el ? [walletField] : []);
            const problems = [];
            let firstInvalid = null;
            activeFields.forEach((f) => {
                f.touched = true;
                const message = checkField(f, true);
                if (message) {
                    problems.push(`${f.label}: ${message}`);
                    if (!firstInvalid) firstInvalid = f;
                }
            });
            if (problems.length) {
                renderAlert({
                    title: problems.length === 1
                        ? 'Please fix 1 field before paying.'
                        : `Please fix ${problems.length} fields before paying.`,
                    list: problems,
                    tone: 'danger',
                });
                firstInvalid.el.focus();
                return;
            }
        }

        submitPayment();
    });

    /* ---------- coupon (course checkout only) ---------- */
    const couponInput = document.getElementById('checkoutCouponInput');
    const applyBtn = document.getElementById('applyCouponBtn');
    const removeBtn = document.getElementById('removeCouponBtn');
    const couponFeedback = document.getElementById('couponFeedback');
    const couponChip = document.getElementById('appliedCouponChip');
    const couponChipLabel = document.getElementById('appliedCouponCodeLabel');
    const discountRow = document.getElementById('summaryDiscountRow');

    function setCouponFeedback(message, isError) {
        if (!couponFeedback) return;
        couponFeedback.textContent = message || '';
        couponFeedback.className = message
            ? `small mt-1 ${isError ? 'text-danger' : 'text-success'}`
            : 'small mt-1 d-none';
        if (couponInput) {
            couponInput.classList.toggle('is-invalid', Boolean(message && isError));
            if (message && isError) {
                couponInput.setAttribute('aria-invalid', 'true');
            } else {
                couponInput.removeAttribute('aria-invalid');
            }
        }
    }

    function showTotals(finalText, discountText) {
        currentPayAmountText = finalText;
        setMoney('summaryTotalPrice', finalText);
        setMoney('summaryTotalMobile', finalText);
        if (discountText) setMoney('summaryDiscountAmount', `-${discountText}`);
    }

    function resetCoupon() {
        appliedCouponCode = '';
        isFree = false;
        couponChip?.classList.add('d-none');
        discountRow?.classList.add('d-none');
        showTotals(originalFormatted, '');
        syncMethodVisibility();
        freeNotice?.classList.add('d-none');
        if (couponInput) {
            couponInput.value = '';
            couponInput.disabled = false;
        }
        if (applyBtn) applyBtn.disabled = false;
        setCouponFeedback('', false);
        restorePayLabel();
    }

    async function applyCoupon() {
        if (!couponInput || !couponPath || !applyBtn) return;
        const code = couponInput.value.trim().toUpperCase();
        if (!code) {
            setCouponFeedback('Enter a coupon code.', true);
            couponInput.focus();
            return;
        }

        window.setButtonLoading?.(applyBtn, true, 'Checking...');
        setCouponFeedback('', false);
        let applied = false;
        try {
            const res = await window.apiFetch(couponPath, {
                method: 'POST',
                body: JSON.stringify({ code }),
                suppressErrorToast: true,
            });
            const data = res?.data || {};
            appliedCouponCode = String(data.code || code);
            isFree = Boolean(data.is_free);
            applied = true;

            if (couponChipLabel) couponChipLabel.textContent = appliedCouponCode;
            couponChip?.classList.remove('d-none');
            discountRow?.classList.remove('d-none');
            showTotals(data.formatted?.final || originalFormatted, data.formatted?.discount || '');
            couponInput.value = appliedCouponCode;
            couponInput.disabled = true;

            syncMethodVisibility();
            freeNotice?.classList.toggle('d-none', !isFree);
            restorePayLabel();
            setCouponFeedback(res?.message || 'Coupon applied!', false);
        } catch (err) {
            setCouponFeedback(err?.message || 'This coupon code is not valid.', true);
        } finally {
            window.setButtonLoading?.(applyBtn, false);
            if (applied) applyBtn.disabled = true;
        }
    }

    applyBtn?.addEventListener('click', applyCoupon);
    couponInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            applyCoupon();
        }
    });
    couponInput?.addEventListener('input', () => {
        if (couponInput.classList.contains('is-invalid')) setCouponFeedback('', false);
    });
    removeBtn?.addEventListener('click', () => {
        resetCoupon();
        couponInput?.focus();
    });
})();
