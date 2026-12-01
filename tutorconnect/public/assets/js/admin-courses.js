/**
 * Admin Course Moderation (/admin/courses):
 * - Tabs (Pending / Published / Rejected), debounced search, pagination, skeleton rows, empty states
 * - Review modal with description, clickable lesson list streaming via /video/{id},
 *   and Approve / Reject (with 5–255 char reason) / Unpublish actions with spinners, toasts, and in-place updates
 */

(function () {
    'use strict';

    const root = document.getElementById('adminCoursesRoot');
    if (!root) return;

    const tabsEl = document.getElementById('adminCourseTabs');
    const searchInput = document.getElementById('adminCourseSearch');
    const tbody = document.getElementById('adminCoursesTbody');
    const tableEl = document.getElementById('adminCoursesTable');
    const emptyBox = document.getElementById('adminCoursesEmpty');
    const emptyTitle = document.getElementById('adminCoursesEmptyTitle');
    const emptyText = document.getElementById('adminCoursesEmptyText');
    const paginationNav = document.getElementById('adminCoursesPaginationNav');
    const paginationList = document.getElementById('adminCoursesPagination');

    const countPendingEl = document.getElementById('tabCountPending');
    const countPublishedEl = document.getElementById('tabCountPublished');
    const countRejectedEl = document.getElementById('tabCountRejected');
    const sidebarCoursesBadge = document.getElementById('sidebarPendingCoursesBadge');

    // Review modal elements
    const modalEl = document.getElementById('adminCourseReviewModal');
    const modalLabel = document.getElementById('adminCourseReviewModalLabel');
    const statusBadge = document.getElementById('reviewStatusBadge');
    const modalLoading = document.getElementById('reviewModalLoading');
    const modalContent = document.getElementById('reviewModalContent');
    const tutorNameEl = document.getElementById('reviewTutorName');
    const priceEl = document.getElementById('reviewPrice');
    const subjectEl = document.getElementById('reviewSubject');
    const rejectReasonBox = document.getElementById('reviewRejectReasonBox');
    const rejectReasonText = document.getElementById('reviewRejectReasonText');
    const descEl = document.getElementById('reviewDescription');
    const playerWrap = document.getElementById('reviewPlayerWrap');
    const playingTitleEl = document.getElementById('reviewPlayingTitle');
    const videoEl = document.getElementById('adminReviewVideo');
    const lessonCountEl = document.getElementById('reviewLessonCount');
    const lessonsListEl = document.getElementById('reviewLessonsList');

    const rejectFormWrap = document.getElementById('rejectReasonFormWrap');
    const rejectInput = document.getElementById('rejectReasonInput');
    const rejectErrorEl = document.getElementById('rejectReasonError');
    const rejectCountEl = document.getElementById('rejectReasonCount');
    const cancelRejectBtn = document.getElementById('cancelRejectReasonBtn');
    const confirmRejectBtn = document.getElementById('confirmRejectCourseBtn');

    const modalApproveBtn = document.getElementById('modalApproveBtn');
    const modalRejectBtn = document.getElementById('modalRejectBtn');
    const modalUnpublishBtn = document.getElementById('modalUnpublishBtn');

    const reviewModal = (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal)
        ? new bootstrap.Modal(modalEl)
        : null;

    let activeStatus = 'pending';
    let currentPage = 1;
    let searchTimer = null;
    let activeCourse = null;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatPrice(price) {
        const num = Number(price || 0);
        if (!Number.isFinite(num) || num <= 0) return 'Free';
        return window.formatMoney ? window.formatMoney(num) : `৳${Number.isInteger(num) ? num : num.toFixed(2)}`;
    }

    function formatDate(dateStr) {
        if (!dateStr) return '—';
        const d = new Date(dateStr.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function formatDuration(sec) {
        const s = Math.round(Number(sec || 0));
        if (!Number.isFinite(s) || s <= 0) return '—';
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${h}:${pad(m)}:${pad(r)}` : `${m}:${pad(r)}`;
    }

    function setBtnSpinner(btn, loading, text) {
        if (!btn) return;
        if (loading) {
            if (!btn.dataset.origHtml) btn.dataset.origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${text || 'Working...'}`;
        } else {
            btn.disabled = false;
            if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
        }
    }

    function updateCounts(counts) {
        if (!counts) return;
        if (countPendingEl) countPendingEl.textContent = String(counts.pending ?? 0);
        if (countPublishedEl) countPublishedEl.textContent = String(counts.published ?? 0);
        if (countRejectedEl) countRejectedEl.textContent = String(counts.rejected ?? 0);
        if (sidebarCoursesBadge) {
            const p = Number(counts.pending ?? 0);
            sidebarCoursesBadge.textContent = String(p);
            sidebarCoursesBadge.classList.toggle('d-none', p <= 0);
        }
    }

    function renderSkeletonRows() {
        if (!tbody) return;
        tableEl?.classList.remove('d-none');
        emptyBox?.classList.add('d-none');
        tbody.innerHTML = Array.from({ length: 4 }, () => `
            <tr class="placeholder-glow">
                <td><span class="placeholder col-8"></span></td>
                <td><span class="placeholder col-6"></span></td>
                <td><span class="placeholder col-4"></span></td>
                <td><span class="placeholder col-4"></span></td>
                <td><span class="placeholder col-6"></span></td>
                <td class="text-end"><span class="placeholder col-5"></span></td>
            </tr>`).join('');
    }

    function renderCourseRow(course) {
        const cid = Number(course.id);
        const price = Number(course.price || 0);
        const priceBadge = price <= 0
            ? '<span class="tc-badge tc-badge-confirmed">Free</span>'
            : `<span class="fw-semibold">${escapeHtml(formatPrice(price))}</span>`;
        const thumb = course.thumbnail_url
            ? `<img src="${escapeHtml(course.thumbnail_url)}" alt="" class="rounded-2 object-fit-cover flex-shrink-0" style="width: 56px; height: 34px;">`
            : `<span class="rounded-2 tc-course-thumb-placeholder d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 56px; height: 34px;"><i class="bi bi-play-btn small" aria-hidden="true"></i></span>`;

        const unpublishQuickBtn = course.status === 'published'
            ? `<button type="button" class="btn btn-sm btn-outline-warning js-quick-unpublish" data-course-id="${cid}" title="Unpublish course">
                   <i class="bi bi-eye-slash" aria-hidden="true"></i>
               </button>`
            : '';

        return `
            <tr data-course-row="${cid}">
                <td>
                    <div class="d-flex align-items-center gap-2">
                        ${thumb}
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate" style="max-width: 240px;">${escapeHtml(course.title)}</div>
                            <div class="small text-body-secondary">${escapeHtml(course.subject_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>${escapeHtml(course.tutor_name || '')}</td>
                <td>${priceBadge}</td>
                <td>${Number(course.lesson_count || 0)}</td>
                <td class="small text-body-secondary text-nowrap">${escapeHtml(formatDate(course.updated_at || course.created_at))}</td>
                <td class="text-end text-nowrap">
                    <div class="d-inline-flex gap-1">
                        <button type="button" class="btn btn-sm btn-primary js-review-course" data-course-id="${cid}">
                            <i class="bi bi-eye me-1" aria-hidden="true"></i>Review
                        </button>
                        ${unpublishQuickBtn}
                    </div>
                </td>
            </tr>`;
    }

    function renderPagination(page, totalPages) {
        if (!paginationNav || !paginationList) return;
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.innerHTML = '';
            return;
        }
        const items = [];
        const addBtn = (label, target, disabled, active) => {
            items.push(`
                <li class="page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}">
                    <button type="button" class="page-link" data-page="${target}"${disabled ? ' disabled' : ''}>${label}</button>
                </li>`);
        };
        addBtn('&laquo;', Math.max(1, page - 1), page <= 1, false);
        for (let p = 1; p <= totalPages; p++) {
            addBtn(String(p), p, false, p === page);
        }
        addBtn('&raquo;', Math.min(totalPages, page + 1), page >= totalPages, false);
        paginationList.innerHTML = items.join('');
        paginationNav.classList.remove('d-none');
    }

    async function loadCourses() {
        renderSkeletonRows();
        const q = (searchInput?.value || '').trim();
        const params = new URLSearchParams({ status: activeStatus, page: String(currentPage) });
        if (q) params.set('q', q);

        try {
            const res = await window.apiFetch(`/api/admin/courses?${params.toString()}`, { method: 'GET' });
            const data = res?.data || {};
            const items = Array.isArray(data.items) ? data.items : [];
            updateCounts(data.counts);

            if (items.length === 0) {
                tableEl?.classList.add('d-none');
                emptyBox?.classList.remove('d-none');
                paginationNav?.classList.add('d-none');

                const copy = {
                    pending: ['No pending courses', 'All submitted courses have been reviewed.'],
                    published: ['No published courses', 'Approved courses will appear here.'],
                    rejected: ['No rejected courses', 'Rejected submissions will appear here.'],
                }[activeStatus] || ['No courses found', 'Try adjusting your search query.'];

                if (emptyTitle) emptyTitle.textContent = q ? 'No matching courses' : copy[0];
                if (emptyText) emptyText.textContent = q ? 'Try a different course title or tutor name.' : copy[1];
                return;
            }

            tableEl?.classList.remove('d-none');
            emptyBox?.classList.add('d-none');
            if (tbody) tbody.innerHTML = items.map(renderCourseRow).join('');
            renderPagination(Number(data.page || 1), Number(data.total_pages || 1));
        } catch (_) {
            if (tbody) tbody.innerHTML = '';
        }
    }

    function stopReviewVideo() {
        if (!videoEl) return;
        videoEl.pause();
        videoEl.currentTime = 0;
        videoEl.removeAttribute('src');
        videoEl.load();
        playerWrap?.classList.add('d-none');
    }

    async function openReviewModal(courseId) {
        activeCourse = null;
        stopReviewVideo();
        rejectFormWrap?.classList.add('d-none');
        if (rejectInput) rejectInput.value = '';
        if (rejectCountEl) rejectCountEl.textContent = '0 / 255';
        rejectErrorEl?.classList.add('d-none');
        modalLoading?.classList.remove('d-none');
        modalContent?.classList.add('d-none');
        modalApproveBtn?.classList.add('d-none');
        modalRejectBtn?.classList.add('d-none');
        modalUnpublishBtn?.classList.add('d-none');

        reviewModal?.show();

        try {
            const res = await window.apiFetch(`/api/admin/courses/${courseId}`, { method: 'GET' });
            const course = res?.data?.course;
            const lessons = Array.isArray(res?.data?.lessons) ? res.data.lessons : [];
            if (!course) return;

            activeCourse = course;
            if (modalLabel) modalLabel.textContent = course.title || 'Review course';

            const badgeMap = {
                pending: ['Pending review', 'tc-badge-pending'],
                published: ['Published', 'tc-badge-confirmed'],
                rejected: ['Rejected', 'tc-badge-cancelled'],
                draft: ['Draft', 'tc-badge-neutral'],
            }[course.status] || ['Pending', 'tc-badge-pending'];

            if (statusBadge) {
                statusBadge.className = `tc-badge ${badgeMap[1]} me-2`;
                statusBadge.textContent = badgeMap[0];
            }

            if (tutorNameEl) tutorNameEl.textContent = course.tutor_name || '';
            if (priceEl) priceEl.textContent = formatPrice(course.price);
            if (subjectEl) subjectEl.textContent = course.subject_name || 'General';
            if (descEl) descEl.textContent = course.description || 'No description provided.';

            if (rejectReasonBox && rejectReasonText) {
                if (course.status === 'rejected' && course.reject_reason) {
                    rejectReasonText.textContent = course.reject_reason;
                    rejectReasonBox.classList.remove('d-none');
                } else {
                    rejectReasonBox.classList.add('d-none');
                }
            }

            if (lessonCountEl) lessonCountEl.textContent = String(lessons.length);
            if (lessonsListEl) {
                if (lessons.length === 0) {
                    lessonsListEl.innerHTML = '<div class="small text-body-secondary py-2">No lessons uploaded.</div>';
                } else {
                    lessonsListEl.innerHTML = lessons.map((l, idx) => `
                        <button
                            type="button"
                            class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2 js-admin-play-lesson"
                            data-video-url="${escapeHtml(l.video_url)}"
                            data-lesson-title="${escapeHtml(l.title)}"
                        >
                            <span class="d-flex align-items-center gap-2 min-w-0">
                                <i class="bi bi-play-circle text-primary" aria-hidden="true"></i>
                                <span class="small fw-semibold text-truncate">${idx + 1}. ${escapeHtml(l.title)}</span>
                            </span>
                            <span class="small text-body-secondary text-nowrap">
                                ${escapeHtml(formatDuration(l.duration_seconds))} &middot; ${Math.min(Number(l.width || 0), Number(l.height || 0)) || '?'}p
                            </span>
                        </button>`).join('');
                }
            }

            modalApproveBtn?.classList.toggle('d-none', course.status !== 'pending');
            modalRejectBtn?.classList.toggle('d-none', course.status !== 'pending');
            modalUnpublishBtn?.classList.toggle('d-none', course.status !== 'published');

            modalLoading?.classList.add('d-none');
            modalContent?.classList.remove('d-none');
        } catch (_) {
            reviewModal?.hide();
        }
    }

    // Tab clicks
    tabsEl?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-status-tab]');
        if (!btn) return;
        const nextStatus = btn.dataset.statusTab;
        if (nextStatus === activeStatus) return;

        activeStatus = nextStatus;
        currentPage = 1;
        tabsEl.querySelectorAll('button[data-status-tab]').forEach((t) => {
            const active = t === btn;
            t.classList.toggle('active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        loadCourses();
    });

    // Debounced search
    searchInput?.addEventListener('input', () => {
        currentPage = 1;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadCourses, 300);
    });

    // Pagination clicks
    paginationList?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-page]');
        if (!btn || btn.disabled) return;
        const p = parseInt(btn.dataset.page || '1', 10);
        if (p > 0 && p !== currentPage) {
            currentPage = p;
            loadCourses();
        }
    });

    // Table actions: Review or quick Unpublish
    tbody?.addEventListener('click', async (event) => {
        const reviewBtn = event.target.closest('.js-review-course');
        if (reviewBtn) {
            openReviewModal(reviewBtn.dataset.courseId);
            return;
        }

        const unpubBtn = event.target.closest('.js-quick-unpublish');
        if (unpubBtn) {
            const cid = unpubBtn.dataset.courseId;
            setBtnSpinner(unpubBtn, true, '');
            try {
                const res = await window.apiFetch(`/api/admin/courses/${cid}/unpublish`, { method: 'POST' });
                window.showToast(res.message || 'Course unpublished.', 'success');
                loadCourses();
            } catch (_) {
                setBtnSpinner(unpubBtn, false);
            }
        }
    });

    // Click lesson in Review modal to stream via /video/{id}
    lessonsListEl?.addEventListener('click', (event) => {
        const btn = event.target.closest('.js-admin-play-lesson');
        if (!btn || !videoEl) return;
        const url = btn.dataset.videoUrl || '';
        const title = btn.dataset.lessonTitle || 'Lesson';
        if (!url) return;

        if (playingTitleEl) playingTitleEl.textContent = title;
        playerWrap?.classList.remove('d-none');
        videoEl.src = url;
        videoEl.load();
        videoEl.play().catch(() => {});
    });

    modalEl?.addEventListener('hidden.bs.modal', stopReviewVideo);

    // Approve button
    modalApproveBtn?.addEventListener('click', async () => {
        if (!activeCourse) return;
        setBtnSpinner(modalApproveBtn, true, 'Approving...');
        try {
            const res = await window.apiFetch(`/api/admin/courses/${activeCourse.id}/approve`, { method: 'POST' });
            window.showToast(res.message || 'Course approved.', 'success');
            reviewModal?.hide();
            loadCourses();
        } catch (_) {
            // apiFetch shows error toast
        } finally {
            setBtnSpinner(modalApproveBtn, false);
        }
    });

    // Unpublish button in modal
    modalUnpublishBtn?.addEventListener('click', async () => {
        if (!activeCourse) return;
        setBtnSpinner(modalUnpublishBtn, true, 'Unpublishing...');
        try {
            const res = await window.apiFetch(`/api/admin/courses/${activeCourse.id}/unpublish`, { method: 'POST' });
            window.showToast(res.message || 'Course unpublished.', 'success');
            reviewModal?.hide();
            loadCourses();
        } catch (_) {
            // apiFetch shows error toast
        } finally {
            setBtnSpinner(modalUnpublishBtn, false);
        }
    });

    // Reject flow (inline reason 5–255 chars)
    modalRejectBtn?.addEventListener('click', () => {
        rejectFormWrap?.classList.remove('d-none');
        rejectInput?.focus();
    });

    cancelRejectBtn?.addEventListener('click', () => {
        rejectFormWrap?.classList.add('d-none');
        rejectErrorEl?.classList.add('d-none');
    });

    rejectInput?.addEventListener('input', () => {
        const len = rejectInput.value.length;
        if (rejectCountEl) rejectCountEl.textContent = `${len} / 255`;
        if (rejectInput.value.trim().length >= 5 && len <= 255) {
            rejectErrorEl?.classList.add('d-none');
            rejectInput.classList.remove('is-invalid');
        }
    });

    confirmRejectBtn?.addEventListener('click', async () => {
        if (!activeCourse || !rejectInput) return;
        const reason = rejectInput.value.trim();
        if (reason.length < 5 || reason.length > 255) {
            rejectInput.classList.add('is-invalid');
            rejectErrorEl?.classList.remove('d-none');
            rejectInput.focus();
            return;
        }

        setBtnSpinner(confirmRejectBtn, true, 'Rejecting...');
        try {
            const res = await window.apiFetch(`/api/admin/courses/${activeCourse.id}/reject`, {
                method: 'POST',
                body: JSON.stringify({ reason }),
            });
            window.showToast(res.message || 'Course rejected.', 'success');
            reviewModal?.hide();
            loadCourses();
        } catch (_) {
            // apiFetch shows error toast
        } finally {
            setBtnSpinner(confirmRejectBtn, false);
        }
    });

    loadCourses();
})();
