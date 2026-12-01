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
            const origHtml = enrollFreeBtn.innerHTML;
            enrollFreeBtn.disabled = true;
            enrollFreeBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Enrolling...';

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
                enrollFreeBtn.disabled = false;
                enrollFreeBtn.innerHTML = origHtml;
            }
        });
    }
})();
