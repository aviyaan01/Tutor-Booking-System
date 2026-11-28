/**
 * TutorConnect client-side validation, Fetch API wrapper with loading spinner & toast errors,
 * and interactive UI handlers.
 */

(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const globalSpinner = document.getElementById('globalSpinner');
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

        const colorClass = {
            success: 'text-bg-success',
            danger: 'text-bg-danger',
            warning: 'text-bg-warning',
            info: 'text-bg-info',
        }[type] || 'text-bg-primary';

        const toastEl = document.createElement('div');
        toastEl.className = `toast align-items-center ${colorClass} border-0`;
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');
        toastEl.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${escapeHtml(message)}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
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

        if (method !== 'GET' && method !== 'HEAD') {
            headers.set('X-CSRF-Token', csrfToken);
            if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
                headers.set('Content-Type', 'application/json');
            }
        }

        setLoading(true);
        try {
            const response = await fetch(apiUrl(url), { ...options, method, headers });
            let payload = null;
            try {
                payload = await response.json();
            } catch (_) {
                throw new Error('Something went wrong, please try again.');
            }

            if (!response.ok || !payload || !payload.success) {
                throw new Error(payload?.message || 'Something went wrong, please try again.');
            }
            return payload;
        } catch (err) {
            const msg = err?.message || 'Something went wrong, please try again.';
            if (!options.suppressErrorToast) {
                showToast(msg, 'danger');
            }
            throw err;
        } finally {
            setLoading(false);
        }
    }

    // Expose globally for page scripts
    window.apiFetch = apiFetch;
    window.showToast = showToast;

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

    // 0. Profile Form Client-Side Validation (/profile)
    const profileForm = document.getElementById('profileForm');
    if (profileForm) {
        const nameInput = document.getElementById('profileName');
        const nameErr = document.getElementById('profileNameError');
        const emailInput = document.getElementById('profileEmail');
        const emailErr = document.getElementById('profileEmailError');
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        function setProfileError(inputEl, errEl, msg) {
            if (!inputEl || !errEl) return true;
            if (msg) {
                inputEl.classList.add('is-invalid');
                errEl.textContent = msg;
                return false;
            }
            inputEl.classList.remove('is-invalid');
            errEl.textContent = '';
            return true;
        }

        function validateProfileName() {
            const val = (nameInput?.value || '').trim();
            if (!val) return setProfileError(nameInput, nameErr, "Name can't be empty.");
            if (val.length < 2) return setProfileError(nameInput, nameErr, 'Name must be at least 2 characters.');
            if (val.length > 100) return setProfileError(nameInput, nameErr, 'Name must not exceed 100 characters.');
            return setProfileError(nameInput, nameErr, '');
        }

        function validateProfileEmail() {
            const val = (emailInput?.value || '').trim();
            if (!val) return setProfileError(emailInput, emailErr, "Email can't be empty.");
            if (!emailRegex.test(val)) return setProfileError(emailInput, emailErr, 'Email must be a valid email address.');
            if (val.length > 150) return setProfileError(emailInput, emailErr, 'Email must not exceed 150 characters.');
            return setProfileError(emailInput, emailErr, '');
        }

        nameInput?.addEventListener('blur', validateProfileName);
        emailInput?.addEventListener('blur', validateProfileEmail);
        nameInput?.addEventListener('input', () => {
            if (nameInput.classList.contains('is-invalid')) validateProfileName();
        });
        emailInput?.addEventListener('input', () => {
            if (emailInput.classList.contains('is-invalid')) validateProfileEmail();
        });

        profileForm.addEventListener('submit', (e) => {
            const okName = validateProfileName();
            const okEmail = validateProfileEmail();
            if (!okName || !okEmail) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    // 1. Tutor Search Page (Fetch filtering)
    const searchForm = document.getElementById('tutorSearchForm');
    const resultsGrid = document.getElementById('tutorResultsGrid');
    const tutorCountBadge = document.getElementById('tutorCountBadge');

    async function runTutorSearch() {
        if (!searchForm || !resultsGrid) return;
        const params = new URLSearchParams(new FormData(searchForm));
        try {
            const res = await apiFetch(`api/tutors?${params.toString()}`);
            const tutors = res.data?.tutors || [];
            if (tutorCountBadge) {
                tutorCountBadge.textContent = `${tutors.length} tutor(s) found`;
            }

            if (tutors.length === 0) {
                resultsGrid.innerHTML = '<div class="col-12"><div class="alert alert-info mb-0">No verified tutors match your filters. Try widening your search.</div></div>';
                return;
            }

            resultsGrid.innerHTML = tutors.map((t) => {
                const avatar = t.avatar_path
                    ? `<img src="${escapeHtml(apiUrl('uploads/avatars/' + t.avatar_path))}" alt="${escapeHtml(t.name)}" class="tc-avatar rounded-circle object-fit-cover">`
                    : `<div class="tc-avatar-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center">${escapeHtml((t.name || '?').charAt(0).toUpperCase())}</div>`;
                const modeLabel = escapeHtml((t.teaching_mode || t.mode || '').replace('_', '-'));
                const bio = (t.bio || '').length > 125 ? `${t.bio.slice(0, 122)}...` : (t.bio || '');
                const locationBadge = t.location ? `<span class="badge bg-light text-dark border">${escapeHtml(t.location)}</span>` : '';
                return `
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                ${avatar}
                                <div class="flex-grow-1 min-w-0">
                                    <h2 class="h5 fw-bold mb-0 text-truncate">${escapeHtml(t.name)}</h2>
                                    <div class="small text-warning">
                                        <i class="bi bi-star-fill"></i> ${escapeHtml(t.avg_rating)}
                                        <span class="text-muted">(${Number(t.review_count || 0)} reviews)</span>
                                    </div>
                                </div>
                                <span class="fw-bold text-primary text-nowrap">$${Number(t.hourly_rate).toFixed(2)}/hr</span>
                            </div>
                            <div class="mb-2 d-flex flex-wrap gap-1">
                                <span class="badge bg-info-subtle text-info-emphasis text-capitalize">${modeLabel}</span>
                                ${locationBadge}
                            </div>
                            <p class="small fw-semibold text-secondary mb-1">${escapeHtml(t.subject_names || 'No subjects listed')}</p>
                            <p class="small text-muted flex-grow-1 mb-3">${escapeHtml(bio)}</p>
                            <a href="${escapeHtml(apiUrl('tutors/' + t.user_id))}" class="btn btn-primary btn-sm w-100 mt-auto">View Availability &amp; Book</a>
                        </div>
                    </div>
                </div>`;
            }).join('');
        } catch (_) {
            // Error toast already shown by apiFetch
        }
    }

    if (searchForm) {
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            runTutorSearch();
        });
        document.getElementById('filterSort')?.addEventListener('change', runTutorSearch);
        document.getElementById('resetTutorFiltersBtn')?.addEventListener('click', () => {
            searchForm.reset();
            runTutorSearch();
        });
    }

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

    // 3. Student Bookings Page: Cancel & Review
    document.querySelectorAll('.js-cancel-booking').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.bookingId;
            try {
                const res = await apiFetch(`api/bookings/${id}/cancel`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                showToast(res.message, 'success');
                window.location.reload();
            } catch (_) {}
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
            } catch (_) {}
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
                        backgroundColor: ['#ffc107', '#198754', '#dc3545', '#6c757d', '#0d6efd'],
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
                        backgroundColor: '#0d6efd',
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
})();
