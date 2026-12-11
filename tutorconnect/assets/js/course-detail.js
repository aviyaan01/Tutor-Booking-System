/**
 * Course Detail Page (/courses/{id}):
 * - Opens free-preview lessons in the #previewPlayerModal HTML5 <video> player
 *   streaming from /video/{lessonId}, and cleanly stops playback when closed.
 */

(function () {
    'use strict';

    const modalEl = document.getElementById('previewPlayerModal');
    const titleEl = document.getElementById('previewPlayerModalLabel');
    const videoEl = document.getElementById('previewVideoPlayer');
    if (!modalEl || !videoEl) return;

    const modal = (typeof bootstrap !== 'undefined' && bootstrap.Modal)
        ? new bootstrap.Modal(modalEl)
        : null;

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('.js-preview-lesson');
        if (!btn) return;

        const videoUrl = btn.dataset.videoUrl || '';
        const lessonTitle = btn.dataset.lessonTitle || 'Lesson preview';
        if (!videoUrl) return;

        if (titleEl) {
            titleEl.textContent = lessonTitle;
        }

        videoEl.src = videoUrl;
        videoEl.load();
        modal?.show();
        videoEl.play().catch(() => {
            // Autoplay may be blocked by browser policy; user can click play manually.
        });
    });

    modalEl.addEventListener('hidden.bs.modal', () => {
        videoEl.pause();
        videoEl.currentTime = 0;
        videoEl.removeAttribute('src');
        videoEl.load();
    });

    // Free course enrollment button (POST /api/courses/{id}/enroll)
    const enrollFreeBtn = document.getElementById('enrollFreeBtn');
    if (enrollFreeBtn) {
        let isEnrolling = false;
        enrollFreeBtn.addEventListener('click', async () => {
            if (isEnrolling) return;
            const courseId = enrollFreeBtn.dataset.courseId;
            if (!courseId) return;

            isEnrolling = true;
            window.setButtonLoading(enrollFreeBtn, true, 'Enrolling...');

            try {
                const res = await window.apiFetch(`/api/courses/${courseId}/enroll`, {
                    method: 'POST',
                });
                window.showToast(res.message || 'Enrolled successfully!', 'success');
                const redirectUrl = res?.data?.redirect_url;
                if (redirectUrl) {
                    window.location.assign(redirectUrl);
                    return;
                }
            } catch (_) {
                isEnrolling = false;
                window.setButtonLoading(enrollFreeBtn, false);
            }
        });
    }

    // Course Reviews: interactive star picker, POST /api/courses/{id}/review, and paginated list
    const reviewsSection = document.getElementById('courseReviewsSection');
    if (reviewsSection) {
        const courseId = reviewsSection.dataset.courseId;
        const headerAvgEl = document.getElementById('courseHeaderRatingAvg');
        const headerCountEl = document.getElementById('courseHeaderRatingCount');
        const totalLabelEl = document.getElementById('courseReviewsTotalLabel');
        const summaryAvgEl = document.getElementById('courseSummaryAvg');
        const summaryStarsEl = document.getElementById('courseSummaryStars');
        const summaryCountEl = document.getElementById('courseSummaryCount');
        const barsWrap = document.getElementById('courseRatingBars');
        const reviewsListEl = document.getElementById('courseReviewsList');
        const pagNavEl = document.getElementById('courseReviewsPaginationNav');
        const pagListEl = document.getElementById('courseReviewsPagination');

        const reviewForm = document.getElementById('courseReviewForm');
        const formTitleEl = document.getElementById('courseReviewFormTitle');
        const starPicker = document.getElementById('courseStarPicker');
        const starBtns = starPicker ? Array.from(starPicker.querySelectorAll('.tc-star-pick-btn')) : [];
        const starLabelEl = document.getElementById('courseStarPickerLabel');
        const ratingInput = document.getElementById('courseReviewRatingInput');
        const commentInput = document.getElementById('courseReviewComment');
        const charCountEl = document.getElementById('courseReviewCharCount');
        const formErrorEl = document.getElementById('courseReviewFormError');
        const submitBtn = document.getElementById('courseReviewSubmitBtn');

        function buildStarsHtml(rating, small = true) {
            const full = Math.round(Math.max(0, Math.min(5, Number(rating || 0))));
            let out = `<span class="tc-stars${small ? ' tc-stars-sm' : ''}" aria-label="${Number(rating || 0).toFixed(1)} out of 5 stars">`;
            for (let i = 1; i <= 5; i++) {
                out += `<i class="bi ${i <= full ? 'bi-star-fill' : 'bi-star'}" aria-hidden="true"></i>`;
            }
            out += '</span>';
            return out;
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function makeInitials(name) {
            const parts = String(name || 'S').trim().split(/\s+/);
            const first = (parts[0] || 'S').charAt(0);
            const second = parts.length > 1 ? parts[parts.length - 1].charAt(0) : '';
            return (first + second).toUpperCase();
        }

        function updateSummaryUi(summary) {
            if (!summary) return;
            const avg = Number(summary.rating_avg || 0);
            const count = Number(summary.rating_count || 0);
            const breakdown = summary.breakdown || {};
            const revWord = count === 1 ? 'review' : 'reviews';
            const ratWord = count === 1 ? 'rating' : 'ratings';

            if (headerAvgEl) headerAvgEl.textContent = count > 0 ? avg.toFixed(1) : 'New';
            if (headerCountEl) headerCountEl.textContent = `(${count} ${revWord})`;
            if (totalLabelEl) totalLabelEl.textContent = `${count} ${revWord}`;
            if (summaryAvgEl) summaryAvgEl.textContent = avg.toFixed(1);
            if (summaryStarsEl) summaryStarsEl.innerHTML = buildStarsHtml(avg, false);
            if (summaryCountEl) summaryCountEl.textContent = `${count} ${ratWord}`;

            if (barsWrap) {
                for (let star = 5; star >= 1; star--) {
                    const cnt = Number(breakdown[star] || breakdown[String(star)] || 0);
                    const pct = count > 0 ? Math.round((cnt / count) * 100) : 0;
                    const fill = barsWrap.querySelector(`[data-bar-fill="${star}"]`);
                    const cntEl = barsWrap.querySelector(`[data-bar-count="${star}"]`);
                    const row = barsWrap.querySelector(`[data-bar-star="${star}"] .tc-rating-bar-track`);
                    if (fill) fill.style.width = `${pct}%`;
                    if (cntEl) cntEl.textContent = String(cnt);
                    if (row) row.setAttribute('aria-valuenow', String(pct));
                }
            }
        }

        function renderReviewsPage(pageData) {
            if (!reviewsListEl || !pageData) return;
            const items = Array.isArray(pageData.items) ? pageData.items : [];

            if (items.length === 0) {
                reviewsListEl.innerHTML = `
                    <div class="tc-empty-state text-center py-5 px-4 tc-review-empty">
                        <div class="tc-empty-svg mx-auto mb-3" aria-hidden="true">
                            <svg viewBox="0 0 88 88" width="84" height="84" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="44" cy="44" r="38" fill="var(--tc-primary-tint)" />
                                <path d="M22 30C22 25.5817 25.5817 22 30 22H58C62.4183 22 66 25.5817 66 30V50C66 54.4183 62.4183 58 58 58H40L29 66V58H30C25.5817 58 22 54.4183 22 50V30Z" fill="var(--tc-surface)" stroke="var(--tc-primary)" stroke-width="2.5" stroke-linejoin="round" />
                                <path d="M44 31L46.4 36.2L52 36.9L47.9 40.8L48.9 46.4L44 43.7L39.1 46.4L40.1 40.8L36 36.9L41.6 36.2L44 31Z" fill="var(--tc-accent)" />
                            </svg>
                        </div>
                        <h3 class="tc-state-title h5 mb-2">No reviews yet</h3>
                        <p class="text-body-secondary small mb-0 mx-auto tc-empty-msg">
                            Reviews from enrolled students who have completed at least one lesson will appear here.
                        </p>
                    </div>`;
            } else {
                reviewsListEl.innerHTML = items.map((rev) => {
                    const name = rev.student_name || 'Student';
                    const rating = Math.max(1, Math.min(5, Number(rev.rating || 5)));
                    const avatarHtml = rev.student_avatar_url
                        ? `<img src="${escapeHtml(rev.student_avatar_url)}" alt="${escapeHtml(name)}" width="32" height="32" class="rounded-circle object-fit-cover flex-shrink-0">`
                        : `<span class="tc-nav-avatar-placeholder tc-avatar-teal flex-shrink-0" aria-hidden="true">${escapeHtml(makeInitials(name))}</span>`;
                    const bodyHtml = rev.comment
                        ? `<p class="small mb-0 tc-review-comment">${escapeHtml(rev.comment).replace(/\n/g, '<br>')}</p>`
                        : `<p class="small text-muted fst-italic mb-0">Rated ${rating} out of 5 stars.</p>`;
                    return `
                        <article class="tc-review-card">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    ${avatarHtml}
                                    <span class="fw-semibold small text-truncate">${escapeHtml(name)}</span>
                                    ${buildStarsHtml(rating, true)}
                                </div>
                                <time class="small text-muted">${escapeHtml(rev.date_label || '')}</time>
                            </div>
                            ${bodyHtml}
                        </article>`;
                }).join('');
            }

            const curPage = Number(pageData.page || 1);
            const totalPages = Number(pageData.total_pages || 1);
            if (!pagNavEl || !pagListEl) return;

            if (totalPages <= 1) {
                pagNavEl.classList.add('d-none');
                pagListEl.innerHTML = '';
                return;
            }

            pagNavEl.classList.remove('d-none');
            const btns = [];
            btns.push(`
                <li class="page-item${curPage <= 1 ? ' disabled' : ''}">
                    <button type="button" class="page-link" data-review-page="${Math.max(1, curPage - 1)}"${curPage <= 1 ? ' disabled' : ''}>Previous</button>
                </li>`);
            for (let p = 1; p <= totalPages; p++) {
                btns.push(`
                    <li class="page-item${p === curPage ? ' active' : ''}">
                        <button type="button" class="page-link" data-review-page="${p}"${p === curPage ? ' aria-current="page"' : ''}>${p}</button>
                    </li>`);
            }
            btns.push(`
                <li class="page-item${curPage >= totalPages ? ' disabled' : ''}">
                    <button type="button" class="page-link" data-review-page="${Math.min(totalPages, curPage + 1)}"${curPage >= totalPages ? ' disabled' : ''}>Next</button>
                </li>`);
            pagListEl.innerHTML = btns.join('');
        }

        // Pagination click handler
        pagListEl?.addEventListener('click', async (event) => {
            const btn = event.target.closest('button[data-review-page]');
            if (!btn || btn.disabled) return;
            const targetPage = Number(btn.dataset.reviewPage || 1);
            try {
                const res = await window.apiFetch(`/api/courses/${courseId}/reviews?page=${targetPage}`);
                if (res?.data?.summary) updateSummaryUi(res.data.summary);
                if (res?.data?.reviews) renderReviewsPage(res.data.reviews);
            } catch (_) {
                // apiFetch displays error toast
            }
        });

        // Interactive 1-5 star picker & form submit
        if (reviewForm && ratingInput) {
            let chosenRating = Number(ratingInput.value || 0);

            function paintStars(val) {
                starBtns.forEach((btn) => {
                    const s = Number(btn.dataset.starValue || 0);
                    const filled = s <= val;
                    btn.classList.toggle('is-filled', filled);
                    btn.setAttribute('aria-checked', s === chosenRating ? 'true' : 'false');
                    const icon = btn.querySelector('i');
                    if (icon) icon.className = filled ? 'bi bi-star-fill' : 'bi bi-star';
                });
                if (starLabelEl) {
                    starLabelEl.textContent = val > 0 ? `${val} / 5` : 'Select a rating';
                }
            }

            starBtns.forEach((btn) => {
                const val = Number(btn.dataset.starValue || 0);
                btn.addEventListener('mouseenter', () => paintStars(val));
                btn.addEventListener('click', () => {
                    chosenRating = val;
                    ratingInput.value = String(val);
                    paintStars(chosenRating);
                    formErrorEl?.classList.add('d-none');
                });
            });
            starPicker?.addEventListener('mouseleave', () => paintStars(chosenRating));

            commentInput?.addEventListener('input', () => {
                if (charCountEl) {
                    charCountEl.textContent = `${commentInput.value.length}/500`;
                }
            });

            reviewForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (chosenRating < 1 || chosenRating > 5) {
                    if (formErrorEl) {
                        formErrorEl.textContent = 'Please select a star rating between 1 and 5.';
                        formErrorEl.classList.remove('d-none');
                    }
                    starBtns[0]?.focus();
                    return;
                }
                formErrorEl?.classList.add('d-none');
                const commentVal = commentInput ? commentInput.value.trim() : '';

                window.setButtonLoading?.(submitBtn, true, 'Saving review...');
                try {
                    const res = await window.apiFetch(`/api/courses/${courseId}/review`, {
                        method: 'POST',
                        body: JSON.stringify({ rating: chosenRating, comment: commentVal }),
                        suppressErrorToast: true,
                    });
                    window.showToast(res.message || 'Review saved!', 'success');
                    if (res?.data?.summary) updateSummaryUi(res.data.summary);
                    if (res?.data?.reviews) renderReviewsPage(res.data.reviews);
                    if (formTitleEl) formTitleEl.textContent = 'Edit your review';
                    window.setButtonLoading?.(submitBtn, false);
                    if (submitBtn) submitBtn.textContent = 'Update review';
                } catch (err) {
                    window.setButtonLoading?.(submitBtn, false);
                    if (formErrorEl) {
                        formErrorEl.textContent = err?.message || 'Could not save your review.';
                        formErrorEl.classList.remove('d-none');
                    }
                }
            });
        }
    }
})();
