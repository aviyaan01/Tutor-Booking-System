/**
 * TutorConnect client-side validation, Fetch API wrapper with loading spinner,
 * and interactive workflows for search, booking, tutor dashboard, and admin panel.
 */

(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const globalSpinner = document.getElementById('globalSpinner');
    const toastContainer = document.getElementById('toastContainer');
    let activeRequests = 0;

    function apiUrl(path) {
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

    function showAlert(message, type = 'success') {
        if (!toastContainer) return;
        const alertEl = document.createElement('div');
        alertEl.className = `alert alert-${type} alert-dismissible fade show`;
        alertEl.role = 'alert';
        alertEl.innerHTML = `${escapeHtml(message)}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>`;
        toastContainer.prepend(alertEl);
        window.scrollTo({ top: 0, behavior: 'smooth' });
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
     * Unified Fetch helper: always displays loading spinner, attaches CSRF header,
     * and parses the standardized {"success","message","data"} JSON response.
     */
    async function apiFetch(path, options = {}) {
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
            const response = await fetch(apiUrl(path), { ...options, method, headers });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'Something went wrong, please try again.');
            }
            return payload;
        } finally {
            setLoading(false);
        }
    }

    // Bootstrap form validation + registration password match validation.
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
                const modeLabel = escapeHtml((t.teaching_mode || '').replace('_', '-'));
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
        } catch (err) {
            showAlert(err.message, 'danger');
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
                showAlert('Please select an available time slot first.', 'warning');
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
                showAlert(res.message, 'success');
                bookingForm.reset();
                bookingForm.classList.remove('was-validated');
                await loadTutorSlots();
            } catch (err) {
                showAlert(err.message, 'danger');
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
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
            try {
                const res = await apiFetch(`api/bookings/${id}/review`, {
                    method: 'POST',
                    body: JSON.stringify({
                        rating: Number(document.getElementById('reviewRating').value),
                        comment: document.getElementById('reviewComment').value.trim(),
                    }),
                });
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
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
                showAlert('Please select at least one subject.', 'warning');
                return;
            }
            try {
                const formData = new FormData(tutorProfileForm);
                const res = await apiFetch('api/tutor/profile', {
                    method: 'POST',
                    body: formData,
                });
                showAlert(res.message, 'success');
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert('End time must be after start time.', 'warning');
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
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
                showAlert(res.message, 'success');
                window.location.reload();
            } catch (err) {
                showAlert(err.message, 'danger');
            }
        });
    });
})();
