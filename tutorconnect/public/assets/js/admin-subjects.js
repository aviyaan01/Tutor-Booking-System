/**
 * Admin Subjects Management: inline add form, desktop table + mobile stacked cards,
 * enable/disable toggle switches, tooltip icon buttons for Rename & Delete with confirm modal.
 * Keeps all Fetch endpoints under /api/admin/subjects intact.
 */

(function () {
    'use strict';

    const addForm = document.getElementById('addSubjectForm');
    const newNameInput = document.getElementById('newSubjectName');
    const addErrorEl = document.getElementById('addSubjectError');
    const addBtn = document.getElementById('addSubjectBtn');
    const countBadge = document.getElementById('adminSubjectsCountBadge');
    const contentEl = document.getElementById('adminSubjectsContent');
    const requestsContentEl = document.getElementById('adminSubjectRequestsContent');
    const requestsTabBadge = document.getElementById('adminSubjectRequestsTabBadge');
    const sidebarSubjectsBadge = document.getElementById('sidebarPendingSubjectsBadge');

    const renameModalEl = document.getElementById('renameSubjectModal');
    const renameInput = document.getElementById('renameSubjectInput');
    const renameErrorEl = document.getElementById('renameSubjectError');
    const confirmRenameBtn = document.getElementById('confirmRenameSubjectBtn');

    const renameApproveModalEl = document.getElementById('renameApproveSubjectModal');
    const renameApproveInput = document.getElementById('renameApproveInput');
    const renameApproveErrorEl = document.getElementById('renameApproveError');
    const confirmRenameApproveBtn = document.getElementById('confirmRenameApproveBtn');

    const deleteModalEl = document.getElementById('deleteSubjectModal');
    const deleteNameEl = document.getElementById('deleteSubjectName');
    const confirmDeleteBtn = document.getElementById('confirmDeleteSubjectBtn');

    if (!contentEl) return;

    let subjectsList = [];
    let requestsList = [];
    let renameTargetId = null;
    let renameApproveTargetId = null;
    let deleteTargetId = null;
    let isAdding = false;
    let isRenaming = false;
    let isRenameApproving = false;
    let isDeleting = false;

    function getBaseUrl() {
        const meta = document.querySelector('meta[name="base-url"]');
        return (meta?.getAttribute('content') || '').replace(/\/+$/, '');
    }

    function buildUrl(path) {
        const clean = String(path).replace(/^\/+/, '');
        const base = getBaseUrl();
        return base ? `${base}/${clean}` : `/${clean}`;
    }

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function notify(message, type = 'success') {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
        }
    }

    function initTooltips(root) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
        (root || contentEl).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }

    function getModal(el) {
        if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(el);
        }
        return null;
    }

    function setBtnLoading(btn, loading, loadingLabel, defaultLabel) {
        if (!btn) return;
        btn.disabled = loading;
        if (loading) {
            const sp = createEl('span', 'spinner-border spinner-border-sm me-1');
            sp.setAttribute('role', 'status');
            sp.setAttribute('aria-hidden', 'true');
            btn.replaceChildren(sp, document.createTextNode(loadingLabel));
        } else {
            btn.textContent = defaultLabel;
        }
    }

    function renderLoading() {
        const wrap = createEl('div');
        wrap.setAttribute('aria-hidden', 'true');

        const desktop = createEl('div', 'd-none d-md-block table-responsive');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 5; i++) {
            const tr = createEl('tr');
            ['w-75', 'w-50', 'w-50', 'w-25'].forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `tc-skeleton tc-skeleton-line tc-skeleton-sm ${w}`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }
        table.appendChild(tbody);
        desktop.appendChild(table);
        wrap.appendChild(desktop);

        const mobile = createEl('div', 'd-md-none vstack gap-3');
        for (let i = 0; i < 3; i++) {
            const card = createEl('div', 'tc-admin-mobile-card');
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line w-50 mb-2'));
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            mobile.appendChild(card);
        }
        wrap.appendChild(mobile);

        contentEl.replaceChildren(wrap);
    }

    function renderEmptyState() {
        const box = createEl('div', 'tc-review-empty text-center py-5 px-3');
        const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
        const icon = createEl('i', 'bi bi-book');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);
        box.appendChild(iconWrap);
        box.appendChild(createEl('h3', 'tc-state-title h5 mb-1', 'No subjects yet'));
        box.appendChild(createEl('p', 'small text-muted mb-0', 'Add your first subject using the form above so tutors can list it.'));
        contentEl.replaceChildren(box);
    }

    function renderErrorState(message) {
        const alert = createEl(
            'div',
            'alert tc-alert tc-alert-danger align-items-center justify-content-between flex-wrap gap-3 mb-0'
        );
        alert.setAttribute('role', 'alert');

        const left = createEl('div', 'd-flex align-items-start gap-2 flex-grow-1');
        const icon = createEl('i', 'bi bi-exclamation-triangle-fill tc-alert-icon');
        icon.setAttribute('aria-hidden', 'true');
        left.appendChild(icon);
        left.appendChild(createEl('div', 'tc-alert-body', message || 'Unable to load subjects.'));
        alert.appendChild(left);

        const retryBtn = createEl('button', 'btn btn-outline-secondary btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', loadSubjects);
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
    }

    function buildToggleSwitch(subject, idPrefix) {
        const isActive = Boolean(subject.is_active);
        const switchWrap = createEl('div', 'form-check form-switch tc-subject-switch mb-0');
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.role = 'switch';
        input.className = 'form-check-input js-toggle-subject-switch';
        input.id = `${idPrefix}_${subject.id}`;
        input.checked = isActive;
        input.setAttribute('data-subject-id', String(subject.id));
        input.setAttribute('aria-label', `${isActive ? 'Disable' : 'Enable'} ${subject.name}`);

        const statusBadge = createEl(
            'span',
            isActive ? 'badge tc-badge-completed js-subject-status-badge' : 'badge tc-badge-cancelled js-subject-status-badge',
            isActive ? 'Active' : 'Disabled'
        );

        switchWrap.appendChild(input);
        switchWrap.appendChild(statusBadge);
        return switchWrap;
    }

    function buildActionButtons(subject) {
        const group = createEl('div', 'd-inline-flex align-items-center gap-1');

        const renameBtn = createEl('button', 'btn btn-outline-secondary btn-sm tc-slot-icon-btn js-rename-subject-btn');
        renameBtn.type = 'button';
        renameBtn.setAttribute('data-subject-id', String(subject.id));
        renameBtn.setAttribute('data-subject-name', String(subject.name));
        renameBtn.setAttribute('data-bs-toggle', 'tooltip');
        renameBtn.setAttribute('title', 'Rename subject');
        renameBtn.setAttribute('aria-label', `Rename ${subject.name}`);
        const pen = createEl('i', 'bi bi-pencil');
        pen.setAttribute('aria-hidden', 'true');
        renameBtn.appendChild(pen);

        const deleteBtn = createEl('button', 'btn btn-outline-secondary btn-sm tc-slot-icon-btn tc-btn-danger-outline js-delete-subject-btn');
        deleteBtn.type = 'button';
        deleteBtn.setAttribute('data-subject-id', String(subject.id));
        deleteBtn.setAttribute('data-subject-name', String(subject.name));
        deleteBtn.setAttribute('data-bs-toggle', 'tooltip');
        deleteBtn.setAttribute('title', 'Delete subject');
        deleteBtn.setAttribute('aria-label', `Delete ${subject.name}`);
        const trash = createEl('i', 'bi bi-trash3');
        trash.setAttribute('aria-hidden', 'true');
        deleteBtn.appendChild(trash);

        group.appendChild(renameBtn);
        group.appendChild(deleteBtn);
        return group;
    }

    function renderSubjects() {
        if (countBadge) countBadge.textContent = String(subjectsList.length);

        if (subjectsList.length === 0) {
            renderEmptyState();
            return;
        }

        const frag = document.createDocumentFragment();

        // 1. Desktop Table (>= 768px)
        const desktopWrap = createEl('div', 'd-none d-md-block table-responsive tc-admin-table-wrap');
        const table = createEl('table', 'table table-hover align-middle mb-0 tc-admin-table');

        const thead = createEl('thead');
        const headRow = createEl('tr');
        ['Subject', 'Tutors using', 'Status', 'Actions'].forEach((label, idx) => {
            headRow.appendChild(createEl('th', idx === 3 ? 'text-end' : '', label));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        const tbody = createEl('tbody');
        tbody.id = 'adminSubjectsTableBody';

        subjectsList.forEach((subject) => {
            const isActive = Boolean(subject.is_active);
            const tutorCount = Number(subject.tutor_count || 0);
            const tr = createEl('tr', isActive ? '' : 'opacity-75');
            tr.setAttribute('data-subject-id', String(subject.id));

            tr.appendChild(createEl('td', 'fw-semibold', subject.name));

            const countTd = createEl('td');
            countTd.appendChild(createEl('span', 'tc-chip', `${tutorCount} ${tutorCount === 1 ? 'tutor' : 'tutors'}`));
            tr.appendChild(countTd);

            const statusTd = createEl('td');
            statusTd.appendChild(buildToggleSwitch(subject, 'subjDesktop'));
            tr.appendChild(statusTd);

            const actionsTd = createEl('td', 'text-end');
            actionsTd.appendChild(buildActionButtons(subject));
            tr.appendChild(actionsTd);

            tbody.appendChild(tr);
        });

        table.appendChild(tbody);
        desktopWrap.appendChild(table);
        frag.appendChild(desktopWrap);

        // 2. Mobile Stacked Cards (< 768px)
        const mobileWrap = createEl('div', 'd-md-none vstack gap-3');
        subjectsList.forEach((subject) => {
            const isActive = Boolean(subject.is_active);
            const tutorCount = Number(subject.tutor_count || 0);
            const card = createEl('article', `tc-admin-mobile-card${isActive ? '' : ' opacity-75'}`);
            card.setAttribute('data-subject-id', String(subject.id));

            const top = createEl('div', 'd-flex align-items-center justify-content-between gap-2 mb-2');
            top.appendChild(createEl('div', 'fw-bold text-truncate', subject.name));
            top.appendChild(createEl('span', 'tc-chip flex-shrink-0', `${tutorCount} ${tutorCount === 1 ? 'tutor' : 'tutors'}`));
            card.appendChild(top);

            const bottom = createEl('div', 'd-flex align-items-center justify-content-between gap-2 pt-2 border-top');
            bottom.appendChild(buildToggleSwitch(subject, 'subjMobile'));
            bottom.appendChild(buildActionButtons(subject));
            card.appendChild(bottom);

            mobileWrap.appendChild(card);
        });
        frag.appendChild(mobileWrap);

        contentEl.replaceChildren(frag);
        initTooltips(contentEl);
    }

    function syncPendingBadges(count) {
        const n = Math.max(0, Number(count || 0));
        [requestsTabBadge, sidebarSubjectsBadge].forEach((badge) => {
            if (!badge) return;
            badge.textContent = String(n);
            badge.classList.toggle('d-none', n === 0);
        });
    }

    function formatShortDate(dateStr) {
        if (!dateStr) return '—';
        const d = new Date(String(dateStr).replace(' ', 'T') + 'Z');
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function buildRequestActions(req) {
        const group = createEl('div', 'd-inline-flex flex-wrap align-items-center justify-content-end gap-1');

        const approveBtn = createEl('button', 'btn btn-primary btn-sm js-approve-request-btn', 'Approve');
        approveBtn.type = 'button';
        approveBtn.setAttribute('data-subject-id', String(req.id));
        approveBtn.setAttribute('data-subject-name', String(req.name));

        const renameApproveBtn = createEl('button', 'btn btn-outline-primary btn-sm js-rename-approve-request-btn', 'Rename & approve');
        renameApproveBtn.type = 'button';
        renameApproveBtn.setAttribute('data-subject-id', String(req.id));
        renameApproveBtn.setAttribute('data-subject-name', String(req.name));

        const rejectBtn = createEl('button', 'btn btn-outline-secondary btn-sm tc-btn-danger-outline js-reject-request-btn', 'Reject');
        rejectBtn.type = 'button';
        rejectBtn.setAttribute('data-subject-id', String(req.id));
        rejectBtn.setAttribute('data-subject-name', String(req.name));

        group.appendChild(approveBtn);
        group.appendChild(renameApproveBtn);
        group.appendChild(rejectBtn);
        return group;
    }

    function renderRequests() {
        syncPendingBadges(requestsList.length);
        if (!requestsContentEl) return;

        if (requestsList.length === 0) {
            const box = createEl('div', 'tc-review-empty text-center py-5 px-3');
            const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
            const icon = createEl('i', 'bi bi-check2-circle');
            icon.setAttribute('aria-hidden', 'true');
            iconWrap.appendChild(icon);
            box.appendChild(iconWrap);
            box.appendChild(createEl('h3', 'tc-state-title h5 mb-1', 'No pending subject requests'));
            box.appendChild(createEl('p', 'small text-muted mb-0', 'When tutors request custom subjects via "+ Other", they will appear here for review.'));
            requestsContentEl.replaceChildren(box);
            return;
        }

        const frag = document.createDocumentFragment();

        // Desktop table
        const desktopWrap = createEl('div', 'd-none d-md-block table-responsive tc-admin-table-wrap');
        const table = createEl('table', 'table table-hover align-middle mb-0 tc-admin-table');
        const thead = createEl('thead');
        const headRow = createEl('tr');
        ['Requested subject', 'Requested by', 'Requested on', 'Actions'].forEach((label, idx) => {
            headRow.appendChild(createEl('th', idx === 3 ? 'text-end' : '', label));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        const tbody = createEl('tbody');
        requestsList.forEach((req) => {
            const tr = createEl('tr');
            tr.setAttribute('data-request-id', String(req.id));

            const nameTd = createEl('td');
            nameTd.appendChild(createEl('div', 'fw-semibold', req.name));
            const tutorCount = Number(req.tutor_count || 0);
            if (tutorCount > 1) {
                nameTd.appendChild(createEl('div', 'small text-muted', `${tutorCount} tutors linked`));
            }
            tr.appendChild(nameTd);

            const reqTd = createEl('td');
            reqTd.appendChild(createEl('div', 'fw-medium', req.requester_name || 'Tutor'));
            if (req.requester_email) {
                reqTd.appendChild(createEl('div', 'small text-muted', req.requester_email));
            }
            tr.appendChild(reqTd);

            tr.appendChild(createEl('td', 'small text-muted', formatShortDate(req.created_at)));

            const actTd = createEl('td', 'text-end');
            actTd.appendChild(buildRequestActions(req));
            tr.appendChild(actTd);

            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        desktopWrap.appendChild(table);
        frag.appendChild(desktopWrap);

        // Mobile stacked cards
        const mobileWrap = createEl('div', 'd-md-none vstack gap-3');
        requestsList.forEach((req) => {
            const card = createEl('article', 'tc-admin-mobile-card');
            card.setAttribute('data-request-id', String(req.id));

            const top = createEl('div', 'd-flex align-items-start justify-content-between gap-2 mb-2');
            const titleCol = createEl('div', 'min-w-0');
            titleCol.appendChild(createEl('div', 'fw-bold text-truncate', req.name));
            titleCol.appendChild(createEl('div', 'small text-muted', `By ${req.requester_name || 'Tutor'} · ${formatShortDate(req.created_at)}`));
            top.appendChild(titleCol);
            top.appendChild(createEl('span', 'badge tc-badge-pending flex-shrink-0', 'Pending'));
            card.appendChild(top);

            const bottom = createEl('div', 'pt-2 border-top');
            bottom.appendChild(buildRequestActions(req));
            card.appendChild(bottom);

            mobileWrap.appendChild(card);
        });
        frag.appendChild(mobileWrap);

        requestsContentEl.replaceChildren(frag);
    }

    async function loadSubjects() {
        renderLoading();

        try {
            const response = await fetch(buildUrl('api/admin/subjects'), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Unable to load subjects.');
            }

            subjectsList = Array.isArray(payload.data.items) ? payload.data.items : [];
            requestsList = Array.isArray(payload.data.requests) ? payload.data.requests : [];
            renderSubjects();
            renderRequests();
        } catch (err) {
            renderErrorState(err?.message || 'Unable to load subjects.');
        }
    }

    if (addForm && newNameInput && addBtn) {
        addForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (isAdding) return;

            const name = newNameInput.value.trim();
            const group = newNameInput.closest('.tc-input-group');
            if (name.length < 2 || name.length > 100) {
                newNameInput.classList.add('is-invalid');
                group?.classList.add('tc-input-group-invalid');
                if (addErrorEl) addErrorEl.textContent = 'Subject name must be between 2 and 100 characters.';
                return;
            }

            newNameInput.classList.remove('is-invalid');
            group?.classList.remove('tc-input-group-invalid');
            if (addErrorEl) addErrorEl.textContent = '';

            isAdding = true;
            setBtnLoading(addBtn, true, 'Adding...', 'Add subject');

            try {
                const res = await window.apiFetch('api/admin/subjects', {
                    method: 'POST',
                    body: JSON.stringify({ name }),
                    suppressErrorToast: true,
                });

                const created = res?.data?.subject;
                if (created) {
                    subjectsList.unshift(created);
                    renderSubjects();
                } else {
                    await loadSubjects();
                }

                newNameInput.value = '';
                notify(res?.message || 'Subject added successfully.', 'success');
            } catch (err) {
                const msg = err?.message || 'Unable to add subject.';
                newNameInput.classList.add('is-invalid');
                group?.classList.add('tc-input-group-invalid');
                if (addErrorEl) addErrorEl.textContent = msg;
                notify(msg, 'danger');
            } finally {
                setBtnLoading(addBtn, false, 'Adding...', 'Add subject');
                isAdding = false;
            }
        });
    }

    // Enable / Disable toggle switch handler
    contentEl.addEventListener('change', async (e) => {
        const sw = e.target.closest('.js-toggle-subject-switch');
        if (!sw) return;

        const subjectId = Number(sw.getAttribute('data-subject-id'));
        const nextActive = sw.checked;
        sw.disabled = true;

        try {
            const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/toggle`, {
                method: 'POST',
                body: JSON.stringify({ is_active: nextActive }),
                suppressErrorToast: true,
            });

            const updated = res?.data?.subject;
            subjectsList = subjectsList.map((item) =>
                Number(item.id) === subjectId ? (updated || { ...item, is_active: nextActive }) : item
            );
            renderSubjects();
            notify(res?.message || (nextActive ? 'Subject enabled.' : 'Subject disabled.'), 'success');
        } catch (err) {
            sw.checked = !nextActive;
            sw.disabled = false;
            notify(err?.message || 'Unable to update subject status.', 'danger');
        }
    });

    // Rename & Delete icon buttons
    contentEl.addEventListener('click', (e) => {
        const renameBtn = e.target.closest('.js-rename-subject-btn');
        if (renameBtn) {
            renameTargetId = Number(renameBtn.getAttribute('data-subject-id'));
            if (renameInput) renameInput.value = renameBtn.getAttribute('data-subject-name') || '';
            if (renameErrorEl) {
                renameErrorEl.textContent = '';
                renameErrorEl.classList.add('d-none');
            }
            getModal(renameModalEl)?.show();
            return;
        }

        const deleteBtn = e.target.closest('.js-delete-subject-btn');
        if (deleteBtn) {
            deleteTargetId = Number(deleteBtn.getAttribute('data-subject-id'));
            if (deleteNameEl) deleteNameEl.textContent = deleteBtn.getAttribute('data-subject-name') || 'this subject';
            getModal(deleteModalEl)?.show();
        }
    });

    if (confirmRenameBtn) {
        confirmRenameBtn.addEventListener('click', async () => {
            if (isRenaming || !renameTargetId) return;

            const newName = renameInput ? renameInput.value.trim() : '';
            if (newName.length < 2 || newName.length > 100) {
                if (renameErrorEl) {
                    renameErrorEl.textContent = 'Subject name must be between 2 and 100 characters.';
                    renameErrorEl.classList.remove('d-none');
                }
                return;
            }

            if (renameErrorEl) {
                renameErrorEl.textContent = '';
                renameErrorEl.classList.add('d-none');
            }

            isRenaming = true;
            setBtnLoading(confirmRenameBtn, true, 'Saving...', 'Save changes');
            const subjectId = renameTargetId;

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/update`, {
                    method: 'POST',
                    body: JSON.stringify({ name: newName }),
                    suppressErrorToast: true,
                });

                getModal(renameModalEl)?.hide();
                const updated = res?.data?.subject;
                subjectsList = subjectsList.map((item) =>
                    Number(item.id) === subjectId ? (updated || { ...item, name: newName }) : item
                );
                renderSubjects();
                notify(res?.message || 'Subject updated successfully.', 'success');
                renameTargetId = null;
            } catch (err) {
                const msg = err?.message || 'Unable to rename subject.';
                if (renameErrorEl) {
                    renameErrorEl.textContent = msg;
                    renameErrorEl.classList.remove('d-none');
                }
                notify(msg, 'danger');
            } finally {
                setBtnLoading(confirmRenameBtn, false, 'Saving...', 'Save changes');
                isRenaming = false;
            }
        });
    }

    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', async () => {
            if (isDeleting || !deleteTargetId) return;

            isDeleting = true;
            setBtnLoading(confirmDeleteBtn, true, 'Deleting...', 'Delete subject');
            const subjectId = deleteTargetId;

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/delete`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                    suppressErrorToast: true,
                });

                getModal(deleteModalEl)?.hide();
                subjectsList = subjectsList.filter((item) => Number(item.id) !== subjectId);
                renderSubjects();
                notify(res?.message || 'Subject deleted successfully.', 'success');
                deleteTargetId = null;
            } catch (err) {
                getModal(deleteModalEl)?.hide();
                notify(err?.message || 'Unable to delete subject.', 'danger');
            } finally {
                setBtnLoading(confirmDeleteBtn, false, 'Deleting...', 'Delete subject');
                isDeleting = false;
            }
        });
    }

    if (requestsContentEl) {
        requestsContentEl.addEventListener('click', async (e) => {
            const approveBtn = e.target.closest('.js-approve-request-btn');
            if (approveBtn) {
                const subjectId = Number(approveBtn.getAttribute('data-subject-id'));
                setBtnLoading(approveBtn, true, 'Approving...', 'Approve');
                try {
                    const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/approve`, {
                        method: 'POST',
                        body: JSON.stringify({}),
                        suppressErrorToast: true,
                    });
                    const approved = res?.data?.subject;
                    requestsList = requestsList.filter((item) => Number(item.id) !== subjectId);
                    if (approved) {
                        subjectsList.unshift(approved);
                    }
                    renderSubjects();
                    renderRequests();
                    notify(res?.message || 'Subject approved.', 'success');
                } catch (err) {
                    setBtnLoading(approveBtn, false, 'Approving...', 'Approve');
                    notify(err?.message || 'Unable to approve subject.', 'danger');
                }
                return;
            }

            const renameApproveBtn = e.target.closest('.js-rename-approve-request-btn');
            if (renameApproveBtn) {
                renameApproveTargetId = Number(renameApproveBtn.getAttribute('data-subject-id'));
                if (renameApproveInput) {
                    renameApproveInput.value = renameApproveBtn.getAttribute('data-subject-name') || '';
                }
                if (renameApproveErrorEl) {
                    renameApproveErrorEl.textContent = '';
                    renameApproveErrorEl.classList.add('d-none');
                }
                getModal(renameApproveModalEl)?.show();
                return;
            }

            const rejectBtn = e.target.closest('.js-reject-request-btn');
            if (rejectBtn) {
                const subjectId = Number(rejectBtn.getAttribute('data-subject-id'));
                setBtnLoading(rejectBtn, true, 'Rejecting...', 'Reject');
                try {
                    const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/reject`, {
                        method: 'POST',
                        body: JSON.stringify({}),
                        suppressErrorToast: true,
                    });
                    requestsList = requestsList.filter((item) => Number(item.id) !== subjectId);
                    renderRequests();
                    notify(res?.message || 'Subject request rejected.', 'success');
                } catch (err) {
                    setBtnLoading(rejectBtn, false, 'Rejecting...', 'Reject');
                    notify(err?.message || 'Unable to reject subject request.', 'danger');
                }
            }
        });
    }

    if (confirmRenameApproveBtn) {
        confirmRenameApproveBtn.addEventListener('click', async () => {
            if (isRenameApproving || !renameApproveTargetId) return;

            const newName = renameApproveInput ? renameApproveInput.value.trim() : '';
            if (newName.length < 2 || newName.length > 100) {
                if (renameApproveErrorEl) {
                    renameApproveErrorEl.textContent = 'Subject name must be between 2 and 100 characters.';
                    renameApproveErrorEl.classList.remove('d-none');
                }
                return;
            }

            if (renameApproveErrorEl) {
                renameApproveErrorEl.textContent = '';
                renameApproveErrorEl.classList.add('d-none');
            }

            isRenameApproving = true;
            setBtnLoading(confirmRenameApproveBtn, true, 'Approving...', 'Approve subject');
            const subjectId = renameApproveTargetId;

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(String(subjectId))}/approve`, {
                    method: 'POST',
                    body: JSON.stringify({ name: newName }),
                    suppressErrorToast: true,
                });

                getModal(renameApproveModalEl)?.hide();
                const approved = res?.data?.subject;
                requestsList = requestsList.filter((item) => Number(item.id) !== subjectId);
                if (approved) {
                    subjectsList.unshift(approved);
                }
                renderSubjects();
                renderRequests();
                notify(res?.message || 'Subject renamed and approved.', 'success');
                renameApproveTargetId = null;
            } catch (err) {
                const msg = err?.message || 'Unable to approve subject.';
                if (renameApproveErrorEl) {
                    renameApproveErrorEl.textContent = msg;
                    renameApproveErrorEl.classList.remove('d-none');
                }
                notify(msg, 'danger');
            } finally {
                setBtnLoading(confirmRenameApproveBtn, false, 'Approving...', 'Approve subject');
                isRenameApproving = false;
            }
        });
    }

    loadSubjects();
})();
