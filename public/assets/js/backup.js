/* Backup-Seite: solange ein Auftrag wartet oder läuft, alle 5 s nachsehen und
   die Seite neu laden, sobald er fertig ist. */
(function () {
    'use strict';

    var card = document.querySelector('[data-backup-status]');
    if (!card || card.getAttribute('data-pending') !== '1') {
        return;
    }

    function poll() {
        fetch('/backup/status', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                if (response.status === 401) {
                    window.location.href = '/login';
                    return null;
                }
                return response.json();
            })
            .then(function (data) {
                if (data && data.pending === false) {
                    window.location.href = '/backup';
                } else if (data) {
                    window.setTimeout(poll, 5000);
                }
            })
            .catch(function () {
                window.setTimeout(poll, 10000);
            });
    }

    window.setTimeout(poll, 5000);
}());
