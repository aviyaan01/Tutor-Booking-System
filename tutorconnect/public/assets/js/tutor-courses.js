/**
 * Tutor Course Management client interactions:
 * - Course list actions (Submit for review, Unpublish, Delete with confirmation modal)
 *   using window.apiFetch, inline button spinners, toasts, and in-place DOM updates.
 * - Create / Edit course form: Free/Paid toggle, live thumbnail preview,
 *   character counters, and client-side validation.
 */

(function () {
    'use strict';

    const STATUS_META = {
        draft: { label: 'Draft', cls: 'tc-badge-neutral', icon: 'bi-pencil-square' },
        pending: { label: 'Pending review', cls: 'tc-badge-pending', icon: 'bi-hourglass-split' },
        published: { label: 'Published', cls: 'tc-badge-confirmed', icon: 'bi-check-circle-fill' },
        rejected: { label: 'Rejected', cls: 'tc-badge-cancelled', icon: 'bi-x-circle-fill' },
    };

    function setBtnSpinner(btn, loading, loadingText) {
        if (!btn) return;
        if (loading) {
            if (!btn.dataset.origHtml) {
                btn.dataset.origHtml = btn.innerHTML;
            }
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${loadingText || 'Working...'}`;
        } else {
            btn.disabled = false;
            if (btn.dataset.origHtml) {
                btn.innerHTML = btn.dataset.origHtml;
            }
        }
    }

    function updateCourseCardStatus(card, newStatus) {
        if (!card) return;
        const meta = STATUS_META[newStatus] || STATUS_META.draft;
        card.dataset.courseStatus = newStatus;

        const pill = card.querySelector('[data-status-pill]');
        if (pill) {
            pill.classList.remove('tc-badge-neutral', 'tc-badge-pending', 'tc-badge-confirmed', 'tc-badge-cancelled');
            pill.classList.add(meta.cls);
            const icon = pill.querySelector('i');
            if (icon) {
                icon.className = `bi ${meta.icon} me-1`;
            }
            const label = pill.querySelector('[data-status-label]');
            if (label) {
                label.textContent = meta.label;
            }
        }

        const submitBtn = card.querySelector('[data-action-submit]');
        const unpublishBtn = card.querySelector('[data-action-unpublish]');
        const rejectBanner = card.querySelector('[data-reject-banner]');

        if (submitBtn) {
            submitBtn.classList.toggle('d-none', !(newStatus === 'draft' || newStatus === 'rejected'));
        }
        if (unpublishBtn) {
            unpublishBtn.classList.toggle('d-none', newStatus !== 'published');
        }
        if (rejectBanner && newStatus !== 'rejected') {
            rejectBanner.remove();
        }
    }

    // -------------------------------------------------------------------------
    // 1. Course List Page (/tutor/courses)
    // -------------------------------------------------------------------------
    const grid = document.getElementById('tutorCoursesGrid');
    const emptyState = document.getElementById('tutorCoursesEmpty');
    const deleteModalEl = document.getElementById('deleteCourseModal');
    const deleteTitleEl = document.getElementById('deleteCourseTitle');
    const confirmDeleteBtn = document.getElementById('confirmDeleteCourseBtn');
    let pendingDeleteId = null;
    let deleteModal = null;

    if (deleteModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        deleteModal = new bootstrap.Modal(deleteModalEl);
    }

    if (grid) {
        grid.addEventListener('click', async (event) => {
            const submitBtn = event.target.closest('.js-course-submit');
            if (submitBtn) {
                const courseId = submitBtn.dataset.courseId;
                const card = submitBtn.closest('[data-course-id]');
                setBtnSpinner(submitBtn, true, 'Submitting...');
                try {
                    const res = await window.apiFetch(`/api/courses/${courseId}/submit`, { method: 'POST' });
                    const updatedStatus = res?.data?.course?.status || 'pending';
                    updateCourseCardStatus(card, updatedStatus);
                    window.showToast(res.message || 'Course submitted for review.', 'success');
                } catch (_) {
                    // Error toast already displayed by apiFetch
                } finally {
                    setBtnSpinner(submitBtn, false);
                }
                return;
            }

            const unpublishBtn = event.target.closest('.js-course-unpublish');
            if (unpublishBtn) {
                const courseId = unpublishBtn.dataset.courseId;
                const card = unpublishBtn.closest('[data-course-id]');
                setBtnSpinner(unpublishBtn, true, 'Unpublishing...');
                try {
                    const res = await window.apiFetch(`/api/courses/${courseId}/unpublish`, { method: 'POST' });
                    const updatedStatus = res?.data?.course?.status || 'draft';
                    updateCourseCardStatus(card, updatedStatus);
                    window.showToast(res.message || 'Course unpublished.', 'success');
                } catch (_) {
                    // Error toast already displayed by apiFetch
                } finally {
                    setBtnSpinner(unpublishBtn, false);
                }
                return;
            }

            const deleteBtn = event.target.closest('.js-course-delete');
            if (deleteBtn) {
                pendingDeleteId = deleteBtn.dataset.courseId;
                if (deleteTitleEl) {
                    deleteTitleEl.textContent = deleteBtn.dataset.courseTitle || 'this course';
                }
                if (deleteModal) {
                    deleteModal.show();
                }
            }
        });
    }

    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', async () => {
            if (!pendingDeleteId) return;
            const courseId = pendingDeleteId;
            setBtnSpinner(confirmDeleteBtn, true, 'Deleting...');
            try {
                const res = await window.apiFetch(`/api/courses/${courseId}/delete`, { method: 'POST' });
                if (deleteModal) {
                    deleteModal.hide();
                }
                const col = grid?.querySelector(`[data-course-col="${courseId}"]`);
                if (col) {
                    col.remove();
                }
                if (grid && grid.querySelectorAll('[data-course-col]').length === 0) {
                    grid.classList.add('d-none');
                    if (emptyState) {
                        emptyState.classList.remove('d-none');
                    }
                }
                window.showToast(res.message || 'Course deleted.', 'success');
            } catch (_) {
                if (deleteModal) {
                    deleteModal.hide();
                }
            } finally {
                setBtnSpinner(confirmDeleteBtn, false);
                pendingDeleteId = null;
            }
        });
    }

    // -------------------------------------------------------------------------
    // 2. Create / Edit Course Form (/tutor/courses/create & /edit)
    // -------------------------------------------------------------------------
    const courseForm = document.getElementById('tutorCourseForm');
    if (courseForm) {
        const titleInput = document.getElementById('courseTitle');
        const titleCount = document.getElementById('courseTitleCount');
        const descInput = document.getElementById('courseDescription');
        const descCount = document.getElementById('courseDescCount');
        const pricingFree = document.getElementById('pricingFree');
        const pricingPaid = document.getElementById('pricingPaid');
        const priceInput = document.getElementById('coursePrice');
        const priceError = document.getElementById('coursePriceError');
        const thumbInput = document.getElementById('courseThumbnail');
        const thumbPreview = document.getElementById('courseThumbPreview');
        const thumbPlaceholder = document.getElementById('courseThumbPlaceholder');
        const thumbError = document.getElementById('courseThumbError');
        const submitBtn = document.getElementById('courseSubmitBtn');

        let savedPaidPrice = (priceInput && !priceInput.disabled && parseFloat(priceInput.value) > 0)
            ? priceInput.value
            : '';

        function updateCounters() {
            if (titleInput && titleCount) {
                titleCount.textContent = `${titleInput.value.length} / 150`;
            }
            if (descInput && descCount) {
                descCount.textContent = `${descInput.value.length} / 5000`;
            }
        }

        function syncPricingMode() {
            if (!pricingFree || !priceInput) return;
            const isFree = pricingFree.checked;
            if (isFree) {
                if (parseFloat(priceInput.value) > 0) {
                    savedPaidPrice = priceInput.value;
                }
                priceInput.value = '0.00';
                priceInput.disabled = true;
                priceInput.required = false;
                priceInput.classList.remove('is-invalid');
            } else {
                priceInput.disabled = false;
                priceInput.required = true;
                if (priceInput.value === '0.00' || priceInput.value === '0' || priceInput.value === '') {
                    priceInput.value = savedPaidPrice || '';
                }
            }
        }

        updateCounters();
        syncPricingMode();

        titleInput?.addEventListener('input', () => {
            updateCounters();
            const len = titleInput.value.trim().length;
            if (len >= 5 && len <= 150) {
                titleInput.classList.remove('is-invalid');
            }
        });

        descInput?.addEventListener('input', updateCounters);
        pricingFree?.addEventListener('change', syncPricingMode);
        pricingPaid?.addEventListener('change', syncPricingMode);

        priceInput?.addEventListener('input', () => {
            const val = parseFloat(priceInput.value);
            if (!Number.isNaN(val) && val > 0 && val <= 500) {
                priceInput.classList.remove('is-invalid');
            }
        });

        let previewObjectUrl = null;
        thumbInput?.addEventListener('change', () => {
            const file = thumbInput.files?.[0];
            if (!file) {
                thumbInput.classList.remove('is-invalid');
                return;
            }

            const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
            const maxBytes = 2 * 1024 * 1024;
            if (!allowedTypes.includes(file.type)) {
                thumbInput.classList.add('is-invalid');
                if (thumbError) {
                    thumbError.textContent = 'Only JPG, PNG, and WEBP image files are allowed.';
                }
                thumbInput.value = '';
                return;
            }
            if (file.size > maxBytes) {
                thumbInput.classList.add('is-invalid');
                if (thumbError) {
                    thumbError.textContent = 'Thumbnail size must not exceed 2 MB.';
                }
                thumbInput.value = '';
                return;
            }

            thumbInput.classList.remove('is-invalid');
            if (previewObjectUrl) {
                URL.revokeObjectURL(previewObjectUrl);
            }
            previewObjectUrl = URL.createObjectURL(file);
            if (thumbPreview) {
                thumbPreview.src = previewObjectUrl;
                thumbPreview.classList.remove('d-none');
            }
            if (thumbPlaceholder) {
                thumbPlaceholder.classList.add('d-none');
            }
        });

        courseForm.addEventListener('submit', (event) => {
            let valid = true;

            if (titleInput) {
                const len = titleInput.value.trim().length;
                if (len < 5 || len > 150) {
                    titleInput.classList.add('is-invalid');
                    valid = false;
                } else {
                    titleInput.classList.remove('is-invalid');
                }
            }

            if (pricingPaid?.checked && priceInput) {
                const raw = priceInput.value.trim();
                const val = Number(raw);
                const maxPrice = Number(priceInput.getAttribute('max') || '5000');
                if (raw === '' || Number.isNaN(val) || val <= 0 || val > maxPrice) {
                    priceInput.classList.add('is-invalid');
                    if (priceError) {
                        const fmt = window.formatMoney ? window.formatMoney : (n) => `৳${n}`;
                        priceError.textContent = `Paid course price must be greater than ${fmt(0)} and at most ${fmt(maxPrice)}.`;
                    }
                    valid = false;
                } else {
                    priceInput.classList.remove('is-invalid');
                }
            }

            if (!valid) {
                event.preventDefault();
                const firstInvalid = courseForm.querySelector('.is-invalid');
                firstInvalid?.focus();
                return;
            }

            setBtnSpinner(submitBtn, true, 'Saving...');
        });
    }
})();
