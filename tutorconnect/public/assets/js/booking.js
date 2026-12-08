/**
 * 14-day week-strip slot picker, local-time slot chips, mobile sticky Book bar,
 * and confirmation modal -> POST /api/bookings handler on /tutors/{id}.
 * Preserves GET /api/tutors/{id}/slots and POST /api/bookings contract & 409 handling.
 */

(function () {
    'use strict';

    const pickerCard = document.getElementById('slotPickerCard');
    const weekStripEl = document.getElementById('slotWeekStrip');
    const slotsList = document.getElementById('slotsByDateList');
    const activeDayHeading = document.getElementById('activeDayHeading');
    const activeDaySlotCount = document.getElementById('activeDaySlotCount');
    const tzLabelEl = document.getElementById('slotPickerTimezone');

    const requestBtn = document.getElementById('requestBookingBtn');
    const summaryEl = document.getElementById('bookingSelectionSummary');
    const summaryPriceEl = document.getElementById('bookingSelectionPrice');
    const defaultPriceText = summaryPriceEl ? summaryPriceEl.textContent : '';

    const mobileSlotLabelEl = document.getElementById('mobileSelectedSlotLabel');
    const mobileSlotPriceEl = document.getElementById('mobileSelectedSlotPrice');
    const mobileSlotUnitEl = document.getElementById('mobileSelectedSlotUnit');
    const mobileBookBtn = document.getElementById('mobileBookSlotBtn');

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

    if (!pickerCard || !weekStripEl || !slotsList) return;

    const isStudent = pickerCard.dataset.isStudent === '1';
    const hourlyRate = Number(pickerCard.dataset.hourlyRate || 0);
    const formatMoney = (val) => (typeof window.formatMoney === 'function' ? window.formatMoney(val) : `৳${val}`);
    const defaultHourlyText = formatMoney(hourlyRate);

    // Local time / date formatters respecting the browser/user 12h/24h preference
    const timeFormatter = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' });
    const dayDowFormatter = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
    const fullDateFormatter = new Intl.DateTimeFormat(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
    const shortDateFormatter = new Intl.DateTimeFormat(undefined, { weekday: 'short', month: 'short', day: 'numeric' });

    function toLocalDateKey(dateObj) {
        const y = dateObj.getFullYear();
        const m = String(dateObj.getMonth() + 1).padStart(2, '0');
        const d = String(dateObj.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function formatLocalSlotTime(startDate, endDate) {
        if (typeof window.formatLocalTime === 'function') {
            return `${window.formatLocalTime(startDate)} – ${window.formatLocalTime(endDate)}`;
        }
        return `${timeFormatter.format(startDate)} – ${timeFormatter.format(endDate)}`;
    }

    // Show user's local timezone short name when available
    if (tzLabelEl) {
        try {
            const parts = new Intl.DateTimeFormat(undefined, { timeZoneName: 'short' }).formatToParts(new Date());
            const tzName = parts.find((p) => p.type === 'timeZoneName')?.value;
            if (tzName) {
                tzLabelEl.textContent = `(${tzName})`;
            }
        } catch (_) {
            // Keep default "(local time)"
        }
    }

    // Parse initial server-rendered open slots into local-timezone model
    const allSlots = [];
    slotsList.querySelectorAll('[data-slot-id]').forEach((btn) => {
        const id = Number(btn.dataset.slotId || 0);
        const startIso = btn.dataset.startIso || '';
        const endIso = btn.dataset.endIso || '';
        const startDate = startIso ? new Date(startIso) : null;
        const endDate = endIso ? new Date(endIso) : null;
        if (!id || !startDate || !endDate || Number.isNaN(startDate.getTime()) || Number.isNaN(endDate.getTime())) {
            return;
        }
        allSlots.push({
            id,
            startDate,
            endDate,
            dateKey: toLocalDateKey(startDate),
            dateLabel: fullDateFormatter.format(startDate),
            shortDateLabel: shortDateFormatter.format(startDate),
            timeLabel: formatLocalSlotTime(startDate, endDate),
            startTimeShort: timeFormatter.format(startDate),
            duration: btn.dataset.slotDuration || '60 min',
            price: Number(btn.dataset.slotPrice || hourlyRate),
            available: !btn.disabled && !btn.classList.contains('is-unavailable'),
        });
    });

    // Build 14 local days starting today
    const todayLocal = new Date();
    todayLocal.setHours(0, 0, 0, 0);
    const weekDays = [];
    for (let i = 0; i < 14; i++) {
        const d = new Date(todayLocal);
        d.setDate(todayLocal.getDate() + i);
        weekDays.push({
            key: toLocalDateKey(d),
            dateObj: d,
            dow: dayDowFormatter.format(d),
            num: String(d.getDate()),
            fullLabel: fullDateFormatter.format(d),
            shortLabel: shortDateFormatter.format(d),
        });
    }

    function getSlotsForDay(dateKey) {
        return allSlots
            .filter((s) => s.dateKey === dateKey)
            .sort((a, b) => a.startDate.getTime() - b.startDate.getTime());
    }

    function getAvailableCountForDay(dateKey) {
        return allSlots.filter((s) => s.dateKey === dateKey && s.available).length;
    }

    function getTotalAvailableCount() {
        return allSlots.filter((s) => s.available).length;
    }

    function findFirstAvailableDayKey() {
        const match = weekDays.find((wd) => getAvailableCountForDay(wd.key) > 0);
        return match ? match.key : (weekDays[0]?.key || toLocalDateKey(todayLocal));
    }

    let activeDayKey = findFirstAvailableDayKey();
    let selectedSlot = null;
    let isSubmitting = false;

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

    const defaultConfirmText = confirmBtn ? (confirmBtn.textContent || 'Confirm booking') : 'Confirm booking';

    function getModalInstance() {
        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function setConfirmLoading(loading) {
        if (!confirmBtn) return;
        if (cancelBtn) cancelBtn.disabled = loading;
        if (typeof window.setButtonLoading === 'function') {
            window.setButtonLoading(confirmBtn, loading, 'Booking...');
        } else {
            confirmBtn.disabled = loading;
            confirmBtn.textContent = loading ? 'Booking...' : defaultConfirmText;
        }
    }

    function syncSelectionUI() {
        const totalFree = getTotalAvailableCount();

        if (!selectedSlot) {
            if (summaryEl) summaryEl.textContent = 'Select a time slot above';
            if (summaryPriceEl) summaryPriceEl.textContent = defaultPriceText || defaultHourlyText;
            if (requestBtn) {
                requestBtn.disabled = true;
                requestBtn.textContent = 'Select a time slot';
            }
            if (mobileSlotPriceEl) mobileSlotPriceEl.textContent = defaultHourlyText;
            if (mobileSlotUnitEl) mobileSlotUnitEl.classList.remove('d-none');
            if (mobileSlotLabelEl) {
                mobileSlotLabelEl.textContent = totalFree > 0
                    ? `${totalFree} open ${totalFree === 1 ? 'slot' : 'slots'} available`
                    : 'No open slots';
            }
            if (mobileBookBtn) {
                mobileBookBtn.textContent = totalFree > 0 ? 'Choose a slot' : 'View schedule';
            }
            return;
        }

        const formattedPrice = formatMoney(selectedSlot.price);
        const compactLabel = `${selectedSlot.shortDateLabel} · ${selectedSlot.timeLabel}`;

        if (summaryEl) summaryEl.textContent = compactLabel;
        if (summaryPriceEl) summaryPriceEl.textContent = formattedPrice;
        if (requestBtn) {
            requestBtn.disabled = false;
            requestBtn.textContent = `Book — ${formattedPrice}`;
        }

        if (mobileSlotPriceEl) mobileSlotPriceEl.textContent = formattedPrice;
        if (mobileSlotUnitEl) mobileSlotUnitEl.classList.add('d-none');
        if (mobileSlotLabelEl) mobileSlotLabelEl.textContent = compactLabel;
        if (mobileBookBtn) {
            mobileBookBtn.textContent = 'Book';
        }
    }

    function openConfirmModal() {
        if (!isStudent || !selectedSlot || !modalEl || isSubmitting) return;

        if (dateEl) dateEl.textContent = selectedSlot.dateLabel;
        if (timeEl) timeEl.textContent = selectedSlot.timeLabel;
        if (durationEl) durationEl.textContent = selectedSlot.duration;
        if (priceEl) priceEl.textContent = formatMoney(selectedSlot.price);

        const modal = getModalInstance();
        if (modal) modal.show();
    }

    function renderWeekStrip() {
        const frag = document.createDocumentFragment();
        weekDays.forEach((wd) => {
            const freeCount = getAvailableCountForDay(wd.key);
            const hasFree = freeCount > 0;
            const isActive = wd.key === activeDayKey;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'tab');
            btn.className = `tc-day-chip${isActive ? ' is-active' : ''}${hasFree ? ' has-slots' : ''}`;
            btn.dataset.dateKey = wd.key;
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            btn.setAttribute(
                'aria-label',
                `${wd.shortLabel}, ${hasFree ? `${freeCount} free ${freeCount === 1 ? 'slot' : 'slots'}` : 'no free slots'}`
            );

            const dowSpan = document.createElement('span');
            dowSpan.className = 'tc-day-dow';
            dowSpan.textContent = wd.dow;

            const numSpan = document.createElement('span');
            numSpan.className = 'tc-day-num';
            numSpan.textContent = wd.num;

            const dotSpan = document.createElement('span');
            dotSpan.className = 'tc-day-dot';
            dotSpan.setAttribute('aria-hidden', 'true');

            btn.append(dowSpan, numSpan, dotSpan);
            frag.appendChild(btn);
        });
        weekStripEl.replaceChildren(frag);
    }

    function renderDaySlots() {
        const activeDayObj = weekDays.find((wd) => wd.key === activeDayKey) || weekDays[0];
        const daySlots = getSlotsForDay(activeDayKey);
        const freeCount = daySlots.filter((s) => s.available).length;

        if (activeDayHeading && activeDayObj) {
            activeDayHeading.textContent = activeDayObj.fullLabel;
        }
        if (activeDaySlotCount) {
            activeDaySlotCount.textContent = freeCount > 0
                ? `${freeCount} free ${freeCount === 1 ? 'slot' : 'slots'}`
                : 'No free slots';
        }

        if (daySlots.length === 0) {
            const emptyBox = document.createElement('div');
            emptyBox.className = 'tc-review-empty text-center py-3 px-3';

            const title = document.createElement('p');
            title.className = 'fw-medium small mb-1';
            title.textContent = getTotalAvailableCount() > 0
                ? 'No free slots on this day'
                : 'No open slots right now';
            emptyBox.appendChild(title);

            const nextAvailDay = weekDays.find((wd) => wd.key !== activeDayKey && getAvailableCountForDay(wd.key) > 0);
            if (nextAvailDay) {
                const jumpBtn = document.createElement('button');
                jumpBtn.type = 'button';
                jumpBtn.className = 'btn btn-link btn-sm p-0 text-decoration-none fw-semibold mt-1';
                jumpBtn.textContent = `Jump to ${nextAvailDay.shortLabel}`;
                jumpBtn.addEventListener('click', () => {
                    activeDayKey = nextAvailDay.key;
                    renderWeekStrip();
                    renderDaySlots();
                });
                emptyBox.appendChild(jumpBtn);
            } else {
                const sub = document.createElement('p');
                sub.className = 'small text-muted mb-0';
                sub.textContent = 'Check back later for new availability.';
                emptyBox.appendChild(sub);
            }

            slotsList.replaceChildren(emptyBox);
            return;
        }

        const chipsWrap = document.createElement('div');
        chipsWrap.className = 'tc-slot-chips';
        chipsWrap.setAttribute('data-date-slots', '');

        daySlots.forEach((slot) => {
            const isSelected = Boolean(selectedSlot && selectedSlot.id === slot.id);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `tc-slot-chip js-book-slot${slot.available ? '' : ' is-unavailable'}${isSelected ? ' is-selected' : ''}`;
            btn.dataset.slotRow = String(slot.id);
            btn.dataset.slotId = String(slot.id);
            btn.dataset.slotDate = slot.dateLabel;
            btn.dataset.slotTime = slot.timeLabel;
            btn.dataset.slotDuration = slot.duration;
            btn.dataset.slotPrice = slot.price.toFixed(2);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            btn.textContent = slot.timeLabel;

            if (!isStudent || !slot.available) {
                btn.disabled = true;
                btn.setAttribute('aria-disabled', 'true');
            }

            chipsWrap.appendChild(btn);
        });

        slotsList.replaceChildren(chipsWrap);
    }

    // Day chip click
    weekStripEl.addEventListener('click', (e) => {
        const dayBtn = e.target.closest('.tc-day-chip');
        if (!dayBtn) return;
        const nextKey = dayBtn.dataset.dateKey;
        if (!nextKey || nextKey === activeDayKey) return;
        activeDayKey = nextKey;
        renderWeekStrip();
        renderDaySlots();
    });

    // Time chip click -> highlight selected slot, update desktop + mobile sticky bar, open confirm modal
    slotsList.addEventListener('click', (e) => {
        if (!isStudent || isSubmitting) return;
        const btn = e.target.closest('.js-book-slot');
        if (!btn || btn.disabled || btn.classList.contains('is-unavailable')) return;

        const slotId = Number(btn.dataset.slotId || 0);
        const found = allSlots.find((s) => s.id === slotId && s.available);
        if (!found) return;

        selectedSlot = found;
        renderDaySlots();
        syncSelectionUI();
        openConfirmModal();
    });

    // Desktop "Book" button re-opens confirmation modal for highlighted slot
    requestBtn?.addEventListener('click', openConfirmModal);

    // Mobile sticky bottom "Book" bar button
    mobileBookBtn?.addEventListener('click', () => {
        if (selectedSlot) {
            openConfirmModal();
            return;
        }
        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        pickerCard.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
    });

    // Confirmation modal POST /api/bookings (unchanged contract + 409 handling)
    if (confirmBtn && modalEl) {
        confirmBtn.addEventListener('click', async () => {
            if (isSubmitting || !selectedSlot) return;

            const payload = { slot_id: selectedSlot.id };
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
            const targetSlot = selectedSlot;
            setConfirmLoading(true);

            try {
                await window.apiFetch('api/bookings', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                    suppressErrorToast: true,
                });

                getModalInstance()?.hide();
                targetSlot.available = false;
                selectedSlot = null;
                renderWeekStrip();
                renderDaySlots();
                syncSelectionUI();

                if (typeof window.showToast === 'function') {
                    window.showToast('Request sent', 'success');
                }
            } catch (err) {
                getModalInstance()?.hide();

                if (err && err.status === 409) {
                    if (typeof window.showToast === 'function') {
                        window.showToast('Sorry, this slot was just taken', 'warning');
                    }
                    const idx = allSlots.findIndex((s) => s.id === targetSlot.id);
                    if (idx !== -1) allSlots.splice(idx, 1);
                    selectedSlot = null;
                    renderWeekStrip();
                    renderDaySlots();
                    syncSelectionUI();
                } else {
                    if (typeof window.showToast === 'function') {
                        window.showToast(err?.message || 'Unable to complete booking. Please try again.', 'danger');
                    }
                }
            } finally {
                setConfirmLoading(false);
                isSubmitting = false;
            }
        });
    }

    // Initial render
    renderWeekStrip();
    renderDaySlots();
    syncSelectionUI();
})();
