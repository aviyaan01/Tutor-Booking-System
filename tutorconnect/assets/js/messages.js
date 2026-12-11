/**
 * Booking-based chat thread controller:
 * - Auto-scrolls to newest messages
 * - Polls GET /api/messages/{id}?after=<lastId> every 5 seconds while tab is visible (pauses when hidden)
 * - Sends plain-text messages via POST /api/messages/{id} with CSRF + setButtonLoading
 * - Renders messages strictly via DOM textContent (no HTML, no auto-linking, no link previews)
 * - Handles Report message modal via POST /api/messages/{messageId}/report
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const listEl = document.getElementById('chatMessagesList');
        if (!listEl) return;

        const currentUserId = parseInt(listEl.dataset.currentUserId || '0', 10);
        const pollUrl = listEl.dataset.pollUrl || '';
        const sendUrl = listEl.dataset.sendUrl || '';
        const reportBaseUrl = (listEl.dataset.reportBaseUrl || '').replace(/\/$/, '');

        const formEl = document.getElementById('chatComposeForm');
        const inputEl = document.getElementById('chatMessageInput');
        const sendBtn = document.getElementById('chatSendBtn');
        const charCountEl = document.getElementById('chatCharCount');
        const disabledBanner = document.getElementById('chatDisabledBanner');

        let lastId = parseInt(listEl.dataset.lastId || '0', 10) || 0;
        let pollTimer = null;
        let pollInFlight = false;
        const renderedIds = new Set();

        listEl.querySelectorAll('[data-message-id]').forEach((row) => {
            const id = parseInt(row.getAttribute('data-message-id') || '0', 10);
            if (id > 0) renderedIds.add(id);
        });

        function scrollToBottom(force = false) {
            const nearBottom = (listEl.scrollHeight - listEl.scrollTop - listEl.clientHeight) < 120;
            if (force || nearBottom) {
                listEl.scrollTop = listEl.scrollHeight;
            }
        }

        function formatUtcTime(utcStr) {
            if (!utcStr) return '';
            const normalized = utcStr.includes('T') ? utcStr : utcStr.replace(' ', 'T') + 'Z';
            const d = new Date(normalized);
            if (Number.isNaN(d.getTime())) return utcStr;
            return d.toLocaleString(undefined, {
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        }

        function syncNavbarUnreadBadge(count) {
            const safeCount = Math.max(0, parseInt(String(count || 0), 10) || 0);
            const label = safeCount > 99 ? '99+' : String(safeCount);
            document.querySelectorAll('.js-messages-unread-badge').forEach((badge) => {
                badge.textContent = label;
                badge.classList.toggle('d-none', safeCount <= 0);
            });
        }

        function createMessageElement(msg) {
            const msgId = parseInt(String(msg.id || 0), 10);
            const isMine = parseInt(String(msg.sender_id || 0), 10) === currentUserId;

            const row = document.createElement('div');
            row.className = `tc-chat-row ${isMine ? 'tc-chat-row-mine' : 'tc-chat-row-theirs'}`;
            row.setAttribute('data-message-id', String(msgId));

            const bubble = document.createElement('div');
            bubble.className = `tc-chat-bubble ${isMine ? 'tc-chat-bubble-mine' : 'tc-chat-bubble-theirs'}`;

            // Strict plain text via textContent — no HTML, no link previews
            const bodyEl = document.createElement('div');
            bodyEl.className = 'tc-chat-body';
            bodyEl.textContent = String(msg.body || '');

            const metaEl = document.createElement('div');
            metaEl.className = 'tc-chat-meta';

            const timeEl = document.createElement('span');
            timeEl.textContent = formatUtcTime(String(msg.created_at || ''));
            metaEl.appendChild(timeEl);

            if (isMine) {
                const receiptEl = document.createElement('span');
                receiptEl.className = 'tc-chat-receipt js-chat-receipt';
                receiptEl.setAttribute('data-receipt-id', String(msgId));
                receiptEl.textContent = msg.read_at ? 'Seen' : 'Sent';
                metaEl.appendChild(receiptEl);
            } else {
                const reportBtn = document.createElement('button');
                reportBtn.type = 'button';
                reportBtn.className = 'btn btn-link tc-chat-report-btn js-report-message-btn';
                reportBtn.setAttribute('data-message-id', String(msgId));
                reportBtn.setAttribute('aria-label', 'Report message');
                reportBtn.setAttribute('title', 'Report message');

                const icon = document.createElement('i');
                icon.className = 'bi bi-flag';
                icon.setAttribute('aria-hidden', 'true');
                const label = document.createElement('span');
                label.textContent = 'Report';

                reportBtn.appendChild(icon);
                reportBtn.appendChild(label);
                metaEl.appendChild(reportBtn);
            }

            bubble.appendChild(bodyEl);
            bubble.appendChild(metaEl);
            row.appendChild(bubble);
            return row;
        }

        function appendMessages(items, forceScroll = false) {
            if (!Array.isArray(items) || items.length === 0) return;

            const emptyNotice = document.getElementById('chatEmptyNotice');
            if (emptyNotice) emptyNotice.remove();

            let added = 0;
            items.forEach((msg) => {
                const msgId = parseInt(String(msg.id || 0), 10);
                if (msgId <= 0 || renderedIds.has(msgId)) return;
                renderedIds.add(msgId);
                if (msgId > lastId) lastId = msgId;
                listEl.appendChild(createMessageElement(msg));
                added++;
            });

            if (added > 0) {
                listEl.dataset.lastId = String(lastId);
                scrollToBottom(forceScroll);
            }
        }

        function updateReadReceipts(latestReadOwnId) {
            const cutoff = parseInt(String(latestReadOwnId || 0), 10) || 0;
            if (cutoff <= 0) return;
            listEl.querySelectorAll('.js-chat-receipt').forEach((el) => {
                const id = parseInt(el.getAttribute('data-receipt-id') || '0', 10);
                if (id > 0 && id <= cutoff) {
                    el.textContent = 'Seen';
                }
            });
        }

        function setComposeDisabled(disabled) {
            if (disabledBanner) {
                disabledBanner.classList.toggle('d-none', !disabled);
            }
            if (inputEl) inputEl.disabled = disabled;
            if (sendBtn) sendBtn.disabled = disabled;
        }

        // Silent background polling (no global spinner)
        async function pollNewMessages() {
            if (pollInFlight || document.visibilityState !== 'visible' || !pollUrl) return;
            pollInFlight = true;
            try {
                const sep = pollUrl.includes('?') ? '&' : '?';
                const res = await fetch(`${pollUrl}${sep}after=${encodeURIComponent(String(lastId))}`, {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const payload = await res.json();
                if (!payload || !payload.success || !payload.data) return;

                if (Array.isArray(payload.data.messages) && payload.data.messages.length > 0) {
                    appendMessages(payload.data.messages, false);
                }
                if (typeof payload.data.unread_total === 'number') {
                    syncNavbarUnreadBadge(payload.data.unread_total);
                }
                if (typeof payload.data.latest_read_own_id === 'number') {
                    updateReadReceipts(payload.data.latest_read_own_id);
                }
                if (payload.data.partner_active === false) {
                    setComposeDisabled(true);
                }
            } catch (_) {
                // Silent failure on transient network drops; next 5s tick retries
            } finally {
                pollInFlight = false;
            }
        }

        function startPolling() {
            if (pollTimer !== null) return;
            pollTimer = window.setInterval(pollNewMessages, 5000);
        }

        function stopPolling() {
            if (pollTimer !== null) {
                window.clearInterval(pollTimer);
                pollTimer = null;
            }
        }

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollNewMessages();
                startPolling();
            } else {
                stopPolling();
            }
        });

        window.addEventListener('beforeunload', stopPolling);

        // Initial auto-scroll + start polling if tab is visible
        scrollToBottom(true);
        if (document.visibilityState === 'visible') {
            startPolling();
        }

        // Compose character count + Enter-to-send
        if (inputEl && charCountEl) {
            const updateCount = () => {
                charCountEl.textContent = `${inputEl.value.length} / 1000`;
            };
            inputEl.addEventListener('input', updateCount);
            updateCount();

            inputEl.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    if (formEl && !sendBtn?.disabled) {
                        formEl.requestSubmit();
                    }
                }
            });
        }

        if (formEl && inputEl && sendBtn) {
            formEl.addEventListener('submit', async (e) => {
                e.preventDefault();
                const text = inputEl.value.trim();
                if (!text) {
                    inputEl.focus();
                    return;
                }
                if (text.length > 1000) {
                    window.showToast?.('Message must be 1000 characters or fewer.', 'danger');
                    return;
                }

                window.setButtonLoading?.(sendBtn, true, 'Sending...');
                try {
                    const payload = await window.apiFetch(sendUrl, {
                        method: 'POST',
                        body: JSON.stringify({ body: text }),
                    });
                    if (payload?.data?.message) {
                        appendMessages([payload.data.message], true);
                    }
                    inputEl.value = '';
                    if (charCountEl) charCountEl.textContent = '0 / 1000';
                    inputEl.focus();
                } catch (_) {
                    // Error toast already shown by apiFetch (including 429 rate-limit message)
                } finally {
                    window.setButtonLoading?.(sendBtn, false);
                }
            });
        }

        // Report message modal
        const reportModalEl = document.getElementById('reportMessageModal');
        const reportFormEl = document.getElementById('reportMessageForm');
        const reportPreviewEl = document.getElementById('reportMessagePreview');
        const reportReasonEl = document.getElementById('reportMessageReasonSelect');
        const reportDetailsEl = document.getElementById('reportMessageDetailsInput');
        const reportErrorEl = document.getElementById('reportMessageError');
        const reportSubmitBtn = document.getElementById('submitReportMessageBtn');
        let activeReportMessageId = null;

        if (reportModalEl && reportFormEl) {
            const reportModal = window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(reportModalEl) : null;

            listEl.addEventListener('click', (e) => {
                const btn = e.target.closest('.js-report-message-btn');
                if (!btn) return;
                const msgId = parseInt(btn.getAttribute('data-message-id') || '0', 10);
                if (msgId <= 0) return;

                activeReportMessageId = msgId;
                const row = btn.closest('[data-message-id]');
                const bodyText = row?.querySelector('.tc-chat-body')?.textContent || '';
                if (reportPreviewEl) {
                    const snippet = bodyText.length > 180 ? `${bodyText.slice(0, 180)}…` : bodyText;
                    reportPreviewEl.textContent = snippet ? `"${snippet}"` : `Message #${msgId}`;
                }
                if (reportReasonEl) reportReasonEl.value = '';
                if (reportDetailsEl) reportDetailsEl.value = '';
                if (reportErrorEl) {
                    reportErrorEl.textContent = '';
                    reportErrorEl.classList.add('d-none');
                }
                reportModal?.show();
            });

            reportFormEl.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!activeReportMessageId || !reportBaseUrl) return;

                const reason = (reportReasonEl?.value || '').trim();
                const details = (reportDetailsEl?.value || '').trim();
                if (reason.length < 3) {
                    if (reportErrorEl) {
                        reportErrorEl.textContent = 'Please select a reason for reporting this message.';
                        reportErrorEl.classList.remove('d-none');
                    }
                    return;
                }

                if (reportErrorEl) {
                    reportErrorEl.textContent = '';
                    reportErrorEl.classList.add('d-none');
                }

                window.setButtonLoading?.(reportSubmitBtn, true, 'Submitting...');
                try {
                    const payload = await window.apiFetch(`${reportBaseUrl}/${activeReportMessageId}/report`, {
                        method: 'POST',
                        body: JSON.stringify({ reason, details }),
                        suppressErrorToast: true,
                    });
                    reportModal?.hide();
                    window.showToast?.(payload?.message || 'Message reported.', 'success');
                } catch (err) {
                    if (reportErrorEl) {
                        reportErrorEl.textContent = err?.message || 'Could not submit report. Please try again.';
                        reportErrorEl.classList.remove('d-none');
                    }
                } finally {
                    window.setButtonLoading?.(reportSubmitBtn, false);
                }
            });
        }
    });
})();
