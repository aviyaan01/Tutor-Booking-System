/**
 * TutorConnect client-side validation, Fetch API wrapper with loading spinner & toast errors,
 * and interactive UI handlers.
 */

(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const currencySymbol = document.querySelector('meta[name="currency-symbol"]')?.getAttribute('content') || '৳';
    const globalSpinner = document.getElementById('globalSpinner');

    /**
     * Format a monetary amount with CURRENCY_SYMBOL (default ৳), thousand separators,
     * no decimals for whole numbers (৳1,200), and 2 decimals otherwise (৳1,250.50).
     */
    function formatMoney(amount) {
        const num = Number(amount || 0);
        if (!Number.isFinite(num)) return `${currencySymbol}0`;
        const rounded = Math.round(num * 100) / 100;
        const negative = rounded < 0;
        const abs = Math.abs(rounded);
        const formatted = Number.isInteger(abs)
            ? abs.toLocaleString('en-US', { maximumFractionDigits: 0 })
            : abs.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return `${negative ? '-' : ''}${currencySymbol}${formatted}`;
    }

    window.CURRENCY_SYMBOL = currencySymbol;
    window.formatMoney = formatMoney;

    // Ensure Bootstrap modals are direct children of <body> so no parent stacking context traps them behind .modal-backdrop
    function hoistModalsToBody() {
        document.querySelectorAll('main .modal').forEach((modalEl) => {
            if (modalEl.parentElement !== document.body) {
                document.body.appendChild(modalEl);
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', hoistModalsToBody);
    } else {
        hoistModalsToBody();
    }
    document.addEventListener('show.bs.modal', (event) => {
        const modalEl = event.target;
        if (modalEl && modalEl.parentElement !== document.body) {
            document.body.appendChild(modalEl);
        }
    });
    const toastContainer = document.getElementById('toastContainer');
    let activeRequests = 0;

    function apiUrl(path) {
        if (/^https?:\/\//i.test(path)) {
            return path;
        }
        const clean = path.replace(/^\/+/, '');
        return baseUrl ? `${baseUrl}/${clean}` : `/${clean}`;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Show a Bootstrap Toast notification inside #toastContainer.
     */
    function showToast(message, type = 'success') {
        if (!toastContainer) return;

        const toastVariant = {
            success: { cls: 'tc-toast-success', icon: 'bi-check-circle-fill' },
            danger: { cls: 'tc-toast-danger', icon: 'bi-x-circle-fill' },
            warning: { cls: 'tc-toast-warning', icon: 'bi-exclamation-triangle-fill' },
            info: { cls: 'tc-toast-info', icon: 'bi-info-circle-fill' },
        }[type] || { cls: 'tc-toast-info', icon: 'bi-info-circle-fill' };

        const toastEl = document.createElement('div');
        toastEl.className = `toast tc-toast ${toastVariant.cls}`;
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');
        toastEl.innerHTML = `
            <div class="tc-toast-inner">
                <i class="bi ${toastVariant.icon} tc-toast-icon" aria-hidden="true"></i>
                <div class="toast-body p-0 flex-grow-1">${escapeHtml(message)}</div>
                <button type="button" class="btn-close tc-toast-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>`;

        toastContainer.appendChild(toastEl);
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            const toast = new bootstrap.Toast(toastEl, { delay: 4500 });
            toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
            toast.show();
        } else {
            toastEl.classList.add('show');
        }
    }

    function setLoading(isLoading) {
        if (!globalSpinner) return;
        if (isLoading) {
            activeRequests++;
            globalSpinner.classList.remove('d-none');
        } else {
            activeRequests = Math.max(0, activeRequests - 1);
            if (activeRequests === 0) {
                globalSpinner.classList.add('d-none');
            }
        }
    }

    /**
     * Unified Fetch helper: adds CSRF header, shows/hides global spinner,
     * parses JSON, and shows an error toast automatically when a request fails.
     */
    async function apiFetch(url, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        headers.set('X-Requested-With', 'XMLHttpRequest');

        const fetchOpts = { ...options, method, headers };
        if (method !== 'GET' && method !== 'HEAD') {
            headers.set('X-CSRF-Token', csrfToken);
            if (
                fetchOpts.body !== undefined
                && fetchOpts.body !== null
                && !(fetchOpts.body instanceof FormData)
                && !(fetchOpts.body instanceof Blob)
                && !(fetchOpts.body instanceof URLSearchParams)
                && !(fetchOpts.body instanceof ArrayBuffer)
            ) {
                if (typeof fetchOpts.body === 'object') {
                    fetchOpts.body = JSON.stringify(fetchOpts.body);
                }
                if (!headers.has('Content-Type')) {
                    headers.set('Content-Type', 'application/json');
                }
            }
        }

        setLoading(true);
        try {
            const response = await fetch(apiUrl(url), fetchOpts);
            let payload = null;
            try {
                payload = await response.json();
            } catch (_) {
                const parseErr = new Error('Something went wrong, please try again.');
                parseErr.status = response.status;
                throw parseErr;
            }

            if (!response.ok || !payload || !payload.success) {
                const apiErr = new Error(payload?.message || 'Something went wrong, please try again.');
                apiErr.status = response.status;
                apiErr.payload = payload;
                apiErr.data = payload?.data ?? null;
                throw apiErr;
            }
            return payload;
        } catch (err) {
            const msg = err?.message || 'Something went wrong, please try again.';
            if (!options.suppressErrorToast && !options.silentError) {
                showToast(msg, 'danger');
            }
            throw err;
        } finally {
            setLoading(false);
        }
    }

    /**
     * Shared button loading state helper: adds Bootstrap spinner, disables button,
     * sets aria-busy, and restores exact original DOM nodes when loading finishes.
     *
     * @param {HTMLElement|null} btn
     * @param {boolean} isLoading
     * @param {string} [loadingText]
     */
    const btnLoadingOriginals = new WeakMap();

    function setButtonLoading(btn, isLoading, loadingText = 'Working...') {
        if (!btn) return;
        if (isLoading) {
            if (!btnLoadingOriginals.has(btn)) {
                btnLoadingOriginals.set(btn, Array.from(btn.childNodes).map((n) => n.cloneNode(true)));
            }
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            const spinner = document.createElement('span');
            spinner.className = loadingText
                ? 'spinner-border spinner-border-sm me-2'
                : 'spinner-border spinner-border-sm';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            if (loadingText) {
                btn.replaceChildren(spinner, document.createTextNode(String(loadingText)));
            } else {
                btn.replaceChildren(spinner);
            }
        } else {
            const saved = btnLoadingOriginals.get(btn);
            if (saved) {
                btn.replaceChildren(...saved.map((n) => n.cloneNode(true)));
                btnLoadingOriginals.delete(btn);
            }
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
        }
    }

    // Expose globally for page scripts
    window.apiFetch = apiFetch;
    window.showToast = showToast;
    window.setButtonLoading = setButtonLoading;

    // 0. Dark Mode Toggle (navbar button + drawer theme row sharing .js-dark-mode-toggle)
    const darkToggleBtns = Array.from(document.querySelectorAll('.js-dark-mode-toggle'));

    function syncDarkModeIcon(theme) {
        const isDark = theme === 'dark';
        document.querySelectorAll('.js-dark-mode-icon').forEach((icon) => {
            icon.className = `${isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill'} js-dark-mode-icon`;
        });
        document.querySelectorAll('.js-dark-mode-label').forEach((lbl) => {
            lbl.textContent = isDark ? 'Light mode' : 'Dark mode';
        });
        const themeMeta = document.getElementById('tcThemeColorMeta');
        if (themeMeta) {
            themeMeta.setAttribute('content', isDark ? '#0C1D20' : '#FAF6EF');
        }
    }

    if (darkToggleBtns.length > 0) {
        syncDarkModeIcon(document.documentElement.getAttribute('data-bs-theme') || 'light');

        darkToggleBtns.forEach((btn) => {
            btn.addEventListener('click', async () => {
                const currentTheme = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
                const nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
                const isAuthed = btn.dataset.authenticated === '1';

                document.documentElement.setAttribute('data-bs-theme', nextTheme);
                syncDarkModeIcon(nextTheme);

                if (!isAuthed) {
                    try {
                        localStorage.setItem('tc_theme', nextTheme);
                    } catch (_) {}
                    return;
                }

                try {
                    await apiFetch('api/profile/dark-mode', {
                        method: 'POST',
                        body: JSON.stringify({ dark_mode: nextTheme === 'dark' }),
                    });
                } catch (_) {
                    // Revert UI if saving failed (apiFetch already shows an error toast)
                    document.documentElement.setAttribute('data-bs-theme', currentTheme);
                    syncDarkModeIcon(currentTheme);
                }
            });
        });
    }

    // 0b. Global Navigation Drawer (#tcNavDrawer): sync aria-expanded, close on link click, return focus
    const navDrawerEl = document.getElementById('tcNavDrawer');
    const navDrawerToggle = document.getElementById('navDrawerToggle');
    if (navDrawerEl && navDrawerToggle) {
        navDrawerEl.addEventListener('show.bs.offcanvas', () => {
            navDrawerToggle.setAttribute('aria-expanded', 'true');
        });
        navDrawerEl.addEventListener('hidden.bs.offcanvas', () => {
            navDrawerToggle.setAttribute('aria-expanded', 'false');
            navDrawerToggle.focus();
        });
        navDrawerEl.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Offcanvas) {
                const inst = window.bootstrap.Offcanvas.getInstance(navDrawerEl);
                inst?.hide();
            }
        });
        window.addEventListener('resize', () => {
            if (window.innerWidth >= 992 && navDrawerEl.classList.contains('show')) {
                if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Offcanvas) {
                    const inst = window.bootstrap.Offcanvas.getInstance(navDrawerEl);
                    inst?.hide();
                }
            }
        }, { passive: true });
    }

    // 0c. Navbar subtle shadow only after scroll (passive listener)
    const siteNavbar = document.querySelector('.tc-navbar');
    if (siteNavbar) {
        const syncNavbarShadow = () => {
            siteNavbar.classList.toggle('is-scrolled', window.scrollY > 8);
        };
        syncNavbarShadow();
        window.addEventListener('scroll', syncNavbarShadow, { passive: true });
    }

    // 0d. Reveal-on-scroll fade-in using IntersectionObserver (disabled for prefers-reduced-motion)
    const revealEls = Array.from(document.querySelectorAll('.tc-reveal'));
    if (revealEls.length > 0) {
        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduceMotion || typeof IntersectionObserver === 'undefined') {
            revealEls.forEach((el) => el.classList.add('is-visible'));
        } else {
            document.documentElement.classList.add('tc-reveal-ready');
            const revealObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });
            revealEls.forEach((el) => revealObserver.observe(el));
        }
    }

    // 0e. Dashboard "Next session" hero card: local time, 30s live countdown, Join-now 10-min enable
    const nextSessionCards = Array.from(document.querySelectorAll('[data-next-session-card]'));
    if (nextSessionCards.length > 0) {
        const formatLocalRange = (startDate, endDate) => {
            try {
                const startFmt = new Intl.DateTimeFormat(undefined, {
                    weekday: 'short',
                    month: 'short',
                    day: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit',
                }).format(startDate);
                const endFmt = new Intl.DateTimeFormat(undefined, {
                    hour: 'numeric',
                    minute: '2-digit',
                }).format(endDate);
                return `${startFmt} – ${endFmt}`;
            } catch (_) {
                return null;
            }
        };

        const formatCountdown = (diffMs, endDiffMs) => {
            if (endDiffMs <= 0) {
                return 'Session time passed';
            }
            if (diffMs <= 0) {
                return 'In progress now';
            }
            const totalMins = Math.max(1, Math.ceil(diffMs / 60000));
            const days = Math.floor(totalMins / 1440);
            const hours = Math.floor((totalMins % 1440) / 60);
            const mins = totalMins % 60;
            if (days > 0) {
                return `Starts in ${days}d ${hours}h`;
            }
            if (hours > 0) {
                return `Starts in ${hours}h ${mins}m`;
            }
            return `Starts in ${mins}m`;
        };

        const syncNextSessionCard = (card) => {
            const startMs = Date.parse(card.dataset.startIso || '');
            const endMs = Date.parse(card.dataset.endIso || '');
            if (!Number.isFinite(startMs) || !Number.isFinite(endMs)) return;

            const timeEl = card.querySelector('[data-next-local-time-text]');
            if (timeEl && !card.dataset.localTimeFormatted) {
                const formatted = formatLocalRange(new Date(startMs), new Date(endMs));
                if (formatted) {
                    timeEl.textContent = formatted;
                }
                card.dataset.localTimeFormatted = '1';
            }

            const nowMs = Date.now();
            const diffMs = startMs - nowMs;
            const endDiffMs = endMs - nowMs;

            const countdownTextEl = card.querySelector('[data-next-countdown-text]');
            if (countdownTextEl) {
                countdownTextEl.textContent = formatCountdown(diffMs, endDiffMs);
            }

            const joinBtn = card.querySelector('[data-join-now]');
            const hintEl = card.querySelector('[data-join-hint]');
            if (joinBtn) {
                const meetingLink = joinBtn.dataset.meetingLink || '';
                const canJoin = meetingLink !== '' && diffMs <= 10 * 60 * 1000 && endDiffMs > 0;
                if (canJoin) {
                    joinBtn.classList.remove('disabled');
                    joinBtn.setAttribute('href', meetingLink);
                    joinBtn.setAttribute('aria-disabled', 'false');
                    joinBtn.removeAttribute('tabindex');
                    if (hintEl) hintEl.textContent = 'Meeting room is open';
                } else {
                    joinBtn.classList.add('disabled');
                    joinBtn.setAttribute('href', '#');
                    joinBtn.setAttribute('aria-disabled', 'true');
                    joinBtn.setAttribute('tabindex', '-1');
                    if (hintEl) {
                        hintEl.textContent = endDiffMs <= 0
                            ? 'Session has ended'
                            : 'Opens 10 min before start';
                    }
                }
            }
        };

        const tickAll = () => nextSessionCards.forEach(syncNextSessionCard);
        tickAll();
        window.setInterval(tickAll, 30000);
    }

    // 0f. Saved Tutors & Courses (Favorites) heart buttons: optimistic UI, rollback on error, guest login redirect
    const userRoleMeta = document.querySelector('meta[name="user-role"]')?.getAttribute('content') || 'guest';
    const inFlightFavs = new Set();

    function applyFavoriteButtonState(btn, saved) {
        if (!btn) return;
        const type = btn.dataset.favType || 'tutor';
        btn.dataset.favSaved = saved ? '1' : '0';
        btn.classList.toggle('is-saved', saved);
        btn.setAttribute('aria-pressed', saved ? 'true' : 'false');
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = saved ? 'bi bi-heart-fill' : 'bi bi-heart';
        }
        const labelEl = btn.querySelector('.js-fav-label');
        if (labelEl) {
            labelEl.textContent = saved ? 'Saved' : (type === 'course' ? 'Save course' : 'Save tutor');
        }
        btn.title = saved ? 'Saved' : (type === 'course' ? 'Save course' : 'Save tutor');
    }

    function syncAllFavoriteButtons(type, targetId, saved) {
        document.querySelectorAll(`.js-favorite-btn[data-fav-type="${type}"][data-fav-id="${targetId}"]`).forEach((el) => {
            applyFavoriteButtonState(el, saved);
        });
    }

    function updateSavedPageAfterRemove(type, targetId) {
        const savedRoot = document.getElementById('savedPageRoot');
        if (!savedRoot) return;
        const cardCol = savedRoot.querySelector(`[data-saved-card="${type}"][data-saved-id="${targetId}"]`);
        if (cardCol) cardCol.remove();

        const isTutor = type === 'tutor';
        const gridEl = document.getElementById(isTutor ? 'savedTutorsGrid' : 'savedCoursesGrid');
        const emptyEl = document.getElementById(isTutor ? 'savedTutorsEmpty' : 'savedCoursesEmpty');
        const countEl = document.getElementById(isTutor ? 'savedTutorsCount' : 'savedCoursesCount');
        const remaining = gridEl ? gridEl.querySelectorAll(`[data-saved-card="${type}"]`).length : 0;

        if (countEl) countEl.textContent = String(remaining);
        if (remaining === 0) {
            gridEl?.classList.add('d-none');
            emptyEl?.classList.remove('d-none');
        }
    }

    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('.js-favorite-btn');
        if (!btn) return;

        event.preventDefault();
        event.stopPropagation();

        if (userRoleMeta === 'guest') {
            const nextPath = window.location.pathname + window.location.search;
            window.location.assign(apiUrl(`login?next=${encodeURIComponent(nextPath)}`));
            return;
        }

        if (userRoleMeta !== 'student') {
            showToast('Only student accounts can save tutors and courses.', 'info');
            return;
        }

        const type = btn.dataset.favType || '';
        const targetId = Number(btn.dataset.favId || 0);
        if (!type || !targetId) return;

        const key = `${type}:${targetId}`;
        if (inFlightFavs.has(key)) return;
        inFlightFavs.add(key);

        const prevSaved = btn.dataset.favSaved === '1';
        const optimisticSaved = !prevSaved;

        // Optimistic UI update immediately
        syncAllFavoriteButtons(type, targetId, optimisticSaved);

        try {
            const res = await apiFetch('api/favorites/toggle', {
                method: 'POST',
                body: JSON.stringify({ type, target_id: targetId }),
                suppressErrorToast: true,
            });
            const finalSaved = Boolean(res?.data?.saved);
            syncAllFavoriteButtons(type, targetId, finalSaved);
            if (!finalSaved && btn.dataset.removeOnUnsave === '1') {
                updateSavedPageAfterRemove(type, targetId);
            }
            showToast(res.message || (finalSaved ? 'Saved!' : 'Removed from saved.'), 'success');
        } catch (err) {
            // Rollback optimistic UI on error
            syncAllFavoriteButtons(type, targetId, prevSaved);
            showToast(err?.message || 'Could not update saved item. Please try again.', 'danger');
        } finally {
            inFlightFavs.delete(key);
        }
    });

    // Bootstrap form validation + registration password match validation
    document.querySelectorAll('.needs-validation').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.id === 'registerForm') {
                const pw = document.getElementById('regPassword');
                const confirm = document.getElementById('regPasswordConfirm');
                if (pw && confirm) {
                    confirm.setCustomValidity(pw.value !== confirm.value ? 'Passwords do not match' : '');
                }
            }
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    // 1. Tutor Search Page handled by public/assets/js/tutors.js

    // 2. Tutor Profile Page: Live Slots + Booking Form
    const bookingDateInput = document.getElementById('bookingDate');
    const slotsContainer = document.getElementById('slotsContainer');
    const bookStartTimeInput = document.getElementById('bookStartTime');
    const bookSubmitBtn = document.getElementById('bookSubmitBtn');
    const selectedSlotSummary = document.getElementById('selectedSlotSummary');

    async function loadTutorSlots() {
        if (!bookingDateInput || !slotsContainer) return;
        const tutorId = bookingDateInput.dataset.tutorId;
        const date = bookingDateInput.value;

        if (bookStartTimeInput) bookStartTimeInput.value = '';
        if (bookSubmitBtn) bookSubmitBtn.disabled = true;
        if (selectedSlotSummary) selectedSlotSummary.classList.add('d-none');

        if (!date) {
            slotsContainer.innerHTML = '<span class="text-muted small">Choose a date to view slots.</span>';
            return;
        }

        try {
            const res = await apiFetch(`api/tutors/${tutorId}/slots?date=${encodeURIComponent(date)}`);
            const slots = res.data?.slots || [];

            if (slots.length === 0) {
                slotsContainer.innerHTML = '<div class="alert alert-light border small w-100 mb-0">No available slots on this date. Try another day.</div>';
                return;
            }

            slotsContainer.innerHTML = slots.map((slot) => {
                if (!slot.available) {
                    return `<button type="button" class="btn btn-outline-secondary btn-sm" disabled>${escapeHtml(slot.label)} (Booked)</button>`;
                }
                return `<button type="button" class="btn btn-outline-primary btn-sm slot-btn" data-start="${escapeHtml(slot.start_time)}" data-label="${escapeHtml(slot.label)}">${escapeHtml(slot.label)}</button>`;
            }).join('');

            slotsContainer.querySelectorAll('.slot-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    slotsContainer.querySelectorAll('.slot-btn').forEach((b) => b.classList.remove('active'));
                    btn.classList.add('active');
                    if (bookStartTimeInput) bookStartTimeInput.value = btn.dataset.start;
                    if (bookSubmitBtn) bookSubmitBtn.disabled = false;
                    if (selectedSlotSummary) {
                        selectedSlotSummary.textContent = `Selected: ${date} at ${btn.dataset.label}`;
                        selectedSlotSummary.classList.remove('d-none');
                    }
                });
            });
        } catch (err) {
            slotsContainer.innerHTML = `<div class="alert alert-danger small w-100 mb-0">${escapeHtml(err.message)}</div>`;
        }
    }

    if (bookingDateInput) {
        loadTutorSlots();
        bookingDateInput.addEventListener('change', loadTutorSlots);
    }

    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!bookingForm.checkValidity()) return;

            const startTime = bookStartTimeInput?.value || '';
            if (!startTime) {
                showToast('Please select an available time slot first.', 'warning');
                return;
            }

            try {
                const payload = {
                    tutor_id: Number(document.getElementById('bookTutorId').value),
                    subject_id: Number(document.getElementById('bookSubjectId').value),
                    booking_date: bookingDateInput.value,
                    start_time: startTime,
                    mode: document.getElementById('bookMode').value,
                    notes: document.getElementById('bookNotes').value.trim(),
                };
                const res = await apiFetch('api/bookings', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                showToast(res.message, 'success');
                bookingForm.reset();
                bookingForm.classList.remove('was-validated');
                await loadTutorSlots();
            } catch (_) {
                await loadTutorSlots();
            }
        });
    }

    // 3. Student Bookings Page: Cancel & Review (with inline button spinners)
    document.querySelectorAll('.js-cancel-booking').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const id = btn.dataset.bookingId;
            setButtonLoading(btn, true, 'Cancelling...');
            try {
                const res = await apiFetch(`api/bookings/${id}/cancel`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {
                setButtonLoading(btn, false);
            }
        });
    });

    document.querySelectorAll('.js-open-review').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('reviewBookingId').value = btn.dataset.bookingId;
            document.getElementById('reviewTutorLabel').textContent = `Tutor: ${btn.dataset.tutorName}`;
        });
    });

    const reviewForm = document.getElementById('reviewForm');
    if (reviewForm) {
        reviewForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!reviewForm.checkValidity()) return;
            const id = document.getElementById('reviewBookingId').value;
            const submitBtn = reviewForm.querySelector('button[type="submit"]');
            setButtonLoading(submitBtn, true, 'Submitting...');
            try {
                const res = await apiFetch(`api/bookings/${id}/review`, {
                    method: 'POST',
                    body: JSON.stringify({
                        rating: Number(document.getElementById('reviewRating').value),
                        comment: document.getElementById('reviewComment').value.trim(),
                    }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {
                setButtonLoading(submitBtn, false);
            }
        });
    }

    // 4. Tutor Dashboard: Profile, Availability, Booking Accept/Reject
    const tutorProfileForm = document.getElementById('tutorProfileForm');
    if (tutorProfileForm) {
        tutorProfileForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!tutorProfileForm.checkValidity()) return;
            const checkedSubjects = tutorProfileForm.querySelectorAll('input[name="subject_ids[]"]:checked');
            if (checkedSubjects.length === 0) {
                showToast('Please select at least one subject.', 'warning');
                return;
            }
            try {
                const formData = new FormData(tutorProfileForm);
                const res = await apiFetch('api/tutor/profile', {
                    method: 'POST',
                    body: formData,
                });
                showToast(res.message, 'success');
            } catch (_) {}
        });
    }

    const availabilityForm = document.getElementById('availabilityForm');
    if (availabilityForm) {
        availabilityForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!availabilityForm.checkValidity()) return;
            const start = document.getElementById('availStart').value;
            const end = document.getElementById('availEnd').value;
            if (end <= start) {
                showToast('End time must be after start time.', 'warning');
                return;
            }
            try {
                const res = await apiFetch('api/tutor/availability', {
                    method: 'POST',
                    body: JSON.stringify({
                        day_of_week: Number(document.getElementById('availDay').value),
                        start_time: start,
                        end_time: end,
                    }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    }

    document.querySelectorAll('.js-toggle-avail').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const nextActive = btn.dataset.nextActive === '1';
            try {
                const res = await apiFetch(`api/tutor/availability/${id}/toggle`, {
                    method: 'POST',
                    body: JSON.stringify({ is_active: nextActive }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    document.querySelectorAll('.js-delete-avail').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            try {
                const res = await apiFetch(`api/tutor/availability/${id}/delete`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    document.querySelectorAll('.js-tutor-booking-status').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const status = btn.dataset.status;
            try {
                const res = await apiFetch(`api/bookings/${id}/status`, {
                    method: 'POST',
                    body: JSON.stringify({ status }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    // 5. Admin Dashboard: Charts + Tutor Verification + Subject CRUD + User Active Toggle
    if (window.TUTORCONNECT_ADMIN_STATS && typeof Chart !== 'undefined') {
        const stats = window.TUTORCONNECT_ADMIN_STATS;
        const statusCanvas = document.getElementById('bookingStatusChart');
        if (statusCanvas) {
            new Chart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: stats.bookings_by_status.map((r) => r.status.toUpperCase()),
                    datasets: [{
                        data: stats.bookings_by_status.map((r) => Number(r.total)),
                        backgroundColor: ['#C98A1B', '#1F7A7A', '#C75B3C', '#CFC6B4', '#12343B'],
                    }],
                },
                options: { responsive: true, plugins: { legend: { position: 'bottom' } } },
            });
        }

        const subjectCanvas = document.getElementById('bookingsBySubjectChart');
        if (subjectCanvas) {
            new Chart(subjectCanvas, {
                type: 'bar',
                data: {
                    labels: stats.bookings_by_subject.map((r) => r.name),
                    datasets: [{
                        label: 'Bookings',
                        data: stats.bookings_by_subject.map((r) => Number(r.total)),
                        backgroundColor: '#1F7A7A',
                    }],
                },
                options: {
                    responsive: true,
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            });
        }
    }

    document.querySelectorAll('.js-admin-verify-tutor').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.tutorId;
            const nextVerified = btn.dataset.nextVerified === '1';
            try {
                const res = await apiFetch(`api/admin/tutors/${id}/verify`, {
                    method: 'POST',
                    body: JSON.stringify({ is_verified: nextVerified }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    document.querySelectorAll('.js-admin-toggle-user').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.userId;
            const nextActive = btn.dataset.nextActive === '1';
            try {
                const res = await apiFetch(`api/admin/users/${id}/toggle-active`, {
                    method: 'POST',
                    body: JSON.stringify({ is_active: nextActive }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    const createSubjectForm = document.getElementById('adminCreateSubjectForm');
    if (createSubjectForm) {
        createSubjectForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!createSubjectForm.checkValidity()) return;
            try {
                const res = await apiFetch('api/admin/subjects', {
                    method: 'POST',
                    body: JSON.stringify({
                        name: document.getElementById('newSubjectName').value.trim(),
                        description: document.getElementById('newSubjectDesc').value.trim(),
                    }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    }

    document.querySelectorAll('.js-admin-toggle-subject').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            try {
                const res = await apiFetch(`api/admin/subjects/${id}/update`, {
                    method: 'POST',
                    body: JSON.stringify({
                        name: btn.dataset.name,
                        description: btn.dataset.desc,
                        is_active: btn.dataset.nextActive === '1',
                    }),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    document.querySelectorAll('.js-admin-delete-subject').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            try {
                const res = await apiFetch(`api/admin/subjects/${id}/delete`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
        });
    });

    // Home hero AI search helper
    const homeAiPrompt = document.getElementById('homeAiPrompt');
    const homeAiCounter = document.getElementById('homeAiCounter');
    if (homeAiPrompt) {
        const updateHomeAiCounter = () => {
            if (homeAiCounter) {
                homeAiCounter.textContent = `${homeAiPrompt.value.length} / 500`;
            }
        };
        homeAiPrompt.addEventListener('input', updateHomeAiCounter);
        updateHomeAiCounter();

        document.querySelectorAll('.tc-home-ai-example').forEach((btn) => {
            btn.addEventListener('click', () => {
                homeAiPrompt.value = btn.dataset.aiExample || '';
                updateHomeAiCounter();
                homeAiPrompt.focus();
            });
        });
    }
})();
