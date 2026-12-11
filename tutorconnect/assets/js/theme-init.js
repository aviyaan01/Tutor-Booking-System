(function () {
    'use strict';
    try {
        var saved = localStorage.getItem('tc_theme');
        if (saved === 'dark' || saved === 'light') {
            document.documentElement.setAttribute('data-bs-theme', saved);
            var meta = document.getElementById('tcThemeColorMeta');
            if (meta) {
                meta.setAttribute('content', saved === 'dark' ? '#0C1D20' : '#FAF6EF');
            }
        }
    } catch (_) {}
})();
