/**
 * Admin Locations Tree CRUD client interactions (/admin/locations).
 * Division > District > Area hierarchy with add, rename, and safe delete.
 */

(function () {
    'use strict';

    const treeContainer = document.getElementById('locTreeContainer');
    if (!treeContainer) return;

    const loadingEl = document.getElementById('locLoading');
    const emptyEl = document.getElementById('locEmptyState');
    const countDivEl = document.getElementById('locCountDivisions');
    const countDistEl = document.getElementById('locCountDistricts');
    const countAreaEl = document.getElementById('locCountAreas');
    const addDivisionBtn = document.getElementById('addDivisionBtn');
    const emptyAddDivisionBtn = document.getElementById('emptyAddDivisionBtn');

    // Add / Rename Modal
    const formModalEl = document.getElementById('locFormModal');
    const formModalLabel = document.getElementById('locFormModalLabel');
    const modalForm = document.getElementById('locModalForm');
    const modalError = document.getElementById('locModalError');
    const modalContext = document.getElementById('locModalContext');
    const nameInput = document.getElementById('locNameInput');
    const modalSubmitBtn = document.getElementById('locModalSubmitBtn');

    // Delete Modal
    const deleteModalEl = document.getElementById('locDeleteModal');
    const deleteNameEl = document.getElementById('locDeleteName');
    const deleteHintEl = document.getElementById('locDeleteHint');
    const deleteErrorEl = document.getElementById('locDeleteError');
    const confirmDeleteBtn = document.getElementById('locConfirmDeleteBtn');

    let modalState = { mode: 'add', level: 'division', parentId: null, editId: null };
    let deletingNode = null;
    let bsFormModal = null;
    let bsDeleteModal = null;

    function getFormModal() {
        if (!bsFormModal && formModalEl && window.bootstrap) {
            bsFormModal = new window.bootstrap.Modal(formModalEl);
        }
        return bsFormModal;
    }

    function getDeleteModal() {
        if (!bsDeleteModal && deleteModalEl && window.bootstrap) {
            bsDeleteModal = new window.bootstrap.Modal(deleteModalEl);
        }
        return bsDeleteModal;
    }

    async function loadTree() {
        loadingEl?.classList.remove('d-none');
        emptyEl?.classList.add('d-none');
        treeContainer.classList.add('d-none');

        try {
            const res = await window.apiFetch('/api/admin/locations', { method: 'GET' });
            renderTreePayload(res?.data || {});
        } catch (err) {
            loadingEl?.classList.add('d-none');
            emptyEl?.classList.remove('d-none');
        }
    }

    function renderTreePayload(data) {
        loadingEl?.classList.add('d-none');
        const tree = Array.isArray(data.tree) ? data.tree : [];
        const counts = data.counts || { divisions: 0, districts: 0, areas: 0 };

        if (countDivEl) countDivEl.textContent = String(counts.divisions ?? 0);
        if (countDistEl) countDistEl.textContent = String(counts.districts ?? 0);
        if (countAreaEl) countAreaEl.textContent = String(counts.areas ?? 0);

        if (tree.length === 0) {
            treeContainer.classList.add('d-none');
            emptyEl?.classList.remove('d-none');
            return;
        }

        emptyEl?.classList.add('d-none');
        treeContainer.innerHTML = '';

        tree.forEach((div) => {
            const divCard = document.createElement('div');
            divCard.className = 'tc-doc-row';

            // Division header
            const divHead = document.createElement('div');
            divHead.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

            const divTitleWrap = document.createElement('div');
            divTitleWrap.className = 'd-flex align-items-center gap-2';
            const divIcon = document.createElement('i');
            divIcon.className = 'bi bi-map text-primary';
            divIcon.setAttribute('aria-hidden', 'true');
            const divTitle = document.createElement('strong');
            divTitle.textContent = div.name;
            const divBadge = document.createElement('span');
            divBadge.className = 'tc-chip';
            const distCount = (div.districts || []).length;
            divBadge.textContent = `${distCount} district${distCount === 1 ? '' : 's'}`;
            divTitleWrap.appendChild(divIcon);
            divTitleWrap.appendChild(divTitle);
            divTitleWrap.appendChild(divBadge);

            const divActions = document.createElement('div');
            divActions.className = 'd-flex flex-wrap gap-1';
            divActions.appendChild(makeBtn('+ District', 'btn-outline-primary', () => openAddModal('district', div.id, `Under division "${div.name}"`)));
            divActions.appendChild(makeBtn('Rename', 'btn-outline-secondary', () => openRenameModal(div)));
            divActions.appendChild(makeBtn('Delete', 'btn-outline-danger', () => openDeleteModal(div)));

            divHead.appendChild(divTitleWrap);
            divHead.appendChild(divActions);
            divCard.appendChild(divHead);

            // Districts list
            const districts = Array.isArray(div.districts) ? div.districts : [];
            if (districts.length > 0) {
                const distWrap = document.createElement('div');
                distWrap.className = 'mt-3 ps-3 border-start vstack gap-2';

                districts.forEach((dist) => {
                    const distBox = document.createElement('div');
                    distBox.className = 'p-2 rounded bg-body-tertiary';

                    const distHead = document.createElement('div');
                    distHead.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

                    const distTitleWrap = document.createElement('div');
                    distTitleWrap.className = 'd-flex align-items-center gap-2 small';
                    const dIcon = document.createElement('i');
                    dIcon.className = 'bi bi-building text-secondary';
                    dIcon.setAttribute('aria-hidden', 'true');
                    const dName = document.createElement('span');
                    dName.className = 'fw-semibold';
                    dName.textContent = dist.name;
                    const areaCount = (dist.areas || []).length;
                    const dCount = document.createElement('span');
                    dCount.className = 'text-body-secondary';
                    dCount.textContent = `(${areaCount} area${areaCount === 1 ? '' : 's'})`;
                    distTitleWrap.appendChild(dIcon);
                    distTitleWrap.appendChild(dName);
                    distTitleWrap.appendChild(dCount);

                    const distActions = document.createElement('div');
                    distActions.className = 'd-flex flex-wrap gap-1';
                    distActions.appendChild(makeBtn('+ Area', 'btn-outline-primary', () => openAddModal('area', dist.id, `Under district "${dist.name}" (${div.name})`)));
                    distActions.appendChild(makeBtn('Rename', 'btn-outline-secondary', () => openRenameModal(dist)));
                    distActions.appendChild(makeBtn('Delete', 'btn-outline-danger', () => openDeleteModal(dist)));

                    distHead.appendChild(distTitleWrap);
                    distHead.appendChild(distActions);
                    distBox.appendChild(distHead);

                    // Areas pills/rows
                    const areas = Array.isArray(dist.areas) ? dist.areas : [];
                    if (areas.length > 0) {
                        const areaWrap = document.createElement('div');
                        areaWrap.className = 'mt-2 ps-3 border-start d-flex flex-column gap-1';

                        areas.forEach((area) => {
                            const areaRow = document.createElement('div');
                            areaRow.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2 py-1 small';

                            const aLeft = document.createElement('div');
                            aLeft.className = 'd-flex align-items-center gap-2';
                            const aIcon = document.createElement('i');
                            aIcon.className = 'bi bi-geo-alt text-primary';
                            aIcon.setAttribute('aria-hidden', 'true');
                            const aName = document.createElement('span');
                            aName.textContent = area.name;
                            aLeft.appendChild(aIcon);
                            aLeft.appendChild(aName);

                            const usedTotal = Number(area.tutor_count || 0) + Number(area.booking_count || 0);
                            if (usedTotal > 0) {
                                const usedBadge = document.createElement('span');
                                usedBadge.className = 'text-body-secondary';
                                usedBadge.textContent = `(${area.tutor_count || 0} tutors, ${area.booking_count || 0} bookings)`;
                                aLeft.appendChild(usedBadge);
                            }

                            const aRight = document.createElement('div');
                            aRight.className = 'd-flex gap-1';
                            aRight.appendChild(makeBtn('Rename', 'btn-outline-secondary', () => openRenameModal(area)));
                            aRight.appendChild(makeBtn('Delete', 'btn-outline-danger', () => openDeleteModal(area)));

                            areaRow.appendChild(aLeft);
                            areaRow.appendChild(aRight);
                            areaWrap.appendChild(areaRow);
                        });

                        distBox.appendChild(areaWrap);
                    }

                    distWrap.appendChild(distBox);
                });

                divCard.appendChild(distWrap);
            }

            treeContainer.appendChild(divCard);
        });

        treeContainer.classList.remove('d-none');
    }

    function makeBtn(label, cls, onClick) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = `btn btn-sm ${cls}`;
        b.textContent = label;
        b.addEventListener('click', onClick);
        return b;
    }

    function openAddModal(level, parentId, contextText) {
        modalState = { mode: 'add', level, parentId, editId: null };
        if (formModalLabel) formModalLabel.textContent = `Add ${level}`;
        if (modalContext) {
            modalContext.textContent = contextText || '';
            modalContext.classList.toggle('d-none', !contextText);
        }
        if (nameInput) nameInput.value = '';
        modalError?.classList.add('d-none');
        getFormModal()?.show();
        setTimeout(() => nameInput?.focus(), 180);
    }

    function openRenameModal(node) {
        modalState = { mode: 'rename', level: node.level, parentId: node.parent_id, editId: node.id };
        if (formModalLabel) formModalLabel.textContent = `Rename ${node.level}`;
        if (modalContext) modalContext.classList.add('d-none');
        if (nameInput) nameInput.value = node.name || '';
        modalError?.classList.add('d-none');
        getFormModal()?.show();
        setTimeout(() => nameInput?.focus(), 180);
    }

    function openDeleteModal(node) {
        deletingNode = node;
        if (deleteNameEl) deleteNameEl.textContent = `${node.name} (${node.level})`;
        deleteErrorEl?.classList.add('d-none');

        const kids = Number(node.child_count || 0);
        const tutors = Number(node.tutor_count || 0);
        const bookings = Number(node.booking_count || 0);
        const blocked = kids > 0 || tutors > 0 || bookings > 0;

        if (deleteHintEl) {
            if (kids > 0) {
                deleteHintEl.textContent = `Cannot delete while ${kids} child location(s) exist under it. Remove its children first.`;
            } else if (tutors > 0 || bookings > 0) {
                deleteHintEl.textContent = `Cannot delete while used by ${tutors} tutor(s) and ${bookings} booking(s).`;
            } else {
                deleteHintEl.textContent = 'This location has no children or active references and can be safely deleted.';
            }
        }
        confirmDeleteBtn?.classList.toggle('d-none', blocked);
        getDeleteModal()?.show();
    }

    addDivisionBtn?.addEventListener('click', () => openAddModal('division', null, 'Top-level Bangladesh division'));
    emptyAddDivisionBtn?.addEventListener('click', () => openAddModal('division', null, 'Top-level Bangladesh division'));

    modalForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!nameInput || !modalSubmitBtn) return;

        const name = nameInput.value.trim();
        if (name.length < 2 || name.length > 100) {
            if (modalError) {
                modalError.textContent = 'Location name must be between 2 and 100 characters.';
                modalError.classList.remove('d-none');
            }
            return;
        }
        modalError?.classList.add('d-none');

        const origHtml = modalSubmitBtn.innerHTML;
        modalSubmitBtn.disabled = true;
        modalSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        try {
            let res;
            if (modalState.mode === 'add') {
                res = await window.apiFetch('/api/admin/locations', {
                    method: 'POST',
                    body: JSON.stringify({
                        name,
                        level: modalState.level,
                        parent_id: modalState.parentId,
                    }),
                });
            } else {
                res = await window.apiFetch(`/api/admin/locations/${modalState.editId}/rename`, {
                    method: 'POST',
                    body: JSON.stringify({ name }),
                });
            }

            window.showToast(res.message || 'Location saved.', 'success');
            getFormModal()?.hide();
            renderTreePayload(res?.data || {});
        } catch (err) {
            if (modalError) {
                modalError.textContent = err?.message || 'Could not save location.';
                modalError.classList.remove('d-none');
            }
        } finally {
            modalSubmitBtn.disabled = false;
            modalSubmitBtn.innerHTML = origHtml;
        }
    });

    confirmDeleteBtn?.addEventListener('click', async () => {
        if (!deletingNode) return;
        const origHtml = confirmDeleteBtn.innerHTML;
        confirmDeleteBtn.disabled = true;
        confirmDeleteBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Deleting...';
        deleteErrorEl?.classList.add('d-none');

        try {
            const res = await window.apiFetch(`/api/admin/locations/${deletingNode.id}/delete`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            window.showToast(res.message || 'Location deleted.', 'success');
            getDeleteModal()?.hide();
            renderTreePayload(res?.data || {});
        } catch (err) {
            if (deleteErrorEl) {
                deleteErrorEl.textContent = err?.message || 'Could not delete location.';
                deleteErrorEl.classList.remove('d-none');
            }
        } finally {
            confirmDeleteBtn.disabled = false;
            confirmDeleteBtn.innerHTML = origHtml;
        }
    });

    loadTree();
})();
