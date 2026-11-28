// Applies the saved light or dark choice, and a collapsed admin menu, before the page is painted, so
// neither flashes on load. Without a saved colour choice the stylesheet follows the system setting.
(function () {
    'use strict';

    try {
        if (window.localStorage.getItem('lf-admin-sidebar') === 'collapsed') {
            document.documentElement.setAttribute('data-sidebar', 'collapsed');
        }
    } catch (error) {
        // Storage can be blocked; the menu stays open.
    }

    try {
        var saved = window.localStorage.getItem('lf-admin-theme');

        if (saved === 'dark' || saved === 'light') {
            document.documentElement.setAttribute('data-theme', saved);
        }
    } catch (error) {
        // Storage can be blocked; the system setting applies instead.
    }
}());
