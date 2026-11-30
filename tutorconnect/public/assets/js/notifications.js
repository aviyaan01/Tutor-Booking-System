/**
 * In-app notifications bell dropdown with unread badge, type icons, coral unread dot,
 * relative timestamps ("5 min ago"), "Mark all as read", and 20-second Fetch polling.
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

    function parseUtcDate(createdAt) {
        if (!createdAt) return null;
        const iso = String(createdAt).includes('T')
            ? String(createdAt)
            : String(createdAt).replace(' ', 'T') + 'Z';
        const d = new Date(iso);
        return Number.isNaN(d.getTime()) ? null : d;
    }

    function formatExactTimestamp(d, fallback) {
        if (!d) return String(fallback || '');
        return d.toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'UTC',
        }) + ' UTC';
    }

    function formatRelativeTime(createdAt) {
        const d = parseUtcDate(createdAt);
        if (!d) return String(createdAt || '');

        const diffSec = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
        if (diffSec < 60) return 'Just now';
        const diffMin = Math.floor(diffSec / 60);
        if (diffMin < 60) return `${diffMin} min ago`;
        const diffHr = Math.floor(diffMin / 60);
        if (diffHr < 24) return `${diffHr} ${diffHr === 1 ? 'hr' : 'hrs'} ago`;
        const diffDays = Math.floor(diffHr / 24);
        if (diffDays < 7) return `${diffDays} ${diffDays === 1 ? 'day' : 'days'} ago`;

        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    function getNotificationMeta(item) {
        const rawType = String(item.type || '').toLowerCase();
        const rawMsg = String(item.message || '').toLowerCase();
        const combined = `${rawType} ${rawMsg}`;

        if (combined.includes('confirm') || combined.includes('approved') || combined.includes('verified')) {
            return { icon: 'bi-check-circle-fill', tone: 'tc-notif-icon-success' };
        }
        if (combined.includes('reject') || combined.includes('cancel') || combined.includes('unverif')) {
            return { icon: 'bi-x-circle-fill', tone: 'tc-notif-icon-coral' };
        }
        if (combined.includes('complet')) {
            return { icon: 'bi-mortarboard-fill', tone: 'tc-notif-icon-teal' };
        }
        if (combined.includes('review') || combined.includes('rating')) {
            return { icon: 'bi-star-fill', tone: 'tc-notif-icon-amber' };
        }
        if (combined.includes('book') || combined.includes('request') || combined.includes('slot')) {
            return { icon: 'bi-calendar-plus-fill', tone: 'tc-notif-icon-teal' };
        }
        return { icon: 'bi-bell-fill', tone: 'tc-notif-icon-teal' };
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
            const empty = createEl('div', 'px-3 py-4 text-center');
            const iconWrap = createEl('div', 'tc-notif-empty-icon mx-auto mb-2');
            const icon = createEl('i', 'bi bi-bell-slash');
            icon.setAttribute('aria-hidden', 'true');
            iconWrap.appendChild(icon);
            empty.appendChild(iconWrap);
            empty.appendChild(createEl('div', 'fw-semibold small mb-1', 'All caught up'));
            empty.appendChild(createEl('div', 'text-muted small', 'You have no notifications yet.'));
            listEl.replaceChildren(empty);
            return;
        }

        const nodes = currentItems.map((item) => {
            const isUnread = !item.is_read;
            const meta = getNotificationMeta(item);
            const row = createEl(
                'button',
                `list-group-item list-group-item-action tc-notif-item text-start${isUnread ? ' is-unread' : ''}`
            );
            row.type = 'button';
            row.setAttribute('data-notification-id', String(item.id));

            const iconBox = createEl('span', `tc-notif-icon ${meta.tone}`);
            iconBox.setAttribute('aria-hidden', 'true');
            iconBox.appendChild(createEl('i', `bi ${meta.icon}`));

            const body = createEl('div', 'flex-grow-1 min-w-0');
            const msg = createEl('div', `tc-notif-msg${isUnread ? ' fw-semibold' : ''}`, item.message || '');
            const parsedDate = parseUtcDate(item.created_at);
            const time = createEl('div', 'tc-notif-time', formatRelativeTime(item.created_at));
            time.title = formatExactTimestamp(parsedDate, item.created_at);

            body.appendChild(msg);
            body.appendChild(time);

            row.appendChild(iconBox);
            row.appendChild(body);

            if (isUnread) {
                const dot = createEl('span', 'tc-notif-dot');
                dot.setAttribute('aria-label', 'Unread');
                row.appendChild(dot);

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
                markAllBtn.textContent = 'Mark all as read';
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
