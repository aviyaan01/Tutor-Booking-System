/**
 * Admin Verification Queue & Review Modal (/admin/verification).
 * - Tabs: Pending / Verified / Rejected / Expired
 * - Debounced search by name, email, or institution + 10-per-page pagination
 * - Review modal with tutor summary, badges, duplicate ID warnings, secure document viewer
 *   (GET /admin/verification/file/{docId}), and Approve / Reject / Revoke actions
 */

(function () {
    'use strict';

    const tabsWrap = document.getElementById('verifyQueueTabs');
    if (!tabsWrap) return;

    const searchInput = document.getElementById('verifyQueueSearch');
    const loadingEl = document.getElementById('verifyQueueLoading');
    const emptyEl = document.getElementById('verifyQueueEmpty');
    const emptyTitle = document.getElementById('verifyEmptyTitle');
    const emptyDesc = document.getElementById('verifyEmptyDesc');
    const tableWrap = document.getElementById('verifyQueueTableWrap');
    const tbody = document.getElementById('verifyQueueTbody');
    const pagWrap = document.getElementById('verifyQueuePaginationWrap');
    const pagMeta = document.getElementById('verifyQueuePageMeta');
    const pagList = document.getElementById('verifyQueuePagination');

    const countEls = {
        pending: document.getElementById('tabCountPending'),
        unverified: document.getElementById('tabCountUnverified'),
        verified: document.getElementById('tabCountVerified'),
        rejected: document.getElementById('tabCountRejected'),
        expired: document.getElementById('tabCountExpired'),
    };
    const sidebarPendingBadge = document.getElementById('sidebarPendingBadge');

    // Review Modal elements
    const modalEl = document.getElementById('adminVerifyReviewModal');
    const modalTitle = document.getElementById('adminVerifyReviewModalLabel');
    const modalLoading = document.getElementById('reviewModalLoading');
    const modalError = document.getElementById('reviewModalError');
    const modalContent = document.getElementById('reviewModalContent');
    const dupAlert = document.getElementById('reviewDuplicateAlert');
    const dupList = document.getElementById('reviewDuplicateList');
    const avatarWrap = document.getElementById('reviewAvatarWrap');
    const tutorNameEl = document.getElementById('reviewTutorName');
    const tutorEmailEl = document.getElementById('reviewTutorEmail');
    const tutorPhoneEl = document.getElementById('reviewTutorPhone');
    const badgesWrap = document.getElementById('reviewBadgesWrap');
    const statusText = document.getElementById('reviewStatusText');
    const typeText = document.getElementById('reviewTypeText');
    const instText = document.getElementById('reviewInstText');
    const instEmailText = document.getElementById('reviewInstEmailText');
    const studentValidText = document.getElementById('reviewStudentValidText');
    const adultText = document.getElementById('reviewAdultText');
    const rateModeText = document.getElementById('reviewRateModeText');
    const subjectsText = document.getElementById('reviewSubjectsText');
    const bioText = document.getElementById('reviewBioText');

    const pendingActions = document.getElementById('reviewPendingActions');
    const verifiedActions = document.getElementById('reviewVerifiedActions');
    const noActionsNote = document.getElementById('reviewNoActionsNote');
    const approveBtn = document.getElementById('reviewApproveBtn');
    const rejectReasonInput = document.getElementById('reviewRejectReason');
    const rejectError = document.getElementById('reviewRejectError');
    const rejectBtn = document.getElementById('reviewRejectBtn');
    const revokeReasonInput = document.getElementById('reviewRevokeReason');
    const revokeError = document.getElementById('reviewRevokeError');
    const revokeBtn = document.getElementById('reviewRevokeBtn');

    const docsListEl = document.getElementById('reviewDocsList');
    const docViewerBox = document.getElementById('reviewDocViewerBox');
    const docViewerTitle = document.getElementById('reviewDocViewerTitle');
    const docViewerOpenLink = document.getElementById('reviewDocViewerOpenLink');
    const docViewerBody = document.getElementById('reviewDocViewerBody');

    const DOC_LABELS = {
        teacher_id: 'Teacher ID card',
        student_id: 'Student ID card',
        selfie: 'Selfie with ID',
        certificate: 'Institution certificate',
    };

    const EMPTY_COPY = {
        pending: ['No pending verifications', 'You are all caught up! New tutor submissions will appear here for review.'],
        unverified: ['No unverified tutors', 'Newly signed-up tutors who have not submitted verification yet appear here.'],
        verified: ['No verified tutors found', 'Try adjusting your search query or approve pending submissions.'],
        rejected: ['No rejected submissions', 'Tutors whose verification was declined or revoked appear here.'],
        expired: ['No expired student verifications', 'Student tutors whose validity date has passed appear here.'],
    };

    let currentStatus = 'pending';
    let currentPage = 1;
    let currentQuery = '';
    let activeTutorId = null;
    let searchDebounce = null;
    let bsModal = null;

    function getModal() {
        if (!bsModal && modalEl && window.bootstrap) {
            bsModal = new window.bootstrap.Modal(modalEl);
        }
        return bsModal;
    }

    function initials(name) {
        const parts = String(name || 'T').trim().split(/\s+/).filter(Boolean);
        return ((parts[0]?.[0] || 'T') + (parts[1]?.[0] || '')).toUpperCase();
    }

    function formatDate(str) {
        if (!str) return '—';
        const d = new Date(String(str).replace(' ', 'T') + 'Z');
        if (Number.isNaN(d.getTime())) return String(str);
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function makeAvatarEl(item, sizeClass) {
        if (item.avatar_url) {
            const img = document.createElement('img');
            img.src = item.avatar_url;
            img.alt = item.name || 'Tutor';
            img.className = `${sizeClass} rounded-circle object-fit-cover border flex-shrink-0`;
            img.style.width = '40px';
            img.style.height = '40px';
            return img;
        }
        const span = document.createElement('span');
        span.className = 'tc-avatar-placeholder tc-avatar-teal flex-shrink-0';
        span.style.width = '40px';
        span.style.height = '40px';
        span.style.fontSize = '0.85rem';
        span.setAttribute('aria-hidden', 'true');
        span.textContent = initials(item.name);
        return span;
    }

    async function loadQueue() {
        loadingEl?.classList.remove('d-none');
        emptyEl?.classList.add('d-none');
        tableWrap?.classList.add('d-none');
        pagWrap?.classList.add('d-none');

        const qs = new URLSearchParams({
            status: currentStatus,
            page: String(currentPage),
        });
        if (currentQuery !== '') qs.set('q', currentQuery);

        try {
            const res = await window.apiFetch('/api/admin/verification?' + qs.toString(), { method: 'GET' });
            const data = res?.data || {};
            const items = Array.isArray(data.items) ? data.items : [];
            const counts = data.counts || {};

            Object.keys(countEls).forEach((k) => {
                if (countEls[k]) countEls[k].textContent = String(counts[k] ?? 0);
            });
            if (sidebarPendingBadge) {
                const pCnt = Number(counts.pending ?? 0);
                sidebarPendingBadge.textContent = String(pCnt);
                sidebarPendingBadge.classList.toggle('d-none', pCnt <= 0);
            }

            loadingEl?.classList.add('d-none');

            if (items.length === 0) {
                const [title, desc] = EMPTY_COPY[currentStatus] || EMPTY_COPY.pending;
                if (emptyTitle) emptyTitle.textContent = currentQuery ? 'No matching tutors' : title;
                if (emptyDesc) emptyDesc.textContent = currentQuery ? `No ${currentStatus} tutors matched "${currentQuery}".` : desc;
                emptyEl?.classList.remove('d-none');
                return;
            }

            renderRows(items);
            renderPagination(data.page || 1, data.total_pages || 1, data.total || items.length);
            tableWrap?.classList.remove('d-none');
        } catch (err) {
            loadingEl?.classList.add('d-none');
            if (emptyTitle) emptyTitle.textContent = 'Could not load queue';
            if (emptyDesc) emptyDesc.textContent = err?.message || 'Please try again.';
            emptyEl?.classList.remove('d-none');
        }
    }

    function renderRows(items) {
        if (!tbody) return;
        tbody.innerHTML = '';

        items.forEach((item) => {
            const tr = document.createElement('tr');

            // Tutor avatar + name + email
            const tdTutor = document.createElement('td');
            tdTutor.className = 'ps-4';
            const wrap = document.createElement('div');
            wrap.className = 'd-flex align-items-center gap-2';
            wrap.appendChild(makeAvatarEl(item, ''));
            const meta = document.createElement('div');
            meta.className = 'min-w-0';
            const nameDiv = document.createElement('div');
            nameDiv.className = 'fw-semibold small text-truncate';
            nameDiv.textContent = item.name || 'Tutor';
            const emailDiv = document.createElement('div');
            emailDiv.className = 'small text-body-secondary text-truncate';
            emailDiv.textContent = item.email || '';
            meta.appendChild(nameDiv);
            meta.appendChild(emailDiv);
            wrap.appendChild(meta);
            tdTutor.appendChild(wrap);

            // Type chip
            const tdType = document.createElement('td');
            const typeChip = document.createElement('span');
            typeChip.className = item.tutor_type === 'teacher' ? 'tc-chip tc-chip-teal' : 'tc-chip';
            typeChip.textContent = item.tutor_type_label || 'Unset';
            tdType.appendChild(typeChip);

            // Institution
            const tdInst = document.createElement('td');
            tdInst.className = 'small';
            tdInst.textContent = item.institution_name || 'Not specified';

            // Path (A/B)
            const tdPath = document.createElement('td');
            const pathChip = document.createElement('span');
            pathChip.className = item.path === 'Path A' ? 'tc-badge tc-badge-confirmed' : 'tc-badge tc-badge-pending';
            pathChip.textContent = item.path || '—';
            tdPath.appendChild(pathChip);

            // Submitted date
            const tdDate = document.createElement('td');
            tdDate.className = 'small text-body-secondary text-nowrap';
            tdDate.textContent = formatDate(item.submitted_at);

            // Action
            const tdAction = document.createElement('td');
            tdAction.className = 'text-end pe-4';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-primary';
            btn.textContent = currentStatus === 'pending' ? 'Review' : 'Inspect';
            btn.addEventListener('click', () => openReviewModal(item.user_id));
            tdAction.appendChild(btn);

            tr.appendChild(tdTutor);
            tr.appendChild(tdType);
            tr.appendChild(tdInst);
            tr.appendChild(tdPath);
            tr.appendChild(tdDate);
            tr.appendChild(tdAction);
            tbody.appendChild(tr);
        });
    }

    function renderPagination(page, totalPages, total) {
        if (!pagWrap || !pagList) return;
        if (pagMeta) {
            pagMeta.textContent = `Page ${page} of ${totalPages} (${total} tutor${total === 1 ? '' : 's'})`;
        }
        pagList.innerHTML = '';

        if (totalPages <= 1) {
            pagWrap.classList.remove('d-none');
            return;
        }

        const addItem = (label, targetPage, disabled, active) => {
            const li = document.createElement('li');
            li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'page-link';
            btn.textContent = label;
            if (!disabled && !active) {
                btn.addEventListener('click', () => {
                    currentPage = targetPage;
                    loadQueue();
                });
            }
            li.appendChild(btn);
            pagList.appendChild(li);
        };

        addItem('Prev', Math.max(1, page - 1), page <= 1, false);
        for (let p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p++) {
            addItem(String(p), p, false, p === page);
        }
        addItem('Next', Math.min(totalPages, page + 1), page >= totalPages, false);
        pagWrap.classList.remove('d-none');
    }

    async function openReviewModal(userId) {
        activeTutorId = userId;
        modalLoading?.classList.remove('d-none');
        modalError?.classList.add('d-none');
        modalContent?.classList.add('d-none');
        docViewerBox?.classList.add('d-none');
        if (docViewerBody) docViewerBody.innerHTML = '';
        if (rejectReasonInput) rejectReasonInput.value = '';
        if (revokeReasonInput) revokeReasonInput.value = '';
        rejectError?.classList.add('d-none');
        revokeError?.classList.add('d-none');

        getModal()?.show();

        try {
            const res = await window.apiFetch(`/api/admin/verification/${userId}`, { method: 'GET' });
            const data = res?.data || {};
            populateModal(data);
            modalLoading?.classList.add('d-none');
            modalContent?.classList.remove('d-none');
        } catch (err) {
            modalLoading?.classList.add('d-none');
            if (modalError) {
                modalError.textContent = err?.message || 'Could not load tutor details.';
                modalError.classList.remove('d-none');
            }
        }
    }

    function populateModal(data) {
        const tutor = data.tutor || {};
        const badges = data.badges || {};
        const docs = Array.isArray(data.documents) ? data.documents : [];
        const dups = Array.isArray(data.duplicate_warnings) ? data.duplicate_warnings : [];

        if (modalTitle) modalTitle.textContent = `Review: ${tutor.name || 'Tutor'}`;
        if (avatarWrap) {
            avatarWrap.innerHTML = '';
            avatarWrap.appendChild(makeAvatarEl(tutor, ''));
        }
        if (tutorNameEl) tutorNameEl.textContent = tutor.name || '';
        if (tutorEmailEl) tutorEmailEl.textContent = tutor.email || '';
        if (tutorPhoneEl) tutorPhoneEl.textContent = tutor.phone ? `Phone: ${tutor.phone}` : 'Phone: not set';

        // Badges
        if (badgesWrap) {
            badgesWrap.innerHTML = '';
            const addBadge = (label, ok) => {
                const sp = document.createElement('span');
                sp.className = ok ? 'tc-status-chip tc-status-chip-done' : 'tc-status-chip tc-status-chip-todo';
                const ic = document.createElement('i');
                ic.className = ok ? 'bi bi-check-circle-fill' : 'bi bi-hourglass-split';
                ic.setAttribute('aria-hidden', 'true');
                sp.appendChild(ic);
                sp.appendChild(document.createTextNode(label));
                badgesWrap.appendChild(sp);
            };
            if (badges.fully_verified) addBadge('Fully verified', true);
            addBadge(badges.email_verified ? 'Email verified' : 'Email unverified', !!badges.email_verified);
            addBadge(badges.phone_verified ? 'Phone verified' : 'Phone unverified', !!badges.phone_verified);
            addBadge(badges.institution_verified ? 'Institution verified' : 'Institution pending', !!badges.institution_verified);
        }

        if (statusText) statusText.textContent = String(tutor.verification_status || 'unverified').toUpperCase();
        if (typeText) typeText.textContent = tutor.tutor_type === 'student' ? 'Student tutor' : (tutor.tutor_type === 'teacher' ? 'Teacher' : 'Not set');
        if (instText) instText.textContent = tutor.institution_name || 'Not specified';
        if (instEmailText) {
            instEmailText.textContent = tutor.institution_email
                ? `${tutor.institution_email}${tutor.institution_email_verified_at ? ' (verified)' : ''}`
                : '—';
        }
        if (studentValidText) studentValidText.textContent = tutor.student_valid_until || '—';
        if (adultText) adultText.textContent = tutor.is_adult_confirmed ? 'Yes (18+)' : 'No';
        if (rateModeText) {
            const rateLabel = window.formatMoney ? window.formatMoney(tutor.hourly_rate || 0) : `৳${Number(tutor.hourly_rate || 0).toFixed(0)}`;
            rateModeText.textContent = `${rateLabel}/hr · ${tutor.mode || 'online'}`;
        }
        if (subjectsText) {
            const subNames = Array.isArray(tutor.subjects) ? tutor.subjects.map((s) => s.name).filter(Boolean) : [];
            subjectsText.textContent = subNames.length ? subNames.join(', ') : 'None listed';
        }
        if (bioText) bioText.textContent = tutor.bio || 'No bio provided.';

        // Red duplicate warning
        if (dupAlert && dupList) {
            if (dups.length > 0) {
                dupList.innerHTML = '';
                dups.forEach((d) => {
                    const line = document.createElement('div');
                    line.textContent = `Document #${d.doc_id} (${DOC_LABELS[d.doc_type] || d.doc_type}, ending ${d.id_last4 || '****'}) matches user #${d.other_user_id} (${d.other_user_name} — ${d.other_user_email}).`;
                    dupList.appendChild(line);
                });
                dupAlert.classList.remove('d-none');
            } else {
                dupAlert.classList.add('d-none');
            }
        }

        // Actions visibility
        const st = String(tutor.verification_status || '');
        pendingActions?.classList.toggle('d-none', st !== 'pending');
        verifiedActions?.classList.toggle('d-none', st !== 'verified');
        noActionsNote?.classList.toggle('d-none', st === 'pending' || st === 'verified');

        // Documents list
        if (docsListEl) {
            docsListEl.innerHTML = '';
            if (docs.length === 0) {
                const p = document.createElement('p');
                p.className = 'small text-body-secondary mb-0';
                p.textContent = 'No uploaded identity documents (Path A or no files submitted).';
                docsListEl.appendChild(p);
            } else {
                docs.forEach((doc) => {
                    const row = document.createElement('div');
                    row.className = 'tc-doc-row d-flex flex-wrap align-items-center justify-content-between gap-2';

                    const left = document.createElement('div');
                    const t = document.createElement('div');
                    t.className = 'fw-semibold small';
                    t.textContent = DOC_LABELS[doc.doc_type] || doc.doc_type;
                    if (doc.has_duplicate) {
                        const warn = document.createElement('span');
                        warn.className = 'badge bg-danger ms-2';
                        warn.textContent = 'Duplicate ID';
                        t.appendChild(warn);
                    }
                    const m = document.createElement('div');
                    m.className = 'small text-body-secondary';
                    m.textContent = `Uploaded ${formatDate(doc.created_at)}` + (doc.id_last4 ? ` · ID ****${doc.id_last4}` : '');
                    left.appendChild(t);
                    left.appendChild(m);

                    const right = document.createElement('div');
                    right.className = 'd-flex align-items-center gap-2';
                    const badge = document.createElement('span');
                    badge.className = 'tc-status-chip ' + (
                        doc.status === 'approved' ? 'tc-status-chip-done'
                            : (doc.status === 'rejected' ? 'tc-status-chip-rejected' : 'tc-status-chip-pending')
                    );
                    badge.textContent = doc.status.charAt(0).toUpperCase() + doc.status.slice(1);
                    right.appendChild(badge);

                    if (doc.has_file && doc.view_url) {
                        const viewBtn = document.createElement('button');
                        viewBtn.type = 'button';
                        viewBtn.className = 'btn btn-sm btn-outline-primary';
                        viewBtn.textContent = 'View file';
                        viewBtn.addEventListener('click', () => openDocInViewer(doc));
                        right.appendChild(viewBtn);
                    } else {
                        const purged = document.createElement('span');
                        purged.className = 'small text-body-secondary';
                        purged.textContent = 'File deleted';
                        right.appendChild(purged);
                    }

                    row.appendChild(left);
                    row.appendChild(right);
                    docsListEl.appendChild(row);
                });
            }
        }
    }

    function openDocInViewer(doc) {
        if (!docViewerBox || !docViewerBody || !doc.view_url) return;
        if (docViewerTitle) {
            docViewerTitle.textContent = `${DOC_LABELS[doc.doc_type] || doc.doc_type} (Document #${doc.id})`;
        }
        if (docViewerOpenLink) {
            docViewerOpenLink.href = doc.view_url;
        }
        docViewerBody.innerHTML = '';

        if (doc.mime_kind === 'pdf') {
            const iframe = document.createElement('iframe');
            iframe.src = doc.view_url;
            iframe.title = 'Verification PDF preview';
            iframe.style.width = '100%';
            iframe.style.height = '420px';
            iframe.style.border = '0';
            docViewerBody.appendChild(iframe);
        } else {
            const img = document.createElement('img');
            img.src = doc.view_url;
            img.alt = 'Verification document preview';
            img.className = 'img-fluid rounded';
            img.style.maxHeight = '420px';
            docViewerBody.appendChild(img);
        }

        docViewerBox.classList.remove('d-none');
    }

    // Approve handler
    approveBtn?.addEventListener('click', async () => {
        if (!activeTutorId) return;
        const origHtml = approveBtn.innerHTML;
        approveBtn.disabled = true;
        approveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Approving...';
        try {
            const res = await window.apiFetch(`/api/admin/verification/${activeTutorId}/approve`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            window.showToast(res.message || 'Tutor approved.', 'success');
            getModal()?.hide();
            loadQueue();
        } catch (_) {
            // apiFetch shows toast
        } finally {
            approveBtn.disabled = false;
            approveBtn.innerHTML = origHtml;
        }
    });

    // Reject handler
    rejectBtn?.addEventListener('click', async () => {
        if (!activeTutorId || !rejectReasonInput) return;
        const reason = rejectReasonInput.value.trim();
        if (reason.length < 5 || reason.length > 255) {
            if (rejectError) {
                rejectError.textContent = 'Please enter a rejection reason between 5 and 255 characters.';
                rejectError.classList.remove('d-none');
            }
            rejectReasonInput.focus();
            return;
        }
        rejectError?.classList.add('d-none');

        const origHtml = rejectBtn.innerHTML;
        rejectBtn.disabled = true;
        rejectBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Rejecting...';
        try {
            const res = await window.apiFetch(`/api/admin/verification/${activeTutorId}/reject`, {
                method: 'POST',
                body: JSON.stringify({ reason }),
            });
            window.showToast(res.message || 'Tutor rejected.', 'success');
            getModal()?.hide();
            loadQueue();
        } catch (err) {
            if (rejectError) {
                rejectError.textContent = err?.message || 'Could not reject tutor.';
                rejectError.classList.remove('d-none');
            }
        } finally {
            rejectBtn.disabled = false;
            rejectBtn.innerHTML = origHtml;
        }
    });

    // Revoke handler
    revokeBtn?.addEventListener('click', async () => {
        if (!activeTutorId || !revokeReasonInput) return;
        const reason = revokeReasonInput.value.trim();
        if (reason.length < 5 || reason.length > 255) {
            if (revokeError) {
                revokeError.textContent = 'Please enter a revocation reason between 5 and 255 characters.';
                revokeError.classList.remove('d-none');
            }
            revokeReasonInput.focus();
            return;
        }
        revokeError?.classList.add('d-none');

        const origHtml = revokeBtn.innerHTML;
        revokeBtn.disabled = true;
        revokeBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Revoking...';
        try {
            const res = await window.apiFetch(`/api/admin/verification/${activeTutorId}/revoke`, {
                method: 'POST',
                body: JSON.stringify({ reason }),
            });
            window.showToast(res.message || 'Tutor verification revoked.', 'success');
            getModal()?.hide();
            loadQueue();
        } catch (err) {
            if (revokeError) {
                revokeError.textContent = err?.message || 'Could not revoke tutor.';
                revokeError.classList.remove('d-none');
            }
        } finally {
            revokeBtn.disabled = false;
            revokeBtn.innerHTML = origHtml;
        }
    });

    // Tab clicks
    tabsWrap.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-queue-status]');
        if (!btn) return;
        const nextStatus = btn.dataset.queueStatus || 'pending';
        if (nextStatus === currentStatus) return;

        tabsWrap.querySelectorAll('button[data-queue-status]').forEach((b) => {
            b.classList.toggle('active', b === btn);
            b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
        });
        currentStatus = nextStatus;
        currentPage = 1;
        loadQueue();
    });

    // Search input
    searchInput?.addEventListener('input', () => {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => {
            currentQuery = searchInput.value.trim();
            currentPage = 1;
            loadQueue();
        }, 250);
    });

    loadQueue();

    // Live sync: refresh verification queue when returning to tab or every 15s while visible (skip while modal open)
    const syncQueue = () => {
        if (document.visibilityState !== 'visible') return;
        if (document.querySelector('.modal.show')) return;
        loadQueue();
    };
    setInterval(syncQueue, 15000);
    document.addEventListener('visibilitychange', syncQueue);
    window.addEventListener('focus', syncQueue);
})();
