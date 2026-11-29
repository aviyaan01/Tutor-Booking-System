/**
 * Client-side search, filtering, sorting, and pagination for /tutors.
 * Renders all tutor cards via safe DOM element construction (no innerHTML with user data).
 */

(function () {
    'use strict';

    const form = document.getElementById('tutorSearchForm');
    const grid = document.getElementById('tutorResultsGrid');
    if (!form || !grid) return;

    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const countBadge = document.getElementById('tutorCountBadge');
    const paginationNav = document.getElementById('tutorPaginationNav');
    const paginationList = document.getElementById('tutorPaginationList');

    const queryInput = document.getElementById('filterQuery');
    const subjectSelect = document.getElementById('filterSubject');
    const minRatingSelect = document.getElementById('filterMinRating');
    const maxPriceInput = document.getElementById('filterMaxPrice');
    const modeSelect = document.getElementById('filterMode');
    const sortSelect = document.getElementById('filterSort');
    const resetBtn = document.getElementById('resetTutorFiltersBtn');

    let currentPage = 1;
    let debounceTimer = null;
    let activeAbort = null;

    const MODE_LABELS = {
        online: 'Online',
        offline: 'In-Person',
        both: 'Online & In-Person',
    };

    function buildAppUrl(path) {
        const clean = String(path || '').replace(/^\/+/, '');
        return baseUrl ? `${baseUrl}/${clean}` : `/${clean}`;
    }

    function createEl(tag, className, textContent) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (textContent !== undefined && textContent !== null) {
            node.textContent = String(textContent);
        }
        return node;
    }

    function getInitials(name) {
        const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (parts.length === 0) return 'T';
        return parts.slice(0, 2).map((p) => p.charAt(0).toUpperCase()).join('');
    }

    function createAvatarNode(tutor) {
        const name = String(tutor.name || 'Tutor');
        const avatarUrl = typeof tutor.avatar_url === 'string' ? tutor.avatar_url.trim() : '';

        if (avatarUrl !== '') {
            const img = document.createElement('img');
            img.src = avatarUrl;
            img.alt = `${name} avatar`;
            img.className = 'tc-avatar rounded-circle object-fit-cover border';
            img.addEventListener('error', () => {
                const fallback = createEl(
                    'div',
                    'tc-avatar-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center',
                    getInitials(name)
                );
                fallback.setAttribute('aria-hidden', 'true');
                img.replaceWith(fallback);
            });
            return img;
        }

        const placeholder = createEl(
            'div',
            'tc-avatar-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center',
            getInitials(name)
        );
        placeholder.setAttribute('aria-hidden', 'true');
        return placeholder;
    }

    function renderTutorCard(tutor) {
        const col = createEl('div', 'col-12 col-md-6 col-lg-4');
        const card = createEl('div', 'card h-100 shadow-sm border-0');
        const body = createEl('div', 'card-body d-flex flex-column');

        // Header: Avatar, Name, Rating, Hourly Rate
        const header = createEl('div', 'd-flex align-items-center gap-3 mb-3');
        header.appendChild(createAvatarNode(tutor));

        const titleWrap = createEl('div', 'flex-grow-1 min-w-0');
        const nameHeading = createEl('h2', 'h5 fw-bold mb-0 text-truncate', tutor.name || 'Tutor');
        titleWrap.appendChild(nameHeading);

        const ratingRow = createEl('div', 'small text-warning');
        const starIcon = createEl('i', 'bi bi-star-fill me-1');
        starIcon.setAttribute('aria-hidden', 'true');
        ratingRow.appendChild(starIcon);

        const avgRating = Number(tutor.avg_rating || 0).toFixed(1);
        const reviewCount = Number(tutor.review_count || 0);
        ratingRow.appendChild(document.createTextNode(avgRating + ' '));
        const reviewSpan = createEl(
            'span',
            'text-body-secondary',
            `(${reviewCount} ${reviewCount === 1 ? 'review' : 'reviews'})`
        );
        ratingRow.appendChild(reviewSpan);
        titleWrap.appendChild(ratingRow);
        header.appendChild(titleWrap);

        const rateText = `$${Number(tutor.hourly_rate || 0).toFixed(2)}/hr`;
        header.appendChild(createEl('span', 'fw-bold text-primary text-nowrap', rateText));
        body.appendChild(header);

        // Mode & Verified badges
        const badgeRow = createEl('div', 'mb-2 d-flex flex-wrap gap-1');
        const modeKey = String(tutor.mode || 'online');
        badgeRow.appendChild(
            createEl('span', 'badge bg-info-subtle text-info-emphasis', MODE_LABELS[modeKey] || 'Online')
        );
        if (Number(tutor.verified) === 1) {
            badgeRow.appendChild(createEl('span', 'badge text-bg-success', 'Verified'));
        }
        body.appendChild(badgeRow);

        // Subjects
        const subjectsWrap = createEl('div', 'mb-2 d-flex flex-wrap gap-1');
        const subjects = Array.isArray(tutor.subjects) ? tutor.subjects : [];
        if (subjects.length > 0) {
            subjects.forEach((sub) => {
                subjectsWrap.appendChild(createEl('span', 'badge text-bg-secondary', sub.name || ''));
            });
        } else {
            subjectsWrap.appendChild(createEl('span', 'small text-body-secondary', 'No subjects listed'));
        }
        body.appendChild(subjectsWrap);

        // Bio snippet
        const rawBio = String(tutor.bio || '').trim();
        const bioSnippet = rawBio.length > 125 ? `${rawBio.slice(0, 122)}...` : (rawBio || 'Verified tutor ready to help.');
        body.appendChild(createEl('p', 'small text-body-secondary flex-grow-1 mb-3', bioSnippet));

        // View Profile link
        const profileLink = createEl('a', 'btn btn-primary btn-sm w-100 mt-auto', 'View Profile');
        profileLink.href = buildAppUrl(`tutors/${encodeURIComponent(String(tutor.user_id))}`);
        body.appendChild(profileLink);

        card.appendChild(body);
        col.appendChild(card);
        return col;
    }

    function renderLoading() {
        const skeletons = [];
        for (let i = 0; i < 6; i++) {
            const col = createEl('div', 'col-12 col-md-6 col-lg-4');
            const card = createEl('div', 'card h-100 shadow-sm border-0');
            card.setAttribute('aria-hidden', 'true');

            const body = createEl('div', 'card-body d-flex flex-column placeholder-glow');

            const header = createEl('div', 'd-flex align-items-center gap-3 mb-3');
            const avatarPh = createEl('span', 'placeholder rounded-circle tc-avatar');
            header.appendChild(avatarPh);

            const titleWrap = createEl('div', 'flex-grow-1');
            titleWrap.appendChild(createEl('span', 'placeholder col-8 mb-2 d-block'));
            titleWrap.appendChild(createEl('span', 'placeholder col-5 d-block'));
            header.appendChild(titleWrap);
            body.appendChild(header);

            const badges = createEl('div', 'd-flex gap-1 mb-2');
            badges.appendChild(createEl('span', 'placeholder col-3 rounded-pill'));
            badges.appendChild(createEl('span', 'placeholder col-3 rounded-pill'));
            body.appendChild(badges);

            body.appendChild(createEl('span', 'placeholder col-11 mb-1'));
            body.appendChild(createEl('span', 'placeholder col-9 mb-3'));
            body.appendChild(createEl('span', 'placeholder btn btn-primary disabled col-12 mt-auto'));

            card.appendChild(body);
            col.appendChild(card);
            skeletons.push(col);
        }
        grid.replaceChildren(...skeletons);
    }

    function renderEmptyState() {
        const col = createEl('div', 'col-12');
        const box = createEl('div', 'card border-0 shadow-sm text-center py-5 px-3');
        const body = createEl('div', 'card-body');

        const icon = createEl('i', 'bi bi-search fs-1 text-body-secondary d-block mb-2');
        icon.setAttribute('aria-hidden', 'true');
        body.appendChild(icon);

        body.appendChild(createEl('p', 'mb-3 fw-medium', 'No tutors found. Try changing your filters.'));

        const clearBtn = createEl('button', 'btn btn-outline-primary btn-sm', 'Clear filters');
        clearBtn.type = 'button';
        clearBtn.addEventListener('click', resetFilters);
        body.appendChild(clearBtn);

        box.appendChild(body);
        col.appendChild(box);
        grid.replaceChildren(col);
    }

    function renderErrorState(message) {
        const col = createEl('div', 'col-12');
        const alert = createEl(
            'div',
            'alert alert-danger d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-0'
        );
        alert.setAttribute('role', 'alert');

        alert.appendChild(createEl('span', '', message));

        const retryBtn = createEl('button', 'btn btn-outline-danger btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadTutors(currentPage));
        alert.appendChild(retryBtn);

        col.appendChild(alert);
        grid.replaceChildren(col);
    }

    function renderPagination(page, totalPages) {
        if (!paginationNav || !paginationList) return;
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.replaceChildren();
            return;
        }

        paginationNav.classList.remove('d-none');
        const items = [];

        function makePageItem(label, targetPage, disabled, active) {
            const li = createEl(
                'li',
                `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`
            );
            if (active) {
                li.setAttribute('aria-current', 'page');
            }
            const btn = createEl('button', 'page-link', label);
            btn.type = 'button';
            btn.disabled = disabled;
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => {
                    loadTutors(targetPage);
                    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            }
            li.appendChild(btn);
            return li;
        }

        items.push(makePageItem('Previous', Math.max(1, page - 1), page <= 1, false));

        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makePageItem(String(p), p, false, p === page));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) {
                    items.push(makePageItem('...', null, true, false));
                }
                items.push(makePageItem(String(p), p, false, p === page));
                lastAdded = p;
            }
        }

        items.push(makePageItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false));

        paginationList.replaceChildren(...items);
    }

    function collectQueryParams(page) {
        const params = new URLSearchParams();
        params.set('q', (queryInput?.value || '').trim());
        params.set('subject', subjectSelect?.value || '');
        params.set('min_rating', minRatingSelect?.value || '');
        params.set('max_price', (maxPriceInput?.value || '').trim());
        params.set('mode', modeSelect?.value || '');
        params.set('sort', sortSelect?.value || 'rating');
        params.set('page', String(page));
        return params;
    }

    async function loadTutors(targetPage = 1) {
        currentPage = Math.max(1, targetPage);
        if (activeAbort) {
            activeAbort.abort();
        }
        activeAbort = new AbortController();

        const params = collectQueryParams(currentPage);
        syncUrlQuery(params, currentPage);
        renderLoading();

        try {
            const response = await fetch(buildAppUrl(`api/tutors?${params.toString()}`), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeAbort.signal,
            });

            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Unable to load tutors right now.');
            }

            const data = payload.data;
            const items = Array.isArray(data.items) ? data.items : [];
            const total = Number(data.total || 0);
            const page = Number(data.page || 1);
            const totalPages = Number(data.total_pages || 1);

            currentPage = page;
            syncUrlQuery(params, page);

            if (countBadge) {
                countBadge.textContent = `${total} ${total === 1 ? 'tutor' : 'tutors'} found`;
            }

            if (items.length === 0) {
                renderEmptyState();
            } else {
                const cards = items.map(renderTutorCard);
                grid.replaceChildren(...cards);
            }

            renderPagination(page, totalPages);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (countBadge) countBadge.textContent = '0 tutors found';
            renderPagination(1, 1);
            renderErrorState(err?.message || 'Failed to load tutors. Please try again.');
        }
    }

    function syncUrlQuery(params, resolvedPage) {
        if (typeof window.history?.replaceState !== 'function') return;
        const cleanParams = new URLSearchParams();
        const q = (params.get('q') || '').trim();
        const subject = params.get('subject') || '';
        const minRating = params.get('min_rating') || '';
        const maxPrice = (params.get('max_price') || '').trim();
        const mode = params.get('mode') || '';
        const sort = params.get('sort') || 'rating';

        if (q !== '') cleanParams.set('q', q);
        if (subject !== '') cleanParams.set('subject', subject);
        if (minRating !== '') cleanParams.set('min_rating', minRating);
        if (maxPrice !== '') cleanParams.set('max_price', maxPrice);
        if (mode !== '') cleanParams.set('mode', mode);
        if (sort !== '' && sort !== 'rating') cleanParams.set('sort', sort);
        if (resolvedPage > 1) cleanParams.set('page', String(resolvedPage));

        const queryStr = cleanParams.toString();
        const nextUrl = queryStr
            ? `${window.location.pathname}?${queryStr}`
            : window.location.pathname;
        window.history.replaceState(null, '', nextUrl);
    }

    function resetFilters() {
        if (debounceTimer) clearTimeout(debounceTimer);
        form.reset();
        if (queryInput) queryInput.value = '';
        if (subjectSelect) subjectSelect.value = '';
        if (minRatingSelect) minRatingSelect.value = '';
        if (maxPriceInput) maxPriceInput.value = '';
        if (modeSelect) modeSelect.value = '';
        if (sortSelect) sortSelect.value = 'rating';
        loadTutors(1);
    }

    function scheduleSearch() {
        if (debounceTimer) clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadTutors(1), 300);
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (debounceTimer) clearTimeout(debounceTimer);
        loadTutors(1);
    });

    queryInput?.addEventListener('input', scheduleSearch);
    maxPriceInput?.addEventListener('input', scheduleSearch);

    [subjectSelect, minRatingSelect, modeSelect, sortSelect].forEach((el) => {
        el?.addEventListener('change', () => {
            if (debounceTimer) clearTimeout(debounceTimer);
            loadTutors(1);
        });
    });

    resetBtn?.addEventListener('click', resetFilters);

    // Initial load on page render (preserving initial ?page= if provided)
    const urlParams = new URLSearchParams(window.location.search);
    const initialPage = Math.max(1, parseInt(urlParams.get('page') || '1', 10) || 1);
    loadTutors(initialPage);
})();
