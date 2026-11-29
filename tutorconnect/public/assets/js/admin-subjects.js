/**
 * Admin Subjects Management: list, add, rename, enable/disable, and delete subjects
 * via Fetch endpoints under /api/admin/subjects with spinners, toasts, and in-place DOM updates.
 */

(function () {
    'use strict';

    const addForm = document.getElementById('addSubjectForm');
    const newNameInput = document.getElementById('newSubjectName');
    const addErrorEl = document.getElementById('addSubjectError');
    const addBtn = document.getElementById('addSubjectBtn');
    const countBadge = document.getElementById('adminSubjectsCountBadge');
    const contentEl = document.getElementById('adminSubjectsContent');

    const renameModalEl = document.getElementById('renameSubjectModal');
    const renameInput = document.getElementById('renameSubjectInput');
    const renameErrorEl = document.getElementById('renameSubjectError');
    const confirmRenameBtn = document.getElementById('confirmRenameSubjectBtn');

    const deleteModalEl = document.getElementById('deleteSubjectModal');
    const deleteNameEl = document.getElementById('deleteSubjectName');
    const confirmDeleteBtn = document.getElementById('confirmDeleteSubjectBtn');

    if (!contentEl) return;

    let renameTargetId = null;
    let renameTargetRow = null;
    let deleteTargetId = null;
    let deleteTargetRow = null;
    let isAdding = false;
    let isRenaming = false;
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

    function syncCountBadge() {
        const tbody = document.getElementById('adminSubjectsTableBody');
        const count = tbody ? tbody.querySelectorAll('tr[data-subject-id]').length : 0;
        if (countBadge) countBadge.textContent = String(count);
        if (count === 0 && tbody) {
            renderEmptyState();
        }
    }

    function renderLoading() {
        const wrap = createEl('div', 'table-responsive placeholder-glow');
        wrap.setAttribute('aria-hidden', 'true');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 5; i++) {
            const tr = createEl('tr');
            ['col-7', 'col-4', 'col-4', 'col-7'].forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `placeholder ${w} rounded`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }

        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
    }

    function renderEmptyState() {
        const box = createEl('div', 'text-center py-5 text-body-secondary');
        const icon = createEl('i', 'bi bi-book fs-1 d-block mb-2 text-body-tertiary');
        icon.setAttribute('aria-hidden', 'true');
        box.appendChild(icon);
        box.appendChild(createEl('p', 'mb-0 fw-medium', 'No subjects found. Add your first subject above.'));
        contentEl.replaceChildren(box);
    }

    function renderErrorState(message) {
        const alert = createEl(
            'div',
            'alert alert-danger d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-0'
        );
        alert.setAttribute('role', 'alert');
        alert.appendChild(createEl('span', '', message || 'Unable to load subjects.'));

        const retryBtn = createEl('button', 'btn btn-outline-danger btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', loadSubjects);
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
    }

    function buildSubjectRow(subject) {
        const isActive = Boolean(subject.is_active);
        const tutorCount = Number(subject.tutor_count || 0);

        const tr = createEl('tr', isActive ? '' : 'opacity-75');
        tr.setAttribute('data-subject-id', String(subject.id));
        tr.setAttribute('data-subject-name', String(subject.name));
        tr.setAttribute('data-subject-active', isActive ? '1' : '0');

        const nameTd = createEl('td', 'fw-medium js-subject-name-cell', subject.name);
        tr.appendChild(nameTd);

        const countTd = createEl(
            'td',
            'small text-body-secondary',
            `${tutorCount} ${tutorCount === 1 ? 'tutor' : 'tutors'}`
        );
        tr.appendChild(countTd);

        const statusTd = createEl('td', 'js-subject-status-cell');
        statusTd.appendChild(
            createEl(
                'span',
                isActive ? 'badge bg-success js-subject-status-badge' : 'badge bg-secondary js-subject-status-badge',
                isActive ? 'Active' : 'Disabled'
            )
        );
        tr.appendChild(statusTd);

        const actionsTd = createEl('td', 'text-end js-subject-actions-cell');
        const btnGroup = createEl('div', 'd-inline-flex gap-1 flex-wrap justify-content-end');

        const renameBtn = createEl('button', 'btn btn-outline-primary btn-sm js-rename-subject-btn', 'Rename');
        renameBtn.type = 'button';
        renameBtn.setAttribute('data-subject-id', String(subject.id));

        const toggleBtn = createEl(
            'button',
            isActive
                ? 'btn btn-outline-warning btn-sm js-toggle-subject-btn'
                : 'btn btn-outline-success btn-sm js-toggle-subject-btn',
            isActive ? 'Disable' : 'Enable'
        );
        toggleBtn.type = 'button';
        toggleBtn.setAttribute('data-subject-id', String(subject.id));

        const deleteBtn = createEl('button', 'btn btn-outline-danger btn-sm js-delete-subject-btn', 'Delete');
        deleteBtn.type = 'button';
        deleteBtn.setAttribute('data-subject-id', String(subject.id));

        btnGroup.appendChild(renameBtn);
        btnGroup.appendChild(toggleBtn);
        btnGroup.appendChild(deleteBtn);
        actionsTd.appendChild(btnGroup);
        tr.appendChild(actionsTd);

        return tr;
    }

    function ensureTableBody() {
        let tbody = document.getElementById('adminSubjectsTableBody');
        if (tbody) return tbody;

        const wrap = createEl('div', 'table-responsive');
        const table = createEl('table', 'table align-middle mb-0');
        const thead = createEl('thead');
        const headRow = createEl('tr');
        ['Subject', 'Tutors Using', 'Status', 'Actions'].forEach((label, idx) => {
            headRow.appendChild(createEl('th', idx === 3 ? 'text-end' : '', label));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        tbody = createEl('tbody');
        tbody.id = 'adminSubjectsTableBody';
        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
        return tbody;
    }

    function renderTable(items) {
        if (!Array.isArray(items) || items.length === 0) {
            renderEmptyState();
            if (countBadge) countBadge.textContent = '0';
            return;
        }

        const tbody = ensureTableBody();
        const rows = items.map(buildSubjectRow);
        tbody.replaceChildren(...rows);
        if (countBadge) countBadge.textContent = String(items.length);
    }

    function updateRowInPlace(row, subject) {
        if (!row || !subject) return;
        const freshRow = buildSubjectRow(subject);
        row.replaceWith(freshRow);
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

            renderTable(payload.data.items || []);
        } catch (err) {
            renderErrorState(err?.message || 'Unable to load subjects.');
        }
    }

    if (addForm && newNameInput && addBtn) {
        addForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (isAdding) return;

            const name = newNameInput.value.trim();
            if (name.length < 2 || name.length > 100) {
                newNameInput.classList.add('is-invalid');
                if (addErrorEl) addErrorEl.textContent = 'Subject name must be between 2 and 100 characters.';
                return;
            }

            newNameInput.classList.remove('is-invalid');
            if (addErrorEl) addErrorEl.textContent = '';

            isAdding = true;
            setBtnLoading(addBtn, true, 'Adding...', 'Add Subject');

            try {
                const res = await window.apiFetch('api/admin/subjects', {
                    method: 'POST',
                    body: JSON.stringify({ name }),
                    suppressErrorToast: true,
                });

                const created = res?.data?.subject;
                if (created) {
                    const tbody = ensureTableBody();
                    tbody.prepend(buildSubjectRow(created));
                    syncCountBadge();
                } else {
                    await loadSubjects();
                }

                newNameInput.value = '';
                notify(res?.message || 'Subject added successfully.', 'success');
            } catch (err) {
                const msg = err?.message || 'Unable to add subject.';
                newNameInput.classList.add('is-invalid');
                if (addErrorEl) addErrorEl.textContent = msg;
                notify(msg, 'danger');
            } finally {
                setBtnLoading(addBtn, false, 'Adding...', 'Add Subject');
                isAdding = false;
            }
        });
    }

    document.addEventListener('click', async (e) => {
        const renameBtn = e.target.closest('.js-rename-subject-btn');
        if (renameBtn) {
            const row = renameBtn.closest('tr[data-subject-id]');
            if (!row) return;
            renameTargetId = row.getAttribute('data-subject-id');
            renameTargetRow = row;
            if (renameInput) renameInput.value = row.getAttribute('data-subject-name') || '';
            if (renameErrorEl) {
                renameErrorEl.textContent = '';
                renameErrorEl.classList.add('d-none');
            }
            getModal(renameModalEl)?.show();
            return;
        }

        const deleteBtn = e.target.closest('.js-delete-subject-btn');
        if (deleteBtn) {
            const row = deleteBtn.closest('tr[data-subject-id]');
            if (!row) return;
            deleteTargetId = row.getAttribute('data-subject-id');
            deleteTargetRow = row;
            if (deleteNameEl) deleteNameEl.textContent = row.getAttribute('data-subject-name') || 'this subject';
            getModal(deleteModalEl)?.show();
            return;
        }

        const toggleBtn = e.target.closest('.js-toggle-subject-btn');
        if (toggleBtn) {
            const row = toggleBtn.closest('tr[data-subject-id]');
            if (!row || row.dataset.busy === '1') return;

            const subjectId = row.getAttribute('data-subject-id');
            const currentlyActive = row.getAttribute('data-subject-active') === '1';
            const nextActive = !currentlyActive;

            row.dataset.busy = '1';
            setBtnLoading(toggleBtn, true, nextActive ? 'Enabling...' : 'Disabling...', currentlyActive ? 'Disable' : 'Enable');

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(subjectId)}/toggle`, {
                    method: 'POST',
                    body: JSON.stringify({ is_active: nextActive }),
                    suppressErrorToast: true,
                });

                if (res?.data?.subject) {
                    updateRowInPlace(row, res.data.subject);
                }
                notify(res?.message || (nextActive ? 'Subject enabled.' : 'Subject disabled.'), 'success');
            } catch (err) {
                delete row.dataset.busy;
                setBtnLoading(toggleBtn, false, '', currentlyActive ? 'Disable' : 'Enable');
                notify(err?.message || 'Unable to update subject status.', 'danger');
            }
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
            setBtnLoading(confirmRenameBtn, true, 'Saving...', 'Save Changes');

            const subjectId = renameTargetId;
            const row = renameTargetRow;

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(subjectId)}/update`, {
                    method: 'POST',
                    body: JSON.stringify({ name: newName }),
                    suppressErrorToast: true,
                });

                getModal(renameModalEl)?.hide();
                if (res?.data?.subject && row) {
                    updateRowInPlace(row, res.data.subject);
                }
                notify(res?.message || 'Subject updated successfully.', 'success');
                renameTargetId = null;
                renameTargetRow = null;
            } catch (err) {
                const msg = err?.message || 'Unable to rename subject.';
                if (renameErrorEl) {
                    renameErrorEl.textContent = msg;
                    renameErrorEl.classList.remove('d-none');
                }
                notify(msg, 'danger');
            } finally {
                setBtnLoading(confirmRenameBtn, false, 'Saving...', 'Save Changes');
                isRenaming = false;
            }
        });
    }

    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', async () => {
            if (isDeleting || !deleteTargetId) return;

            isDeleting = true;
            setBtnLoading(confirmDeleteBtn, true, 'Deleting...', 'Delete Subject');

            const subjectId = deleteTargetId;
            const row = deleteTargetRow;

            try {
                const res = await window.apiFetch(`api/admin/subjects/${encodeURIComponent(subjectId)}/delete`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                    suppressErrorToast: true,
                });

                getModal(deleteModalEl)?.hide();
                if (row) {
                    row.remove();
                    syncCountBadge();
                }
                notify(res?.message || 'Subject deleted successfully.', 'success');
                deleteTargetId = null;
                deleteTargetRow = null;
            } catch (err) {
                getModal(deleteModalEl)?.hide();
                notify(err?.message || 'Unable to delete subject.', 'danger');
            } finally {
                setBtnLoading(confirmDeleteBtn, false, 'Deleting...', 'Delete Subject');
                isDeleting = false;
            }
        });
    }

    loadSubjects();
})();
