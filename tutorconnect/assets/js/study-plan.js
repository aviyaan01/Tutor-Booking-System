/**
 * Client-side handlers for subscription AI study plan generation (student)
 * and editing/approval (tutor).
 */
(function () {
    'use strict';

    const root = document.getElementById('subscriptionsManagerRoot');
    if (!root) return;

    const apiBase = root.dataset.apiBase || '/api/subscriptions';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function showBoxAlert(box, message, tone) {
        const alertEl = box?.querySelector('[data-study-plan-alert]');
        if (!alertEl) return;
        alertEl.className = `alert tc-alert tc-alert-${tone || 'warning'} py-2 px-3 small mb-2`;
        alertEl.textContent = message;
        alertEl.classList.remove('d-none');
    }

    // Student goal character counter
    document.querySelectorAll('.js-study-goal-input').forEach((input) => {
        const form = input.closest('form');
        const counter = form?.querySelector('.js-study-goal-counter');
        const sync = () => {
            if (counter) counter.textContent = `${input.value.length} / 300`;
        };
        input.addEventListener('input', sync);
        sync();
    });

    // Student generates AI study plan
    document.querySelectorAll('.js-study-plan-generate-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const subId = form.dataset.subId;
            const box = form.closest('[data-study-plan-box]');
            const goalInput = form.querySelector('.js-study-goal-input');
            const dateInput = form.querySelector('.js-study-exam-date');
            const submitBtn = form.querySelector('.js-study-plan-submit');

            const goal = String(goalInput?.value || '').trim();
            if (goal.length < 5) {
                showBoxAlert(box, 'Please enter a study goal of at least 5 characters.', 'warning');
                goalInput?.focus();
                return;
            }

            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.setAttribute('aria-busy', 'true');
                submitBtn.textContent = 'Creating study plan...';
            }

            try {
                const resp = await fetch(`${apiBase}/${encodeURIComponent(subId)}/study-plan`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({
                        goal,
                        exam_date: dateInput?.value || null,
                    }),
                });
                const json = await resp.json();
                if (!resp.ok || !json.success) {
                    showBoxAlert(box, json.message || 'Could not generate study plan right now.', 'warning');
                    return;
                }
                window.location.reload();
            } catch (_) {
                showBoxAlert(box, 'Could not generate study plan right now. Please try again.', 'warning');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.removeAttribute('aria-busy');
                    submitBtn.innerHTML = origHtml;
                }
            }
        });
    });

    // Tutor saves edits or approves study plan
    async function submitTutorPlan(form, approve) {
        const subId = form.dataset.subId;
        const box = form.closest('[data-study-plan-box]');
        const rows = Array.from(form.querySelectorAll('.js-tutor-plan-row'));
        const items = rows.map((row) => ({
            class_number: Number(row.dataset.classNumber || 0),
            topic: String(row.querySelector('.js-plan-topic')?.value || '').trim(),
            activity: String(row.querySelector('.js-plan-activity')?.value || '').trim(),
            homework: String(row.querySelector('.js-plan-homework')?.value || '').trim(),
        }));

        const saveBtn = form.querySelector('.js-tutor-save-plan');
        const approveBtn = form.querySelector('.js-tutor-approve-plan');
        if (saveBtn) saveBtn.disabled = true;
        if (approveBtn) approveBtn.disabled = true;

        try {
            const resp = await fetch(`${apiBase}/${encodeURIComponent(subId)}/study-plan/save`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ items, approve }),
            });
            const json = await resp.json();
            if (!resp.ok || !json.success) {
                showBoxAlert(box, json.message || 'Could not save study plan.', 'warning');
                return;
            }

            if (approve) {
                window.location.reload();
            } else {
                showBoxAlert(box, json.message || 'Study plan draft updated.', 'success');
            }
        } catch (_) {
            showBoxAlert(box, 'Could not save study plan right now.', 'warning');
        } finally {
            if (saveBtn) saveBtn.disabled = false;
            if (approveBtn) approveBtn.disabled = false;
        }
    }

    document.querySelectorAll('.js-tutor-study-plan-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            submitTutorPlan(form, false);
        });
        form.querySelector('.js-tutor-approve-plan')?.addEventListener('click', () => {
            submitTutorPlan(form, true);
        });
    });
})();
