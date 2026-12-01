/**
 * Admin Institutions CRUD client interactions (/admin/institutions).
 * Fetch with spinners, in-place updates, toasts, domain validation, and disable fallback.
 */

(function () {
    'use strict';

    const addForm = document.getElementById('addInstitutionForm');
    if (!addForm) return;

    const newName = document.getElementById('newInstName');
    const newType = document.getElementById('newInstType');
    const newDomain = document.getElementById('newInstDomain');
    const addError = document.getElementById('addInstError');
    const addBtn = document.getElementById('addInstBtn');

    const searchInput = document.getElementById('instSearchInput');
    const countBadge = document.getElementById('instCountBadge');
    const loadingEl = document.getElementById('instLoading');
    const emptyEl = document.getElementById('instEmptyState');
    const emptyTitle = document.getElementById('instEmptyTitle');
    const emptyDesc = document.getElementById('instEmptyDesc');
    const tableWrap = document.getElementById('instTableWrap');
    const tbody = document.getElementById('instTbody');

    // Edit Modal
    const editModalEl = document.getElementById('editInstModal');
    const editForm = document.getElementById('editInstForm');
    const editError = document.getElementById('editInstError');
    const editName = document.getElementById('editInstName');
    const editType = document.getElementById('editInstType');
    const editDomainsChips = document.getElementById('editInstDomainsChips');
    const editDomainAddInput = document.getElementById('editInstDomainAdd');
    const editDomainAddBtn = document.getElementById('editInstDomainAddBtn');
    const saveEditBtn = document.getElementById('saveEditInstBtn');

    // Delete Modal
    const deleteModalEl = document.getElementById('deleteInstModal');
    const deleteName = document.getElementById('deleteInstName');
    const deleteUsageNote = document.getElementById('deleteInstUsageNote');
    const deleteError = document.getElementById('deleteInstError');
    const disableInsteadBtn = document.getElementById('disableInsteadInstBtn');
    const confirmDeleteBtn = document.getElementById('confirmDeleteInstBtn');

    const DOMAIN_RE = /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/i;

    let items = [];
    let currentQuery = '';
    let searchTimer = null;
    let editingId = null;
    let editDomains = [];
    let deletingItem = null;
    let bsEditModal = null;
    let bsDeleteModal = null;

    function getEditModal() {
        if (!bsEditModal && editModalEl && window.bootstrap) {
            bsEditModal = new window.bootstrap.Modal(editModalEl);
        }
        return bsEditModal;
    }

    function getDeleteModal() {
        if (!bsDeleteModal && deleteModalEl && window.bootstrap) {
            bsDeleteModal = new window.bootstrap.Modal(deleteModalEl);
        }
        return bsDeleteModal;
    }

    function parseDomains(raw) {
        const parts = Array.isArray(raw) ? raw : String(raw || '').split(/[\s,]+/);
        const list = [];
        for (const p of parts) {
            const clean = String(p || '').trim().replace(/^@+/, '').toLowerCase();
            if (!clean) continue;
            if (!list.includes(clean)) list.push(clean);
        }
        return list;
    }

    function validateClient(name, domainsList) {
        if (name.length < 2 || name.length > 150) {
            return 'Institution name must be between 2 and 150 characters.';
        }
        for (const clean of domainsList) {
            if (!DOMAIN_RE.test(clean)) {
                return `Invalid domain "${clean}". Use a valid domain like cou.ac.bd or student.cou.ac.bd.`;
            }
        }
        return null;
    }

    function renderEditDomainChips() {
        if (!editDomainsChips) return;
        editDomainsChips.innerHTML = '';
        if (editDomains.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'small text-body-secondary';
            empty.textContent = 'No domains registered yet.';
            editDomainsChips.appendChild(empty);
            return;
        }
        editDomains.forEach((dom) => {
            const chip = document.createElement('span');
            chip.className = 'tc-chip tc-chip-teal d-inline-flex align-items-center gap-1';
            const code = document.createElement('code');
            code.textContent = dom;
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'tc-chip-remove-btn';
            rm.setAttribute('aria-label', `Remove ${dom}`);
            rm.innerHTML = '<i class="bi bi-x" aria-hidden="true"></i>';
            rm.addEventListener('click', () => {
                editDomains = editDomains.filter((d) => d !== dom);
                renderEditDomainChips();
            });
            chip.appendChild(code);
            chip.appendChild(rm);
            editDomainsChips.appendChild(chip);
        });
    }

    function addEditDomainFromInput() {
        if (!editDomainAddInput) return;
        const incoming = parseDomains(editDomainAddInput.value);
        if (incoming.length === 0) return;
        for (const dom of incoming) {
            if (!DOMAIN_RE.test(dom)) {
                if (editError) {
                    editError.textContent = `Invalid domain "${dom}". Use a valid domain like student.cou.ac.bd.`;
                    editError.classList.remove('d-none');
                }
                return;
            }
            if (!editDomains.includes(dom)) {
                editDomains.push(dom);
            }
        }
        editError?.classList.add('d-none');
        editDomainAddInput.value = '';
        renderEditDomainChips();
    }

    editDomainAddBtn?.addEventListener('click', addEditDomainFromInput);
    editDomainAddInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            addEditDomainFromInput();
        }
    });

    async function loadInstitutions() {
        loadingEl?.classList.remove('d-none');
        emptyEl?.classList.add('d-none');
        tableWrap?.classList.add('d-none');

        const url = currentQuery
            ? '/api/admin/institutions?q=' + encodeURIComponent(currentQuery)
            : '/api/admin/institutions';

        try {
            const res = await window.apiFetch(url, { method: 'GET' });
            items = Array.isArray(res?.data?.institutions) ? res.data.institutions : [];
            renderList();
        } catch (err) {
            loadingEl?.classList.add('d-none');
            if (emptyTitle) emptyTitle.textContent = 'Could not load institutions';
            if (emptyDesc) emptyDesc.textContent = err?.message || 'Please try again.';
            emptyEl?.classList.remove('d-none');
        }
    }

    function renderList() {
        loadingEl?.classList.add('d-none');
        if (countBadge) countBadge.textContent = String(items.length);

        if (items.length === 0) {
            tableWrap?.classList.add('d-none');
            if (emptyTitle) emptyTitle.textContent = currentQuery ? 'No matching institutions' : 'No institutions yet';
            if (emptyDesc) emptyDesc.textContent = currentQuery
                ? `No institutions matched "${currentQuery}".`
                : 'Add your first school, college, or university using the form above.';
            emptyEl?.classList.remove('d-none');
            return;
        }

        emptyEl?.classList.add('d-none');
        if (!tbody) return;
        tbody.innerHTML = '';

        items.forEach((inst) => {
            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            tdName.className = 'fw-semibold';
            tdName.textContent = inst.name || '';

            const tdType = document.createElement('td');
            const typeChip = document.createElement('span');
            typeChip.className = 'tc-chip';
            const typeStr = String(inst.type || 'other');
            typeChip.textContent = typeStr.charAt(0).toUpperCase() + typeStr.slice(1);
            tdType.appendChild(typeChip);

            const tdDomain = document.createElement('td');
            const domList = Array.isArray(inst.domains) && inst.domains.length > 0
                ? inst.domains
                : (inst.email_domain ? [inst.email_domain] : []);
            if (domList.length > 0) {
                const wrap = document.createElement('div');
                wrap.className = 'd-flex flex-wrap gap-1';
                domList.forEach((d) => {
                    const code = document.createElement('code');
                    code.className = 'tc-chip';
                    code.textContent = d;
                    wrap.appendChild(code);
                });
                tdDomain.appendChild(wrap);
            } else {
                tdDomain.className = 'text-body-secondary';
                tdDomain.textContent = '—';
            }

            const tdTutors = document.createElement('td');
            tdTutors.textContent = String(inst.tutor_count ?? 0);

            const tdStatus = document.createElement('td');
            const statusChip = document.createElement('span');
            statusChip.className = inst.is_active ? 'tc-badge tc-badge-confirmed' : 'tc-badge tc-badge-cancelled';
            statusChip.textContent = inst.is_active ? 'Active' : 'Disabled';
            tdStatus.appendChild(statusChip);

            const tdActions = document.createElement('td');
            tdActions.className = 'text-end text-nowrap';
            const btnGroup = document.createElement('div');
            btnGroup.className = 'd-inline-flex gap-1';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn btn-sm btn-outline-primary';
            editBtn.textContent = 'Edit';
            editBtn.addEventListener('click', () => openEditModal(inst));

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'btn btn-sm btn-outline-secondary';
            toggleBtn.textContent = inst.is_active ? 'Disable' : 'Enable';
            toggleBtn.addEventListener('click', () => toggleInstitution(inst, toggleBtn));

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-outline-danger';
            delBtn.textContent = 'Delete';
            delBtn.addEventListener('click', () => openDeleteModal(inst));

            btnGroup.appendChild(editBtn);
            btnGroup.appendChild(toggleBtn);
            btnGroup.appendChild(delBtn);
            tdActions.appendChild(btnGroup);

            tr.appendChild(tdName);
            tr.appendChild(tdType);
            tr.appendChild(tdDomain);
            tr.appendChild(tdTutors);
            tr.appendChild(tdStatus);
            tr.appendChild(tdActions);
            tbody.appendChild(tr);
        });

        tableWrap?.classList.remove('d-none');
    }

    // Add Institution
    addForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!newName || !newType || !addBtn) return;

        const name = newName.value.trim();
        const type = newType.value;
        const domainsList = parseDomains(newDomain ? newDomain.value : '');

        const errMsg = validateClient(name, domainsList);
        if (errMsg) {
            if (addError) {
                addError.textContent = errMsg;
                addError.classList.remove('d-none');
            }
            return;
        }
        addError?.classList.add('d-none');

        const origHtml = addBtn.innerHTML;
        addBtn.disabled = true;
        addBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Adding...';

        try {
            const res = await window.apiFetch('/api/admin/institutions', {
                method: 'POST',
                body: JSON.stringify({ name, type, domains: domainsList }),
            });
            window.showToast(res.message || 'Institution added.', 'success');
            newName.value = '';
            if (newDomain) newDomain.value = '';
            loadInstitutions();
        } catch (err) {
            if (addError) {
                addError.textContent = err?.message || 'Could not add institution.';
                addError.classList.remove('d-none');
            }
        } finally {
            addBtn.disabled = false;
            addBtn.innerHTML = origHtml;
        }
    });

    // Edit Institution
    function openEditModal(inst) {
        editingId = inst.id;
        editError?.classList.add('d-none');
        if (editName) editName.value = inst.name || '';
        if (editType) editType.value = inst.type || 'university';
        editDomains = Array.isArray(inst.domains) ? [...inst.domains] : (inst.email_domain ? [inst.email_domain] : []);
        if (editDomainAddInput) editDomainAddInput.value = '';
        renderEditDomainChips();
        getEditModal()?.show();
    }

    editForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!editingId || !editName || !editType || !saveEditBtn) return;

        // Commit any un-added text in the domain input box first
        if (editDomainAddInput && editDomainAddInput.value.trim() !== '') {
            addEditDomainFromInput();
            if (editError && !editError.classList.contains('d-none')) return;
        }

        const name = editName.value.trim();
        const type = editType.value;

        const errMsg = validateClient(name, editDomains);
        if (errMsg) {
            if (editError) {
                editError.textContent = errMsg;
                editError.classList.remove('d-none');
            }
            return;
        }
        editError?.classList.add('d-none');

        const origHtml = saveEditBtn.innerHTML;
        saveEditBtn.disabled = true;
        saveEditBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        try {
            const res = await window.apiFetch(`/api/admin/institutions/${editingId}/update`, {
                method: 'POST',
                body: JSON.stringify({ name, type, domains: editDomains }),
            });
            window.showToast(res.message || 'Institution updated.', 'success');
            getEditModal()?.hide();
            loadInstitutions();
        } catch (err) {
            if (editError) {
                editError.textContent = err?.message || 'Could not update institution.';
                editError.classList.remove('d-none');
            }
        } finally {
            saveEditBtn.disabled = false;
            saveEditBtn.innerHTML = origHtml;
        }
    });

    // Toggle Enable/Disable
    async function toggleInstitution(inst, btn) {
        const origText = btn.textContent;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const res = await window.apiFetch(`/api/admin/institutions/${inst.id}/toggle`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            inst.is_active = !!res?.data?.is_active;
            window.showToast(res.message || 'Status updated.', 'success');
            renderList();
        } catch (_) {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }

    // Delete Modal (offers Disable when used by tutors)
    function openDeleteModal(inst) {
        deletingItem = inst;
        if (deleteName) deleteName.textContent = inst.name || 'this institution';
        deleteError?.classList.add('d-none');

        const inUse = Number(inst.tutor_count || 0) > 0;
        if (deleteUsageNote) {
            deleteUsageNote.textContent = inUse
                ? `This institution is currently used by ${inst.tutor_count} tutor(s) and cannot be deleted. You can disable it instead.`
                : 'This institution has no assigned tutors and can be safely deleted.';
        }
        disableInsteadBtn?.classList.toggle('d-none', !inUse || !inst.is_active);
        confirmDeleteBtn?.classList.toggle('d-none', inUse);
        getDeleteModal()?.show();
    }

    disableInsteadBtn?.addEventListener('click', async () => {
        if (!deletingItem) return;
        const origHtml = disableInsteadBtn.innerHTML;
        disableInsteadBtn.disabled = true;
        disableInsteadBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Disabling...';
        try {
            const res = await window.apiFetch(`/api/admin/institutions/${deletingItem.id}/toggle`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            window.showToast(res.message || 'Institution disabled.', 'success');
            getDeleteModal()?.hide();
            loadInstitutions();
        } catch (_) {
            // toast shown
        } finally {
            disableInsteadBtn.disabled = false;
            disableInsteadBtn.innerHTML = origHtml;
        }
    });

    confirmDeleteBtn?.addEventListener('click', async () => {
        if (!deletingItem) return;
        const origHtml = confirmDeleteBtn.innerHTML;
        confirmDeleteBtn.disabled = true;
        confirmDeleteBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Deleting...';
        deleteError?.classList.add('d-none');
        try {
            const res = await window.apiFetch(`/api/admin/institutions/${deletingItem.id}/delete`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            window.showToast(res.message || 'Institution deleted.', 'success');
            getDeleteModal()?.hide();
            loadInstitutions();
        } catch (err) {
            if (deleteError) {
                deleteError.textContent = err?.message || 'Could not delete institution.';
                deleteError.classList.remove('d-none');
            }
            if (err?.payload?.data?.can_disable && deletingItem.is_active) {
                disableInsteadBtn?.classList.remove('d-none');
            }
        } finally {
            confirmDeleteBtn.disabled = false;
            confirmDeleteBtn.innerHTML = origHtml;
        }
    });

    searchInput?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            currentQuery = searchInput.value.trim();
            loadInstitutions();
        }, 250);
    });

    loadInstitutions();
})();
