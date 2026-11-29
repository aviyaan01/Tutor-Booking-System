(function () {
    'use strict';
    try {
        var saved = localStorage.getItem('tc_theme');
        if (saved === 'dark' || saved === 'light') {
            document.documentElement.setAttribute('data-bs-theme', saved);
        }
    } catch (_) {}
})();
