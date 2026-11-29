/**
 * Slot booking confirmation modal and POST /api/bookings handler on /tutors/{id}.
 */

(function () {
    'use strict';

    const slotsList = document.getElementById('slotsByDateList');
    const modalEl = document.getElementById('bookConfirmModal');
    const dateEl = document.getElementById('confirmBookingDate');
    const timeEl = document.getElementById('confirmBookingTime');
    const priceEl = document.getElementById('confirmBookingPrice');
    const confirmBtn = document.getElementById('confirmBookingBtn');
    const cancelBtn = document.getElementById('cancelBookingModalBtn');

    if (!slotsList || !modalEl || !confirmBtn) return;

    let selectedSlotId = null;
    let selectedSlotBtn = null;
    let isSubmitting = false;
    const defaultConfirmText = confirmBtn.textContent || 'Confirm Booking';

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function setConfirmLoading(loading) {
        confirmBtn.disabled = loading;
        if (cancelBtn) cancelBtn.disabled = loading;

        if (loading) {
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-1';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            confirmBtn.replaceChildren(spinner, document.createTextNode('Booking...'));
        } else {
            confirmBtn.textContent = defaultConfirmText;
        }
    }

    function markSlotBooked(slotBtn) {
        if (!slotBtn) return;
        const row = slotBtn.closest('[data-slot-row]');
        const badge = document.createElement('span');
        badge.className = 'badge text-bg-secondary';
        badge.textContent = 'Booked';
        slotBtn.replaceWith(badge);
        if (row) {
            row.classList.add('opacity-75');
        }
    }

    function removeTakenSlot(slotBtn) {
        if (!slotBtn) return;
        const row = slotBtn.closest('[data-slot-row]');
        const dateGroup = slotBtn.closest('[data-date-group]');
        if (row) row.remove();

        if (dateGroup && !dateGroup.querySelector('[data-slot-row]')) {
            dateGroup.remove();
        }

        if (!slotsList.querySelector('[data-slot-row]')) {
            const emptyMsg = document.createElement('p');
            emptyMsg.className = 'text-body-secondary mb-0';
            emptyMsg.textContent = 'No upcoming open slots available right now.';
            slotsList.replaceWith(emptyMsg);
        }
    }

    slotsList.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-book-slot');
        if (!btn || btn.disabled || isSubmitting) return;

        selectedSlotId = Number(btn.dataset.slotId || 0);
        selectedSlotBtn = btn;

        if (dateEl) dateEl.textContent = btn.dataset.slotDate || '—';
        if (timeEl) timeEl.textContent = btn.dataset.slotTime || '—';
        if (priceEl) priceEl.textContent = btn.dataset.slotPrice ? `\u09F3${btn.dataset.slotPrice}` : '—';

        const modal = getModalInstance();
        if (modal) modal.show();
    });

    confirmBtn.addEventListener('click', async () => {
        if (isSubmitting || !selectedSlotId) return;
        isSubmitting = true;

        const targetBtn = selectedSlotBtn;
        if (targetBtn) targetBtn.disabled = true;
        setConfirmLoading(true);

        try {
            await window.apiFetch('api/bookings', {
                method: 'POST',
                body: JSON.stringify({ slot_id: selectedSlotId }),
                suppressErrorToast: true,
            });

            getModalInstance()?.hide();
            markSlotBooked(targetBtn);
            if (typeof window.showToast === 'function') {
                window.showToast('Request sent', 'success');
            }
            selectedSlotId = null;
            selectedSlotBtn = null;
        } catch (err) {
            getModalInstance()?.hide();

            if (err && err.status === 409) {
                if (typeof window.showToast === 'function') {
                    window.showToast('Sorry, this slot was just taken', 'warning');
                }
                removeTakenSlot(targetBtn);
                selectedSlotId = null;
                selectedSlotBtn = null;
            } else {
                if (targetBtn) targetBtn.disabled = false;
                if (typeof window.showToast === 'function') {
                    window.showToast(err?.message || 'Unable to complete booking. Please try again.', 'danger');
                }
            }
        } finally {
            setConfirmLoading(false);
            isSubmitting = false;
        }
    });
})();
