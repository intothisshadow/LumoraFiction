// Checks, from the visitor's browser, that clean web addresses reach the application. The check is
// advisory: it only reveals a warning, and the installer works whether or not it succeeds.
(function () {
    'use strict';

    var warning = document.getElementById('rewrite-warning');
    var summary = document.getElementById('error-summary');

    if (summary) {
        summary.focus();
    }

    selectBrowserZone(document.querySelector('select[data-lf-detect-zone]'));

    // Picks the browser's time zone in the list. Some browsers still report names PHP has replaced.
    function selectBrowserZone(select) {
        var renamed = {
            'America/Buenos_Aires': 'America/Argentina/Buenos_Aires',
            'Asia/Calcutta': 'Asia/Kolkata',
            'Asia/Katmandu': 'Asia/Kathmandu',
            'Asia/Rangoon': 'Asia/Yangon',
            'Asia/Saigon': 'Asia/Ho_Chi_Minh',
            'Europe/Kiev': 'Europe/Kyiv'
        };
        var zone = '';

        if (!select || !window.Intl) {
            return;
        }

        try {
            zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (error) {
            return;
        }

        zone = renamed[zone] || zone;

        Array.prototype.forEach.call(select.options, function (option) {
            if (option.value === zone) {
                select.value = zone;
            }
        });
    }

    if (!warning || !window.fetch) {
        return;
    }

    fetch(warning.getAttribute('data-url'), { cache: 'no-store', credentials: 'omit' })
        .then(function (response) { return response.text(); })
        .then(function (text) {
            if (text.trim() !== 'lumora-fiction-rewrite-ok') {
                warning.hidden = false;
            }
        })
        .catch(function () {
            warning.hidden = false;
        });
}());
