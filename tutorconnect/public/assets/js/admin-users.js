/**
 * Admin Users Management: paginated search/filter table (desktop) + stacked cards (mobile)
 * from GET /api/admin/users with avatar cells, status pills, tooltip icon action buttons,
 * Suspend/Reactivate confirm modal, skeleton loaders, and rounded-pill pagination.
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
    let targetMeta = null;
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

    function initTooltips(root) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
        (root || contentEl).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }

    function getModal() {
        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return null;
    }

    function getInitials(name) {
        const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (parts.length === 0) return 'U';
        if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    function avatarToneForRole(role) {
        if (role === 'admin') return 'tc-avatar-ink';
        if (role === 'tutor') return 'tc-avatar-coral';
        return 'tc-avatar-teal';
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
                return 'tc-chip-coral text-capitalize';
            case 'tutor':
                return 'tc-chip-teal text-capitalize';
            default:
                return 'tc-chip text-capitalize';
        }
    }

    function statusBadgeClass(status) {
        return status === 'active'
            ? 'badge tc-badge-completed text-capitalize js-user-status-badge'
            : 'badge tc-badge-rejected text-capitalize js-user-status-badge';
    }

    function renderLoading() {
        const wrap = createEl('div');
        wrap.setAttribute('aria-hidden', 'true');

        // Desktop table skeleton
        const desktop = createEl('div', 'd-none d-md-block table-responsive');
        const table = createEl('table', 'table align-middle mb-0');
        const tbody = createEl('tbody');

        for (let i = 0; i < 5; i++) {
            const tr = createEl('tr');
            ['w-75', 'w-50', 'w-50', 'w-50', 'w-25'].forEach((w) => {
                const td = createEl('td');
                td.appendChild(createEl('span', `tc-skeleton tc-skeleton-line tc-skeleton-sm ${w}`));
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }
        table.appendChild(tbody);
        desktop.appendChild(table);
        wrap.appendChild(desktop);

        // Mobile card skeletons
        const mobile = createEl('div', 'd-md-none vstack gap-3');
        for (let i = 0; i < 3; i++) {
            const card = createEl('div', 'tc-admin-mobile-card');
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line w-50 mb-2'));
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-line tc-skeleton-sm w-75 mb-2'));
            card.appendChild(createEl('span', 'tc-skeleton tc-skeleton-pill'));
            mobile.appendChild(card);
        }
        wrap.appendChild(mobile);

        contentEl.replaceChildren(wrap);
        paginationNav.classList.add('d-none');
    }

    function renderEmptyState() {
        const box = createEl('div', 'tc-review-empty text-center py-5 px-3');
        const iconWrap = createEl('div', 'tc-state-icon mx-auto mb-3');
        const icon = createEl('i', 'bi bi-people');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);
        box.appendChild(iconWrap);
        box.appendChild(createEl('h3', 'tc-state-title h5 mb-1', 'No users found'));
        box.appendChild(createEl('p', 'small text-muted mb-3', 'Try clearing your search or changing the role and status filters.'));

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
            'alert tc-alert tc-alert-danger align-items-center justify-content-between flex-wrap gap-3 mb-0'
        );
        alert.setAttribute('role', 'alert');

        const left = createEl('div', 'd-flex align-items-start gap-2 flex-grow-1');
        const icon = createEl('i', 'bi bi-exclamation-triangle-fill tc-alert-icon');
        icon.setAttribute('aria-hidden', 'true');
        left.appendChild(icon);
        left.appendChild(createEl('div', 'tc-alert-body', message || 'Unable to load users.'));
        alert.appendChild(left);

        const retryBtn = createEl('button', 'btn btn-outline-secondary btn-sm flex-shrink-0', 'Retry');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', () => loadUsers(currentPage));
        alert.appendChild(retryBtn);

        contentEl.replaceChildren(alert);
        paginationNav.classList.add('d-none');
    }

    function buildActionControl(user, isMobile) {
        const isProtected = user.role === 'admin' || (currentAdminId !== null && Number(user.id) === Number(currentAdminId));
        if (isProtected) {
            const span = createEl('span', 'small text-muted d-inline-flex align-items-center gap-1');
            const lock = createEl('i', 'bi bi-shield-lock');
            lock.setAttribute('aria-hidden', 'true');
            span.appendChild(lock);
            span.appendChild(document.createTextNode('Protected'));
            return span;
        }

        const isSuspended = user.status === 'suspended';
        const btn = createEl(
            'button',
            isMobile
                ? (isSuspended
                    ? 'btn btn-outline-primary btn-sm w-100 js-reactivate-user-btn'
                    : 'btn btn-outline-secondary btn-sm tc-btn-danger-outline w-100 js-suspend-user-btn')
                : (isSuspended
                    ? 'btn btn-outline-primary btn-sm tc-slot-icon-btn js-reactivate-user-btn'
                    : 'btn btn-outline-secondary btn-sm tc-slot-icon-btn tc-btn-danger-outline js-suspend-user-btn')
        );
        btn.type = 'button';
        btn.setAttribute('data-user-id', String(user.id));
        btn.setAttribute('data-user-name', String(user.name || 'User'));
        btn.setAttribute('data-user-email', String(user.email || ''));
        btn.setAttribute('data-user-role', String(user.role || 'student'));

        const label = isSuspended ? 'Reactivate account' : 'Suspend account';
        btn.setAttribute('aria-label', label);
        if (!isMobile) {
            btn.setAttribute('data-bs-toggle', 'tooltip');
            btn.setAttribute('title', label);
        }

        const icon = createEl('i', isSuspended ? 'bi bi-person-check' : 'bi bi-person-slash');
        icon.setAttribute('aria-hidden', 'true');
        btn.appendChild(icon);
        if (isMobile) {
            btn.appendChild(createEl('span', '', isSuspended ? 'Reactivate' : 'Suspend'));
        }
        return btn;
    }

    function buildUserIdentity(user) {
        const wrap = createEl('div', 'd-flex align-items-center gap-2 min-w-0');
        const avatar = createEl('span', `tc-nav-avatar-placeholder ${avatarToneForRole(user.role)}`, getInitials(user.name));
        avatar.setAttribute('aria-hidden', 'true');
        wrap.appendChild(avatar);

        const text = createEl('div', 'min-w-0');
        text.appendChild(createEl('div', 'fw-semibold text-truncate', user.name || 'User'));
        text.appendChild(createEl('div', 'small text-muted text-truncate', user.email || ''));
        wrap.appendChild(text);
        return wrap;
    }

    function renderUsers(items) {
        const frag = document.createDocumentFragment();

        // 1. Desktop Table (>= 768px) with sticky header & hover rows
        const desktopWrap = createEl('div', 'd-none d-md-block table-responsive tc-admin-table-wrap');
        const table = createEl('table', 'table table-hover align-middle mb-0 tc-admin-table');

        const thead = createEl('thead');
        const hRow = createEl('tr');
        ['User', 'Role', 'Status', 'Joined', 'Actions'].forEach((label, idx) => {
            hRow.appendChild(createEl('th', idx === 4 ? 'text-end' : '', label));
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
            userTd.appendChild(buildUserIdentity(user));
            tr.appendChild(userTd);

            const roleTd = createEl('td');
            const roleWrap = createEl('div', 'd-flex flex-wrap align-items-center gap-1');
            roleWrap.appendChild(createEl('span', roleBadgeClass(user.role), user.role));
            if (user.role === 'tutor' && Number(user.verified) === 1) {
                roleWrap.appendChild(createEl('span', 'badge tc-badge-confirmed', 'Verified'));
            }
            roleTd.appendChild(roleWrap);
            tr.appendChild(roleTd);

            const statusTd = createEl('td', 'js-user-status-cell');
            statusTd.appendChild(createEl('span', statusBadgeClass(user.status), user.status));
            tr.appendChild(statusTd);

            tr.appendChild(createEl('td', 'small text-muted text-nowrap', formatDate(user.created_at)));

            const actionsTd = createEl('td', 'text-end js-user-actions-cell');
            actionsTd.appendChild(buildActionControl(user, false));
            tr.appendChild(actionsTd);

            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        desktopWrap.appendChild(table);
        frag.appendChild(desktopWrap);

        // 2. Mobile Stacked Cards (< 768px)
        const mobileWrap = createEl('div', 'd-md-none vstack gap-3');
        items.forEach((user) => {
            const card = createEl('article', `tc-admin-mobile-card${user.status === 'suspended' ? ' opacity-75' : ''}`);
            card.setAttribute('data-user-row', String(user.id));
            card.setAttribute('data-user-mobile', '1');
            card.setAttribute('data-user-role', String(user.role));
            card.setAttribute('data-user-name', String(user.name || 'User'));
            card.setAttribute('data-user-email', String(user.email || ''));

            const top = createEl('div', 'd-flex align-items-start justify-content-between gap-2 mb-2');
            top.appendChild(buildUserIdentity(user));
            const statusWrap = createEl('span', 'js-user-status-cell flex-shrink-0');
            statusWrap.appendChild(createEl('span', statusBadgeClass(user.status), user.status));
            top.appendChild(statusWrap);
            card.appendChild(top);

            const metaRow = createEl('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3');
            const badges = createEl('div', 'd-flex flex-wrap gap-1');
            badges.appendChild(createEl('span', roleBadgeClass(user.role), user.role));
            if (user.role === 'tutor' && Number(user.verified) === 1) {
                badges.appendChild(createEl('span', 'badge tc-badge-confirmed', 'Verified'));
            }
            metaRow.appendChild(badges);
            metaRow.appendChild(createEl('span', 'small text-muted', `Joined ${formatDate(user.created_at)}`));
            card.appendChild(metaRow);

            const actionWrap = createEl('div', 'js-user-actions-cell');
            actionWrap.appendChild(buildActionControl(user, true));
            card.appendChild(actionWrap);

            mobileWrap.appendChild(card);
        });
        frag.appendChild(mobileWrap);

        contentEl.replaceChildren(frag);
        initTooltips(contentEl);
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

        items.push(makeItem('Prev', Math.max(1, page - 1), page <= 1, false));
        if (totalPages <= 7) {
            for (let p = 1; p <= totalPages; p++) {
                items.push(makeItem(String(p), p, false, p === page));
            }
        } else {
            const windowPages = new Set([1, totalPages, page - 1, page, page + 1]);
            let lastAdded = 0;
            for (let p = 1; p <= totalPages; p++) {
                if (!windowPages.has(p)) continue;
                if (lastAdded && p - lastAdded > 1) items.push(makeItem('...', null, true, false));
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

    async function loadUsers(targetPage = 1, silent = false) {
        currentPage = Math.max(1, targetPage);
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        const params = new URLSearchParams();
        params.set('q', (searchInput?.value || '').trim());
        params.set('role', roleSelect?.value || '');
        params.set('status', statusSelect?.value || '');
        params.set('page', String(currentPage));

        if (!silent) {
            renderLoading();
        }

        try {
            const response = await fetch(buildUrl(`api/admin/users?${params.toString()}`), {
                method: 'GET',
                cache: 'no-store',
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

            renderUsers(items);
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
            confirmBtn.textContent = action === 'suspend' ? 'Suspend account' : 'Reactivate account';
        }
    }

    function updateUserInPlace(userId, updatedUser) {
        if (!userId || !updatedUser) return;
        const isSuspended = updatedUser.status === 'suspended';
        contentEl.querySelectorAll(`[data-user-row="${CSS.escape(String(userId))}"]`).forEach((el) => {
            el.classList.toggle('opacity-75', isSuspended);
            const isMobile = el.getAttribute('data-user-mobile') === '1';

            const statusCell = el.querySelector('.js-user-status-cell');
            if (statusCell) {
                statusCell.replaceChildren(createEl('span', statusBadgeClass(updatedUser.status), updatedUser.status));
            }
            const actionsCell = el.querySelector('.js-user-actions-cell');
            if (actionsCell) {
                actionsCell.replaceChildren(buildActionControl(updatedUser, isMobile));
                initTooltips(actionsCell);
            }
        });
    }

    document.addEventListener('click', (e) => {
        const suspendBtn = e.target.closest('.js-suspend-user-btn');
        const reactivateBtn = e.target.closest('.js-reactivate-user-btn');
        const btn = suspendBtn || reactivateBtn;
        if (!btn || isSubmitting) return;

        targetUserId = btn.getAttribute('data-user-id');
        targetAction = suspendBtn ? 'suspend' : 'reactivate';
        targetMeta = {
            name: btn.getAttribute('data-user-name') || 'this user',
            email: btn.getAttribute('data-user-email') || '',
            role: btn.getAttribute('data-user-role') || 'student',
        };

        if (modalTitleEl) {
            modalTitleEl.textContent = targetAction === 'suspend' ? 'Suspend user account' : 'Reactivate user account';
        }
        if (modalBodyEl) {
            modalBodyEl.textContent = targetAction === 'suspend'
                ? `Are you sure you want to suspend ${targetMeta.name}${targetMeta.email ? ` (${targetMeta.email})` : ''}?`
                : `Are you sure you want to reactivate ${targetMeta.name}${targetMeta.email ? ` (${targetMeta.email})` : ''}?`;
        }
        if (modalNoteEl) {
            modalNoteEl.textContent = targetAction === 'suspend'
                ? 'Suspended users are logged out immediately on their next request and cannot log in until reactivated.'
                : 'Reactivated users will regain full access to their account.';
        }
        if (confirmBtn) {
            confirmBtn.className = targetAction === 'suspend' ? 'btn btn-accent' : 'btn btn-primary';
            confirmBtn.textContent = targetAction === 'suspend' ? 'Suspend account' : 'Reactivate account';
        }

        getModal()?.show();
    });

    if (confirmBtn) {
        confirmBtn.addEventListener('click', async () => {
            if (isSubmitting || !targetUserId || !targetAction) return;
            isSubmitting = true;
            const userId = targetUserId;
            const action = targetAction;
            const meta = targetMeta || { name: 'User', email: '', role: 'student' };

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
                    name: meta.name,
                    email: meta.email,
                    role: meta.role,
                    status: action === 'suspend' ? 'suspended' : 'active',
                };
                updateUserInPlace(userId, updatedUser);
                notify(res?.message || (action === 'suspend' ? 'User account suspended.' : 'User account reactivated.'), 'success');
                targetUserId = null;
                targetAction = null;
                targetMeta = null;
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
    if (roleSelect) roleSelect.addEventListener('change', () => loadUsers(1));
    if (statusSelect) statusSelect.addEventListener('change', () => loadUsers(1));
    if (clearBtn) clearBtn.addEventListener('click', resetFilters);

    loadUsers(1);

    // Live sync: refresh users when returning to tab or every 15s while visible (skip while modal open)
    const syncUsers = () => {
        if (document.visibilityState !== 'visible') return;
        if (document.querySelector('.modal.show')) return;
        loadUsers(currentPage, true);
    };
    setInterval(syncUsers, 15000);
    document.addEventListener('visibilitychange', syncUsers);
    window.addEventListener('focus', syncUsers);
})();
