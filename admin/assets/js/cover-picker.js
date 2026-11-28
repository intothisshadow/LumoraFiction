// Offers a library picture's description when it is chosen in the story form. It only fills the description field while
// that field is empty or still holds what was there before the writer touched it (the old text or an earlier
// suggestion), so nothing the writer typed is replaced. Without this script the suggestion is printed under each picture.
(function () {
    'use strict';

    var picker = document.querySelector('[data-lf-picture-picker]');
    var field = document.getElementById('cover_alt');

    if (!picker || !field) {
        return;
    }

    var original = field.value;
    var offered = original;

    picker.addEventListener('change', function (event) {
        if (event.target.name !== 'cover_choice' || (field.value !== '' && field.value !== offered)) {
            return;
        }

        offered = event.target.value === '0' ? original : event.target.getAttribute('data-lf-alt') || '';
        field.value = offered;
    });
}());
