/**
 * Public Course Catalog (/courses):
 * - Fetches GET /api/courses with debounced search and AbortController
 * - Syncs filters & page into the URL via history.replaceState
 * - Renders course cards, skeleton loading state, empty state, error state with Retry, and pill pagination
 */

(function () {
    'use strict';

    const root = document.getElementById('coursesCatalogRoot');
    if (!root) return;

    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const form = document.getElementById('courseSearchForm');
    const queryInput = document.getElementById('courseFilterQuery');
    const subjectSelect = document.getElementById('courseFilterSubject');
    const maxPriceInput = document.getElementById('courseFilterMaxPrice');
    const sortDesktop = document.getElementById('courseFilterSort');
    const sortSidebar = document.getElementById('courseFilterSortSidebar');
    const resetBtn = document.getElementById('resetCourseFiltersBtn');
    const emptyClearBtn = document.getElementById('emptyClearCoursesBtn');
    const retryBtn = document.getElementById('retryCoursesBtn');

    const summaryEl = document.getElementById('courseResultsSummary');
    const skeletonGrid = document.getElementById('coursesSkeletonGrid');
    const resultsGrid = document.getElementById('coursesResultsGrid');
    const emptyState = document.getElementById('coursesEmptyState');
    const errorState = document.getElementById('coursesErrorState');
    const errorText = document.getElementById('coursesErrorText');
    const paginationNav = document.getElementById('coursesPaginationNav');
    const paginationList = document.getElementById('coursesPagination');

    let currentPage = Math.max(1, parseInt(root.dataset.initialPage || '1', 10));
    let debounceTimer = null;
    let activeController = null;

    function buildUrl(path) {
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

    function formatTotalDuration(seconds) {
        const sec = Math.max(0, Math.round(Number(seconds || 0)));
        if (sec <= 0) return '0m';
        const totalMin = Math.max(1, Math.round(sec / 60));
        const hours = Math.floor(totalMin / 60);
        const mins = totalMin % 60;
        if (hours > 0) {
            return mins > 0 ? `${hours}h ${mins}m` : `${hours}h`;
        }
        return `${totalMin}m`;
    }

    function formatPrice(price) {
        const num = Number(price || 0);
        if (!Number.isFinite(num) || num <= 0) {
            return { label: 'Free', isFree: true };
        }
        const label = window.formatMoney
            ? window.formatMoney(num)
            : `৳${Number.isInteger(num) ? String(num) : num.toFixed(2)}`;
        return { label, isFree: false };
    }

    function getSelectedPriceType() {
        const checked = form?.querySelector('input[name="price_type"]:checked');
        return checked ? checked.value : '';
    }

    function readState() {
        const priceType = getSelectedPriceType();
        return {
            q: (queryInput?.value || '').trim(),
            subject: subjectSelect?.value || '',
            price_type: priceType,
            max_price: priceType === 'free' ? '' : (maxPriceInput?.value || '').trim(),
            sort: sortDesktop?.value || sortSidebar?.value || 'newest',
            page: currentPage,
        };
    }

    function buildQueryString(state) {
        const params = new URLSearchParams();
        if (state.q) params.set('q', state.q);
        if (state.subject) params.set('subject', state.subject);
        if (state.price_type) params.set('price_type', state.price_type);
        if (state.max_price) params.set('max_price', state.max_price);
        if (state.sort && state.sort !== 'newest') params.set('sort', state.sort);
        if (state.page > 1) params.set('page', String(state.page));
        return params.toString();
    }

    function syncUrl(state) {
        const qs = buildQueryString(state);
        const pagePath = buildUrl('courses');
        const nextUrl = qs ? `${pagePath}?${qs}` : pagePath;
        window.history.replaceState(null, '', nextUrl);
    }

    function showState(mode) {
        skeletonGrid?.classList.toggle('d-none', mode !== 'loading');
        resultsGrid?.classList.toggle('d-none', mode !== 'results');
        emptyState?.classList.toggle('d-none', mode !== 'empty');
        errorState?.classList.toggle('d-none', mode !== 'error');
        if (mode !== 'results') {
            paginationNav?.classList.add('d-none');
        }
    }

    function renderCourseCard(course) {
        const id = Number(course.id);
        const priceInfo = formatPrice(course.price);
        const priceBadgeCls = priceInfo.isFree ? 'tc-course-price-pill tc-status-chip-done' : 'tc-course-price-pill tc-badge-coral';
        const lessonCount = Number(course.lesson_count || 0);
        const enrolledCount = Number(course.enrollment_count || 0);
        const durationText = formatTotalDuration(course.total_duration);
        const subjectName = course.subject_name || 'General';
        const courseHref = buildUrl(`courses/${id}`);

        const thumbHtml = course.thumbnail_url
            ? `<img src="${escapeHtml(course.thumbnail_url)}" alt="${escapeHtml(course.title)}" width="640" height="360" class="tc-course-thumb w-100 h-100 object-fit-cover" loading="lazy">`
            : `<div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                   <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                   <span class="small">Recorded course</span>
               </div>`;

        const tutorVerified = Boolean(course.tutor_verified);
        const avgRating = Number(course.rating_avg || 0);
        const reviewCount = Number(course.rating_count || 0);
        const fullStars = Math.round(Math.max(0, Math.min(5, avgRating)));
        let starsHtml = '';
        for (let s = 1; s <= 5; s++) {
            starsHtml += `<i class="bi ${s <= fullStars ? 'bi-star-fill' : 'bi-star'}" aria-hidden="true"></i>`;
        }
        const ratingTextHtml = reviewCount > 0
            ? `<span class="fw-semibold">${avgRating.toFixed(1)}</span>
               <span class="text-muted">(${reviewCount} ${reviewCount === 1 ? 'review' : 'reviews'})</span>`
            : `<span class="text-muted">No reviews yet</span>`;

        const verifiedBadgeHtml = tutorVerified
            ? `<span class="tc-chip-teal tc-verified-chip"><i class="bi bi-patch-check-fill" aria-hidden="true"></i>Verified</span>`
            : '';

        const viewerRole = document.querySelector('meta[name="user-role"]')?.getAttribute('content') || 'guest';
        const isSaved = Boolean(course.is_favorited);
        const favBtnHtml = (viewerRole === 'guest' || viewerRole === 'student')
            ? `<button
                    type="button"
                    class="tc-fav-btn tc-fav-btn-overlay js-favorite-btn${isSaved ? ' is-saved' : ''} position-absolute top-0 start-0 m-3"
                    data-fav-type="course"
                    data-fav-id="${id}"
                    data-fav-saved="${isSaved ? '1' : '0'}"
                    aria-pressed="${isSaved ? 'true' : 'false'}"
                    aria-label="${isSaved ? 'Remove course from saved' : 'Save course'}"
                    title="${isSaved ? 'Saved' : 'Save course'}"
                ><i class="bi ${isSaved ? 'bi-heart-fill' : 'bi-heart'}" aria-hidden="true"></i></button>`
            : '';

        return `
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card tc-card-hover tc-course-card h-100 overflow-hidden d-flex flex-column">
                    <div class="tc-course-thumb-wrap position-relative">
                        <a href="${escapeHtml(courseHref)}" class="d-block w-100 h-100 text-decoration-none">
                            ${thumbHtml}
                        </a>
                        ${favBtnHtml}
                        <span class="${priceBadgeCls} position-absolute top-0 end-0 m-3">
                            ${escapeHtml(priceInfo.label)}
                        </span>
                    </div>
                    <div class="card-body p-4 d-flex flex-column flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="tc-chip tc-chip-teal">${escapeHtml(subjectName)}</span>
                            ${verifiedBadgeHtml}
                        </div>
                        <h3 class="h5 fw-bold mb-1 tc-course-card-title">
                            <a href="${escapeHtml(courseHref)}" class="text-decoration-none text-reset stretched-link">
                                ${escapeHtml(course.title)}
                            </a>
                        </h3>
                        <p class="small text-body-secondary mb-2">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>${escapeHtml(course.tutor_name || 'Verified tutor')}
                        </p>
                        <div class="tc-tutor-card-rating mb-3">
                            <span class="tc-stars tc-stars-sm" aria-label="${avgRating.toFixed(1)} out of 5 stars">${starsHtml}</span>
                            ${ratingTextHtml}
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mt-auto pt-3 border-top">
                            <span>
                                <i class="bi bi-collection-play me-1" aria-hidden="true"></i>${lessonCount} ${lessonCount === 1 ? 'lesson' : 'lessons'}
                            </span>
                            <span>
                                <i class="bi bi-clock me-1" aria-hidden="true"></i>${escapeHtml(durationText)}
                            </span>
                            <span class="ms-auto">
                                <i class="bi bi-people me-1" aria-hidden="true"></i>${enrolledCount} enrolled
                            </span>
                        </div>
                    </div>
                </article>
            </div>`;
    }

    function renderPagination(page, totalPages) {
        if (!paginationNav || !paginationList) return;
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.innerHTML = '';
            return;
        }

        const items = [];
        const addBtn = (label, targetPage, disabled, active, ariaLabel) => {
            items.push(`
                <li class="page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}">
                    <button type="button" class="page-link" data-page="${targetPage}"${disabled ? ' disabled' : ''}${ariaLabel ? ` aria-label="${escapeHtml(ariaLabel)}"` : ''}>
                        ${label}
                    </button>
                </li>`);
        };

        addBtn('<i class="bi bi-chevron-left" aria-hidden="true"></i>', Math.max(1, page - 1), page <= 1, false, 'Previous page');

        const start = Math.max(1, page - 2);
        const end = Math.min(totalPages, page + 2);
        for (let p = start; p <= end; p++) {
            addBtn(String(p), p, false, p === page, `Page ${p}`);
        }

        addBtn('<i class="bi bi-chevron-right" aria-hidden="true"></i>', Math.min(totalPages, page + 1), page >= totalPages, false, 'Next page');

        paginationList.innerHTML = items.join('');
        paginationNav.classList.remove('d-none');
    }

    async function loadCourses() {
        const state = readState();
        syncUrl(state);

        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        showState('loading');
        if (summaryEl) summaryEl.textContent = 'Loading courses...';

        const qs = buildQueryString(state);
        const endpoint = qs ? buildUrl(`api/courses?${qs}`) : buildUrl('api/courses');

        try {
            const response = await fetch(endpoint, {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeController.signal,
            });

            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Could not load courses. Please try again.');
            }

            const data = payload.data;
            const items = Array.isArray(data.items) ? data.items : [];
            const total = Number(data.total || 0);
            const page = Number(data.page || 1);
            const totalPages = Number(data.total_pages || 1);
            currentPage = page;

            if (summaryEl) {
                summaryEl.textContent = total === 0
                    ? '0 courses found'
                    : `Showing ${items.length} of ${total} ${total === 1 ? 'course' : 'courses'}`;
            }

            if (items.length === 0) {
                if (resultsGrid) resultsGrid.innerHTML = '';
                showState('empty');
                return;
            }

            if (resultsGrid) {
                resultsGrid.innerHTML = items.map(renderCourseCard).join('');
            }
            showState('results');
            renderPagination(page, totalPages);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            if (summaryEl) summaryEl.textContent = 'Unable to load courses';
            if (errorText) {
                errorText.textContent = err?.message || 'Something went wrong while fetching the course catalog.';
            }
            showState('error');
        }
    }

    function triggerFilterChange(debounced = false) {
        currentPage = 1;
        clearTimeout(debounceTimer);
        if (debounced) {
            debounceTimer = setTimeout(loadCourses, 300);
        } else {
            loadCourses();
        }
    }

    function syncMaxPriceState() {
        if (!maxPriceInput) return;
        const isFree = getSelectedPriceType() === 'free';
        maxPriceInput.disabled = isFree;
        if (isFree) {
            maxPriceInput.value = '';
        }
    }

    function clearAllFilters() {
        if (queryInput) queryInput.value = '';
        if (subjectSelect) subjectSelect.value = '';
        const allRadio = document.getElementById('priceTypeAll');
        if (allRadio) allRadio.checked = true;
        if (maxPriceInput) {
            maxPriceInput.value = '';
            maxPriceInput.disabled = false;
        }
        if (sortDesktop) sortDesktop.value = 'newest';
        if (sortSidebar) sortSidebar.value = 'newest';
        currentPage = 1;
        loadCourses();
    }

    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        triggerFilterChange(false);
    });

    queryInput?.addEventListener('input', () => triggerFilterChange(true));
    subjectSelect?.addEventListener('change', () => triggerFilterChange(false));
    maxPriceInput?.addEventListener('input', () => triggerFilterChange(true));

    form?.querySelectorAll('input[name="price_type"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            syncMaxPriceState();
            triggerFilterChange(false);
        });
    });

    sortDesktop?.addEventListener('change', () => {
        if (sortSidebar) sortSidebar.value = sortDesktop.value;
        triggerFilterChange(false);
    });

    sortSidebar?.addEventListener('change', () => {
        if (sortDesktop) sortDesktop.value = sortSidebar.value;
        triggerFilterChange(false);
    });

    resetBtn?.addEventListener('click', clearAllFilters);
    emptyClearBtn?.addEventListener('click', clearAllFilters);
    retryBtn?.addEventListener('click', loadCourses);

    paginationList?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-page]');
        if (!btn || btn.disabled) return;
        const targetPage = parseInt(btn.dataset.page || '1', 10);
        if (targetPage > 0 && targetPage !== currentPage) {
            currentPage = targetPage;
            loadCourses();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    syncMaxPriceState();
    loadCourses();
})();
