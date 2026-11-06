/**
 * Light / Dark theme switcher (user + admin panels).
 * Persists to localStorage key: mlm-theme
 */
(function () {
    var KEY = 'mlm-theme';

    function read() {
        try {
            return localStorage.getItem(KEY) === 'dark' ? 'dark' : 'light';
        } catch (e) {
            return 'light';
        }
    }

    function apply(theme) {
        var t = theme === 'dark' ? 'dark' : 'light';
        if (t === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
        try {
            localStorage.setItem(KEY, t);
        } catch (e) { /* ignore */ }
        syncButtons();
        try {
            document.documentElement.dispatchEvent(new CustomEvent('mlm-themechange', { detail: { theme: t } }));
        } catch (e) { /* ignore */ }
    }

    function setSvgHidden(el, hide) {
        if (!el) return;
        // SVGElement.hidden is unreliable across browsers — use the attribute
        if (hide) el.setAttribute('hidden', '');
        else el.removeAttribute('hidden');
    }

    function syncButtons() {
        var dark = read() === 'dark';
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            setSvgHidden(btn.querySelector('.theme-ico-moon'), dark);
            setSvgHidden(btn.querySelector('.theme-ico-sun'), !dark);
            btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
            btn.setAttribute('title', dark ? 'Light mode' : 'Dark mode');
            btn.classList.toggle('is-dark', dark);
        });
    }

    function toggle() {
        apply(read() === 'dark' ? 'light' : 'dark');
    }

    window.MlmTheme = { get: read, apply: apply, toggle: toggle };

    // Ensure attribute matches storage (in case FOUC script missed)
    apply(read());

    document.addEventListener('DOMContentLoaded', function () {
        syncButtons();
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                toggle();
            });
        });
    });
})();
