/**
 * NaijaVote Core Frontend Utilities & Theme Manager
 */
(function () {
    'use strict';

    window.NaijaVoteApp = {
        /**
         * Safely escape HTML characters when inserting DB text via template strings.
         */
        escapeHtml: function (value) {
            if (value === null || value === undefined) {
                return '';
            }
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        /**
         * Format integer/number with locale separators.
         */
        formatNumber: function (num) {
            const parsed = Number(num || 0);
            return Number.isFinite(parsed) ? parsed.toLocaleString('en-US') : '0';
        },

        /**
         * Perform a JSON GET request against an API endpoint.
         */
        fetchJson: async function (url) {
            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });

            let payload = null;
            try {
                payload = await response.json();
            } catch (err) {
                throw new Error('Unexpected response from server (HTTP ' + response.status + ').');
            }

            if (!response.ok || (payload && payload.success === false)) {
                const msg = (payload && payload.error) ? payload.error : ('Request failed (HTTP ' + response.status + ').');
                throw new Error(msg);
            }

            return payload;
        },

        /**
         * Resolve full API endpoint path relative to configured base URL.
         */
        apiUrl: function (endpoint, params) {
            const base = (window.NAIJAVOTE && window.NAIJAVOTE.apiBase) ? window.NAIJAVOTE.apiBase : 'api';
            const cleanEndpoint = endpoint.replace(/^\/+/, '');
            const url = new URL(base.replace(/\/+$/, '') + '/' + cleanEndpoint, window.location.origin);
            if (params && typeof params === 'object') {
                Object.keys(params).forEach(function (key) {
                    const val = params[key];
                    if (val !== null && val !== undefined && val !== '') {
                        url.searchParams.set(key, String(val));
                    }
                });
            }
            return url.toString();
        },

        /**
         * Build an application page URL relative to baseUrl.
         */
        pageUrl: function (path, params) {
            const base = (window.NAIJAVOTE && window.NAIJAVOTE.baseUrl) ? window.NAIJAVOTE.baseUrl : '';
            const cleanPath = path.replace(/^\/+/, '');
            const url = new URL((base ? base + '/' : '/') + cleanPath, window.location.origin);
            if (params && typeof params === 'object') {
                Object.keys(params).forEach(function (key) {
                    const val = params[key];
                    if (val !== null && val !== undefined && val !== '') {
                        url.searchParams.set(key, String(val));
                    }
                });
            }
            return url.toString();
        }
    };

    // Theme toggle setup
    document.addEventListener('DOMContentLoaded', function () {
        const toggleBtn = document.getElementById('nvThemeToggle');
        const toggleIcon = document.getElementById('nvThemeIcon');

        function syncThemeIcon() {
            if (!toggleIcon) return;
            const current = document.documentElement.getAttribute('data-theme') || 'light';
            toggleIcon.className = current === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
        }

        syncThemeIcon();

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                const current = document.documentElement.getAttribute('data-theme') || 'light';
                const next = current === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-theme', next);
                document.documentElement.setAttribute('data-bs-theme', next);
                try {
                    localStorage.setItem('naijavote_theme', next);
                } catch (e) {}
                syncThemeIcon();
                document.dispatchEvent(new CustomEvent('naijavote:themechange', { detail: { theme: next } }));
            });
        }
    });
})();
