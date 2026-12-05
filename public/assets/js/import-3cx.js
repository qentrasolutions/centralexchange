/* Backup > Aus 3CX übernehmen: „alle auswählen“ je Bereich. */
(function () {
    'use strict';

    var form = document.querySelector('[data-import-3cx]');
    if (!form) {
        return;
    }

    function items(category) {
        return form.querySelectorAll('[data-import-item="' + category + '"]');
    }

    function sync(category) {
        var all = form.querySelector('[data-import-all="' + category + '"]');
        if (!all) {
            return;
        }
        var list = items(category);
        var checked = 0;
        list.forEach(function (box) {
            checked += box.checked ? 1 : 0;
        });
        all.checked = checked === list.length;
        all.indeterminate = checked > 0 && checked < list.length;
    }

    form.querySelectorAll('[data-import-all]').forEach(function (all) {
        var category = all.getAttribute('data-import-all');
        all.addEventListener('change', function () {
            items(category).forEach(function (box) {
                box.checked = all.checked;
            });
        });
    });
    form.querySelectorAll('[data-import-item]').forEach(function (box) {
        box.addEventListener('change', function () {
            sync(box.getAttribute('data-import-item'));
        });
    });
})();
