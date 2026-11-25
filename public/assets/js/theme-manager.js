/* ==========================================================================
   MASHHAD MOVES — DASHBOARD THEME MANAGER
   Isolated frontend-only module. Does not touch application logic.
   ========================================================================== */
(function (window, document) {
    'use strict';

    var STORAGE_KEY = 'mm-admin-theme';
    var VALID = ['light', 'dark', 'system'];
    var mql = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function systemTheme() {
        return mql && mql.matches ? 'dark' : 'light';
    }

    function storedPreference() {
        try {
            var value = window.localStorage.getItem(STORAGE_KEY);
            return VALID.indexOf(value) !== -1 ? value : 'system';
        } catch (e) {
            return 'system';
        }
    }

    function resolvedTheme(preference) {
        return preference === 'system' ? systemTheme() : preference;
    }

    function apply(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        syncUI(theme);
    }

    function syncUI(activeTheme) {
        var buttons = document.querySelectorAll('[data-theme-set]');
        for (var i = 0; i < buttons.length; i++) {
            var button = buttons[i];
            var isActive = button.getAttribute('data-theme-set') === activeTheme;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        }

        var labels = document.querySelectorAll('[data-theme-current]');
        for (var j = 0; j < labels.length; j++) {
            labels[j].textContent = activeTheme === 'dark' ? 'Dark' : 'Light';
        }
    }

    function setPreference(preference) {
        if (VALID.indexOf(preference) === -1) {
            return;
        }
        try {
            window.localStorage.setItem(STORAGE_KEY, preference);
        } catch (e) { /* storage unavailable — theme still applies for this page */ }
        apply(resolvedTheme(preference));
        window.dispatchEvent(new CustomEvent('mm:themechange', {
            detail: { preference: preference, theme: resolvedTheme(preference) }
        }));
    }

    function init() {
        apply(resolvedTheme(storedPreference()));

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-theme-set]');
            if (!trigger) {
                return;
            }
            event.preventDefault();
            setPreference(trigger.getAttribute('data-theme-set'));
        });

        if (mql && mql.addEventListener) {
            mql.addEventListener('change', function () {
                if (storedPreference() === 'system') {
                    apply(systemTheme());
                }
            });
        }

        window.addEventListener('storage', function (event) {
            if (event.key === STORAGE_KEY) {
                apply(resolvedTheme(storedPreference()));
            }
        });
    }

    window.MashhadTheme = {
        get: function () { return resolvedTheme(storedPreference()); },
        preference: storedPreference,
        set: setPreference,
        toggle: function () {
            setPreference(resolvedTheme(storedPreference()) === 'dark' ? 'light' : 'dark');
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
