// Adds a search box above a time zone list: typing a city or region narrows the list and picks the first match, so a few
// hundred places do not have to be scrolled through. Without this script the plain list works as before.
(function () {
    'use strict';

    // Browsers and PHP both write places with underscores in some names; people type spaces.
    function plain(text) {
        return text.toLowerCase().replace(/_/g, ' ');
    }

    function each(list, work) {
        Array.prototype.forEach.call(list, work);
    }

    function enhance(select, index) {
        // The lists as the server drew them, kept so that clearing the box brings everything back.
        var layout = [];
        var chosen = select.value;

        each(select.children, function (child) {
            layout.push({ node: child, options: child.tagName === 'OPTGROUP' ? Array.prototype.slice.call(child.children) : null });
        });

        var id = 'lf-zone-search-' + (index + 1);
        var themed = select.classList.contains('lf-form__input');
        var label = document.createElement('label');
        var input = document.createElement('input');
        var status = document.createElement('span');

        label.className = themed ? 'lf-form__label lf-zone-search__label' : 'lf-zone-search__label';
        label.setAttribute('for', id);
        label.textContent = 'Search for a city or region';

        input.type = 'search';
        input.id = id;
        input.className = themed ? 'lf-form__input lf-zone-search__input' : 'lf-zone-search__input';
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('spellcheck', 'false');

        status.className = themed ? 'lf-form__hint lf-zone-search__status' : 'lf-hint hint lf-zone-search__status';
        status.setAttribute('role', 'status');

        // Draws the list again with the options that pass; returns them in order.
        function draw(passes) {
            var shown = [];

            select.textContent = '';

            layout.forEach(function (entry) {
                if (entry.options === null) {
                    if (passes(entry.node)) {
                        select.appendChild(entry.node);
                        shown.push(entry.node);
                    }

                    return;
                }

                var kept = entry.options.filter(passes);

                entry.node.textContent = '';
                kept.forEach(function (option) {
                    entry.node.appendChild(option);
                    shown.push(option);
                });

                if (kept.length > 0) {
                    select.appendChild(entry.node);
                }
            });

            return shown;
        }

        function everything() {
            draw(function () { return true; });
            select.value = chosen;
        }

        function filter() {
            var words = plain(input.value).split(/\s+/).filter(Boolean);

            if (words.length === 0) {
                everything();
                status.textContent = '';

                return;
            }

            var shown = draw(function (option) {
                var text = plain(option.textContent + ' ' + option.value);

                return words.every(function (word) { return text.indexOf(word) !== -1; });
            });

            if (shown.length === 0) {
                everything();
                status.textContent = 'No time zone matches.';

                return;
            }

            // The person's own choice stays selected while it still matches.
            var pick = shown.filter(function (option) { return option.value === chosen; })[0] || shown[0];

            select.value = pick.value;
            status.textContent = (shown.length === 1 ? '1 match' : shown.length + ' matches') + '. Selected: ' + pick.textContent;
        }

        input.addEventListener('input', filter);

        // Enter means "done searching", not "save the form".
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                select.focus();
            }
        });

        select.addEventListener('change', function () {
            chosen = select.value;
        });

        select.parentNode.insertBefore(label, select);
        select.parentNode.insertBefore(input, select);
        select.parentNode.insertBefore(status, select.nextSibling);
    }

    each(document.querySelectorAll('select[name="time_zone"], select[name="timezone"]'), enhance);
}());
