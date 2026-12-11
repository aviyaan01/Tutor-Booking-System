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
    const districtSelect = document.getElementById('filterDistrict');
    const areaSelect = document.getElementById('filterArea');
    const areaSearchInput = document.getElementById('filterAreaSearch');
    const areaSearchResults = document.getElementById('filterAreaSearchResults');
    const venueSelect = document.getElementById('filterVenue');
    const sortSelect = document.getElementById('filterSort');
    const sortSidebarSelect = document.getElementById('filterSortSidebar');
    const resetBtn = document.getElementById('resetTutorFiltersBtn');

    let currentPage = 1;
    let debounceTimer = null;
    let areaSearchTimer = null;
    let activeAbort = null;
    let selectedAreaLabel = '';

    const MODE_LABELS = {
        online: 'Online',
        offline: 'In-person',
        both: 'Online & in-person',
    };

    const VENUE_LABELS = {
        student_home: "Student's home",
        tutor_place: "Tutor's place",
        public_place: 'Public place',
        campus: 'Campus',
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
        if (window.formatMoney) return window.formatMoney(hourlyRate);
        const num = Number(hourlyRate || 0);
        const rounded = Math.round(num * 100) / 100;
        const formatted = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2);
        return `৳${formatted}`;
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
            img.width = 56;
            img.height = 56;
            img.loading = 'lazy';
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

        // Header: Avatar + Name + Verified chip + Type/Institution + Rating + Heart button
        const headerRow = createEl('div', 'd-flex align-items-start justify-content-between gap-2 mb-3');
        const header = createEl('div', 'tc-tutor-card-header flex-grow-1 min-w-0');
        header.appendChild(createAvatarNode(tutor));

        const info = createEl('div', 'tc-tutor-card-meta');
        const nameRow = createEl('div', 'tc-tutor-card-name-row mb-1');
        const nameHeading = createEl('h2', 'tc-tutor-card-name mb-0', tutor.name || 'Tutor');
        nameRow.appendChild(nameHeading);

        if (Number(tutor.verified) === 1) {
            const verifiedChip = createEl('span', 'tc-chip-teal tc-verified-chip');
            const checkIcon = createEl('i', 'bi bi-patch-check-fill');
            checkIcon.setAttribute('aria-hidden', 'true');
            verifiedChip.appendChild(checkIcon);
            verifiedChip.appendChild(document.createTextNode('Verified'));
            nameRow.appendChild(verifiedChip);
        }

        if (tutor.tutor_type_label) {
            nameRow.appendChild(createEl('span', 'tc-chip', tutor.tutor_type_label));
        }

        if (tutor.over_budget_label) {
            const overChip = createEl('span', 'tc-chip-coral', tutor.over_budget_label);
            nameRow.appendChild(overChip);
        }

        if (tutor.matches_area) {
            const matchChip = createEl('span', 'tc-status-chip tc-status-chip-done');
            const pin = createEl('i', 'bi bi-geo-alt-fill');
            pin.setAttribute('aria-hidden', 'true');
            matchChip.appendChild(pin);
            matchChip.appendChild(createEl('span', '', 'Teaches in your area'));
            nameRow.appendChild(matchChip);
        }
        info.appendChild(nameRow);

        if (tutor.institution_name) {
            const instRow = createEl('div', 'tc-tutor-card-inst small text-body-secondary mb-1');
            instRow.setAttribute('title', String(tutor.institution_name));
            const mIcon = createEl('i', 'bi bi-mortarboard flex-shrink-0');
            mIcon.setAttribute('aria-hidden', 'true');
            const instText = createEl('span', 'tc-tutor-card-inst-text', tutor.institution_name);
            instRow.appendChild(mIcon);
            instRow.appendChild(instText);
            info.appendChild(instRow);
        }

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
        headerRow.appendChild(header);

        const viewerRole = document.querySelector('meta[name="user-role"]')?.getAttribute('content') || 'guest';
        if (viewerRole === 'guest' || viewerRole === 'student') {
            const isSaved = Boolean(tutor.is_favorited);
            const favBtn = createEl('button', `tc-fav-btn js-favorite-btn${isSaved ? ' is-saved' : ''}`);
            favBtn.type = 'button';
            favBtn.dataset.favType = 'tutor';
            favBtn.dataset.favId = String(tutor.user_id);
            favBtn.dataset.favSaved = isSaved ? '1' : '0';
            favBtn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
            favBtn.setAttribute('aria-label', isSaved ? `Remove ${tutor.name || 'tutor'} from saved` : `Save ${tutor.name || 'tutor'}`);
            favBtn.title = isSaved ? 'Saved' : 'Save tutor';
            const heart = createEl('i', isSaved ? 'bi bi-heart-fill' : 'bi bi-heart');
            heart.setAttribute('aria-hidden', 'true');
            favBtn.appendChild(heart);
            headerRow.appendChild(favBtn);
        }

        body.appendChild(headerRow);

        // Mode & Subject chips (wrapping safely inside padding box)
        const subjectsWrap = createEl('div', 'tc-tutor-card-chips mb-3');
        const modeKey = String(tutor.mode || 'online');
        subjectsWrap.appendChild(createEl('span', 'tc-chip-coral', MODE_LABELS[modeKey] || 'Online'));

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

        // Up to 2 area chips + "+N" for in-person tutors
        const areas = Array.isArray(tutor.areas) ? tutor.areas : [];
        if (areas.length > 0) {
            const areasWrap = createEl('div', 'tc-tutor-card-chips mb-2');
            areas.slice(0, 2).forEach((area) => {
                const aChip = createEl('span', 'tc-chip tc-chip-teal');
                const pin = createEl('i', 'bi bi-geo-alt me-1');
                pin.setAttribute('aria-hidden', 'true');
                aChip.appendChild(pin);
                aChip.appendChild(document.createTextNode(area.name || ''));
                areasWrap.appendChild(aChip);
            });
            if (areas.length > 2) {
                areasWrap.appendChild(createEl('span', 'tc-chip', `+${areas.length - 2}`));
            }
            body.appendChild(areasWrap);
        }

        // Bio clamped to 2 lines in muted text
        const rawBio = String(tutor.bio || '').trim();
        body.appendChild(
            createEl('p', 'tc-tutor-card-bio mb-0', rawBio || 'Verified tutor ready to help you master your coursework.')
        );

        if (tutor.why_this_tutor) {
            const whyWrap = createEl('p', 'tc-ai-why-note small mt-2 mb-0');
            const whyTag = createEl('span', 'fw-semibold me-1', 'AI-generated:');
            whyWrap.appendChild(whyTag);
            whyWrap.appendChild(document.createTextNode(String(tutor.why_this_tutor)));
            body.appendChild(whyWrap);
        }

        // 1px divider
        body.appendChild(createEl('hr', 'tc-tutor-card-divider'));

        // Bottom row: Monthly plan price left ("From ৳X / month" or "No plan yet") + button right
        const footer = createEl('div', 'tc-tutor-card-footer mt-auto');

        const hasPlan = tutor.min_monthly_price !== null && tutor.min_monthly_price !== undefined && Number(tutor.min_monthly_price) > 0;
        const priceWrap = createEl('div', 'tc-tutor-price tc-price-pill');
        if (hasPlan) {
            priceWrap.appendChild(createEl('span', 'tc-tutor-price-unit me-1', 'From'));
            priceWrap.appendChild(createEl('span', 'tc-tutor-price-value', formatPrice(tutor.min_monthly_price)));
            priceWrap.appendChild(createEl('span', 'tc-tutor-price-unit', '/ month'));
        } else {
            priceWrap.appendChild(createEl('span', 'tc-tutor-price-unit fw-semibold', 'No plan yet'));
        }
        footer.appendChild(priceWrap);

        if (hasPlan) {
            const profileLink = createEl('a', 'btn btn-primary btn-sm tc-tutor-profile-btn stretched-link', 'View profile');
            profileLink.href = buildAppUrl(`tutors/${encodeURIComponent(String(tutor.user_id))}`);
            footer.appendChild(profileLink);
        } else {
            const actionsWrap = createEl('div', 'd-inline-flex align-items-center gap-1 position-relative');
            const disabledBook = createEl('button', 'btn btn-outline-secondary btn-sm', 'Book');
            disabledBook.type = 'button';
            disabledBook.disabled = true;
            disabledBook.setAttribute('aria-disabled', 'true');
            disabledBook.title = 'This tutor has not published a monthly plan yet';
            const profileLink = createEl('a', 'btn btn-outline-primary btn-sm tc-tutor-profile-btn', 'View');
            profileLink.href = buildAppUrl(`tutors/${encodeURIComponent(String(tutor.user_id))}`);
            actionsWrap.appendChild(disabledBook);
            actionsWrap.appendChild(profileLink);
            footer.appendChild(actionsWrap);
        }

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

        const hasLocationFilter = Boolean((areaSelect?.value || '') !== '' || (districtSelect?.value || '') !== '');

        const iconWrap = createEl('div', 'tc-empty-svg mx-auto mb-3');
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.innerHTML = `<svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
            <circle cx="40" cy="40" r="16" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" />
            <path d="M52 52L64 64" stroke="var(--tc-primary)" stroke-width="3" stroke-linecap="round" />
            <circle cx="40" cy="40" r="5" fill="var(--tc-accent-tint)" stroke="var(--tc-accent)" stroke-width="2" />
        </svg>`;
        body.appendChild(iconWrap);

        body.appendChild(
            createEl('h2', 'tc-state-title mb-2', hasLocationFilter ? 'No tutors in this area yet' : 'No tutors match your filters')
        );
        body.appendChild(
            createEl(
                'p',
                'text-muted small mb-4 mx-auto tc-state-desc',
                hasLocationFilter
                    ? 'No tutors in this area yet. Try a nearby area or online tutors.'
                    : 'Try removing a filter, widening your maximum monthly plan price, or searching another subject.'
            )
        );

        const actionsWrap = createEl('div', 'd-flex flex-wrap justify-content-center gap-2');
        if (hasLocationFilter) {
            const onlineBtn = createEl('button', 'btn btn-primary', 'Show online tutors');
            onlineBtn.type = 'button';
            onlineBtn.addEventListener('click', () => {
                if (districtSelect) districtSelect.value = '';
                if (areaSelect) {
                    areaSelect.innerHTML = '<option value="">Any area</option>';
                    areaSelect.disabled = true;
                    areaSelect.value = '';
                }
                selectedAreaLabel = '';
                if (venueSelect) venueSelect.value = '';
                if (modeSelect) modeSelect.value = 'online';
                loadTutors(1);
            });
            actionsWrap.appendChild(onlineBtn);
        }

        const clearBtn = createEl('button', hasLocationFilter ? 'btn btn-outline-secondary' : 'btn btn-primary', 'Clear filters');
        clearBtn.type = 'button';
        clearBtn.addEventListener('click', resetFilters);
        actionsWrap.appendChild(clearBtn);
        body.appendChild(actionsWrap);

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
                label: `Max: ${formatPrice(maxPriceVal)} / month`,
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

        const districtVal = districtSelect?.value || '';
        if (districtVal !== '') {
            const distLabel = districtSelect.options[districtSelect.selectedIndex]?.textContent?.trim() || 'District';
            chips.push({
                label: `District: ${distLabel}`,
                remove: () => {
                    if (districtSelect) districtSelect.value = '';
                    if (areaSelect) {
                        areaSelect.innerHTML = '<option value="">Any area</option>';
                        areaSelect.disabled = true;
                        areaSelect.value = '';
                    }
                    selectedAreaLabel = '';
                },
            });
        }

        const areaVal = areaSelect?.value || '';
        if (areaVal !== '') {
            const areaLabel = areaSelect.options[areaSelect.selectedIndex]?.textContent?.trim() || selectedAreaLabel || 'Area';
            chips.push({
                label: `Area: ${areaLabel}`,
                remove: () => {
                    if (areaSelect) areaSelect.value = '';
                    selectedAreaLabel = '';
                },
            });
        }

        const venueVal = venueSelect?.value || '';
        if (venueVal !== '') {
            chips.push({
                label: `Venue: ${VENUE_LABELS[venueVal] || venueVal}`,
                remove: () => {
                    if (venueSelect) venueSelect.value = '';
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
        params.set('max_monthly_price', (maxPriceInput?.value || '').trim());
        params.set('mode', modeSelect?.value || '');
        params.set('district', districtSelect?.value || '');
        params.set('area', areaSelect?.value || '');
        params.set('venue', venueSelect?.value || '');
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
        const maxPrice = (params.get('max_monthly_price') || '').trim();
        const mode = params.get('mode') || '';
        const district = params.get('district') || '';
        const area = params.get('area') || '';
        const venue = params.get('venue') || '';
        const sort = params.get('sort') || 'rating';

        if (q !== '') cleanParams.set('q', q);
        if (subject !== '') cleanParams.set('subject', subject);
        if (minRating !== '') cleanParams.set('min_rating', minRating);
        if (maxPrice !== '') cleanParams.set('max_monthly_price', maxPrice);
        if (mode !== '') cleanParams.set('mode', mode);
        if (district !== '') cleanParams.set('district', district);
        if (area !== '') cleanParams.set('area', area);
        if (venue !== '') cleanParams.set('venue', venue);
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
        if (districtSelect) districtSelect.value = '';
        if (areaSelect) {
            areaSelect.innerHTML = '<option value="">Any area</option>';
            areaSelect.disabled = true;
            areaSelect.value = '';
        }
        if (areaSearchInput) areaSearchInput.value = '';
        areaSearchResults?.classList.add('d-none');
        selectedAreaLabel = '';
        if (venueSelect) venueSelect.value = '';
        if (sortSelect) sortSelect.value = 'rating';
        if (sortSidebarSelect) sortSidebarSelect.value = 'rating';
        loadTutors(1);
    }

    async function loadAreasForDistrict(districtId, preselectAreaId = '') {
        if (!areaSelect) return;
        areaSelect.innerHTML = '<option value="">Any area</option>';
        areaSelect.disabled = true;
        if (!districtId) return;

        try {
            const resp = await fetch(buildAppUrl(`api/locations?parent_id=${encodeURIComponent(districtId)}`), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await resp.json();
            const list = Array.isArray(payload?.data?.locations) ? payload.data.locations : [];
            list.forEach((area) => {
                const opt = document.createElement('option');
                opt.value = String(area.id);
                opt.textContent = area.name;
                areaSelect.appendChild(opt);
            });
            areaSelect.disabled = list.length === 0;
            if (preselectAreaId) {
                areaSelect.value = String(preselectAreaId);
            }
        } catch (_) {
            // Keep disabled on network error
        }
    }

    districtSelect?.addEventListener('change', async () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        selectedAreaLabel = '';
        await loadAreasForDistrict(districtSelect.value, '');
        loadTutors(1);
    });

    areaSelect?.addEventListener('change', () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        selectedAreaLabel = areaSelect.options[areaSelect.selectedIndex]?.textContent?.trim() || '';
        loadTutors(1);
    });

    venueSelect?.addEventListener('change', () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        loadTutors(1);
    });

    // Quick area search box inside filter sidebar/offcanvas
    areaSearchInput?.addEventListener('input', () => {
        clearTimeout(areaSearchTimer);
        const q = areaSearchInput.value.trim();
        if (q.length < 2) {
            areaSearchResults?.classList.add('d-none');
            return;
        }
        areaSearchTimer = setTimeout(async () => {
            try {
                const resp = await fetch(buildAppUrl(`api/locations/search?q=${encodeURIComponent(q)}`), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const payload = await resp.json();
                const list = Array.isArray(payload?.data?.areas) ? payload.data.areas : [];
                if (!areaSearchResults) return;
                areaSearchResults.innerHTML = '';
                if (list.length === 0) {
                    areaSearchResults.appendChild(createEl('div', 'list-group-item small text-muted', `No areas matching "${q}"`));
                } else {
                    list.forEach((area) => {
                        const btn = createEl('button', 'list-group-item list-group-item-action small py-1 px-2', area.path || area.name);
                        btn.type = 'button';
                        btn.addEventListener('click', async () => {
                            if (districtSelect && area.parent_id) {
                                districtSelect.value = String(area.parent_id);
                                await loadAreasForDistrict(String(area.parent_id), String(area.id));
                            } else if (areaSelect) {
                                areaSelect.replaceChildren();
                                const defOpt = document.createElement('option');
                                defOpt.value = '';
                                defOpt.textContent = 'Any area';
                                const selOpt = document.createElement('option');
                                selOpt.value = String(area.id);
                                selOpt.textContent = String(area.name || '');
                                areaSelect.appendChild(defOpt);
                                areaSelect.appendChild(selOpt);
                                areaSelect.disabled = false;
                                areaSelect.value = String(area.id);
                            }
                            selectedAreaLabel = area.name || '';
                            if (areaSearchInput) areaSearchInput.value = '';
                            areaSearchResults.classList.add('d-none');
                            loadTutors(1);
                        });
                        areaSearchResults.appendChild(btn);
                    });
                }
                areaSearchResults.classList.remove('d-none');
            } catch (_) {
                areaSearchResults?.classList.add('d-none');
            }
        }, 220);
    });

    document.addEventListener('click', (event) => {
        if (!areaSearchResults || !areaSearchInput) return;
        if (!areaSearchResults.contains(event.target) && event.target !== areaSearchInput) {
            areaSearchResults.classList.add('d-none');
        }
    });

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
        if (aiCurrentFilters) {
            const next = Object.assign({}, aiCurrentFilters, { sort: sortSelect.value });
            runAiSearch(aiLastQuery, next);
            return;
        }
        loadTutors(1);
    });

    sortSidebarSelect?.addEventListener('change', () => {
        if (sortSelect) sortSelect.value = sortSidebarSelect.value;
        if (debounceTimer) clearTimeout(debounceTimer);
        if (aiCurrentFilters) {
            const next = Object.assign({}, aiCurrentFilters, { sort: sortSidebarSelect.value });
            runAiSearch(aiLastQuery, next);
            return;
        }
        loadTutors(1);
    });

    resetBtn?.addEventListener('click', resetFilters);

    // --- AI Smart Tutor Finder ("Describe what you need") ---
    const aiForm = document.getElementById('aiTutorSearchForm');
    const aiPrompt = document.getElementById('aiTutorPrompt');
    const aiCounter = document.getElementById('aiPromptCounter');
    const aiFindBtn = document.getElementById('aiFindTutorsBtn');
    const useNormalFiltersBtn = document.getElementById('useNormalFiltersBtn');
    const aiStatusBanner = document.getElementById('aiSearchStatusBanner');
    const aiInterpretedWrap = document.getElementById('aiInterpretedFiltersWrap');
    const aiInterpretedChips = document.getElementById('aiInterpretedChips');

    const WEEKDAY_NAMES = {
        1: 'Mon',
        2: 'Tue',
        3: 'Wed',
        4: 'Thu',
        5: 'Fri',
        6: 'Sat',
        7: 'Sun',
    };

    let aiLastQuery = '';
    let aiCurrentFilters = null;

    function updateAiCounter() {
        if (!aiPrompt || !aiCounter) return;
        const len = aiPrompt.value.length;
        aiCounter.textContent = `${len} / 500`;
    }

    function setAiBanner(message, tone, showRetry) {
        if (!aiStatusBanner) return;
        if (!message) {
            aiStatusBanner.classList.add('d-none');
            aiStatusBanner.replaceChildren();
            return;
        }
        aiStatusBanner.className = `alert tc-alert tc-alert-${tone || 'info'} mt-3 mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2`;
        aiStatusBanner.replaceChildren();
        aiStatusBanner.appendChild(createEl('span', '', message));
        if (showRetry) {
            const retryBtn = createEl('button', 'btn btn-outline-primary btn-sm tc-touch-btn', 'Try AI again');
            retryBtn.type = 'button';
            retryBtn.addEventListener('click', () => {
                runAiSearch(aiLastQuery, null);
            });
            aiStatusBanner.appendChild(retryBtn);
        }
        aiStatusBanner.classList.remove('d-none');
    }

    function clearAiUiState() {
        aiCurrentFilters = null;
        setAiBanner('', 'info');
        if (aiInterpretedWrap) aiInterpretedWrap.classList.add('d-none');
        if (aiInterpretedChips) aiInterpretedChips.replaceChildren();
    }

    function buildAiChip(labelText, onRemove) {
        const chip = createEl('span', 'tc-filter-chip tc-ai-filter-chip');
        chip.appendChild(createEl('span', '', labelText));
        const btn = createEl('button', 'tc-filter-chip-remove');
        btn.type = 'button';
        btn.setAttribute('aria-label', `Remove ${labelText}`);
        const icon = createEl('i', 'bi bi-x');
        icon.setAttribute('aria-hidden', 'true');
        btn.appendChild(icon);
        btn.addEventListener('click', onRemove);
        chip.appendChild(btn);
        return chip;
    }

    function syncSidebarWithAiFilters(filters) {
        if (!filters || typeof filters !== 'object') return;
        if (maxPriceInput) {
            maxPriceInput.value = filters.max_monthly_price ? String(filters.max_monthly_price) : '';
        }
        if (subjectSelect) {
            const sids = Array.isArray(filters.subject_ids) ? filters.subject_ids : [];
            subjectSelect.value = sids.length === 1 ? String(sids[0]) : '';
        }
        if (modeSelect) {
            modeSelect.value = filters.mode ? String(filters.mode) : '';
        }
        if (minRatingSelect) {
            minRatingSelect.value = filters.min_rating ? String(filters.min_rating) : '';
        }
        const sortVal = filters.sort || 'rating';
        if (sortSelect) sortSelect.value = sortVal;
        if (sortSidebarSelect) sortSidebarSelect.value = sortVal;
    }

    function buildRelaxedAiChip(labelText) {
        const chip = createEl('span', 'tc-filter-chip tc-ai-chip-relaxed');
        const txt = createEl('span', 'tc-ai-chip-strike', labelText);
        const tag = createEl('span', 'tc-ai-relaxed-tag', 'relaxed');
        chip.appendChild(txt);
        chip.appendChild(tag);
        return chip;
    }

    function renderAiInterpretedChips(interpretedFilters, activeFilters, relaxedKeys) {
        if (!aiInterpretedWrap || !aiInterpretedChips) return;
        aiInterpretedChips.replaceChildren();

        const base = activeFilters || interpretedFilters;
        if (!base || typeof base !== 'object') {
            aiInterpretedWrap.classList.add('d-none');
            return;
        }

        const relaxedSet = new Set(Array.isArray(relaxedKeys) ? relaxedKeys : []);
        const interp = interpretedFilters || base;
        const chips = [];

        if (Array.isArray(base.subjects)) {
            base.subjects.forEach((sub) => {
                if (!sub || !sub.id) return;
                chips.push(buildAiChip(`Subject: ${sub.name}`, () => {
                    const next = Object.assign({}, base);
                    next.subject_ids = (base.subject_ids || []).filter((id) => Number(id) !== Number(sub.id));
                    runAiSearch(aiLastQuery, next);
                }));
            });
        }

        if (base.max_monthly_price) {
            chips.push(buildAiChip(`Max ${formatPrice(base.max_monthly_price)}/mo`, () => {
                const next = Object.assign({}, base, { max_monthly_price: null });
                runAiSearch(aiLastQuery, next);
            }));
        }

        if (base.classes_per_month) {
            chips.push(buildAiChip(`${base.classes_per_month} classes/mo`, () => {
                const next = Object.assign({}, base, { classes_per_month: null });
                runAiSearch(aiLastQuery, next);
            }));
        }

        if (relaxedSet.has('weekdays') && Array.isArray(interp.weekdays) && interp.weekdays.length > 0) {
            const dayLabels = interp.weekdays.map((d) => WEEKDAY_NAMES[d] || '').filter(Boolean);
            if (dayLabels.length > 0) {
                chips.push(buildRelaxedAiChip(`Days: ${dayLabels.join(', ')}`));
            }
        } else if (Array.isArray(base.weekdays) && base.weekdays.length > 0) {
            const dayLabels = base.weekdays.map((d) => WEEKDAY_NAMES[d] || '').filter(Boolean);
            if (dayLabels.length > 0) {
                chips.push(buildAiChip(`Days: ${dayLabels.join(', ')}`, () => {
                    const next = Object.assign({}, base, { weekdays: [] });
                    runAiSearch(aiLastQuery, next);
                }));
            }
        }

        if (relaxedSet.has('time_of_day') && interp.time_of_day) {
            const label = interp.time_of_day.charAt(0).toUpperCase() + interp.time_of_day.slice(1);
            chips.push(buildRelaxedAiChip(`Time: ${label}`));
        } else if (base.time_of_day) {
            const label = base.time_of_day.charAt(0).toUpperCase() + base.time_of_day.slice(1);
            chips.push(buildAiChip(`Time: ${label}`, () => {
                const next = Object.assign({}, base, { time_of_day: null });
                runAiSearch(aiLastQuery, next);
            }));
        }

        if (base.mode) {
            chips.push(buildAiChip(`Mode: ${MODE_LABELS[base.mode] || base.mode}`, () => {
                const next = Object.assign({}, base, { mode: null });
                runAiSearch(aiLastQuery, next);
            }));
        }

        if (relaxedSet.has('min_rating') && interp.min_rating) {
            chips.push(buildRelaxedAiChip(`Min ${Number(interp.min_rating).toFixed(1)}★`));
        } else if (base.min_rating) {
            chips.push(buildAiChip(`Min ${Number(base.min_rating).toFixed(1)}★`, () => {
                const next = Object.assign({}, base, { min_rating: null });
                runAiSearch(aiLastQuery, next);
            }));
        }

        if (chips.length === 0) {
            aiInterpretedWrap.classList.add('d-none');
            return;
        }

        chips.forEach((chip) => aiInterpretedChips.appendChild(chip));
        aiInterpretedWrap.classList.remove('d-none');
    }

    function renderBudgetEmptyAndClosest(payload) {
        grid.replaceChildren();

        const emptyCol = createEl('div', 'col-12');
        const emptyCard = createEl('div', 'tc-card p-4 text-center');
        const title = createEl('h2', 'h5 mb-2', payload.empty_budget_message || 'No tutors match this budget.');
        const sub = createEl('p', 'text-muted small mb-3', 'No tutors with an active monthly plan fit this budget. Adjust your budget or explore the closest options below.');
        emptyCard.appendChild(title);
        emptyCard.appendChild(sub);

        const actions = createEl('div', 'd-flex flex-wrap justify-content-center gap-2');
        const cheapest = Number(payload.cheapest_available_price || 0);
        if (cheapest > 0 && aiCurrentFilters) {
            const raiseBtn = createEl('button', 'btn btn-primary btn-sm tc-touch-btn', `Raise budget to ${formatPrice(cheapest)}`);
            raiseBtn.type = 'button';
            raiseBtn.addEventListener('click', () => {
                const next = Object.assign({}, aiCurrentFilters, { max_monthly_price: cheapest });
                runAiSearch(aiLastQuery, next);
            });
            actions.appendChild(raiseBtn);
        }

        if (aiCurrentFilters) {
            const clearBtn = createEl('button', 'btn btn-outline-secondary btn-sm tc-touch-btn', 'Clear budget');
            clearBtn.type = 'button';
            clearBtn.addEventListener('click', () => {
                const next = Object.assign({}, aiCurrentFilters, { max_monthly_price: null });
                runAiSearch(aiLastQuery, next);
            });
            actions.appendChild(clearBtn);
        }

        emptyCard.appendChild(actions);
        emptyCol.appendChild(emptyCard);
        grid.appendChild(emptyCol);

        const closest = Array.isArray(payload.closest_options) ? payload.closest_options : [];
        if (closest.length > 0) {
            const headingCol = createEl('div', 'col-12 mt-2');
            headingCol.appendChild(createEl('h3', 'h6 fw-bold mb-0 text-muted', 'Closest options'));
            grid.appendChild(headingCol);
            closest.slice(0, 3).forEach((tutor) => grid.appendChild(renderTutorCard(tutor)));
        }
    }

    async function runAiSearch(rawQuery, filterOverrides) {
        const query = String(rawQuery || '').trim();
        if (!filterOverrides && !query) {
            setAiBanner('Please describe what kind of tutor you are looking for.', 'warning');
            if (aiPrompt) aiPrompt.focus();
            return;
        }

        aiLastQuery = query;
        renderLoading();

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const originalBtnHtml = aiFindBtn ? aiFindBtn.innerHTML : '';
        if (aiFindBtn) {
            aiFindBtn.disabled = true;
            aiFindBtn.setAttribute('aria-busy', 'true');
            const lbl = aiFindBtn.querySelector('.tc-btn-label');
            if (lbl) lbl.textContent = 'Finding...';
        }

        try {
            const response = await fetch(buildAppUrl('api/ai/tutor-search'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    query,
                    filters: filterOverrides || null,
                }),
            });

            const json = await response.json();
            if (!response.ok || !json.success) {
                setAiBanner(json.message || 'AI search is not available right now, showing keyword results.', 'warning', false);
                loadTutors(1);
                return;
            }

            const payload = json.data || {};
            aiCurrentFilters = payload.filters || null;

            if (payload.fallback && payload.fallback_message) {
                setAiBanner(payload.fallback_message, 'warning', Boolean(payload.can_retry_ai));
                renderAiInterpretedChips(null, null, []);
            } else {
                syncSidebarWithAiFilters(aiCurrentFilters);
                if (payload.relaxation_message) {
                    setAiBanner(payload.relaxation_message, 'info', false);
                } else {
                    setAiBanner('', 'info', false);
                }
                renderAiInterpretedChips(payload.interpreted_filters || aiCurrentFilters, aiCurrentFilters, payload.relaxed_keys || []);
            }

            const items = Array.isArray(payload.items) ? payload.items : [];
            const total = Number(payload.total || items.length || 0);
            if (countBadge) {
                countBadge.textContent = total === 1 ? '1 tutor found' : `${total} tutors found`;
            }

            grid.replaceChildren();
            if (items.length === 0 && payload.empty_budget_message) {
                renderBudgetEmptyAndClosest(payload);
            } else if (items.length === 0) {
                renderEmptyState();
            } else {
                items.forEach((tutor) => grid.appendChild(renderTutorCard(tutor)));
            }

            if (paginationNav) paginationNav.classList.add('d-none');
            if (activeFilterChipsEl) activeFilterChipsEl.classList.add('d-none');
        } catch (err) {
            setAiBanner('AI search is not available right now, showing keyword results.', 'warning', true);
            if (queryInput && query) {
                queryInput.value = query.slice(0, 100);
            }
            loadTutors(1);
        } finally {
            if (aiFindBtn) {
                aiFindBtn.disabled = false;
                aiFindBtn.removeAttribute('aria-busy');
                aiFindBtn.innerHTML = originalBtnHtml;
            }
        }
    }

    if (aiPrompt) {
        aiPrompt.addEventListener('input', updateAiCounter);
        updateAiCounter();
    }

    document.querySelectorAll('.tc-ai-example-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            if (!aiPrompt) return;
            aiPrompt.value = chip.dataset.aiExample || '';
            updateAiCounter();
            aiPrompt.focus();
        });
    });

    aiForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        runAiSearch(aiPrompt ? aiPrompt.value : '', null);
    });

    useNormalFiltersBtn?.addEventListener('click', () => {
        clearAiUiState();
        loadTutors(1);
        if (queryInput) queryInput.focus();
    });

    // Initial load on page render (hydrating initial ?district=&area=&page= or ?ai_q=)
    const urlParams = new URLSearchParams(window.location.search);
    const initialAiQ = (urlParams.get('ai_q') || '').trim();
    const initialPage = Math.max(1, parseInt(urlParams.get('page') || '1', 10) || 1);
    const initialDistrict = districtSelect?.value || urlParams.get('district') || '';
    const initialArea = areaSelect?.dataset?.initialArea || urlParams.get('area') || '';

    (async () => {
        if (initialDistrict) {
            await loadAreasForDistrict(initialDistrict, initialArea);
        } else if (initialArea && areaSelect) {
            const opt = document.createElement('option');
            opt.value = String(initialArea);
            opt.textContent = 'Selected area';
            areaSelect.appendChild(opt);
            areaSelect.disabled = false;
            areaSelect.value = String(initialArea);
        }

        if (initialAiQ && aiPrompt) {
            aiPrompt.value = initialAiQ.slice(0, 500);
            updateAiCounter();
            runAiSearch(aiPrompt.value, null);
        } else {
            loadTutors(initialPage);
        }
    })();
})();
