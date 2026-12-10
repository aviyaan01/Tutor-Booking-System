/**
 * Tutor Lesson Management & Video Uploader:
 * - Client-side MP4 / 300 MB / 2K (2560x1440 orientation-aware) metadata check using a hidden <video> element
 * - XHR upload with real progress bar, percentage, Cancel button, and CSRF header
 * - Drag-and-drop & up/down arrow reordering via POST /api/courses/{id}/lessons/reorder
 * - Inline Free Preview switch, Edit Lesson modal (with optional video replacement), and Delete modal
 */

(function () {
    'use strict';

    const workspace = document.getElementById('lessonsWorkspace');
    if (!workspace) return;

    const courseId = workspace.dataset.courseId;
    const maxBytes = parseInt(workspace.dataset.maxBytes || String(300 * 1024 * 1024), 10);
    const maxWidth = parseInt(workspace.dataset.maxWidth || '2560', 10);
    const maxHeight = parseInt(workspace.dataset.maxHeight || '1440', 10);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';

    const lessonsList = document.getElementById('lessonsList');
    const emptyState = document.getElementById('lessonsEmptyState');
    const lessonCountText = document.getElementById('lessonCountText');
    const lessonCountUnit = document.getElementById('lessonCountUnit');
    const reorderStatus = document.getElementById('reorderStatus');

    function buildUrl(path) {
        const clean = path.replace(/^\/+/, '');
        return baseUrl ? `${baseUrl}/${clean}` : `/${clean}`;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatDuration(seconds) {
        const sec = Math.round(Number(seconds || 0));
        if (!Number.isFinite(sec) || sec <= 0) return '—';
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
    }

    function formatSize(bytes) {
        const b = Number(bytes || 0);
        if (b <= 0) return '0 MB';
        const mb = b / (1024 * 1024);
        if (mb < 1) return `${Math.round(b / 1024)} KB`;
        return `${mb.toFixed(1)} MB`;
    }

    function resolutionLabel(w, h) {
        if (!w || !h) return 'Video';
        return `${Math.min(w, h)}p`;
    }

    function updateLessonCount() {
        const count = lessonsList ? lessonsList.querySelectorAll('.tc-lesson-row').length : 0;
        if (lessonCountText) lessonCountText.textContent = String(count);
        if (lessonCountUnit) lessonCountUnit.textContent = count === 1 ? 'lesson' : 'lessons';
        if (lessonsList) lessonsList.classList.toggle('d-none', count === 0);
        if (emptyState) emptyState.classList.toggle('d-none', count > 0);
    }

    function renumberRows() {
        if (!lessonsList) return;
        const rows = Array.from(lessonsList.querySelectorAll('.tc-lesson-row'));
        rows.forEach((row, idx) => {
            const posEl = row.querySelector('[data-lesson-pos]');
            if (posEl) posEl.textContent = String(idx + 1);
            const upBtn = row.querySelector('.js-move-up');
            const downBtn = row.querySelector('.js-move-down');
            if (upBtn) upBtn.disabled = idx === 0;
            if (downBtn) downBtn.disabled = idx === rows.length - 1;
        });
    }

    function setBtnSpinner(btn, loading, text) {
        if (typeof window.setButtonLoading === 'function') {
            window.setButtonLoading(btn, loading, text || 'Working...');
        }
    }

    /**
     * Inspect an MP4 video file client-side before upload:
     * - extension & MIME check (mp4)
     * - size <= 300 MB
     * - hidden <video> + URL.createObjectURL to read videoWidth, videoHeight, duration
     * - orientation-aware 2K check (longer <= 2560, shorter <= 1440)
     */
    function inspectVideoFile(file) {
        return new Promise((resolve) => {
            if (!file) {
                resolve({ ok: false, message: 'Please choose an MP4 video file.' });
                return;
            }

            const nameLower = (file.name || '').toLowerCase();
            const isMp4Ext = nameLower.endsWith('.mp4');
            const isMp4Type = !file.type || file.type === 'video/mp4';
            if (!isMp4Ext || !isMp4Type) {
                resolve({ ok: false, message: 'Only MP4 video files (.mp4) are supported.' });
                return;
            }

            if (file.size <= 0) {
                resolve({ ok: false, message: 'The selected video file is empty.' });
                return;
            }
            if (file.size > maxBytes) {
                const maxMb = Math.round(maxBytes / (1024 * 1024));
                resolve({ ok: false, message: `Video file is too large (${formatSize(file.size)}). Max allowed is ${maxMb} MB.` });
                return;
            }

            const video = document.createElement('video');
            video.preload = 'metadata';
            video.muted = true;
            const objectUrl = URL.createObjectURL(file);

            const cleanup = () => {
                video.removeAttribute('src');
                video.load();
                URL.revokeObjectURL(objectUrl);
            };

            video.onloadedmetadata = () => {
                const width = Number(video.videoWidth || 0);
                const height = Number(video.videoHeight || 0);
                const duration = Number.isFinite(video.duration) ? Math.round(video.duration) : 0;
                cleanup();

                if (width <= 0 || height <= 0) {
                    resolve({ ok: false, message: 'Could not read video dimensions. Please choose a valid MP4 video file.' });
                    return;
                }

                const longer = Math.max(width, height);
                const shorter = Math.min(width, height);
                const maxLong = Math.max(maxWidth, maxHeight);
                const maxShort = Math.min(maxWidth, maxHeight);

                if (longer > maxLong || shorter > maxShort) {
                    const tier = (longer >= 3840 || shorter >= 2160) ? ' (4K)' : '';
                    resolve({
                        ok: false,
                        message: `This video is ${width}x${height}${tier}. Max allowed is ${maxWidth}x${maxHeight} (2K). Please export at 1440p or lower.`,
                    });
                    return;
                }

                resolve({
                    ok: true,
                    width,
                    height,
                    duration,
                    size: file.size,
                });
            };

            video.onerror = () => {
                cleanup();
                resolve({ ok: false, message: 'Could not read this MP4 video. Make sure it is a valid H.264/MP4 file.' });
            };

            video.src = objectUrl;
        });
    }

    /**
     * Upload a FormData payload via XMLHttpRequest with progress callback & abort support.
     */
    function uploadWithXhr(url, formData, { onProgress, onXhr }) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            if (typeof onXhr === 'function') {
                onXhr(xhr);
            }

            xhr.open('POST', buildUrl(url), true);
            xhr.timeout = 15 * 60 * 1000;
            xhr.setRequestHeader('X-CSRF-Token', csrfToken);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            xhr.upload.onprogress = (evt) => {
                if (evt.lengthComputable && typeof onProgress === 'function') {
                    const pct = Math.min(100, Math.round((evt.loaded / evt.total) * 100));
                    onProgress(pct);
                }
            };

            xhr.onload = () => {
                const rawText = String(xhr.responseText || '').trim();
                let payload = null;
                if (rawText !== '') {
                    try {
                        payload = JSON.parse(rawText);
                    } catch (_) {
                        // If php.ini display_errors=On prepended a startup warning (e.g. POST Content-Length exceeds limit),
                        // extract the trailing JSON envelope if present.
                        const jsonIdx = rawText.lastIndexOf('{"success":');
                        if (jsonIdx !== -1) {
                            try {
                                payload = JSON.parse(rawText.slice(jsonIdx));
                            } catch (_) {
                                payload = null;
                            }
                        }
                    }
                }

                if (xhr.status >= 200 && xhr.status < 300 && payload && payload.success) {
                    resolve(payload);
                    return;
                }

                let msg = payload && typeof payload.message === 'string' && payload.message.trim() !== ''
                    ? payload.message.trim()
                    : '';

                if (!msg) {
                    if (xhr.status === 419) {
                        msg = 'Your session expired, refresh the page';
                    } else if (xhr.status === 413 || /POST Content-Length|exceeds the limit/i.test(rawText)) {
                        msg = 'This file is larger than the server upload limit. Ask the site admin to raise post_max_size and upload_max_filesize.';
                    } else if (rawText === '') {
                        msg = `Empty response from server (HTTP ${xhr.status || 'unknown'}). Please try again.`;
                    } else {
                        msg = `Server returned an unexpected response (HTTP ${xhr.status || 'unknown'}). Please try again.`;
                    }
                }

                const err = new Error(msg);
                err.status = xhr.status;
                err.errorCode = payload?.data?.error_code || '';
                reject(err);
            };

            xhr.onerror = () => {
                const err = new Error('Upload interrupted');
                err.networkOrTimeout = true;
                err.status = 0;
                reject(err);
            };
            xhr.ontimeout = () => {
                const err = new Error('Upload interrupted');
                err.networkOrTimeout = true;
                err.status = 0;
                reject(err);
            };
            xhr.onabort = () => {
                const err = new Error('Upload cancelled.');
                err.aborted = true;
                reject(err);
            };

            xhr.send(formData);
        });
    }

    function buildLessonRowEl(lesson, index) {
        const lid = Number(lesson.id);
        const w = Number(lesson.width || 0);
        const h = Number(lesson.height || 0);
        const isPreview = Boolean(lesson.is_free_preview);
        const desc = lesson.description || '';

        const article = document.createElement('article');
        article.className = 'tc-lesson-row p-3 rounded-3';
        article.draggable = true;
        article.dataset.lessonId = String(lid);
        article.dataset.lessonTitle = lesson.title || '';
        article.dataset.lessonDescription = desc;
        article.dataset.lessonPreview = isPreview ? '1' : '0';

        article.innerHTML = `
            <div class="d-flex align-items-start gap-3">
                <div class="d-flex flex-column align-items-center gap-1 pt-1">
                    <span class="tc-lesson-drag-handle" title="Drag to reorder" aria-hidden="true">
                        <i class="bi bi-grip-vertical"></i>
                    </span>
                    <span class="tc-lesson-pos small fw-bold" data-lesson-pos>${index + 1}</span>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                        <h3 class="h6 fw-bold mb-0 text-truncate" data-lesson-title-text>${escapeHtml(lesson.title)}</h3>
                        <div class="d-flex align-items-center gap-1">
                            <span class="tc-chip tc-chip-teal" data-lesson-res-badge title="${w}x${h}">${escapeHtml(resolutionLabel(w, h))}</span>
                        </div>
                    </div>
                    <p class="small text-body-secondary mb-2${desc ? '' : ' d-none'}" data-lesson-desc-text>${escapeHtml(desc)}</p>
                    <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mb-2">
                        <span>
                            <i class="bi bi-clock me-1" aria-hidden="true"></i>
                            <span data-lesson-duration>${escapeHtml(formatDuration(lesson.duration_seconds))}</span>
                        </span>
                        <span>
                            <i class="bi bi-hdd me-1" aria-hidden="true"></i>
                            <span data-lesson-size>${escapeHtml(formatSize(lesson.file_size))}</span>
                        </span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input js-toggle-preview" type="checkbox" role="switch" id="previewSwitch${lid}" data-lesson-id="${lid}"${isPreview ? ' checked' : ''}>
                            <label class="form-check-label small" for="previewSwitch${lid}">Free preview</label>
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary js-move-up" data-lesson-id="${lid}" aria-label="Move lesson up" title="Move up">
                                <i class="bi bi-arrow-up" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-move-down" data-lesson-id="${lid}" aria-label="Move lesson down" title="Move down">
                                <i class="bi bi-arrow-down" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary js-edit-lesson" data-lesson-id="${lid}" aria-label="Edit lesson" title="Edit lesson">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger js-delete-lesson" data-lesson-id="${lid}" aria-label="Delete lesson" title="Delete lesson">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>`;
        return article;
    }

    function updateRowFromLesson(row, lesson) {
        if (!row || !lesson) return;
        const w = Number(lesson.width || 0);
        const h = Number(lesson.height || 0);
        const isPreview = Boolean(lesson.is_free_preview);
        const desc = lesson.description || '';

        row.dataset.lessonTitle = lesson.title || '';
        row.dataset.lessonDescription = desc;
        row.dataset.lessonPreview = isPreview ? '1' : '0';

        const titleEl = row.querySelector('[data-lesson-title-text]');
        if (titleEl) titleEl.textContent = lesson.title || '';

        const descEl = row.querySelector('[data-lesson-desc-text]');
        if (descEl) {
            descEl.textContent = desc;
            descEl.classList.toggle('d-none', !desc);
        }

        const resEl = row.querySelector('[data-lesson-res-badge]');
        if (resEl) {
            resEl.textContent = resolutionLabel(w, h);
            resEl.title = `${w}x${h}`;
        }

        const durEl = row.querySelector('[data-lesson-duration]');
        if (durEl) durEl.textContent = formatDuration(lesson.duration_seconds);

        const sizeEl = row.querySelector('[data-lesson-size]');
        if (sizeEl) sizeEl.textContent = formatSize(lesson.file_size);

        const previewToggle = row.querySelector('.js-toggle-preview');
        if (previewToggle) previewToggle.checked = isPreview;
    }

    // -------------------------------------------------------------------------
    // 1. Add Lesson Form + Client 2K Check + XHR Progress
    // -------------------------------------------------------------------------
    const addForm = document.getElementById('addLessonForm');
    const titleInput = document.getElementById('lessonTitle');
    const videoInput = document.getElementById('lessonVideoFile');
    const widthInput = document.getElementById('lessonVideoWidth');
    const heightInput = document.getElementById('lessonVideoHeight');
    const durationInput = document.getElementById('lessonVideoDuration');
    const metaPreview = document.getElementById('videoMetaPreview');
    const metaDetails = document.getElementById('videoMetaDetails');
    const clientError = document.getElementById('videoClientError');
    const clientErrorText = document.getElementById('videoClientErrorText');
    const progressWrap = document.getElementById('uploadProgressWrap');
    const progressBar = document.getElementById('uploadProgressBar');
    const progressPct = document.getElementById('uploadProgressPct');
    const cancelUploadBtn = document.getElementById('cancelUploadBtn');
    const serverErrorBox = document.getElementById('uploadServerError');
    const addSubmitBtn = document.getElementById('addLessonSubmitBtn');

    let addVideoValid = false;
    let activeAddXhr = null;

    function clearUploadServerError() {
        if (!serverErrorBox) return;
        serverErrorBox.classList.add('d-none');
        serverErrorBox.replaceChildren();
    }

    function showUploadServerError(message, actionType) {
        if (!serverErrorBox) return;
        const wrap = document.createElement('div');
        wrap.className = 'tc-action-error tc-action-error-danger';
        const row = document.createElement('div');
        row.className = 'd-flex align-items-start gap-2';

        const icon = document.createElement('i');
        icon.className = 'bi bi-exclamation-circle-fill text-danger mt-1 flex-shrink-0';
        icon.setAttribute('aria-hidden', 'true');

        const body = document.createElement('div');
        body.className = 'min-w-0 flex-grow-1 small';

        const msgEl = document.createElement('div');
        msgEl.className = 'fw-semibold';
        msgEl.textContent = message;
        body.appendChild(msgEl);

        if (actionType === 'refresh' || actionType === 'retry') {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-primary tc-touch-btn mt-2';
            if (actionType === 'refresh') {
                btn.textContent = 'Refresh';
                btn.addEventListener('click', () => window.location.reload());
            } else {
                btn.textContent = 'Retry';
                btn.addEventListener('click', () => {
                    clearUploadServerError();
                    addForm?.requestSubmit();
                });
            }
            body.appendChild(btn);
        }

        row.append(icon, body);
        wrap.appendChild(row);
        serverErrorBox.replaceChildren(wrap);
        serverErrorBox.classList.remove('d-none');
    }

    function resetAddVideoState() {
        addVideoValid = false;
        if (widthInput) widthInput.value = '0';
        if (heightInput) heightInput.value = '0';
        if (durationInput) durationInput.value = '';
        if (metaPreview) metaPreview.classList.add('d-none');
        if (clientError) clientError.classList.add('d-none');
        clearUploadServerError();
    }

    videoInput?.addEventListener('change', async () => {
        resetAddVideoState();
        const file = videoInput.files?.[0];
        if (!file) return;

        const check = await inspectVideoFile(file);
        if (!check.ok) {
            addVideoValid = false;
            if (clientError && clientErrorText) {
                clientErrorText.textContent = check.message;
                clientError.classList.remove('d-none');
            }
            videoInput.value = '';
            return;
        }

        addVideoValid = true;
        if (widthInput) widthInput.value = String(check.width);
        if (heightInput) heightInput.value = String(check.height);
        if (durationInput) durationInput.value = String(check.duration);

        if (metaPreview && metaDetails) {
            metaDetails.textContent = `${check.width}x${check.height} (${resolutionLabel(check.width, check.height)}) • ${formatDuration(check.duration)} • ${formatSize(check.size)}`;
            metaPreview.classList.remove('d-none');
        }
    });

    cancelUploadBtn?.addEventListener('click', () => {
        if (activeAddXhr) {
            activeAddXhr.abort();
        }
    });

    addForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const titleVal = (titleInput?.value || '').trim();
        if (titleVal.length < 3 || titleVal.length > 150) {
            titleInput?.classList.add('is-invalid');
            titleInput?.focus();
            return;
        }
        titleInput?.classList.remove('is-invalid');

        const file = videoInput?.files?.[0];
        if (!file || !addVideoValid) {
            if (clientError && clientErrorText) {
                clientErrorText.textContent = 'Please select a valid MP4 video (max 2560x1440, 300 MB).';
                clientError.classList.remove('d-none');
            }
            return;
        }

        const formData = new FormData(addForm);
        if (!document.getElementById('lessonFreePreview')?.checked) {
            formData.set('is_free_preview', '0');
        }

        setBtnSpinner(addSubmitBtn, true, 'Uploading...');
        clearUploadServerError();
        if (progressWrap) progressWrap.classList.remove('d-none');
        if (progressBar) {
            progressBar.style.width = '0%';
            progressBar.setAttribute('aria-valuenow', '0');
        }
        if (progressPct) progressPct.textContent = '0%';

        try {
            const res = await uploadWithXhr(`/api/courses/${courseId}/lessons`, formData, {
                onXhr: (xhr) => { activeAddXhr = xhr; },
                onProgress: (pct) => {
                    if (progressBar) {
                        progressBar.style.width = `${pct}%`;
                        progressBar.setAttribute('aria-valuenow', String(pct));
                    }
                    if (progressPct) progressPct.textContent = `${pct}%`;
                },
            });

            const lesson = res?.data?.lesson;
            if (lesson && lessonsList) {
                const count = lessonsList.querySelectorAll('.tc-lesson-row').length;
                lessonsList.appendChild(buildLessonRowEl(lesson, count));
                updateLessonCount();
                renumberRows();
            }

            addForm.reset();
            resetAddVideoState();
            window.showToast(res.message || 'Lesson uploaded successfully.', 'success');
        } catch (err) {
            if (err?.aborted) {
                window.showToast('Upload cancelled.', 'info');
            } else if (err?.status === 419) {
                showUploadServerError('Your session expired, refresh the page', 'refresh');
                window.showToast('Your session expired, refresh the page', 'danger');
            } else if (err?.networkOrTimeout) {
                showUploadServerError('Upload interrupted', 'retry');
                window.showToast('Upload interrupted', 'danger');
            } else {
                const msg = err?.message || 'Could not upload lesson.';
                showUploadServerError(msg, null);
                window.showToast(msg, 'danger');
            }
        } finally {
            activeAddXhr = null;
            setBtnSpinner(addSubmitBtn, false);
            if (progressWrap) progressWrap.classList.add('d-none');
        }
    });

    // -------------------------------------------------------------------------
    // 2. Reorder (Drag-and-Drop + Up/Down Buttons)
    // -------------------------------------------------------------------------
    async function persistOrder() {
        if (!lessonsList) return;
        const ids = Array.from(lessonsList.querySelectorAll('.tc-lesson-row'))
            .map((el) => parseInt(el.dataset.lessonId || '0', 10))
            .filter((n) => n > 0);

        if (ids.length === 0) return;

        renumberRows();
        if (reorderStatus) reorderStatus.classList.remove('d-none');
        try {
            const res = await window.apiFetch(`/api/courses/${courseId}/lessons/reorder`, {
                method: 'POST',
                body: JSON.stringify({ lesson_ids: ids }),
            });
            window.showToast(res.message || 'Lesson order saved.', 'success');
        } catch (_) {
            // apiFetch shows error toast
        } finally {
            if (reorderStatus) reorderStatus.classList.add('d-none');
        }
    }

    let draggedRow = null;
    if (lessonsList) {
        lessonsList.addEventListener('dragstart', (event) => {
            const row = event.target.closest('.tc-lesson-row');
            if (!row) return;
            draggedRow = row;
            row.classList.add('is-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', row.dataset.lessonId || '');
        });

        lessonsList.addEventListener('dragend', () => {
            if (draggedRow) draggedRow.classList.remove('is-dragging');
            lessonsList.querySelectorAll('.is-drag-over').forEach((el) => el.classList.remove('is-drag-over'));
            draggedRow = null;
        });

        lessonsList.addEventListener('dragover', (event) => {
            event.preventDefault();
            const target = event.target.closest('.tc-lesson-row');
            if (!target || !draggedRow || target === draggedRow) return;
            lessonsList.querySelectorAll('.is-drag-over').forEach((el) => el.classList.remove('is-drag-over'));
            target.classList.add('is-drag-over');
        });

        lessonsList.addEventListener('drop', (event) => {
            event.preventDefault();
            const target = event.target.closest('.tc-lesson-row');
            if (!target || !draggedRow || target === draggedRow) return;
            target.classList.remove('is-drag-over');

            const rows = Array.from(lessonsList.querySelectorAll('.tc-lesson-row'));
            const dragIdx = rows.indexOf(draggedRow);
            const targetIdx = rows.indexOf(target);
            if (dragIdx < targetIdx) {
                target.after(draggedRow);
            } else {
                target.before(draggedRow);
            }
            persistOrder();
        });
    }

    // -------------------------------------------------------------------------
    // 3. Inline Free Preview Toggle, Move Up/Down, Edit & Delete Modals
    // -------------------------------------------------------------------------
    const editModalEl = document.getElementById('editLessonModal');
    const editForm = document.getElementById('editLessonForm');
    const editIdInput = document.getElementById('editLessonId');
    const editTitleInput = document.getElementById('editLessonTitle');
    const editDescInput = document.getElementById('editLessonDescription');
    const editPreviewInput = document.getElementById('editLessonFreePreview');
    const editVideoInput = document.getElementById('editLessonVideoFile');
    const editWidthInput = document.getElementById('editVideoWidth');
    const editHeightInput = document.getElementById('editVideoHeight');
    const editDurationInput = document.getElementById('editVideoDuration');
    const editMetaPreview = document.getElementById('editVideoMetaPreview');
    const editMetaDetails = document.getElementById('editVideoMetaDetails');
    const editClientError = document.getElementById('editVideoClientError');
    const editClientErrorText = document.getElementById('editVideoClientErrorText');
    const editProgressWrap = document.getElementById('editUploadProgressWrap');
    const editProgressBar = document.getElementById('editUploadProgressBar');
    const editProgressPct = document.getElementById('editUploadProgressPct');
    const cancelEditUploadBtn = document.getElementById('cancelEditUploadBtn');
    const saveEditBtn = document.getElementById('saveEditLessonBtn');

    const deleteModalEl = document.getElementById('deleteLessonModal');
    const deleteTitleEl = document.getElementById('deleteLessonTitle');
    const confirmDeleteBtn = document.getElementById('confirmDeleteLessonBtn');

    const editModal = (editModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) ? new bootstrap.Modal(editModalEl) : null;
    const deleteModal = (deleteModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) ? new bootstrap.Modal(deleteModalEl) : null;

    let pendingDeleteLessonId = null;
    let editVideoValid = true;
    let activeEditXhr = null;

    function resetEditVideoState() {
        editVideoValid = true;
        if (editVideoInput) editVideoInput.value = '';
        if (editWidthInput) editWidthInput.value = '0';
        if (editHeightInput) editHeightInput.value = '0';
        if (editDurationInput) editDurationInput.value = '';
        if (editMetaPreview) editMetaPreview.classList.add('d-none');
        if (editClientError) editClientError.classList.add('d-none');
        if (editProgressWrap) editProgressWrap.classList.add('d-none');
    }

    lessonsList?.addEventListener('change', async (event) => {
        const toggle = event.target.closest('.js-toggle-preview');
        if (!toggle) return;
        const lessonId = toggle.dataset.lessonId;
        const newVal = toggle.checked;
        const row = toggle.closest('.tc-lesson-row');
        toggle.disabled = true;

        try {
            const res = await window.apiFetch(`/api/courses/${courseId}/lessons/${lessonId}/update`, {
                method: 'POST',
                body: JSON.stringify({ is_free_preview: newVal }),
            });
            if (row) row.dataset.lessonPreview = newVal ? '1' : '0';
            window.showToast(res.message || 'Preview setting updated.', 'success');
        } catch (_) {
            toggle.checked = !newVal;
        } finally {
            toggle.disabled = false;
        }
    });

    lessonsList?.addEventListener('click', (event) => {
        const upBtn = event.target.closest('.js-move-up');
        if (upBtn) {
            const row = upBtn.closest('.tc-lesson-row');
            const prev = row?.previousElementSibling;
            if (row && prev) {
                prev.before(row);
                persistOrder();
            }
            return;
        }

        const downBtn = event.target.closest('.js-move-down');
        if (downBtn) {
            const row = downBtn.closest('.tc-lesson-row');
            const next = row?.nextElementSibling;
            if (row && next) {
                next.after(row);
                persistOrder();
            }
            return;
        }

        const editBtn = event.target.closest('.js-edit-lesson');
        if (editBtn) {
            const row = editBtn.closest('.tc-lesson-row');
            if (!row) return;
            resetEditVideoState();
            if (editIdInput) editIdInput.value = row.dataset.lessonId || '';
            if (editTitleInput) {
                editTitleInput.value = row.dataset.lessonTitle || '';
                editTitleInput.classList.remove('is-invalid');
            }
            if (editDescInput) editDescInput.value = row.dataset.lessonDescription || '';
            if (editPreviewInput) editPreviewInput.checked = row.dataset.lessonPreview === '1';
            editModal?.show();
            return;
        }

        const delBtn = event.target.closest('.js-delete-lesson');
        if (delBtn) {
            const row = delBtn.closest('.tc-lesson-row');
            if (!row) return;
            pendingDeleteLessonId = row.dataset.lessonId || null;
            if (deleteTitleEl) deleteTitleEl.textContent = row.dataset.lessonTitle || 'this lesson';
            deleteModal?.show();
        }
    });

    editVideoInput?.addEventListener('change', async () => {
        if (editMetaPreview) editMetaPreview.classList.add('d-none');
        if (editClientError) editClientError.classList.add('d-none');
        const file = editVideoInput.files?.[0];
        if (!file) {
            editVideoValid = true;
            return;
        }

        const check = await inspectVideoFile(file);
        if (!check.ok) {
            editVideoValid = false;
            if (editClientError && editClientErrorText) {
                editClientErrorText.textContent = check.message;
                editClientError.classList.remove('d-none');
            }
            editVideoInput.value = '';
            return;
        }

        editVideoValid = true;
        if (editWidthInput) editWidthInput.value = String(check.width);
        if (editHeightInput) editHeightInput.value = String(check.height);
        if (editDurationInput) editDurationInput.value = String(check.duration);
        if (editMetaPreview && editMetaDetails) {
            editMetaDetails.textContent = `Replacement: ${check.width}x${check.height} (${resolutionLabel(check.width, check.height)}) • ${formatDuration(check.duration)} • ${formatSize(check.size)}`;
            editMetaPreview.classList.remove('d-none');
        }
    });

    cancelEditUploadBtn?.addEventListener('click', () => {
        if (activeEditXhr) activeEditXhr.abort();
    });

    editForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const lessonId = editIdInput?.value;
        if (!lessonId) return;

        const titleVal = (editTitleInput?.value || '').trim();
        if (titleVal.length < 3 || titleVal.length > 150) {
            editTitleInput?.classList.add('is-invalid');
            editTitleInput?.focus();
            return;
        }
        editTitleInput?.classList.remove('is-invalid');

        const hasReplacementVideo = Boolean(editVideoInput?.files?.[0]);
        if (hasReplacementVideo && !editVideoValid) {
            return;
        }

        const formData = new FormData(editForm);
        formData.set('is_free_preview', editPreviewInput?.checked ? '1' : '0');

        setBtnSpinner(saveEditBtn, true, hasReplacementVideo ? 'Uploading...' : 'Saving...');
        if (hasReplacementVideo && editProgressWrap) {
            editProgressWrap.classList.remove('d-none');
            if (editProgressBar) editProgressBar.style.width = '0%';
            if (editProgressPct) editProgressPct.textContent = '0%';
        }

        try {
            const res = await uploadWithXhr(`/api/courses/${courseId}/lessons/${lessonId}/update`, formData, {
                onXhr: (xhr) => { activeEditXhr = xhr; },
                onProgress: (pct) => {
                    if (editProgressBar) {
                        editProgressBar.style.width = `${pct}%`;
                        editProgressBar.setAttribute('aria-valuenow', String(pct));
                    }
                    if (editProgressPct) editProgressPct.textContent = `${pct}%`;
                },
            });

            const updated = res?.data?.lesson;
            const row = lessonsList?.querySelector(`.tc-lesson-row[data-lesson-id="${lessonId}"]`);
            if (row && updated) {
                updateRowFromLesson(row, updated);
            }
            editModal?.hide();
            window.showToast(res.message || 'Lesson updated.', 'success');
        } catch (err) {
            if (err?.aborted) {
                window.showToast('Upload cancelled.', 'info');
            } else {
                window.showToast(err?.message || 'Could not update lesson.', 'danger');
            }
        } finally {
            activeEditXhr = null;
            setBtnSpinner(saveEditBtn, false);
            if (editProgressWrap) editProgressWrap.classList.add('d-none');
        }
    });

    confirmDeleteBtn?.addEventListener('click', async () => {
        if (!pendingDeleteLessonId) return;
        const lessonId = pendingDeleteLessonId;
        setBtnSpinner(confirmDeleteBtn, true, 'Deleting...');

        try {
            const res = await window.apiFetch(`/api/courses/${courseId}/lessons/${lessonId}/delete`, {
                method: 'POST',
            });
            const row = lessonsList?.querySelector(`.tc-lesson-row[data-lesson-id="${lessonId}"]`);
            row?.remove();
            updateLessonCount();
            renumberRows();
            deleteModal?.hide();
            window.showToast(res.message || 'Lesson deleted.', 'success');
        } catch (_) {
            deleteModal?.hide();
        } finally {
            setBtnSpinner(confirmDeleteBtn, false);
            pendingDeleteLessonId = null;
        }
    });

    // Initial button state for move-up/move-down
    renumberRows();
})();
