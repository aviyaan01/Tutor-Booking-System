/**
 * In-app notifications bell dropdown with unread badge and 20-second Fetch polling.
 * Automatically pauses polling while document.hidden is true and resumes on visibilitychange.
 */

(function () {
    'use strict';

    const dropdownEl = document.getElementById('notificationsDropdown');
    const bellBtn = document.getElementById('notificationsBellBtn');
    const badgeEl = document.getElementById('notificationsUnreadBadge');
    const listEl = document.getElementById('notificationsList');
    const markAllBtn = document.getElementById('notificationsMarkAllBtn');

    if (!dropdownEl || !bellBtn || !badgeEl || !listEl) {
        return;
    }

    const POLL_INTERVAL_MS = 20000;
    let pollTimer = null;
    let isFetching = false;
    let currentItems = [];
    let currentUnreadCount = 0;

    function getBaseUrl() {
        const meta = document.querySelector('meta[name="base-url"]');
        return (meta?.getAttribute('content') || '').replace(/\/+$/, '');
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta?.getAttribute('content') || '';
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

    function formatTimestamp(createdAt) {
        if (!createdAt) return '';
        const iso = String(createdAt).includes('T')
            ? String(createdAt)
            : String(createdAt).replace(' ', 'T') + 'Z';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) {
            return String(createdAt);
        }
        return d.toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'UTC',
        }) + ' UTC';
    }

    function updateBadge(unreadCount) {
        currentUnreadCount = Math.max(0, Number(unreadCount) || 0);
        if (currentUnreadCount > 0) {
            badgeEl.textContent = currentUnreadCount > 99 ? '99+' : String(currentUnreadCount);
            badgeEl.classList.remove('d-none');
            if (markAllBtn) {
                markAllBtn.classList.remove('d-none');
            }
        } else {
            badgeEl.textContent = '0';
            badgeEl.classList.add('d-none');
            if (markAllBtn) {
                markAllBtn.classList.add('d-none');
            }
        }
    }

    function renderNotifications(items) {
        currentItems = Array.isArray(items) ? items : [];

        if (currentItems.length === 0) {
            const empty = createEl(
                'div',
                'px-3 py-4 text-center text-body-secondary small',
                'You have no notifications yet.'
            );
            listEl.replaceChildren(empty);
            return;
        }

        const nodes = currentItems.map((item) => {
            const isUnread = !item.is_read;
            const row = createEl(
                'button',
                `list-group-item list-group-item-action text-start px-3 py-2 border-0 border-bottom${isUnread ? ' bg-primary-subtle' : ''}`
            );
            row.type = 'button';
            row.setAttribute('data-notification-id', String(item.id));

            const top = createEl('div', 'd-flex align-items-start justify-content-between gap-2');
            const msg = createEl('div', `small${isUnread ? ' fw-semibold' : ''}`, item.message || '');
            top.appendChild(msg);

            if (isUnread) {
                const dot = createEl('span', 'badge bg-primary rounded-pill flex-shrink-0 mt-1', 'New');
                top.appendChild(dot);
            }

            const time = createEl('div', 'text-body-secondary mt-1', formatTimestamp(item.created_at));
            time.style.fontSize = '0.75rem';

            row.appendChild(top);
            row.appendChild(time);

            if (isUnread) {
                row.addEventListener('click', () => {
                    markRead(item.id);
                });
            }

            return row;
        });

        listEl.replaceChildren(...nodes);
    }

    async function fetchNotifications() {
        if (document.hidden || isFetching) {
            return;
        }

        isFetching = true;
        try {
            const response = await fetch(buildUrl('api/notifications'), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();
            if (!payload || !payload.success || !payload.data) {
                return;
            }

            updateBadge(payload.data.unread_count);
            renderNotifications(payload.data.items);
        } catch (_) {
            // Keep polling resilient without noisy toast spam on transient network drops.
        } finally {
            isFetching = false;
        }
    }

    async function markRead(notificationId = null) {
        if (notificationId === null && markAllBtn) {
            markAllBtn.disabled = true;
            const spinner = createEl('span', 'spinner-border spinner-border-sm me-1');
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            markAllBtn.replaceChildren(spinner, document.createTextNode('Updating...'));
        }

        try {
            const body = notificationId !== null ? { id: notificationId } : {};
            const response = await fetch(buildUrl('api/notifications/read'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': getCsrfToken(),
                },
                body: JSON.stringify(body),
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();
            if (!payload || !payload.success || !payload.data) {
                return;
            }

            currentItems = currentItems.map((item) => {
                if (notificationId === null || Number(item.id) === Number(notificationId)) {
                    return { ...item, is_read: true };
                }
                return item;
            });

            updateBadge(payload.data.unread_count);
            renderNotifications(currentItems);
        } catch (_) {
            // Ignore transient failure; next poll will reconcile state.
        } finally {
            if (notificationId === null && markAllBtn) {
                markAllBtn.disabled = false;
                markAllBtn.textContent = 'Mark all read';
            }
        }
    }

    function startPolling() {
        if (pollTimer !== null || document.hidden) {
            return;
        }
        pollTimer = window.setInterval(() => {
            if (!document.hidden) {
                fetchNotifications();
            }
        }, POLL_INTERVAL_MS);
    }

    function stopPolling() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopPolling();
        } else {
            fetchNotifications();
            startPolling();
        }
    });

    bellBtn.addEventListener('click', () => {
        fetchNotifications();
    });

    if (markAllBtn) {
        markAllBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            markRead(null);
        });
    }

    if (!document.hidden) {
        fetchNotifications();
        startPolling();
    }
})();
