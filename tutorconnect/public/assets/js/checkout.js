/**
 * Simulated Checkout client script (/checkout/{courseId}):
 * - Validates coupon codes via POST /api/checkout/{courseId}/coupon (server-side calculation)
 * - Validates fake card inputs locally when final price > 0 (inputs have no name attributes and are never sent)
 * - Bypasses fake card inputs when a 100%-off coupon makes the course free
 * - Calls POST /api/checkout/{courseId}/pay with optional coupon_code (server ALWAYS recomputes price from DB)
 */

(function () {
    'use strict';

    const form = document.getElementById('simulatedCheckoutForm');
    if (!form) return;

    const courseId = form.dataset.courseId;
    const originalFormatted = form.dataset.originalPriceFormatted || '';
    const nameInput = document.getElementById('simCardName');
    const numberInput = document.getElementById('simCardNumber');
    const expiryInput = document.getElementById('simCardExpiry');
    const cvcInput = document.getElementById('simCardCvc');
    const cardFieldsWrap = document.getElementById('simCardFieldsWrap');
    const freeCouponNotice = document.getElementById('freeCouponNotice');
    const payBtn = document.getElementById('payNowBtn');
    const payBtnLabel = document.getElementById('payNowBtnLabel');

    const couponInput = document.getElementById('checkoutCouponInput');
    const applyCouponBtn = document.getElementById('applyCouponBtn');
    const removeCouponBtn = document.getElementById('removeCouponBtn');
    const couponFeedback = document.getElementById('couponFeedback');
    const appliedCouponChip = document.getElementById('appliedCouponChip');
    const appliedCouponCodeLabel = document.getElementById('appliedCouponCodeLabel');
    const summaryDiscountRow = document.getElementById('summaryDiscountRow');
    const summaryDiscountAmount = document.getElementById('summaryDiscountAmount');
    const summaryTotalPrice = document.getElementById('summaryTotalPrice');

    let isSubmitting = false;
    let appliedCouponCode = '';
    let isFreeWithCoupon = false;

    function setCouponFeedback(message, isError) {
        if (!couponFeedback) return;
        if (!message) {
            couponFeedback.textContent = '';
            couponFeedback.classList.add('d-none');
            return;
        }
        couponFeedback.textContent = message;
        couponFeedback.className = `small mt-1 ${isError ? 'text-danger' : 'text-success'}`;
    }

    function resetCouponState() {
        appliedCouponCode = '';
        isFreeWithCoupon = false;
        if (appliedCouponChip) appliedCouponChip.classList.add('d-none');
        if (summaryDiscountRow) summaryDiscountRow.classList.add('d-none');
        if (summaryTotalPrice && originalFormatted) summaryTotalPrice.textContent = originalFormatted;
        if (cardFieldsWrap) cardFieldsWrap.classList.remove('d-none');
        if (freeCouponNotice) freeCouponNotice.classList.add('d-none');
        if (payBtnLabel && originalFormatted) {
            payBtnLabel.textContent = `Pay ${originalFormatted} (Simulated)`;
        }
        if (couponInput) {
            couponInput.value = '';
            couponInput.disabled = false;
        }
        if (applyCouponBtn) applyCouponBtn.disabled = false;
        setCouponFeedback('', false);
    }

    applyCouponBtn?.addEventListener('click', async () => {
        if (!courseId || !couponInput) return;
        const code = couponInput.value.trim().toUpperCase();
        if (!code) {
            setCouponFeedback('Please enter a coupon code.', true);
            couponInput.focus();
            return;
        }

        window.setButtonLoading?.(applyCouponBtn, true, 'Checking...');
        setCouponFeedback('', false);
        try {
            const res = await window.apiFetch(`/api/checkout/${courseId}/coupon`, {
                method: 'POST',
                body: JSON.stringify({ code }),
                suppressErrorToast: true,
            });
            const data = res?.data || {};
            appliedCouponCode = String(data.code || code);
            isFreeWithCoupon = Boolean(data.is_free);

            if (appliedCouponCodeLabel) appliedCouponCodeLabel.textContent = appliedCouponCode;
            if (appliedCouponChip) appliedCouponChip.classList.remove('d-none');
            if (summaryDiscountRow) summaryDiscountRow.classList.remove('d-none');
            if (summaryDiscountAmount && data.formatted?.discount) {
                summaryDiscountAmount.textContent = `-${data.formatted.discount}`;
            }
            if (summaryTotalPrice && data.formatted?.final) {
                summaryTotalPrice.textContent = data.formatted.final;
            }
            if (couponInput) {
                couponInput.value = appliedCouponCode;
                couponInput.disabled = true;
            }

            if (isFreeWithCoupon) {
                cardFieldsWrap?.classList.add('d-none');
                freeCouponNotice?.classList.remove('d-none');
                if (payBtnLabel) payBtnLabel.textContent = 'Enroll for free';
            } else {
                cardFieldsWrap?.classList.remove('d-none');
                freeCouponNotice?.classList.add('d-none');
                if (payBtnLabel && data.formatted?.final) {
                    payBtnLabel.textContent = `Pay ${data.formatted.final} (Simulated)`;
                }
            }

            setCouponFeedback(res?.message || 'Coupon applied!', false);
        } catch (err) {
            setCouponFeedback(err?.message || 'Invalid coupon code.', true);
        } finally {
            window.setButtonLoading?.(applyCouponBtn, false);
            if (appliedCouponCode && applyCouponBtn) {
                applyCouponBtn.disabled = true;
            }
        }
    });

    couponInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            applyCouponBtn?.click();
        }
    });

    removeCouponBtn?.addEventListener('click', () => {
        resetCouponState();
        couponInput?.focus();
    });

    // Gentle client-side formatting for demo inputs
    numberInput?.addEventListener('input', () => {
        const digits = numberInput.value.replace(/\D/g, '').slice(0, 16);
        numberInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
        if (digits.length >= 12) numberInput.classList.remove('is-invalid');
    });

    expiryInput?.addEventListener('input', () => {
        const digits = expiryInput.value.replace(/\D/g, '').slice(0, 4);
        expiryInput.value = digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
        if (/^(0[1-9]|1[0-2])\/\d{2}$/.test(expiryInput.value)) {
            expiryInput.classList.remove('is-invalid');
        }
    });

    cvcInput?.addEventListener('input', () => {
        const digits = cvcInput.value.replace(/\D/g, '').slice(0, 4);
        cvcInput.value = digits;
        if (digits.length >= 3) cvcInput.classList.remove('is-invalid');
    });

    nameInput?.addEventListener('input', () => {
        if (nameInput.value.trim().length >= 2) nameInput.classList.remove('is-invalid');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (isSubmitting || !courseId) return;

        if (!isFreeWithCoupon) {
            let valid = true;

            if (nameInput && nameInput.value.trim().length < 2) {
                nameInput.classList.add('is-invalid');
                valid = false;
            }
            if (numberInput && numberInput.value.replace(/\D/g, '').length < 12) {
                numberInput.classList.add('is-invalid');
                valid = false;
            }
            if (expiryInput && !/^(0[1-9]|1[0-2])\/\d{2}$/.test(expiryInput.value.trim())) {
                expiryInput.classList.add('is-invalid');
                valid = false;
            }
            if (cvcInput && cvcInput.value.replace(/\D/g, '').length < 3) {
                cvcInput.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                form.querySelector('.is-invalid')?.focus();
                return;
            }
        }

        isSubmitting = true;
        window.setButtonLoading?.(payBtn, true, isFreeWithCoupon ? 'Enrolling...' : 'Processing payment...');

        try {
            // Card inputs are NEVER transmitted; only optional coupon_code is sent so server recomputes price from DB.
            const payload = appliedCouponCode ? { coupon_code: appliedCouponCode } : {};
            const res = await window.apiFetch(`/api/checkout/${courseId}/pay`, {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            window.showToast?.(res.message || 'Enrollment confirmed!', 'success');
            const target = res?.data?.redirect_url;
            if (target) {
                window.location.assign(target);
                return;
            }
        } catch (_) {
            // apiFetch displays the error toast
            isSubmitting = false;
            window.setButtonLoading?.(payBtn, false);
        }
    });
})();
