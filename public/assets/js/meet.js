/*
 * CENX Videokonferenzen: bettet Jitsi Meet über dessen IFrame-API ein.
 *
 * Wird vom Webclient (Ansicht „Meet“) und von der Einladungsseite für Gäste
 * (/meet/<code>) genutzt. Das Skript der IFrame-API kommt vom Jitsi-Server
 * selbst; die Content-Security-Policy der Seite lässt genau diesen Server zu.
 */
(function () {
    'use strict';

    var loading = null;

    function loadApi(domain) {
        if (window.JitsiMeetExternalAPI) {
            return Promise.resolve();
        }
        if (!loading) {
            loading = new Promise(function (resolve, reject) {
                var script = document.createElement('script');
                script.src = 'https://' + domain + '/external_api.js';
                script.async = true;
                script.onload = function () {
                    resolve();
                };
                script.onerror = function () {
                    loading = null;
                    reject(new Error('jitsi-unreachable'));
                };
                document.head.appendChild(script);
            });
        }
        return loading;
    }

    /**
     * Meeting in parent öffnen. data kommt vom Server: domain, room, jwt, name, title.
     * options.onClose wird gerufen, wenn man das Meeting verlässt.
     */
    function open(parent, data, options) {
        options = options || {};
        return loadApi(data.domain).then(function () {
            parent.textContent = '';
            var api = new window.JitsiMeetExternalAPI(data.domain, {
                roomName: data.room,
                jwt: data.jwt,
                parentNode: parent,
                width: '100%',
                height: '100%',
                lang: document.documentElement.lang || 'de',
                userInfo: { displayName: data.name, email: data.email || '' },
                configOverwrite: {
                    subject: data.title,
                    prejoinConfig: { enabled: true },
                    disableDeepLinking: true,
                    disableInviteFunctions: true,
                    requireDisplayName: true
                }
            });
            var closed = false;
            function close() {
                if (closed) {
                    return;
                }
                closed = true;
                try {
                    api.dispose();
                } catch (e) {
                    // schon geschlossen
                }
                if (options.onClose) {
                    options.onClose();
                }
            }
            api.addListener('readyToClose', close);
            return {
                api: api,
                leave: function () {
                    try {
                        api.executeCommand('hangup');
                    } catch (e) {
                        // ignorieren, close() räumt auf
                    }
                    close();
                }
            };
        });
    }

    window.CenxMeet = { open: open };

    // Einladungsseite für Gäste: Daten liegen als JSON in der Seite.
    var config = document.getElementById('cenx-meet');
    var frame = document.querySelector('[data-meet-frame]');
    if (!config || !frame) {
        return;
    }
    var data;
    try {
        data = JSON.parse(config.textContent);
    } catch (e) {
        return;
    }
    var left = document.querySelector('[data-meet-left]');
    var failed = document.querySelector('[data-meet-failed]');
    open(frame, data, {
        onClose: function () {
            frame.hidden = true;
            if (left) {
                left.hidden = false;
            }
        }
    }).catch(function () {
        frame.hidden = true;
        if (failed) {
            failed.hidden = false;
        }
    });
}());
