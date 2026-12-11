/**
 * Admin /admin/ai "Test connection" button handler (CSRF-protected, never handles keys).
 */
(function () {
    'use strict';

    const btn = document.getElementById('adminTestAiBtn');
    const resultBox = document.getElementById('adminAiTestResult');
    if (!btn || !resultBox) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    btn.addEventListener('click', async () => {
        const testUrl = btn.dataset.testUrl || '/admin/ai/test';
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        btn.textContent = 'Testing...';

        try {
            const resp = await fetch(testUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({}),
            });
            const json = await resp.json();
            const d = json.data || {};
            const ok = Boolean(d.ok);

            resultBox.className = `alert tc-alert ${ok ? 'tc-alert-success' : 'tc-alert-warning'} mb-4`;
            resultBox.replaceChildren();

            const title = document.createElement('div');
            title.className = 'fw-semibold mb-1';
            title.textContent = `${d.verdict || (ok ? 'PASS' : 'FAIL')}: ${d.message || json.message || 'Check complete.'}`;
            resultBox.appendChild(title);

            const meta = document.createElement('div');
            meta.className = 'small';
            meta.textContent = `Host: ${d.base_url_host || 'n/a'} | Model: ${d.model || 'n/a'} | HTTP: ${d.http_status ?? 'n/a'} | Latency: ${d.latency_ms ?? 0} ms | CA bundle: ${d.ca_bundle_exists ? 'ok' : 'missing'} | Code: ${d.error_code || 'none'}`;
            resultBox.appendChild(meta);

            if (d.fix_hint) {
                const fix = document.createElement('div');
                fix.className = 'small fw-semibold mt-1';
                fix.textContent = `Fix: ${d.fix_hint}`;
                resultBox.appendChild(fix);
            }

            resultBox.classList.remove('d-none');
        } catch (_) {
            resultBox.className = 'alert tc-alert tc-alert-danger mb-4';
            resultBox.textContent = 'Could not reach the server to test AI connection.';
            resultBox.classList.remove('d-none');
        } finally {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            btn.innerHTML = origHtml;
        }
    });
})();
