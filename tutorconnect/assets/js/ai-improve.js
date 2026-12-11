/**
 * Shared client-side handler for "Improve with AI" buttons on tutor bio
 * and course description fields. Never auto-saves; tutor must click Save.
 */
(function () {
    'use strict';

    const buttons = document.querySelectorAll('.js-ai-improve-btn');
    if (!buttons.length) return;

    const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function buildUrl(path) {
        const clean = String(path || '').replace(/^\/+/, '');
        return baseUrl ? `${baseUrl}/${clean}` : `/${clean}`;
    }

    buttons.forEach((btn) => {
        const field = btn.dataset.aiImproveField || '';
        const targetSelector = btn.dataset.targetInput || '';
        const panelSelector = btn.dataset.panel || '';
        const courseId = Number(btn.dataset.courseId || 0);

        const textarea = targetSelector ? document.querySelector(targetSelector) : null;
        const panel = panelSelector ? document.querySelector(panelSelector) : null;
        if (!textarea || !panel) return;

        const errorBox = panel.querySelector('[data-ai-error]');
        const compareBox = panel.querySelector('[data-ai-compare]');
        const originalBox = panel.querySelector('[data-ai-original]');
        const suggestionBox = panel.querySelector('[data-ai-suggestion]');
        const useBtn = panel.querySelector('[data-ai-use]');
        const discardBtn = panel.querySelector('[data-ai-discard]');

        let latestSuggestion = '';

        function showError(msg) {
            panel.classList.remove('d-none');
            if (compareBox) compareBox.classList.add('d-none');
            if (errorBox) {
                errorBox.textContent = msg;
                errorBox.classList.remove('d-none');
            }
        }

        function showComparison(original, improved) {
            latestSuggestion = improved;
            panel.classList.remove('d-none');
            if (errorBox) {
                errorBox.classList.add('d-none');
                errorBox.textContent = '';
            }
            if (originalBox) originalBox.textContent = original;
            if (suggestionBox) suggestionBox.textContent = improved;
            if (compareBox) compareBox.classList.remove('d-none');
        }

        function hidePanel() {
            latestSuggestion = '';
            panel.classList.add('d-none');
            if (compareBox) compareBox.classList.add('d-none');
            if (errorBox) {
                errorBox.classList.add('d-none');
                errorBox.textContent = '';
            }
        }

        useBtn?.addEventListener('click', () => {
            if (!latestSuggestion) return;
            textarea.value = latestSuggestion;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.focus();
            hidePanel();
        });

        discardBtn?.addEventListener('click', () => {
            hidePanel();
            textarea.focus();
        });

        btn.addEventListener('click', async () => {
            const draft = String(textarea.value || '').trim();
            if (draft.length < 10) {
                showError('Please enter at least 10 characters before improving with AI.');
                textarea.focus();
                return;
            }
            if (draft.length > 500) {
                showError('Please select or enter a draft up to 500 characters for AI improvement.');
                textarea.focus();
                return;
            }

            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            btn.textContent = 'Improving...';

            try {
                const resp = await fetch(buildUrl('api/ai/improve-text'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({
                        field,
                        text: draft,
                        course_id: courseId > 0 ? courseId : null,
                    }),
                });

                const json = await resp.json();
                if (!resp.ok || !json.success || !json.data?.improved_text) {
                    showError(json.message || 'AI assistant is not available right now. You can continue editing manually.');
                    return;
                }

                showComparison(
                    String(json.data.original_text || draft),
                    String(json.data.improved_text)
                );
            } catch (_) {
                showError('AI assistant is not available right now. You can continue editing manually.');
            } finally {
                btn.disabled = false;
                btn.removeAttribute('aria-busy');
                btn.innerHTML = originalHtml;
            }
        });
    });
})();
