/**
 * Global process loader for Admin + User panels.
 * Shows on form submit / marked actions. Skip with data-no-loader.
 */
(function () {
    'use strict';

    var root = null;
    var titleEl = null;
    var subEl = null;
    var active = false;
    var lockedUntil = 0;

    function ensureDom() {
        if (root) return root;
        root = document.getElementById('appProcessLoader');
        if (!root) {
            root = document.createElement('div');
            root.id = 'appProcessLoader';
            root.className = 'app-process-loader';
            root.setAttribute('aria-live', 'assertive');
            root.setAttribute('aria-busy', 'false');
            root.hidden = true;
            root.innerHTML =
                '<div class="app-process-loader-card" role="status">' +
                '  <div class="app-process-spinner" aria-hidden="true"></div>' +
                '  <h2 class="app-process-loader-title" data-pl-title>Processing</h2>' +
                '  <p class="app-process-loader-sub" data-pl-sub>Please wait a moment…</p>' +
                '  <div class="app-process-dots" aria-hidden="true"><span></span><span></span><span></span></div>' +
                '</div>';
            document.body.appendChild(root);
        }
        titleEl = root.querySelector('[data-pl-title]');
        subEl = root.querySelector('[data-pl-sub]');
        return root;
    }

    function show(title, sub) {
        ensureDom();
        if (titleEl) titleEl.textContent = title || 'Processing';
        if (subEl) subEl.textContent = sub || 'Please wait a moment…';
        root.hidden = false;
        root.classList.add('is-on');
        root.setAttribute('aria-busy', 'true');
        document.documentElement.classList.add('app-process-busy');
        active = true;
        lockedUntil = Date.now() + 350;
    }

    function hide(force) {
        if (!root) return;
        if (!force && Date.now() < lockedUntil) {
            setTimeout(function () { hide(true); }, lockedUntil - Date.now() + 10);
            return;
        }
        root.classList.remove('is-on');
        root.setAttribute('aria-busy', 'false');
        document.documentElement.classList.remove('app-process-busy');
        active = false;
        setTimeout(function () {
            if (!active && root) root.hidden = true;
        }, 200);
    }

    function formShouldSkip(form) {
        if (!form) return true;
        if (form.hasAttribute('data-no-loader')) return true;
        if (form.getAttribute('data-loader') === '0') return true;
        if ((form.getAttribute('target') || '') === '_blank') return true;
        return false;
    }

    function messageForForm(form) {
        var custom = form.getAttribute('data-loader-text');
        if (custom) return custom;
        var action = (form.getAttribute('action') || '').toLowerCase();
        var path = ((window.location && window.location.pathname) || '').toLowerCase();
        var btn = form.querySelector('button[type="submit"]:focus, button[type="submit"]:active, input[type="submit"]:focus');
        if (!btn) {
            btn = document.activeElement && form.contains(document.activeElement)
                ? document.activeElement
                : null;
        }
        if (btn && btn.getAttribute && btn.getAttribute('data-loader-text')) {
            return btn.getAttribute('data-loader-text');
        }
        if (action.indexOf('login') !== -1 || path.indexOf('login') !== -1) return 'Signing you in…';
        if (action.indexOf('logout') !== -1 || path.indexOf('logout') !== -1) return 'Signing out…';
        if (path.indexOf('register') !== -1) return 'Creating your account…';
        return 'Processing';
    }

    function maybeShowForForm(form) {
        if (formShouldSkip(form) || active) return;
        show(messageForForm(form), 'Do not refresh or close this page.');
    }

    function bindForms() {
        // Capture early, then defer so preventDefault from other handlers can cancel us
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (formShouldSkip(form)) return;
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;

            setTimeout(function () {
                if (e.defaultPrevented) return;
                maybeShowForForm(form);
            }, 0);
        }, true);
    }

    function bindManualTriggers() {
        document.addEventListener('click', function (e) {
            var el = e.target.closest('[data-process-loader]');
            if (!el) return;
            if (el.hasAttribute('data-no-loader')) return;
            var title = el.getAttribute('data-loader-text') || el.getAttribute('data-process-loader') || 'Processing';
            show(title, 'Please wait a moment…');
        }, true);
    }

    function patchNativeSubmit() {
        if (typeof HTMLFormElement === 'undefined') return;
        var nativeSubmit = HTMLFormElement.prototype.submit;
        if (nativeSubmit.__appLoaderPatched) return;
        function wrappedSubmit() {
            maybeShowForForm(this);
            return nativeSubmit.apply(this, arguments);
        }
        wrappedSubmit.__appLoaderPatched = true;
        HTMLFormElement.prototype.submit = wrappedSubmit;
    }

    window.AppLoader = {
        show: show,
        hide: hide,
        isActive: function () { return active; }
    };

    function boot() {
        ensureDom();
        bindForms();
        bindManualTriggers();
        patchNativeSubmit();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.addEventListener('pageshow', function (ev) {
        if (ev.persisted) hide(true);
    });
})();
