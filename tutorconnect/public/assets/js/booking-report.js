/**
 * Shared Booking Report Modal handler (POST /api/bookings/{id}/report).
 */

(function () {
    'use strict';

    const modalEl = document.getElementById('reportBookingModal');
    const form = document.getElementById('reportBookingForm');
    if (!modalEl || !form) return;

    const labelEl = document.getElementById('reportBookingLabel');
    const errorEl = document.getElementById('reportBookingError');
    const reasonSelect = document.getElementById('reportReasonSelect');
    const detailsInput = document.getElementById('reportDetailsInput');
    const submitBtn = document.getElementById('submitReportBookingBtn');

    let targetBookingId = null;
    let bsModal = null;

    function getModal() {
        if (!bsModal && window.bootstrap && window.bootstrap.Modal) {
            bsModal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return bsModal;
    }

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('.js-report-booking-btn');
        if (!btn) return;
        const bid = Number(btn.dataset.bookingId || 0);
        if (!bid) return;

        targetBookingId = bid;
        if (labelEl) labelEl.textContent = `#${bid}`;
        if (reasonSelect) reasonSelect.value = '';
        if (detailsInput) detailsInput.value = '';
        errorEl?.classList.add('d-none');
        getModal()?.show();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!targetBookingId || !reasonSelect || !submitBtn) return;

        const reason = reasonSelect.value.trim();
        const details = detailsInput ? detailsInput.value.trim() : '';

        if (reason.length < 3) {
            if (errorEl) {
                errorEl.textContent = 'Please select a reason for your report.';
                errorEl.classList.remove('d-none');
            }
            reasonSelect.focus();
            return;
        }
        errorEl?.classList.add('d-none');

        const origHtml = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Submitting...';

        try {
            const res = await window.apiFetch(`/api/bookings/${encodeURIComponent(String(targetBookingId))}/report`, {
                method: 'POST',
                body: JSON.stringify({ reason, details }),
            });
            window.showToast(res.message || 'Report submitted.', 'success');
            getModal()?.hide();
        } catch (err) {
            if (errorEl) {
                errorEl.textContent = err?.message || 'Could not submit report.';
                errorEl.classList.remove('d-none');
            }
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origHtml;
        }
    });
})();
