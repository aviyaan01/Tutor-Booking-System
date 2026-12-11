/**
 * Public Certificate Page controls (/certificate/{code}):
 * - Save as PDF / Print via browser print dialog (A4 landscape @media print)
 * - Copy public verification link to clipboard
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const printBtn = document.getElementById('printCertificateBtn');
        const copyBtn = document.getElementById('copyCertLinkBtn');

        printBtn?.addEventListener('click', () => {
            window.print();
        });

        copyBtn?.addEventListener('click', async () => {
            const url = copyBtn.getAttribute('data-verify-url') || window.location.href;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(url);
                } else {
                    const tmp = document.createElement('input');
                    tmp.value = url;
                    document.body.appendChild(tmp);
                    tmp.select();
                    document.execCommand('copy');
                    tmp.remove();
                }
                window.showToast?.('Verification link copied to clipboard.', 'success');
            } catch (_) {
                window.showToast?.('Could not copy link automatically.', 'warning');
            }
        });
    });
})();

