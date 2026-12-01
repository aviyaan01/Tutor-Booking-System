/**
 * Tutor Teaching Areas & Venues Picker (used on /tutor/profile and /tutor/verification).
 * - Cascading Division -> District -> Area selects via GET /api/locations?parent_id=
 * - Quick area search via GET /api/locations/search?q=
 * - Removable area chips with "X of 5" counter
 * - Venue type chip checkboxes
 * - Saves via POST /api/tutor/locations
 */

(function () {
    'use strict';

    const root = document.getElementById('tutorLocationsPickerRoot');
    if (!root) return;

    const maxAreas = Math.max(1, Number(root.dataset.maxAreas || 5));
    const watchMode = root.dataset.watchMode === '1';

    const onlineNotice = document.getElementById('tutorLocationsOnlineNotice');
    const formWrap = document.getElementById('tutorLocationsFormWrap');
    const modeSelect = document.getElementById('tutorMode');

    const chipsContainer = document.getElementById('selectedAreasChips');
    const emptyEl = document.getElementById('selectedAreasEmpty');
    const counterEl = document.getElementById('tutorAreasCounter');

    const searchInput = document.getElementById('locQuickSearchInput');
    const searchResults = document.getElementById('locQuickSearchResults');

    const divSelect = document.getElementById('locDivisionSelect');
    const distSelect = document.getElementById('locDistrictSelect');
    const areaSelect = document.getElementById('locAreaSelect');
    const addAreaBtn = document.getElementById('locAddAreaBtn');

    const errorEl = document.getElementById('tutorLocationsError');
    const saveBtn = document.getElementById('saveTutorLocationsBtn');

    let selectedAreas = [];
    try {
        const parsed = JSON.parse(root.dataset.initialAreas || '[]');
        if (Array.isArray(parsed)) {
            selectedAreas = parsed.filter((a) => a && Number(a.id) > 0);
        }
    } catch (_) {
        selectedAreas = [];
    }

    let searchTimer = null;
    let divisionsLoaded = false;

    function showError(msg) {
        if (!errorEl) return;
        errorEl.textContent = msg;
        errorEl.classList.remove('d-none');
    }

    function clearError() {
        if (!errorEl) return;
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }

    function syncModeVisibility() {
        const mode = watchMode && modeSelect ? modeSelect.value : (root.dataset.mode || 'online');
        const isOnline = mode === 'online';
        onlineNotice?.classList.toggle('d-none', !isOnline);
        formWrap?.classList.toggle('d-none', isOnline);
        if (!isOnline && !divisionsLoaded) {
            loadDivisions();
        }
    }

    function renderChips() {
        if (counterEl) {
            counterEl.textContent = `${selectedAreas.length} of ${maxAreas}`;
        }
        emptyEl?.classList.toggle('d-none', selectedAreas.length > 0);
        if (!chipsContainer) return;
        chipsContainer.innerHTML = '';

        selectedAreas.forEach((area) => {
            const chip = document.createElement('span');
            chip.className = 'tc-chip tc-chip-teal d-inline-flex align-items-center gap-2';

            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'location_ids[]';
            hiddenInput.value = String(area.id);
            chip.appendChild(hiddenInput);

            const label = document.createElement('span');
            label.textContent = area.path || area.name;

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn-close btn-close-sm';
            rm.style.fontSize = '0.6rem';
            rm.setAttribute('aria-label', `Remove ${area.name}`);
            rm.addEventListener('click', () => {
                selectedAreas = selectedAreas.filter((a) => Number(a.id) !== Number(area.id));
                clearError();
                renderChips();
            });

            chip.appendChild(label);
            chip.appendChild(rm);
            chipsContainer.appendChild(chip);
        });

        document.dispatchEvent(new CustomEvent('tc:tutor-locations-changed', {
            detail: { count: selectedAreas.length },
        }));
    }

    function addArea(area) {
        clearError();
        if (!area || !Number(area.id)) return;
        if (selectedAreas.some((a) => Number(a.id) === Number(area.id))) {
            window.showToast(`${area.name} is already selected.`, 'info');
            return;
        }
        if (selectedAreas.length >= maxAreas) {
            showError(`You can select at most ${maxAreas} teaching areas.`);
            return;
        }
        selectedAreas.push({
            id: Number(area.id),
            name: String(area.name || ''),
            path: String(area.path || area.name || ''),
        });
        renderChips();
    }

    async function loadDivisions() {
        if (!divSelect) return;
        divisionsLoaded = true;
        try {
            const res = await window.apiFetch('/api/locations', { method: 'GET' });
            const list = Array.isArray(res?.data?.locations) ? res.data.locations : [];
            divSelect.innerHTML = '<option value="">Select division...</option>';
            list.forEach((d) => {
                const opt = document.createElement('option');
                opt.value = String(d.id);
                opt.textContent = d.name;
                divSelect.appendChild(opt);
            });
        } catch (_) {
            divisionsLoaded = false;
        }
    }

    divSelect?.addEventListener('change', async () => {
        const divId = divSelect.value;
        if (distSelect) {
            distSelect.innerHTML = '<option value="">Select district...</option>';
            distSelect.disabled = true;
        }
        if (areaSelect) {
            areaSelect.innerHTML = '<option value="">Select area...</option>';
            areaSelect.disabled = true;
        }
        if (addAreaBtn) addAreaBtn.disabled = true;
        if (!divId) return;

        try {
            const res = await window.apiFetch(`/api/locations?parent_id=${encodeURIComponent(divId)}`, { method: 'GET' });
            const list = Array.isArray(res?.data?.locations) ? res.data.locations : [];
            list.forEach((dist) => {
                const opt = document.createElement('option');
                opt.value = String(dist.id);
                opt.textContent = dist.name;
                distSelect?.appendChild(opt);
            });
            if (distSelect) distSelect.disabled = list.length === 0;
        } catch (_) {
            // toast shown by apiFetch
        }
    });

    distSelect?.addEventListener('change', async () => {
        const distId = distSelect.value;
        if (areaSelect) {
            areaSelect.innerHTML = '<option value="">Select area...</option>';
            areaSelect.disabled = true;
        }
        if (addAreaBtn) addAreaBtn.disabled = true;
        if (!distId) return;

        try {
            const res = await window.apiFetch(`/api/locations?parent_id=${encodeURIComponent(distId)}`, { method: 'GET' });
            const list = Array.isArray(res?.data?.locations) ? res.data.locations : [];
            const divText = divSelect?.options[divSelect.selectedIndex]?.text || '';
            const distText = distSelect?.options[distSelect.selectedIndex]?.text || '';
            list.forEach((area) => {
                const opt = document.createElement('option');
                opt.value = String(area.id);
                opt.textContent = area.name;
                const parts = [divText, distText, area.name].filter((p, i, arr) => p && (i === 0 || arr[i - 1] !== p));
                opt.dataset.path = parts.join(' > ');
                areaSelect?.appendChild(opt);
            });
            if (areaSelect) areaSelect.disabled = list.length === 0;
        } catch (_) {
            // toast shown
        }
    });

    areaSelect?.addEventListener('change', () => {
        if (addAreaBtn) addAreaBtn.disabled = !areaSelect.value;
    });

    addAreaBtn?.addEventListener('click', () => {
        if (!areaSelect || !areaSelect.value) return;
        const opt = areaSelect.options[areaSelect.selectedIndex];
        addArea({
            id: Number(areaSelect.value),
            name: opt?.text || '',
            path: opt?.dataset?.path || opt?.text || '',
        });
        areaSelect.value = '';
        if (addAreaBtn) addAreaBtn.disabled = true;
    });

    // Quick Search
    searchInput?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const q = searchInput.value.trim();
        if (q.length < 2) {
            searchResults?.classList.add('d-none');
            return;
        }
        searchTimer = setTimeout(async () => {
            try {
                const res = await window.apiFetch('/api/locations/search?q=' + encodeURIComponent(q), { method: 'GET' });
                const list = Array.isArray(res?.data?.areas) ? res.data.areas : [];
                if (!searchResults) return;
                searchResults.innerHTML = '';
                if (list.length === 0) {
                    const emptyItem = document.createElement('div');
                    emptyItem.className = 'list-group-item small text-body-secondary';
                    emptyItem.textContent = `No areas matching "${q}"`;
                    searchResults.appendChild(emptyItem);
                } else {
                    list.forEach((area) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action small d-flex justify-content-between align-items-center';
                        const left = document.createElement('span');
                        left.textContent = area.path || area.name;
                        const plus = document.createElement('span');
                        plus.className = 'text-primary fw-semibold';
                        plus.textContent = '+ Add';
                        btn.appendChild(left);
                        btn.appendChild(plus);
                        btn.addEventListener('click', () => {
                            addArea(area);
                            if (searchInput) searchInput.value = '';
                            searchResults.classList.add('d-none');
                        });
                        searchResults.appendChild(btn);
                    });
                }
                searchResults.classList.remove('d-none');
            } catch (_) {
                searchResults?.classList.add('d-none');
            }
        }, 220);
    });

    document.addEventListener('click', (event) => {
        if (!searchResults || !searchInput) return;
        if (!searchResults.contains(event.target) && event.target !== searchInput) {
            searchResults.classList.add('d-none');
        }
    });

    // Save button
    saveBtn?.addEventListener('click', async () => {
        clearError();
        const venues = Array.from(root.querySelectorAll('.js-tutor-venue-cb:checked')).map((el) => el.value);
        const locationIds = selectedAreas.map((a) => Number(a.id));

        if (venues.length === 0) {
            showError('Please select at least 1 teaching venue.');
            return;
        }
        if (locationIds.length === 0) {
            showError('Please select at least 1 teaching area.');
            return;
        }

        const origHtml = saveBtn.innerHTML;
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        try {
            const res = await window.apiFetch('/api/tutor/locations', {
                method: 'POST',
                body: JSON.stringify({
                    location_ids: locationIds,
                    venues,
                }),
            });
            window.showToast(res.message || 'Teaching areas and venues saved.', 'success');
            if (Array.isArray(res?.data?.areas)) {
                selectedAreas = res.data.areas;
                renderChips();
            }
            // Update Step 5 chip on /tutor/verification if present
            const step5Chip = document.getElementById('stepAreasStatusChip');
            if (step5Chip) {
                step5Chip.className = 'tc-badge tc-badge-confirmed';
                step5Chip.innerHTML = '<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Done';
            }
        } catch (err) {
            showError(err?.message || 'Could not save teaching areas.');
        } finally {
            saveBtn.disabled = false;
            saveBtn.innerHTML = origHtml;
        }
    });

    if (watchMode && modeSelect) {
        modeSelect.addEventListener('change', syncModeVisibility);
    }

    renderChips();
    syncModeVisibility();
})();
