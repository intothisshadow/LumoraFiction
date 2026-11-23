// Makes the theme list apply itself: choosing a theme submits the form, so "Use this theme" is not needed. Without this
// script the button stays and works as before. The button is hidden only once the script is ready to do its job.
//
// A browser may fire "change" for every arrow key while the closed list is being moved through, and submitting then would
// switch the theme on the first press. A change that follows an arrow key waits for Enter or for the list to lose focus.
(function () {
    'use strict';

    var MOVING = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'PageUp', 'PageDown', 'Home', 'End'];

    Array.prototype.forEach.call(document.querySelectorAll('form.lf-theme-switch'), function (form) {
        var select = form.querySelector('select');
        var button = form.querySelector('button[type="submit"]');

        if (!select) {
            return;
        }

        var original = select.value;
        var moving = false;
        var submitted = false;
        var status = document.createElement('span');

        status.className = 'lf-screen-reader-text';
        status.setAttribute('role', 'status');
        form.appendChild(status);

        function apply() {
            if (submitted || select.value === original) {
                return;
            }

            submitted = true;
            status.textContent = 'Switching theme';

            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        select.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                moving = false;
                apply();
            } else if (MOVING.indexOf(event.key) !== -1) {
                moving = true;
            }
        });

        select.addEventListener('change', function () {
            if (!moving) {
                apply();
            }
        });

        select.addEventListener('blur', function () {
            if (moving) {
                moving = false;
                apply();
            }
        });

        // Picking with the mouse or a finger is a decision, not a walk through the options.
        select.addEventListener('mousedown', function () {
            moving = false;
        });

        form.classList.add('lf-theme-switch--auto');

        if (button) {
            button.hidden = true;
        }
    });
}());
