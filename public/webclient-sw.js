/*
 * CENX Webclient: Service Worker (Geltungsbereich /app).
 *
 * Zeigt Benachrichtigungen für eingehende Anrufe und neue Chatnachrichten an. Android-Chrome erlaubt
 * Benachrichtigungen nur über einen Service Worker, nicht per „new Notification()“.
 * Ein Tipp auf die Benachrichtigung (oder auf „Annehmen“/„Ablehnen“) holt den
 * Webclient nach vorn und gibt die Aktion an die Seite weiter.
 *
 * Wichtig: Der Service Worker nimmt selbst keine Anrufe an und bekommt keine
 * Push-Nachrichten. Er wirkt nur, solange die Seite im Browser noch läuft.
 */
'use strict';

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('notificationclick', function (event) {
    var notification = event.notification;
    var data = notification.data || {};
    var action = event.action || 'open';
    notification.close();
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        var client = list.filter(function (c) {
            return new URL(c.url).pathname.indexOf('/app') === 0;
        })[0];
        if (client) {
            client.postMessage({ type: 'cenx-notification', action: action, call: data.call || null, chat: data.chat || null });
            return client.focus ? client.focus() : null;
        }
        return self.clients.openWindow ? self.clients.openWindow(data.chat ? '/app#chat/' + data.chat : '/app') : null;
    }));
});
