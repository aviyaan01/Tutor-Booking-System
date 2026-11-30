/**
 * Client-side search, filtering, sorting, active-filter chips, and pagination for /tutors.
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
    const activeFilterChipsEl = document.getElementById('activeFilterChips');
    const activeFilterCountBadge = document.getElementById('activeFilterCountBadge');

    const queryInput = document.getElementById('filterQuery');
    const subjectSelect = document.getElementById('filterSubject');
    const minRatingSelect = document.getElementById('filterMinRating');
    const maxPriceInput = document.getElementById('filterMaxPrice');
    const modeSelect = document.getElementById('filterMode');
    const sortSelect = document.getElementById('filterSort');
    const sortSidebarSelect = document.getElementById('filterSortSidebar');
    const resetBtn = document.getElementById('resetTutorFiltersBtn');

    let currentPage = 1;
    let debounceTimer = null;
    let activeAbort = null;

    const MODE_LABELS = {
        online: 'Online',
        offline: 'In-person',
        both: 'Online & in-person',
    };

    const AVATAR_CLASSES = ['tc-avatar-teal', 'tc-avatar-ink', 'tc-avatar-coral'];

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
        if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    function getAvatarToneClass(tutor) {
        const id = Math.abs(Number(tutor.user_id || 0));
        return AVATAR_CLASSES[id % AVATAR_CLASSES.length];
    }

    function formatPrice(hourlyRate) {
        const num = Number(hourlyRate || 0);
        const rounded = Math.round(num * 100) / 100;
        const formatted = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2);
        return `$${formatted}`;
    }

    function createStarRating(rating) {
        const clamped = Math.max(0, Math.min(5, Number(rating || 0)));
        const roundedHalf = Math.round(clamped * 2) / 2;
        const full = Math.floor(roundedHalf);
        const hasHalf = roundedHalf - full >= 0.5;
        const empty = Math.max(0, 5 - full - (hasHalf ? 1 : 0));

        const wrap = createEl('span', 'tc-stars tc-stars-sm');
        wrap.setAttribute('aria-label', `${clamped.toFixed(1)} out of 5 stars`);

        for (let i = 0; i < full; i++) {
            const s = createEl('i', 'bi bi-star-fill tc-star');
            s.setAttribute('aria-hidden', 'true');
            wrap.appendChild(s);
        }
        if (hasHalf) {
            const s = createEl('i', 'bi bi-star-half tc-star');
            s.setAttribute('aria-hidden', 'true');
            wrap.appendChild(s);
        }
        for (let i = 0; i < empty; i++) {
            const s = createEl('i', 'bi bi-star tc-star-empty');
            s.setAttribute('aria-hidden', 'true');
            wrap.appendChild(s);
        }
        return wrap;
    }

    function createAvatarNode(tutor) {
        const name = String(tutor.name || 'Tutor');
        const avatarUrl = typeof tutor.avatar_url === 'string' ? tutor.avatar_url.trim() : '';
        const toneClass = getAvatarToneClass(tutor);

        const makeFallback = () => {
            const fallback = createEl('span', `tc-tutor-avatar-56 ${toneClass}`, getInitials(name));
            fallback.setAttribute('aria-hidden', 'true');
            return fallback;
        };

        if (avatarUrl !== '') {
            const img = document.createElement('img');
            img.src = avatarUrl;
            img.alt = `${name} profile photo`;
            img.className = 'tc-tutor-avatar-56 tc-tutor-avatar-img rounded-circle object-fit-cover';
            img.addEventListener('error', () => {
                img.replaceWith(makeFallback());
            });
            return img;
        }

        return makeFallback();
    }

    function renderTutorCard(tutor) {
        const col = createEl('div', 'col-12 col-md-6');
        const card = createEl('article', 'card tc-card-hover tc-tutor-card h-100');
        const body = createEl('div', 'card-body tc-tutor-card-body d-flex flex-column');

        // Top row: 56px solid-color avatar (or photo) + Name + Verified chip + Star row
        const header = createEl('div', 'd-flex align-items-start gap-3 mb-3');
        header.appendChild(createAvatarNode(tutor));

        const info = createEl('div', 'flex-grow-1 min-w-0');
        const nameRow = createEl('div', 'd-flex align-items-center flex-wrap gap-2 mb-1');
        const nameHeading = createEl('h2', 'tc-tutor-card-name mb-0 text-truncate', tutor.name || 'Tutor');
        nameRow.appendChild(nameHeading);

        if (Number(tutor.verified) === 1) {
            const verifiedChip = createEl('span', 'tc-chip-teal tc-verified-chip');
            const checkIcon = createEl('i', 'bi bi-patch-check-fill');
            checkIcon.setAttribute('aria-hidden', 'true');
            verifiedChip.appendChild(checkIcon);
            verifiedChip.appendChild(document.createTextNode('Verified'));
            nameRow.appendChild(verifiedChip);
        }
        info.appendChild(nameRow);

        const ratingRow = createEl('div', 'tc-tutor-card-rating');
        const avgRating = Number(tutor.avg_rating || 0);
        const reviewCount = Number(tutor.review_count || 0);
        ratingRow.appendChild(createStarRating(avgRating));
        ratingRow.appendChild(createEl('span', 'fw-bold', avgRating.toFixed(1)));
        ratingRow.appendChild(
            createEl('span', 'text-muted', `(${reviewCount} ${reviewCount === 1 ? 'review' : 'reviews'})`)
        );
        info.appendChild(ratingRow);

        header.appendChild(info);
        body.appendChild(header);

        // Subject chips (neutral)
        const subjectsWrap = createEl('div', 'd-flex flex-wrap gap-1 mb-3');
        const subjects = Array.isArray(tutor.subjects) ? tutor.subjects : [];
        if (subjects.length > 0) {
            const visibleSubjects = subjects.slice(0, 4);
            visibleSubjects.forEach((sub) => {
                subjectsWrap.appendChild(createEl('span', 'tc-chip', sub.name || ''));
            });
            if (subjects.length > visibleSubjects.length) {
                subjectsWrap.appendChild(createEl('span', 'tc-chip', `+${subjects.length - visibleSubjects.length}`));
            }
        } else {
            subjectsWrap.appendChild(createEl('span', 'small text-muted', 'General tutoring'));
        }
        body.appendChild(subjectsWrap);

        // Bio clamped to 2 lines in muted text
        const rawBio = String(tutor.bio || '').trim();
        body.appendChild(
            createEl('p', 'tc-tutor-card-bio mb-0', rawBio || 'Verified tutor ready to help you master your coursework.')
        );

        // 1px divider
        body.appendChild(createEl('hr', 'tc-tutor-card-divider'));

        // Footer: Price ($45/hr) + coral-tint mode chip + small primary "View profile" stretched-link
        const footer = createEl('div', 'tc-tutor-card-footer mt-auto');

        const priceWrap = createEl('div', 'tc-tutor-price');
        priceWrap.appendChild(createEl('span', 'tc-tutor-price-value', formatPrice(tutor.hourly_rate)));
        priceWrap.appendChild(createEl('span', 'tc-tutor-price-unit', '/hr'));
        footer.appendChild(priceWrap);

        const rightMeta = createEl('div', 'd-flex align-items-center flex-wrap gap-2 justify-content-end');
        const modeKey = String(tutor.mode || 'online');
        rightMeta.appendChild(createEl('span', 'tc-chip-coral', MODE_LABELS[modeKey] || 'Online'));

        const profileLink = createEl('a', 'btn btn-primary btn-sm tc-tutor-profile-btn stretched-link', 'View profile');
        profileLink.href = buildAppUrl(`tutors/${encodeURIComponent(String(tutor.user_id))}`);
        rightMeta.appendChild(profileLink);

        footer.appendChild(rightMeta);
        body.appendChild(footer);

        card.appendChild(body);
        col.appendChild(card);
        return col;
    }

    function renderLoading() {
        const skeletons = [];
        for (let i = 0; i < 4; i++) {
            const col = createEl('div', 'col-12 col-md-6');
            const card = createEl('div', 'card tc-tutor-card h-100');
            card.setAttribute('aria-hidden', 'true');

            const body = createEl('div', 'card-body tc-tutor-card-body d-flex flex-column');

            // Top row skeleton
            const header = createEl('div', 'd-flex align-items-start gap-3 mb-3');
            header.appendChild(createEl('span', 'tc-skeleton tc-skeleton-avatar'));

            const info = createEl('div', 'flex-grow-1 pt-1');
            const titleRow = createEl('div', 'd-flex gap-2 mb-2');
            titleRow.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line w-50'));
            titleRow.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            info.appendChild(titleRow);
            info.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line tc-skeleton-sm w-25'));
            header.appendChild(info);
            body.appendChild(header);

            // Subject chips skeleton
            const chips = createEl('div', 'd-flex gap-2 mb-3');
            chips.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            chips.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill tc-skeleton-pill-wide'));
            chips.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            body.appendChild(chips);

            // 2-line bio skeleton
            body.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line tc-skeleton-sm w-100 mb-2'));
            body.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line tc-skeleton-sm w-75'));

            // Divider
            body.appendChild(createEl('hr', 'tc-tutor-card-divider'));

            // Footer skeleton
            const footer = createEl('div', 'tc-tutor-card-footer mt-auto');
            footer.appendChild(createEl('span', 'tc-skeleton tc-skeleton-price'));
            const rightFoot = createEl('div', 'd-flex align-items-center gap-2');
            rightFoot.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            rightFoot.appendChild(createEl('span', 'tc-skeleton tc-skeleton-btn'));
            footer.appendChild(rightFoot);
            body.appendChild(footer);

            card.appendChild(body);
            col.appendChild(card);
            skeletons.push(col);
        }
        grid.replaceChildren(...skeletons);
    }

    function renderEmptyState() {
        const col = createEl('div', 'col-12');
        const box = createEl('div', 'card tc-state-card text-center');
        const body = createEl('div', 'card-body py-5 px-4');

        const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
        const icon = createEl('i', 'bi bi-search');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);
        body.appendChild(iconWrap);

        body.appendChild(createEl('h2', 'tc-state-title mb-2', 'No tutors match your filters'));
        body.appendChild(
            createEl('p', 'text-muted small mb-4 mx-auto tc-state-desc', 'Try removing a filter, widening your maximum hourly rate, or searching another subject.')
        );

        const clearBtn = createEl('button', 'btn btn-primary', 'Clear filters');
        clearBtn.type = 'button';
        clearBtn.addEventListener('click', resetFilters);
        body.appendChild(clearBtn);

        box.appendChild(body);
        col.appendChild(box);
        grid.replaceChildren(col);
    }

    function renderErrorState(message) {
        const col = createEl('div', 'col-12');
        const box = createEl('div', 'alert tc-alert tc-alert-danger align-items-center justify-content-between flex-wrap gap-3');
        box.setAttribute('role', 'alert');

        const left = createEl('div', 'd-flex align-items-start gap-2 flex-grow-1');
        const icon = createEl('i', 'bi bi-exclamation-triangle-fill tc-alert-icon');
        icon.setAttribute('aria-hidden', 'true');
        left.appendChild(icon);
        left.appendChild(createEl('div', 'tc-alert-body', message));
        box.appendChild(left);

        const retryBtn = createEl('button', 'btn btn-outline-secondary btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadTutors(currentPage));
        box.appendChild(retryBtn);

        col.appendChild(box);
        grid.replaceChildren(col);
    }

    function renderActiveFilterChips() {
        const chips = [];

        const q = (queryInput?.value || '').trim();
        if (q !== '') {
            chips.push({
                label: `Search: "${q}"`,
                remove: () => {
                    if (queryInput) queryInput.value = '';
                },
            });
        }

        const subjectVal = subjectSelect?.value || '';
        if (subjectVal !== '') {
            const subjectLabel = subjectSelect.options[subjectSelect.selectedIndex]?.textContent?.trim() || 'Subject';
            chips.push({
                label: `Subject: ${subjectLabel}`,
                remove: () => {
                    if (subjectSelect) subjectSelect.value = '';
                },
            });
        }

        const minRatingVal = minRatingSelect?.value || '';
        if (minRatingVal !== '') {
            chips.push({
                label: `Rating: ${minRatingVal}+ stars`,
                remove: () => {
                    if (minRatingSelect) minRatingSelect.value = '';
                },
            });
        }

        const maxPriceVal = (maxPriceInput?.value || '').trim();
        if (maxPriceVal !== '') {
            chips.push({
                label: `Max: $${maxPriceVal}/hr`,
                remove: () => {
                    if (maxPriceInput) maxPriceInput.value = '';
                },
            });
        }

        const modeVal = modeSelect?.value || '';
        if (modeVal !== '') {
            chips.push({
                label: `Mode: ${MODE_LABELS[modeVal] || modeVal}`,
                remove: () => {
                    if (modeSelect) modeSelect.value = '';
                },
            });
        }

        // Update mobile "Filters" button count badge
        if (activeFilterCountBadge) {
            if (chips.length > 0) {
                activeFilterCountBadge.textContent = String(chips.length);
                activeFilterCountBadge.classList.remove('d-none');
            } else {
                activeFilterCountBadge.textContent = '0';
                activeFilterCountBadge.classList.add('d-none');
            }
        }

        if (!activeFilterChipsEl) return;

        if (chips.length === 0) {
            activeFilterChipsEl.classList.add('d-none');
            activeFilterChipsEl.replaceChildren();
            return;
        }

        activeFilterChipsEl.classList.remove('d-none');
        const nodes = chips.map((chip) => {
            const btn = createEl('button', 'tc-filter-chip');
            btn.type = 'button';
            btn.setAttribute('aria-label', `Remove filter ${chip.label}`);
            btn.appendChild(createEl('span', '', chip.label));
            const xIcon = createEl('i', 'bi bi-x-lg tc-filter-chip-x');
            xIcon.setAttribute('aria-hidden', 'true');
            btn.appendChild(xIcon);
            btn.addEventListener('click', () => {
                if (debounceTimer) clearTimeout(debounceTimer);
                chip.remove();
                loadTutors(1);
            });
            return btn;
        });

        if (chips.length >= 2) {
            const clearAll = createEl('button', 'btn btn-link btn-sm tc-clear-all-link', 'Clear all');
            clearAll.type = 'button';
            clearAll.addEventListener('click', resetFilters);
            nodes.push(clearAll);
        }

        activeFilterChipsEl.replaceChildren(...nodes);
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

        function makePageItem(label, targetPage, disabled, active, ariaLabel) {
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
            if (ariaLabel) {
                btn.setAttribute('aria-label', ariaLabel);
            }
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => {
                    loadTutors(targetPage);
                    grid.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            }
            li.appendChild(btn);
            return li;
        }

        items.push(makePageItem('Prev', Math.max(1, page - 1), page <= 1, false, 'Previous page'));

        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makePageItem(String(p), p, false, p === page, `Page ${p}`));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) {
                    items.push(makePageItem('...', null, true, false, null));
                }
                items.push(makePageItem(String(p), p, false, p === page, `Page ${p}`));
                lastAdded = p;
            }
        }

        items.push(makePageItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false, 'Next page'));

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

        renderActiveFilterChips();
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
        if (sortSidebarSelect) sortSidebarSelect.value = 'rating';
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

    [subjectSelect, minRatingSelect, modeSelect].forEach((el) => {
        el?.addEventListener('change', () => {
            if (debounceTimer) clearTimeout(debounceTimer);
            loadTutors(1);
        });
    });

    sortSelect?.addEventListener('change', () => {
        if (sortSidebarSelect) sortSidebarSelect.value = sortSelect.value;
        if (debounceTimer) clearTimeout(debounceTimer);
        loadTutors(1);
    });

    sortSidebarSelect?.addEventListener('change', () => {
        if (sortSelect) sortSelect.value = sortSidebarSelect.value;
        if (debounceTimer) clearTimeout(debounceTimer);
        loadTutors(1);
    });

    resetBtn?.addEventListener('click', resetFilters);

    // Initial load on page render (preserving initial ?page= if provided)
    const urlParams = new URLSearchParams(window.location.search);
    const initialPage = Math.max(1, parseInt(urlParams.get('page') || '1', 10) || 1);
    loadTutors(initialPage);
})();
