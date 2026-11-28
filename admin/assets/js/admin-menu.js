// Folds the admin menu's sections. The page loads this straight after the menu, so closed sections are closed
// before the rest is drawn. Without it every section stays open and the buttons stay hidden.
(function () {
    'use strict';

    var STORAGE_KEY = 'lf-admin-menu-open';

    var sections = Array.prototype.map.call(document.querySelectorAll('[data-lf-menu-toggle]'), function (button) {
        return {button: button, item: button.parentNode, slug: button.getAttribute('data-lf-menu-toggle')};
    });
    var allButtons = document.querySelectorAll('[data-lf-menu-all]');

    if (sections.length === 0) {
        return;
    }

    /* The sections the person opened themselves. The section they are in opens without being added. */
    function remembered() {
        try {
            var list = JSON.parse(window.localStorage.getItem(STORAGE_KEY));

            return Array.isArray(list) ? list : [];
        } catch (error) {
            return [];
        }
    }

    function remember(list) {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(list));
        } catch (error) {
            // The choice still applies to this page even if it cannot be remembered.
        }
    }

    function isOpen(section) {
        return section.item.classList.contains('is-open');
    }

    function show(section, open) {
        section.item.classList.toggle('is-open', open);
        section.item.classList.toggle('is-collapsed', !open);
        section.button.setAttribute('aria-expanded', open ? 'true' : 'false');
        section.button.setAttribute('title', open ? 'Hide sub pages' : 'Show sub pages');
    }

    /* The two "all" buttons offer to close everything only once everything is open. */
    function showAllState() {
        var everyOpen = sections.every(isOpen);

        Array.prototype.forEach.call(allButtons, function (button) {
            button.classList.toggle('is-collapse', everyOpen);
            button.querySelector('[data-lf-menu-all-label]').textContent = everyOpen ? 'Collapse all' : 'Expand all';
        });
    }

    var saved = remembered();

    sections.forEach(function (section) {
        show(section, isOpen(section) || saved.indexOf(section.slug) !== -1);
        section.button.hidden = false;

        section.button.addEventListener('click', function () {
            var open = !isOpen(section);
            var list = remembered().filter(function (slug) {
                return slug !== section.slug;
            });

            show(section, open);
            remember(open ? list.concat(section.slug) : list);
            showAllState();
        });
    });

    Array.prototype.forEach.call(allButtons, function (button) {
        button.hidden = false;

        button.addEventListener('click', function () {
            var open = !sections.every(isOpen);

            sections.forEach(function (section) {
                show(section, open);
            });
            remember(open ? sections.map(function (section) {
                return section.slug;
            }) : []);
            showAllState();
            // The page changes height under the button, so keep the one just used in view.
            button.scrollIntoView({block: 'nearest'});
        });
    });

    showAllState();
}());
