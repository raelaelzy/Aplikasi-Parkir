(function () {
    const STORAGE_KEY = 'gp_theme';
    const ALLOWED = ['cobalt', 'sunset', 'mint'];

    function normalizeTheme(raw) {
        const t = String(raw || '').toLowerCase().trim();
        return ALLOWED.includes(t) ? t : 'cobalt';
    }

    function applyThemeClasses(theme) {
        const body = document.body;
        if (!body) return;

        body.classList.remove('bg-sunset', 'bg-mint', 'theme-cobalt', 'theme-sunset', 'theme-mint');
        body.classList.add('theme-' + theme);

        if (theme === 'sunset') {
            body.classList.add('bg-sunset');
        } else if (theme === 'mint') {
            body.classList.add('bg-mint');
        }

        const buttons = document.querySelectorAll('.gp-theme-btn[data-gp-theme]');
        buttons.forEach((btn) => {
            const isActive = btn.getAttribute('data-gp-theme') === theme;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    window.gpSetTheme = function (theme) {
        const normalized = normalizeTheme(theme);
        try {
            localStorage.setItem(STORAGE_KEY, normalized);
        } catch (_) {}
        applyThemeClasses(normalized);
    };

    function initTheme() {
        let saved = 'cobalt';
        try {
            saved = normalizeTheme(localStorage.getItem(STORAGE_KEY));
        } catch (_) {}
        applyThemeClasses(saved);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTheme);
    } else {
        initTheme();
    }
})();