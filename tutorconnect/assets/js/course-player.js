/**
 * Course Video Player (/learn/{courseId}):
 * - Lesson switching with localStorage persistence per course (try/catch safe)
 * - Previous / Next lesson navigation
 * - Mark as complete / uncomplete toggle via POST /api/lessons/{id}/complete & /uncomplete
 *   updating sidebar checkmarks and overall progress bar in place
 * - 3-second cancelable auto-advance countdown when a video ends
 */

(function () {
    'use strict';

    const root = document.getElementById('coursePlayerRoot');
    if (!root) return;

    const courseId = root.dataset.courseId;
    const canTrack = root.dataset.canTrack === '1';
    const requestedLessonId = parseInt(root.dataset.requestedLesson || '0', 10);
    const storageKey = `tc_last_lesson_course_${courseId}`;

    const videoEl = document.getElementById('courseVideoPlayer');
    const titleEl = document.getElementById('activeLessonTitle');
    const descEl = document.getElementById('activeLessonDescription');
    const posEl = document.getElementById('activeLessonPosition');
    const durEl = document.getElementById('activeLessonDuration');
    const prevBtn = document.getElementById('prevLessonBtn');
    const nextBtn = document.getElementById('nextLessonBtn');
    const completeBtn = document.getElementById('toggleCompleteBtn');

    const progressBar = document.getElementById('courseProgressBar');
    const progressPercentEl = document.getElementById('courseProgressPercent');
    const progressCountsEl = document.getElementById('courseProgressCounts');
    const downloadCertBtn = document.getElementById('downloadCertificateBtn');
    const lessonListEl = document.getElementById('playerLessonList');

    const autoBanner = document.getElementById('autoAdvanceBanner');
    const autoSecEl = document.getElementById('autoAdvanceSeconds');
    const autoNextTitleEl = document.getElementById('autoAdvanceNextTitle');
    const cancelAutoBtn = document.getElementById('cancelAutoAdvanceBtn');
    const playNextNowBtn = document.getElementById('playNextNowBtn');

    const lessonButtons = lessonListEl
        ? Array.from(lessonListEl.querySelectorAll('.tc-player-lesson-item'))
        : [];
    if (lessonButtons.length === 0 || !videoEl) return;

    let currentIndex = 0;
    let autoTimer = null;
    let autoRemaining = 3;

    function readSavedLessonId() {
        try {
            const raw = localStorage.getItem(storageKey);
            const parsed = parseInt(raw || '0', 10);
            return parsed > 0 ? parsed : 0;
        } catch (_) {
            return 0;
        }
    }

    function saveLastLessonId(lessonId) {
        try {
            localStorage.setItem(storageKey, String(lessonId));
        } catch (_) {
            // Ignore storage quota or private-mode errors
        }
    }

    function cancelAutoAdvance() {
        if (autoTimer) {
            clearInterval(autoTimer);
            autoTimer = null;
        }
        autoBanner?.classList.add('d-none');
    }

    function syncCompleteButton(lessonId, isCompleted) {
        if (!completeBtn) return;
        completeBtn.dataset.lessonId = String(lessonId);
        completeBtn.dataset.completed = isCompleted ? '1' : '0';
        completeBtn.classList.toggle('btn-success', isCompleted);
        completeBtn.classList.toggle('btn-outline-primary', !isCompleted);
        completeBtn.innerHTML = isCompleted
            ? '<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i><span data-btn-label>Completed</span>'
            : '<i class="bi bi-circle me-1" aria-hidden="true"></i><span data-btn-label>Mark as complete</span>';
    }

    function updateProgressUi(percent, completedCount, totalCount) {
        if (progressBar) {
            progressBar.style.width = `${percent}%`;
            progressBar.setAttribute('aria-valuenow', String(percent));
        }
        if (progressPercentEl) {
            progressPercentEl.textContent = `${percent}%`;
        }
        if (progressCountsEl) {
            const unit = totalCount === 1 ? 'lesson' : 'lessons';
            progressCountsEl.textContent = `${completedCount} of ${totalCount} ${unit} completed`;
        }
    }

    function selectLesson(index, { autoplay = false } = {}) {
        if (index < 0 || index >= lessonButtons.length) return;
        cancelAutoAdvance();

        currentIndex = index;
        const btn = lessonButtons[index];
        const lid = parseInt(btn.dataset.lessonId || '0', 10);
        const title = btn.dataset.lessonTitle || '';
        const desc = btn.dataset.lessonDescription || '';
        const dur = btn.dataset.lessonDuration || '—';
        const videoUrl = btn.dataset.videoUrl || '';
        const isCompleted = btn.dataset.completed === '1';

        lessonButtons.forEach((item, idx) => {
            const active = idx === index;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-current', active ? 'true' : 'false');
        });

        if (titleEl) titleEl.textContent = title;
        if (posEl) posEl.textContent = String(index + 1);
        if (durEl) durEl.textContent = dur;
        if (descEl) {
            descEl.textContent = desc;
            descEl.classList.toggle('d-none', !desc);
        }

        if (prevBtn) prevBtn.disabled = index <= 0;
        if (nextBtn) nextBtn.disabled = index >= lessonButtons.length - 1;

        if (canTrack) {
            syncCompleteButton(lid, isCompleted);
        }

        if (videoUrl && videoEl.getAttribute('src') !== videoUrl) {
            videoEl.src = videoUrl;
            videoEl.load();
        }

        if (autoplay) {
            videoEl.play().catch(() => {
                // Browser autoplay policy may block unmuted playback
            });
        }

        if (lid > 0) {
            saveLastLessonId(lid);
        }
    }

    // Lesson sidebar clicks
    lessonListEl?.addEventListener('click', (event) => {
        const btn = event.target.closest('.tc-player-lesson-item');
        if (!btn) return;
        const idx = parseInt(btn.dataset.lessonIndex || '0', 10);
        selectLesson(idx, { autoplay: true });
    });

    prevBtn?.addEventListener('click', () => {
        if (currentIndex > 0) {
            selectLesson(currentIndex - 1, { autoplay: true });
        }
    });

    nextBtn?.addEventListener('click', () => {
        if (currentIndex < lessonButtons.length - 1) {
            selectLesson(currentIndex + 1, { autoplay: true });
        }
    });

    // Mark as complete / uncomplete toggle
    completeBtn?.addEventListener('click', async () => {
        const lid = parseInt(completeBtn.dataset.lessonId || '0', 10);
        if (!lid) return;

        const currentlyCompleted = completeBtn.dataset.completed === '1';
        const endpoint = currentlyCompleted
            ? `/api/lessons/${lid}/uncomplete`
            : `/api/lessons/${lid}/complete`;

        window.setButtonLoading(completeBtn, true, 'Saving...');

        try {
            const res = await window.apiFetch(endpoint, { method: 'POST' });
            const data = res?.data || {};
            const nowCompleted = Boolean(data.completed);

            const rowBtn = lessonButtons.find((b) => parseInt(b.dataset.lessonId || '0', 10) === lid);
            if (rowBtn) {
                rowBtn.dataset.completed = nowCompleted ? '1' : '0';
                const iconSlot = rowBtn.querySelector('[data-check-icon]');
                if (iconSlot) {
                    iconSlot.innerHTML = nowCompleted
                        ? '<i class="bi bi-check-circle-fill text-success" title="Completed" aria-label="Completed"></i>'
                        : '<i class="bi bi-play-circle text-body-secondary" aria-hidden="true"></i>';
                }
            }

            window.setButtonLoading(completeBtn, false);
            syncCompleteButton(lid, nowCompleted);
            if (typeof data.percent === 'number') {
                updateProgressUi(data.percent, Number(data.completed_count || 0), Number(data.total_count || lessonButtons.length));
            }
            if (downloadCertBtn) {
                if (data.certificate_url && Number(data.percent || 0) >= 100) {
                    downloadCertBtn.setAttribute('href', String(data.certificate_url));
                    downloadCertBtn.classList.remove('d-none');
                } else if (Number(data.percent || 0) < 100) {
                    downloadCertBtn.classList.add('d-none');
                }
            }
            window.showToast(res.message || 'Progress updated.', 'success');
        } catch (_) {
            window.setButtonLoading(completeBtn, false);
            syncCompleteButton(lid, currentlyCompleted);
        }
    });

    // Auto-advance to next lesson with a 3-second cancelable countdown when video ends
    videoEl.addEventListener('ended', () => {
        if (currentIndex >= lessonButtons.length - 1) {
            return;
        }

        const nextBtnItem = lessonButtons[currentIndex + 1];
        const nextTitle = nextBtnItem?.dataset.lessonTitle || 'Next lesson';

        cancelAutoAdvance();
        autoRemaining = 3;
        if (autoSecEl) autoSecEl.textContent = String(autoRemaining);
        if (autoNextTitleEl) autoNextTitleEl.textContent = nextTitle;
        autoBanner?.classList.remove('d-none');

        autoTimer = setInterval(() => {
            autoRemaining -= 1;
            if (autoRemaining <= 0) {
                cancelAutoAdvance();
                selectLesson(currentIndex + 1, { autoplay: true });
            } else if (autoSecEl) {
                autoSecEl.textContent = String(autoRemaining);
            }
        }, 1000);
    });

    videoEl.addEventListener('play', cancelAutoAdvance);
    cancelAutoBtn?.addEventListener('click', cancelAutoAdvance);
    playNextNowBtn?.addEventListener('click', () => {
        if (currentIndex < lessonButtons.length - 1) {
            selectLesson(currentIndex + 1, { autoplay: true });
        }
    });

    // Initialize: prefer ?lesson= query param, else localStorage last opened lesson, else first lesson
    let startIndex = 0;
    const preferredLessonId = requestedLessonId > 0 ? requestedLessonId : readSavedLessonId();
    if (preferredLessonId > 0) {
        const foundIdx = lessonButtons.findIndex(
            (b) => parseInt(b.dataset.lessonId || '0', 10) === preferredLessonId
        );
        if (foundIdx >= 0) {
            startIndex = foundIdx;
        }
    }
    selectLesson(startIndex, { autoplay: false });
})();
