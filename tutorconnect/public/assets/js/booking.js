/**
 * Selectable slot chips, booking confirmation modal, and POST /api/bookings handler on /tutors/{id}.
 * Preserves existing modal flow and 409 Conflict handling.
 */

(function () {
    'use strict';

    const slotsList = document.getElementById('slotsByDateList');
    const requestBtn = document.getElementById('requestBookingBtn');
    const summaryEl = document.getElementById('bookingSelectionSummary');
    const summaryPriceEl = document.getElementById('bookingSelectionPrice');
    const defaultPriceText = summaryPriceEl ? summaryPriceEl.textContent : '';
    const offcanvasEl = document.getElementById('bookingPickerOffcanvas');

    const modalEl = document.getElementById('bookConfirmModal');
    const dateEl = document.getElementById('confirmBookingDate');
    const timeEl = document.getElementById('confirmBookingTime');
    const durationEl = document.getElementById('confirmBookingDuration');
    const priceEl = document.getElementById('confirmBookingPrice');
    const confirmBtn = document.getElementById('confirmBookingBtn');
    const cancelBtn = document.getElementById('cancelBookingModalBtn');

    const locWrap = document.getElementById('bookingLocationFieldsWrap');
    const inPersonInputs = document.getElementById('inPersonBookingInputs');
    const modeOnlineRadio = document.getElementById('sessionModeOnline');
    const modeInPersonRadio = document.getElementById('sessionModeInPerson');
    const venueSelect = document.getElementById('bookingVenueSelect');
    const areaSelect = document.getElementById('bookingAreaSelect');
    const modalErrorEl = document.getElementById('bookingModalError');

    if (!slotsList || !modalEl || !confirmBtn) return;

    function syncInPersonVisibility() {
        if (!inPersonInputs || !locWrap) return;
        const isInPerson = Boolean(modeInPersonRadio && modeInPersonRadio.checked);
        inPersonInputs.classList.toggle('d-none', !isInPerson);
        modalErrorEl?.classList.add('d-none');
    }

    modeOnlineRadio?.addEventListener('change', syncInPersonVisibility);
    modeInPersonRadio?.addEventListener('change', syncInPersonVisibility);
    venueSelect?.addEventListener('change', () => modalErrorEl?.classList.add('d-none'));
    areaSelect?.addEventListener('change', () => modalErrorEl?.classList.add('d-none'));
    syncInPersonVisibility();

    let selectedSlotId = null;
    let selectedSlotBtn = null;
    let isSubmitting = false;
    const defaultConfirmText = confirmBtn.textContent || 'Confirm booking';

    function getModalInstance() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function hideOffcanvasIfOpen() {
        if (!offcanvasEl || typeof bootstrap === 'undefined' || !bootstrap.Offcanvas) return;
        const instance = bootstrap.Offcanvas.getInstance(offcanvasEl);
        if (instance && offcanvasEl.classList.contains('show')) {
            instance.hide();
        }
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

    function clearSelection() {
        if (selectedSlotBtn) {
            selectedSlotBtn.classList.remove('is-selected');
            selectedSlotBtn.setAttribute('aria-pressed', 'false');
        }
        selectedSlotId = null;
        selectedSlotBtn = null;

        if (summaryEl) {
            summaryEl.textContent = 'Select a time slot above';
        }
        if (summaryPriceEl) {
            summaryPriceEl.textContent = defaultPriceText;
        }
        if (requestBtn) {
            requestBtn.disabled = true;
            requestBtn.textContent = 'Select a time slot';
        }
    }

    function selectSlotChip(btn) {
        if (!btn || btn.disabled || btn.classList.contains('is-unavailable')) return;

        if (selectedSlotBtn && selectedSlotBtn !== btn) {
            selectedSlotBtn.classList.remove('is-selected');
            selectedSlotBtn.setAttribute('aria-pressed', 'false');
        }

        selectedSlotBtn = btn;
        selectedSlotId = Number(btn.dataset.slotId || 0);
        btn.classList.add('is-selected');
        btn.setAttribute('aria-pressed', 'true');

        const slotDate = btn.dataset.slotDate || '';
        const slotTime = btn.dataset.slotTime || '';
        const slotPrice = btn.dataset.slotPrice || '0';
        const formattedPrice = window.formatMoney ? window.formatMoney(slotPrice) : `৳${slotPrice}`;

        if (summaryEl) {
            summaryEl.textContent = `${slotDate} · ${slotTime}`;
        }
        if (summaryPriceEl) {
            summaryPriceEl.textContent = formattedPrice;
        }
        if (requestBtn) {
            requestBtn.disabled = false;
            requestBtn.textContent = `Request booking - ${formattedPrice}`;
        }
    }

    function openConfirmForSelected() {
        if (!selectedSlotBtn || !selectedSlotId || isSubmitting) return;

        if (dateEl) dateEl.textContent = selectedSlotBtn.dataset.slotDate || '—';
        if (timeEl) timeEl.textContent = selectedSlotBtn.dataset.slotTime || '—';
        if (durationEl) durationEl.textContent = selectedSlotBtn.dataset.slotDuration || '—';
        if (priceEl) {
            priceEl.textContent = selectedSlotBtn.dataset.slotPrice
                ? (window.formatMoney ? window.formatMoney(selectedSlotBtn.dataset.slotPrice) : `৳${selectedSlotBtn.dataset.slotPrice}`)
                : '—';
        }

        hideOffcanvasIfOpen();
        const modal = getModalInstance();
        if (modal) modal.show();
    }

    function markSlotBooked(slotBtn) {
        if (!slotBtn) return;
        slotBtn.disabled = true;
        slotBtn.classList.remove('is-selected');
        slotBtn.classList.add('is-unavailable');
        slotBtn.setAttribute('aria-pressed', 'false');
        slotBtn.setAttribute('aria-disabled', 'true');
        slotBtn.title = 'Requested';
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
            const emptyBox = document.createElement('div');
            emptyBox.className = 'tc-review-empty text-center py-4 px-3';
            const title = document.createElement('p');
            title.className = 'fw-medium mb-1';
            title.textContent = 'No open slots right now';
            const sub = document.createElement('p');
            sub.className = 'small text-muted mb-0';
            sub.textContent = 'Check back later for new availability.';
            emptyBox.appendChild(title);
            emptyBox.appendChild(sub);
            slotsList.replaceWith(emptyBox);
        }
    }

    slotsList.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-book-slot');
        if (!btn || btn.disabled || btn.classList.contains('is-unavailable') || isSubmitting) return;

        if (requestBtn) {
            selectSlotChip(btn);
        } else {
            selectedSlotBtn = btn;
            selectedSlotId = Number(btn.dataset.slotId || 0);
            openConfirmForSelected();
        }
    });

    if (requestBtn) {
        requestBtn.addEventListener('click', openConfirmForSelected);
    }

    confirmBtn.addEventListener('click', async () => {
        if (isSubmitting || !selectedSlotId) return;

        const payload = { slot_id: selectedSlotId };
        if (locWrap) {
            const isInPerson = Boolean(modeInPersonRadio && modeInPersonRadio.checked);
            payload.session_mode = isInPerson ? 'in_person' : 'online';
            if (isInPerson) {
                const venueVal = venueSelect ? venueSelect.value.trim() : '';
                const areaVal = areaSelect ? Number(areaSelect.value || 0) : 0;
                if (!venueVal) {
                    if (modalErrorEl) {
                        modalErrorEl.textContent = 'Please select a meeting venue for this in-person session.';
                        modalErrorEl.classList.remove('d-none');
                    }
                    venueSelect?.focus();
                    return;
                }
                if (!areaVal) {
                    if (modalErrorEl) {
                        modalErrorEl.textContent = 'Please select an area for this in-person session.';
                        modalErrorEl.classList.remove('d-none');
                    }
                    areaSelect?.focus();
                    return;
                }
                payload.venue_type = venueVal;
                payload.location_id = areaVal;
            }
        }

        modalErrorEl?.classList.add('d-none');
        isSubmitting = true;

        const targetBtn = selectedSlotBtn;
        if (targetBtn) targetBtn.disabled = true;
        setConfirmLoading(true);

        try {
            await window.apiFetch('api/bookings', {
                method: 'POST',
                body: JSON.stringify(payload),
                suppressErrorToast: true,
            });

            getModalInstance()?.hide();
            markSlotBooked(targetBtn);
            clearSelection();

            if (typeof window.showToast === 'function') {
                window.showToast('Request sent', 'success');
            }
        } catch (err) {
            getModalInstance()?.hide();

            if (err && err.status === 409) {
                if (typeof window.showToast === 'function') {
                    window.showToast('Sorry, this slot was just taken', 'warning');
                }
                removeTakenSlot(targetBtn);
                clearSelection();
            } else {
                if (targetBtn && !targetBtn.classList.contains('is-unavailable')) {
                    targetBtn.disabled = false;
                }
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
