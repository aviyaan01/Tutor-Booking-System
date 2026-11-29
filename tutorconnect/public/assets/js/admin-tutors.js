/**
 * Admin Tutors Verification: Approve, Reject (with notification message), and Unverify tutors
 * via Fetch endpoints POST /api/admin/tutors/{id}/verify and /reject.
 */

(function () {
    'use strict';

    const pendingList = document.getElementById('pendingTutorsList');
    const verifiedList = document.getElementById('verifiedTutorsList');
    const pendingEmpty = document.getElementById('pendingTutorsEmpty');
    const verifiedEmpty = document.getElementById('verifiedTutorsEmpty');
    const pendingBadge = document.getElementById('pendingTutorsBadge');
    const verifiedBadge = document.getElementById('verifiedTutorsBadge');
    const sidebarPendingBadge = document.getElementById('sidebarPendingBadge');

    const rejectModalEl = document.getElementById('rejectTutorModal');
    const rejectTutorNameEl = document.getElementById('rejectModalTutorName');
    const rejectReasonInput = document.getElementById('rejectReasonInput');
    const rejectReasonCount = document.getElementById('rejectReasonCount');
    const confirmRejectBtn = document.getElementById('confirmRejectTutorBtn');

    if (!pendingList || !verifiedList) return;

    let rejectTargetId = null;
    let rejectTargetCard = null;
    let isRejectSubmitting = false;

    function notify(message, type = 'success') {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
        }
    }

    function getRejectModal() {
        if (rejectModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            return bootstrap.Modal.getOrCreateInstance(rejectModalEl);
        }
        return null;
    }

    function syncCountsAndEmptyStates() {
        const pendingCount = pendingList.querySelectorAll('[data-tutor-card]').length;
        const verifiedCount = verifiedList.querySelectorAll('[data-tutor-card]').length;

        if (pendingBadge) pendingBadge.textContent = String(pendingCount);
        if (verifiedBadge) verifiedBadge.textContent = String(verifiedCount);

        if (sidebarPendingBadge) {
            sidebarPendingBadge.textContent = String(pendingCount);
            sidebarPendingBadge.classList.toggle('d-none', pendingCount === 0);
        }

        if (pendingEmpty) pendingEmpty.classList.toggle('d-none', pendingCount > 0);
        pendingList.classList.toggle('d-none', pendingCount === 0);

        if (verifiedEmpty) verifiedEmpty.classList.toggle('d-none', verifiedCount > 0);
        verifiedList.classList.toggle('d-none', verifiedCount === 0);
    }

    function setButtonSpinner(btn, labelText) {
        btn.dataset.prevHtml = btn.innerHTML;
        btn.disabled = true;
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-1';
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-hidden', 'true');
        btn.replaceChildren(spinner, document.createTextNode(labelText));
    }

    function restoreButton(btn) {
        btn.disabled = false;
        if (typeof btn.dataset.prevHtml === 'string') {
            btn.innerHTML = btn.dataset.prevHtml;
            delete btn.dataset.prevHtml;
        }
    }

    function setCardBusy(card, activeBtn, labelText) {
        card.dataset.busy = '1';
        card.querySelectorAll('button').forEach((b) => { b.disabled = true; });
        if (activeBtn) {
            setButtonSpinner(activeBtn, labelText);
        }
    }

    function clearCardBusy(card, activeBtn) {
        delete card.dataset.busy;
        card.querySelectorAll('button').forEach((b) => { b.disabled = false; });
        if (activeBtn) {
            restoreButton(activeBtn);
        }
    }

    function buildButton(className, iconClass, label, tutorId) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = className;
        btn.setAttribute('data-tutor-id', String(tutorId));
        const icon = document.createElement('i');
        icon.className = `${iconClass} me-1`;
        btn.appendChild(icon);
        btn.appendChild(document.createTextNode(label));
        return btn;
    }

    function moveCardToVerified(card, tutorId) {
        delete card.dataset.busy;
        const badge = card.querySelector('.js-tutor-status-badge');
        if (badge) {
            badge.className = 'badge bg-success js-tutor-status-badge';
            badge.textContent = 'Verified';
        }
        const actions = card.querySelector('.js-tutor-actions');
        if (actions) {
            const unverifyBtn = buildButton('btn btn-outline-warning btn-sm js-unverify-tutor-btn', 'bi bi-shield-x', 'Unverify', tutorId);
            actions.replaceChildren(unverifyBtn);
        }
        verifiedList.prepend(card);
        syncCountsAndEmptyStates();
    }

    function moveCardToPending(card, tutorId) {
        delete card.dataset.busy;
        const badge = card.querySelector('.js-tutor-status-badge');
        if (badge) {
            badge.className = 'badge bg-warning text-dark js-tutor-status-badge';
            badge.textContent = 'Pending Verification';
        }
        const actions = card.querySelector('.js-tutor-actions');
        if (actions) {
            const rejectBtn = buildButton('btn btn-outline-danger btn-sm js-reject-tutor-btn', 'bi bi-x-lg', 'Reject', tutorId);
            const approveBtn = buildButton('btn btn-success btn-sm js-approve-tutor-btn', 'bi bi-patch-check', 'Approve', tutorId);
            actions.replaceChildren(rejectBtn, approveBtn);
        }
        pendingList.prepend(card);
        syncCountsAndEmptyStates();
    }

    async function handleVerifyToggle(btn, verified) {
        const card = btn.closest('[data-tutor-card]');
        const tutorId = btn.getAttribute('data-tutor-id');
        if (!card || !tutorId || card.dataset.busy === '1') return;

        setCardBusy(card, btn, verified ? 'Approving...' : 'Unverifying...');

        try {
            const res = await window.apiFetch(`api/admin/tutors/${encodeURIComponent(tutorId)}/verify`, {
                method: 'POST',
                body: JSON.stringify({ verified, is_verified: verified }),
                suppressErrorToast: true,
            });

            if (verified) {
                moveCardToVerified(card, tutorId);
            } else {
                moveCardToPending(card, tutorId);
            }
            notify(res?.message || (verified ? 'Tutor approved and notified.' : 'Tutor unverified and notified.'), 'success');
        } catch (err) {
            clearCardBusy(card, btn);
            notify(err?.message || 'Unable to update tutor verification.', 'danger');
        }
    }

    document.addEventListener('click', (e) => {
        const approveBtn = e.target.closest('.js-approve-tutor-btn');
        if (approveBtn) {
            handleVerifyToggle(approveBtn, true);
            return;
        }

        const unverifyBtn = e.target.closest('.js-unverify-tutor-btn');
        if (unverifyBtn) {
            handleVerifyToggle(unverifyBtn, false);
            return;
        }

        const rejectBtn = e.target.closest('.js-reject-tutor-btn');
        if (rejectBtn) {
            const card = rejectBtn.closest('[data-tutor-card]');
            if (!card || card.dataset.busy === '1') return;

            rejectTargetId = rejectBtn.getAttribute('data-tutor-id');
            rejectTargetCard = card;

            if (rejectTutorNameEl) {
                rejectTutorNameEl.textContent = card.getAttribute('data-tutor-name') || 'Tutor';
            }
            if (rejectReasonInput) {
                rejectReasonInput.value = '';
            }
            if (rejectReasonCount) {
                rejectReasonCount.textContent = '0 / 200';
            }

            const modal = getRejectModal();
            if (modal) modal.show();
        }
    });

    if (rejectReasonInput && rejectReasonCount) {
        rejectReasonInput.addEventListener('input', () => {
            rejectReasonCount.textContent = `${rejectReasonInput.value.length} / 200`;
        });
    }

    if (confirmRejectBtn) {
        confirmRejectBtn.addEventListener('click', async () => {
            if (isRejectSubmitting || !rejectTargetId) return;
            isRejectSubmitting = true;
            setButtonSpinner(confirmRejectBtn, 'Sending...');

            const tutorId = rejectTargetId;
            const card = rejectTargetCard;
            const reason = rejectReasonInput ? rejectReasonInput.value.trim() : '';

            try {
                const res = await window.apiFetch(`api/admin/tutors/${encodeURIComponent(tutorId)}/reject`, {
                    method: 'POST',
                    body: JSON.stringify({ reason }),
                    suppressErrorToast: true,
                });

                getRejectModal()?.hide();

                if (card) {
                    const badge = card.querySelector('.js-tutor-status-badge');
                    if (badge) {
                        badge.className = 'badge bg-danger-subtle text-danger js-tutor-status-badge';
                        badge.textContent = 'Rejected (Notified)';
                    }
                }

                notify(res?.message || 'Tutor rejected and notified.', 'success');
                rejectTargetId = null;
                rejectTargetCard = null;
            } catch (err) {
                notify(err?.message || 'Unable to reject tutor application.', 'danger');
            } finally {
                restoreButton(confirmRejectBtn);
                isRejectSubmitting = false;
            }
        });
    }

    syncCountsAndEmptyStates();
})();
