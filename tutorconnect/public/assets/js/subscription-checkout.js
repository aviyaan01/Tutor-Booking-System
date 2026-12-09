/**
 * Monthly subscription checkout handler for /subscribe/checkout/{id}.
 * Card inputs are validated client-side only and never sent to the server.
 */
(function () {
    'use strict';

    const form = document.getElementById('subscriptionCheckoutForm');
    if (!form) return;

    const payUrl = form.dataset.payUrl || '';
    const payBtn = document.getElementById('subPayNowBtn');
    const errEl = document.getElementById('subPayError');

    const nameInput = document.getElementById('simSubCardName');
    const numInput = document.getElementById('simSubCardNumber');
    const expInput = document.getElementById('simSubCardExpiry');
    const cvcInput = document.getElementById('simSubCardCvc');

    function setError(msg) {
        if (!errEl) return;
        if (!msg) {
            errEl.textContent = '';
            errEl.classList.add('d-none');
            return;
        }
        errEl.textContent = msg;
        errEl.classList.remove('d-none');
    }

    // Format card number as 4-digit groups
    numInput?.addEventListener('input', () => {
        const digits = numInput.value.replace(/\D/g, '').slice(0, 16);
        numInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
        numInput.classList.remove('is-invalid');
    });

    expInput?.addEventListener('input', () => {
        const digits = expInput.value.replace(/\D/g, '').slice(0, 4);
        expInput.value = digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
        expInput.classList.remove('is-invalid');
    });

    cvcInput?.addEventListener('input', () => {
        cvcInput.value = cvcInput.value.replace(/\D/g, '').slice(0, 4);
        cvcInput.classList.remove('is-invalid');
    });

    nameInput?.addEventListener('input', () => nameInput.classList.remove('is-invalid'));

    function validateCardFields() {
        let ok = true;
        const nameVal = (nameInput?.value || '').trim();
        if (nameVal.length < 2) {
            nameInput?.classList.add('is-invalid');
            ok = false;
        } else {
            nameInput?.classList.remove('is-invalid');
        }

        const numDigits = (numInput?.value || '').replace(/\D/g, '');
        if (numDigits.length !== 16) {
            numInput?.classList.add('is-invalid');
            ok = false;
        } else {
            numInput?.classList.remove('is-invalid');
        }

        const expVal = (expInput?.value || '').trim();
        if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(expVal)) {
            expInput?.classList.add('is-invalid');
            ok = false;
        } else {
            expInput?.classList.remove('is-invalid');
        }

        const cvcDigits = (cvcInput?.value || '').replace(/\D/g, '');
        if (cvcDigits.length < 3 || cvcDigits.length > 4) {
            cvcInput?.classList.add('is-invalid');
            ok = false;
        } else {
            cvcInput?.classList.remove('is-invalid');
        }

        return ok;
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        setError('');

        if (!validateCardFields()) {
            return;
        }

        window.setButtonLoading?.(payBtn, true, 'Processing…');
        try {
            // Send empty JSON object — NO card data is ever transmitted to the server
            const res = await window.apiFetch(payUrl, {
                method: 'POST',
                body: {},
                silentError: true,
            });
            window.showToast?.(res?.message || 'Payment confirmed!', 'success');
            if (res?.data?.redirect_url) {
                window.location.href = res.data.redirect_url;
                return;
            }
            window.location.reload();
        } catch (err) {
            const msg = err?.message || 'Could not complete payment.';
            setError(msg);
            window.showToast?.(msg, 'danger');
            window.setButtonLoading?.(payBtn, false);
        }
    });
})();
