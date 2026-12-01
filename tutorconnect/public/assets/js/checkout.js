/**
 * Simulated Checkout client script (/checkout/{courseId}):
 * - Validates fake card inputs locally (never sent to server; inputs have no name attributes)
 * - Calls POST /api/checkout/{courseId}/pay with CSRF header, button spinner, and double-click guard
 * - Redirects to /checkout/{courseId}/success on confirmation
 */

(function () {
    'use strict';

    const form = document.getElementById('simulatedCheckoutForm');
    if (!form) return;

    const courseId = form.dataset.courseId;
    const nameInput = document.getElementById('simCardName');
    const numberInput = document.getElementById('simCardNumber');
    const expiryInput = document.getElementById('simCardExpiry');
    const cvcInput = document.getElementById('simCardCvc');
    const payBtn = document.getElementById('payNowBtn');

    let isSubmitting = false;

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

        isSubmitting = true;
        const origHtml = payBtn ? payBtn.innerHTML : '';
        if (payBtn) {
            payBtn.disabled = true;
            payBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing payment...';
        }

        try {
            // Intentionally send an empty JSON object — card inputs are never transmitted.
            const res = await window.apiFetch(`/api/checkout/${courseId}/pay`, {
                method: 'POST',
                body: JSON.stringify({}),
            });

            window.showToast(res.message || 'Payment confirmed!', 'success');
            const target = res?.data?.redirect_url;
            if (target) {
                window.location.assign(target);
                return;
            }
        } catch (_) {
            // apiFetch displays the error toast
            isSubmitting = false;
            if (payBtn) {
                payBtn.disabled = false;
                payBtn.innerHTML = origHtml;
            }
        }
    });
})();
