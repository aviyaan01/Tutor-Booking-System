/**
 * Admin Users Management: paginated search/filter table from GET /api/admin/users
 * with Suspend/Reactivate confirm modal, spinner, in-place row update, pagination, and empty state.
 */

(function () {
    'use strict';

    const searchInput = document.getElementById('adminUsersSearch');
    const roleSelect = document.getElementById('adminUsersRoleFilter');
    const statusSelect = document.getElementById('adminUsersStatusFilter');
    const clearBtn = document.getElementById('adminUsersClearBtn');
    const countTextEl = document.getElementById('adminUsersCountText');
    const contentEl = document.getElementById('adminUsersContent');
    const paginationNav = document.getElementById('adminUsersPaginationNav');
    const paginationList = document.getElementById('adminUsersPaginationList');

    const modalEl = document.getElementById('userStatusConfirmModal');
    const modalTitleEl = document.getElementById('userStatusConfirmModalLabel');
    const modalBodyEl = document.getElementById('userStatusConfirmBody');
    const modalNoteEl = document.getElementById('userStatusConfirmNote');
    const confirmBtn = document.getElementById('confirmUserStatusBtn');

    if (!contentEl || !paginationNav || !paginationList) return;

    let currentPage = 1;
    let currentAdminId = null;
    let activeAbort = null;
    let searchTimer = null;

    let targetUserId = null;
    let targetAction = null; // 'suspend' | 'reactivate'
    let targetRow = null;
    let isSubmitting = false;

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

    function getModal() {
        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function formatDate(dateStr) {
        if (!dateStr) return '\u2014';
        const iso = String(dateStr).includes('T')
            ? String(dateStr)
            : String(dateStr).replace(' ', 'T') + 'Z';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return String(dateStr);
        return d.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            timeZone: 'UTC',
        });
    }

    function roleBadgeClass(role) {
        switch (role) {
            case 'admin':
                return 'badge bg-dark text-capitalize';
            case 'tutor':
                return 'badge bg-success-subtle text-success text-capitalize';
            default:
                return 'badge bg-primary-subtle text-primary text-capitalize';
        }
    }

    function statusBadgeClass(status) {
        return status === 'active'
            ? 'badge bg-success text-capitalize js-user-status-badge'
            : 'badge bg-danger text-capitalize js-user-status-badge';
    }

    function renderLoading() {
        const wrap = createEl('div', 'table-responsive placeholder-glow');
        wrap.setAttribute('aria-hidden', 'true');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 6; i++) {
            const tr = createEl('tr');
            ['col-8', 'col-5', 'col-5', 'col-6', 'col-6'].forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `placeholder ${w} rounded`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }

        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
        paginationNav.classList.add('d-none');
    }

    function renderEmptyState() {
        const box = createEl('div', 'text-center py-5 text-body-secondary');
        const icon = createEl('i', 'bi bi-people fs-1 d-block mb-2 text-body-tertiary');
        icon.setAttribute('aria-hidden', 'true');
        box.appendChild(icon);
        box.appendChild(createEl('p', 'mb-3 fw-medium', 'No users found matching your filters.'));

        const btn = createEl('button', 'btn btn-outline-primary btn-sm', 'Clear filters');
        btn.type = 'button';
        btn.addEventListener('click', resetFilters);
        box.appendChild(btn);

        contentEl.replaceChildren(box);
        paginationNav.classList.add('d-none');
    }

    function renderErrorState(message) {
        const alert = createEl(
            'div',
            'alert alert-danger d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-0'
        );
        alert.setAttribute('role', 'alert');
        alert.appendChild(createEl('span', '', message || 'Unable to load users.'));

        const retryBtn = createEl('button', 'btn btn-outline-danger btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadUsers(currentPage));
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
        paginationNav.classList.add('d-none');
    }

    function buildActionCellContent(user) {
        const isProtected = user.role === 'admin' || (currentAdminId !== null && Number(user.id) === Number(currentAdminId));
        if (isProtected) {
            return createEl('span', 'small text-body-secondary', 'Protected');
        }

        const isSuspended = user.status === 'suspended';
        const btn = createEl(
            'button',
            isSuspended
                ? 'btn btn-outline-success btn-sm js-reactivate-user-btn'
                : 'btn btn-outline-danger btn-sm js-suspend-user-btn',
            isSuspended ? 'Reactivate' : 'Suspend'
        );
        btn.type = 'button';
        btn.setAttribute('data-user-id', String(user.id));
        btn.setAttribute('data-user-name', String(user.name || 'User'));
        btn.setAttribute('data-user-email', String(user.email || ''));
        return btn;
    }

    function renderTable(items) {
        const wrap = createEl('div', 'table-responsive');
        const table = createEl('table', 'table align-middle mb-0');

        const thead = createEl('thead');
        const hRow = createEl('tr');
        ['User', 'Role', 'Status', 'Joined', 'Actions'].forEach((label, idx) => {
            const th = createEl('th', idx === 4 ? 'text-end' : '', label);
            hRow.appendChild(th);
        });
        thead.appendChild(hRow);
        table.appendChild(thead);

        const tbody = createEl('tbody');
        items.forEach((user) => {
            const tr = createEl('tr', user.status === 'suspended' ? 'opacity-75' : '');
            tr.setAttribute('data-user-row', String(user.id));
            tr.setAttribute('data-user-role', String(user.role));
            tr.setAttribute('data-user-name', String(user.name || 'User'));
            tr.setAttribute('data-user-email', String(user.email || ''));

            const userTd = createEl('td');
            userTd.appendChild(createEl('div', 'fw-medium', user.name || 'User'));
            userTd.appendChild(createEl('div', 'small text-body-secondary', user.email || ''));
            tr.appendChild(userTd);

            const roleTd = createEl('td');
            roleTd.appendChild(createEl('span', roleBadgeClass(user.role), user.role));
            if (user.role === 'tutor' && user.verified === 1) {
                const verBadge = createEl('span', 'badge bg-info-subtle text-info-emphasis ms-1', 'Verified');
                roleTd.appendChild(verBadge);
            }
            tr.appendChild(roleTd);

            const statusTd = createEl('td', 'js-user-status-cell');
            statusTd.appendChild(createEl('span', statusBadgeClass(user.status), user.status));
            tr.appendChild(statusTd);

            tr.appendChild(createEl('td', 'small text-body-secondary', formatDate(user.created_at)));

            const actionsTd = createEl('td', 'text-end js-user-actions-cell');
            actionsTd.appendChild(buildActionCellContent(user));
            tr.appendChild(actionsTd);

            tbody.appendChild(tr);
        });

        table.appendChild(tbody);
        wrap.appendChild(table);
        contentEl.replaceChildren(wrap);
    }

    function renderPagination(page, totalPages) {
        if (totalPages <= 1) {
            paginationNav.classList.add('d-none');
            paginationList.replaceChildren();
            return;
        }

        const items = [];
        function makeItem(label, targetPage, disabled, active) {
            const li = createEl('li', `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`);
            if (active) li.setAttribute('aria-current', 'page');
            const btn = createEl('button', 'page-link', label);
            btn.type = 'button';
            btn.disabled = disabled;
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => loadUsers(targetPage));
            }
            li.appendChild(btn);
            return li;
        }

        items.push(makeItem('Previous', Math.max(1, page - 1), page <= 1, false));

        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makeItem(String(p), p, false, p === page));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) {
                    items.push(makeItem('...', null, true, false));
                }
                items.push(makeItem(String(p), p, false, p === page));
                lastAdded = p;
            }
        }

        items.push(makeItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false));

        paginationList.replaceChildren(...items);
        paginationNav.classList.remove('d-none');
    }

    function resetFilters() {
        if (searchInput) searchInput.value = '';
        if (roleSelect) roleSelect.value = '';
        if (statusSelect) statusSelect.value = '';
        loadUsers(1);
    }

    async function loadUsers(targetPage = 1) {
        currentPage = Math.max(1, targetPage);
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        const params = new URLSearchParams();
        params.set('q', (searchInput?.value || '').trim());
        params.set('role', roleSelect?.value || '');
        params.set('status', statusSelect?.value || '');
        params.set('page', String(currentPage));

        renderLoading();

        try {
            const response = await fetch(buildUrl(`api/admin/users?${params.toString()}`), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeAbort.signal,
            });

            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error(payload?.message || 'Unable to load users.');
            }

            const data = payload.data;
            const items = Array.isArray(data.items) ? data.items : [];
            const total = Number(data.total || 0);
            const page = Number(data.page || 1);
            const totalPages = Number(data.total_pages || 1);
            if (data.current_admin_id) {
                currentAdminId = Number(data.current_admin_id);
            }

            if (countTextEl) {
                countTextEl.textContent = total === 0
                    ? '0 users found'
                    : `Showing ${items.length} of ${total} ${total === 1 ? 'user' : 'users'}`;
            }

            if (items.length === 0) {
                renderEmptyState();
                return;
            }

            renderTable(items);
            renderPagination(page, totalPages);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (countTextEl) countTextEl.textContent = 'Failed to load users';
            renderErrorState(err?.message || 'Unable to load users.');
        }
    }

    function setConfirmLoading(loading, action) {
        if (!confirmBtn) return;
        confirmBtn.disabled = loading;
        if (loading) {
            const spinner = createEl('span', 'spinner-border spinner-border-sm me-1');
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            const label = action === 'suspend' ? 'Suspending...' : 'Reactivating...';
            confirmBtn.replaceChildren(spinner, document.createTextNode(label));
        } else {
            confirmBtn.textContent = action === 'suspend' ? 'Suspend Account' : 'Reactivate Account';
        }
    }

    function updateRowInPlace(row, updatedUser) {
        if (!row || !updatedUser) return;
        const isSuspended = updatedUser.status === 'suspended';
        row.classList.toggle('opacity-75', isSuspended);

        const statusCell = row.querySelector('.js-user-status-cell');
        if (statusCell) {
            statusCell.replaceChildren(createEl('span', statusBadgeClass(updatedUser.status), updatedUser.status));
        }

        const actionsCell = row.querySelector('.js-user-actions-cell');
        if (actionsCell) {
            actionsCell.replaceChildren(buildActionCellContent(updatedUser));
        }
    }

    document.addEventListener('click', (e) => {
        const suspendBtn = e.target.closest('.js-suspend-user-btn');
        const reactivateBtn = e.target.closest('.js-reactivate-user-btn');
        const btn = suspendBtn || reactivateBtn;
        if (!btn || isSubmitting) return;

        targetUserId = btn.getAttribute('data-user-id');
        targetAction = suspendBtn ? 'suspend' : 'reactivate';
        targetRow = btn.closest('tr[data-user-row]');

        const userName = btn.getAttribute('data-user-name') || 'this user';
        const userEmail = btn.getAttribute('data-user-email') || '';

        if (modalTitleEl) {
            modalTitleEl.textContent = targetAction === 'suspend' ? 'Suspend User Account' : 'Reactivate User Account';
        }
        if (modalBodyEl) {
            modalBodyEl.textContent = targetAction === 'suspend'
                ? `Are you sure you want to suspend ${userName}${userEmail ? ` (${userEmail})` : ''}?`
                : `Are you sure you want to reactivate ${userName}${userEmail ? ` (${userEmail})` : ''}?`;
        }
        if (modalNoteEl) {
            modalNoteEl.textContent = targetAction === 'suspend'
                ? 'Suspended users are logged out immediately on their next request and cannot log in until reactivated.'
                : 'Reactivated users will regain full access to their account.';
        }
        if (confirmBtn) {
            confirmBtn.className = targetAction === 'suspend'
                ? 'btn btn-danger btn-sm'
                : 'btn btn-success btn-sm';
            confirmBtn.textContent = targetAction === 'suspend' ? 'Suspend Account' : 'Reactivate Account';
        }

        getModal()?.show();
    });

    if (confirmBtn) {
        confirmBtn.addEventListener('click', async () => {
            if (isSubmitting || !targetUserId || !targetAction) return;
            isSubmitting = true;
            const userId = targetUserId;
            const action = targetAction;
            const row = targetRow;

            setConfirmLoading(true, action);

            try {
                const res = await window.apiFetch(`api/admin/users/${encodeURIComponent(userId)}/${action}`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                    suppressErrorToast: true,
                });

                getModal()?.hide();
                const updatedUser = res?.data?.user || {
                    id: Number(userId),
                    name: row?.getAttribute('data-user-name') || 'User',
                    email: row?.getAttribute('data-user-email') || '',
                    role: row?.getAttribute('data-user-role') || 'student',
                    status: action === 'suspend' ? 'suspended' : 'active',
                };
                updateRowInPlace(row, updatedUser);
                notify(res?.message || (action === 'suspend' ? 'User account suspended.' : 'User account reactivated.'), 'success');
                targetUserId = null;
                targetAction = null;
                targetRow = null;
            } catch (err) {
                getModal()?.hide();
                notify(err?.message || 'Unable to update user status.', 'danger');
            } finally {
                setConfirmLoading(false, action);
                isSubmitting = false;
            }
        });
    }

    const filterForm = document.getElementById('adminUsersFilterForm');
    if (filterForm) {
        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            loadUsers(1);
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            if (searchTimer) clearTimeout(searchTimer);
            searchTimer = setTimeout(() => loadUsers(1), 300);
        });
    }
    if (roleSelect) {
        roleSelect.addEventListener('change', () => loadUsers(1));
    }
    if (statusSelect) {
        statusSelect.addEventListener('change', () => loadUsers(1));
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', resetFilters);
    }

    loadUsers(1);
})();
