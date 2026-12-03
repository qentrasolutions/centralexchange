/*
 * CENX Benutzer-Webclient (Lastenheft 5.12)
 *
 * - Team mit Live-Präsenz und Favoriten (F-WC-11), eigener Status (F-WC-12)
 * - Browser-Telefon über WebRTC mit SIP.js (F-WC-04, F-WC-05), Benachrichtigungen (F-WC-09)
 * - Anrufliste (F-WC-15), Kontakte (F-WC-16), Voicemail (F-WC-17), Warteschlangen (F-WC-24)
 * - Umleitungen selbst einstellen (F-WC-13), hell/dunkel (F-WC-25)
 *
 * Kein Framework, keine Inline-Skripte (Content-Security-Policy). Texte laufen
 * über die Funktion t(); die Übersetzungen legt das Template als JSON in #cenx-i18n ab.
 */
(function () {
    'use strict';

    // --- Übersetzungen und Hilfen ---------------------------------------------
    var messages = {};
    var catalog = document.getElementById('cenx-i18n');
    if (catalog) {
        try {
            messages = JSON.parse(catalog.textContent) || {};
        } catch (e) {
            messages = {};
        }
    }
    function t(text, params) {
        var result = Object.prototype.hasOwnProperty.call(messages, text) ? messages[text] : text;
        Object.keys(params || {}).forEach(function (key) {
            result = result.split('{' + key + '}').join(String(params[key]));
        });
        return result;
    }
    var locale = document.documentElement.lang || 'de';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function $(selector, root) {
        return (root || document).querySelector(selector);
    }

    function h(tag, attrs) {
        var el = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            var value = attrs[key];
            if (value === null || value === undefined || value === false) {
                return;
            }
            if (key === 'text') {
                el.textContent = value;
            } else if (key === 'class') {
                el.className = value;
            } else if (key.indexOf('on') === 0) {
                el.addEventListener(key.slice(2), value);
            } else {
                el.setAttribute(key, value === true ? '' : value);
            }
        });
        for (var i = 2; i < arguments.length; i++) {
            append(el, arguments[i]);
        }
        return el;
    }

    function append(el, child) {
        if (child === null || child === undefined || child === false) {
            return;
        }
        if (Array.isArray(child)) {
            child.forEach(function (c) {
                append(el, c);
            });
            return;
        }
        el.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
    }

    var ICONS = {
        phone: 'M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z',
        mobile: 'M7 2h10v20H7zM11 18h2',
        star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
        mail: 'M3 5h18v14H3zM3 6l9 7 9-7',
        trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
        edit: 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4',
        download: 'M12 3v12M7 10l5 5 5-5M4 20h16',
        add: 'M12 5v14M5 12h14',
        mic: 'M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3zM5 11a7 7 0 0 0 14 0M12 18v3',
        pause: 'M8 5v14M16 5v14',
        keypad: 'M6 5h.01M12 5h.01M18 5h.01M6 11h.01M12 11h.01M18 11h.01M6 17h.01M12 17h.01M18 17h.01',
        transfer: 'M4 8h13l-4-4M20 16H7l4 4',
        merge: 'M6 4v6a6 6 0 0 0 6 6h6M14 12l4 4-4 4M6 20v-4',
        hangup: 'M3 15c5-5 13-5 18 0l-3 3-3-2v-3c-2-.6-4-.6-6 0v3l-3 2z',
        user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6',
        play: 'M7 4l13 8-13 8z',
        video: 'M3 7h12v10H3zM15 10l6-3v10l-6-3z',
        link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
        refresh: 'M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7'
    };

    function icon(name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', ICONS[name] || ICONS.phone);
        svg.appendChild(path);
        return svg;
    }

    function iconButton(name, title, onclick, attrs) {
        var button = h('button', Object.assign({ type: 'button', class: 'wc-icon-button', title: title, 'aria-label': title, onclick: onclick }, attrs || {}));
        button.appendChild(icon(name));
        return button;
    }

    // Initialen aus den Wörtern mit Buchstaben. Namen wie „Nebenstelle 1001“ oder
    // reine Rufnummern zeigen die Nummer, sonst stünde überall dasselbe „N1“.
    function initials(name) {
        var text = String(name || '').trim();
        var words = text.split(/\s+/).filter(function (w) {
            return /\p{L}/u.test(w);
        });
        var digits = text.replace(/[^0-9]/g, '');
        if (words.length < 2 && digits) {
            return digits.slice(-4);
        }
        if (words.length >= 2) {
            return (words[0].charAt(0) + words[words.length - 1].charAt(0)).toUpperCase();
        }
        if (words.length === 1) {
            return words[0].charAt(0).toUpperCase() + words[0].charAt(1).toLowerCase();
        }
        return '?';
    }

    var AVATAR_COLORS = ['#4d5d6c', '#0f6e6a', '#6b4f9e', '#9a5b2f', '#2d6a9f', '#7a3e5b', '#3f7a3a', '#8a6d1d'];
    function avatar(name, url, cls) {
        var el = h('span', { class: 'wc-avatar' + (cls ? ' ' + cls : '') });
        var sum = 0;
        String(name).split('').forEach(function (c) {
            sum = (sum + c.charCodeAt(0)) % 997;
        });
        el.style.background = AVATAR_COLORS[sum % AVATAR_COLORS.length];
        if (url) {
            el.appendChild(h('img', { src: url, alt: '' }));
        } else {
            el.textContent = initials(name);
            if (/^[0-9]+$/.test(el.textContent)) {
                el.className += ' wc-avatar--digits';
            }
        }
        return el;
    }

    function formatTime(value) {
        var date = typeof value === 'number' ? new Date(value * 1000) : new Date(String(value).replace(' ', 'T'));
        if (isNaN(date.getTime())) {
            return String(value);
        }
        var today = new Date();
        var sameDay = date.toDateString() === today.toDateString();
        var time = date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
        return sameDay ? time : date.toLocaleDateString(locale, { day: '2-digit', month: '2-digit', year: '2-digit' }) + ' ' + time;
    }

    function duration(seconds) {
        seconds = Math.max(0, Math.floor(seconds));
        var m = Math.floor(seconds / 60);
        var s = seconds % 60;
        if (m >= 60) {
            return Math.floor(m / 60) + ':' + String(m % 60).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        }
        return m + ':' + String(s).padStart(2, '0');
    }

    function cleanNumber(value) {
        return String(value || '').replace(/[\s\/()\-.]/g, '');
    }

    function isDialable(value) {
        return /^\+?[0-9*#]{1,32}$/.test(cleanNumber(value));
    }

    var toastTimer = null;
    function toast(text, error) {
        var el = $('[data-toast]');
        el.textContent = text;
        el.className = 'wc-toast' + (error ? ' wc-toast--error' : '');
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            el.hidden = true;
        }, error ? 6000 : 3000);
    }

    function storage(key, value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem('cenx-wc-' + key);
            }
            window.localStorage.setItem('cenx-wc-' + key, value);
        } catch (e) {
            return null;
        }
        return value;
    }

    // --- Schnittstelle ---------------------------------------------------------
    function api(path, data) {
        var options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
        if (data) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
            options.headers['X-CSRF-Token'] = csrf;
            options.body = new URLSearchParams(data).toString();
        }
        return fetch('/app/api/' + path, options).then(function (response) {
            if (response.status === 401) {
                window.location.href = '/app/login';
                throw new Error(t('Bitte neu anmelden.'));
            }
            return response.json().catch(function () {
                return {};
            }).then(function (body) {
                if (!response.ok) {
                    throw new Error(body.error || t('Fehler {status}', { status: response.status }));
                }
                return body;
            });
        });
    }

    function failed(error) {
        toast(error && error.message ? error.message : String(error), true);
    }

    // --- Zustand ---------------------------------------------------------------
    var state = {
        boot: null,
        members: [],
        presence: null,
        counters: { missed: 0, voicemail: 0 },
        view: 'team',
        teamMode: storage('team-mode') || 'all',
        compact: storage('compact') === '1',
        ringer: storage('ringer') !== '0',
        device: storage('device') || 'browser',
        search: ''
    };

    var STATUS_COLORS = { available: 1, away: 1, dnd: 1, lunch: 1, trip: 1 };
    var LIVE_LABELS = {
        inuse: t('Im Gespräch'),
        busy: t('Im Gespräch'),
        onhold: t('Gespräch gehalten'),
        ringing: t('Klingelt'),
        unavailable: t('Nicht angemeldet')
    };

    function presenceClass(member) {
        if (member.live === 'inuse' || member.live === 'busy' || member.live === 'onhold' || member.live === 'ringing') {
            return member.live;
        }
        if (member.live === 'unavailable' && member.status === 'available') {
            return 'unavailable';
        }
        return STATUS_COLORS[member.status] ? member.status : 'unavailable';
    }

    function statusText(member) {
        if (LIVE_LABELS[member.live] && (member.live !== 'unavailable' || member.status === 'available')) {
            return LIVE_LABELS[member.live];
        }
        return member.status_label + (member.message ? ' · ' + member.message : '');
    }

    // --- Ansichten -------------------------------------------------------------
    var root = $('[data-view-root]');
    var toolbarExtra = $('[data-toolbar-extra]');
    var TITLES = {
        team: t('Team'),
        calls: t('Anrufe'),
        contacts: t('Kontakte'),
        voicemail: t('Voicemail'),
        queues: t('Warteschlangen'),
        chat: t('Chat'),
        meet: t('Meet'),
        settings: t('Einstellungen')
    };
    var views = {};

    function show(view) {
        if (!TITLES[view]) {
            view = 'team';
        }
        state.view = view;
        document.body.setAttribute('data-view', view);
        $('[data-view-title]').textContent = TITLES[view];
        document.querySelectorAll('[data-nav]').forEach(function (link) {
            if (link.getAttribute('data-nav') === view) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
        toolbarExtra.textContent = '';
        root.textContent = '';
        views[view]();
    }

    function segment(options, current, onchange) {
        var wrap = h('div', { class: 'wc-segment', role: 'group' });
        options.forEach(function (option) {
            wrap.appendChild(h('button', {
                type: 'button',
                'aria-pressed': option[0] === current ? 'true' : 'false',
                text: option[1],
                onclick: function () {
                    onchange(option[0]);
                }
            }));
        });
        return wrap;
    }

    function empty(text) {
        return h('p', { class: 'wc-empty', text: text });
    }

    // Team (F-WC-11)
    views.team = function () {
        toolbarExtra.appendChild(segment([
            ['all', t('Alle')],
            ['favorites', t('Favoriten')],
            ['departments', t('Abteilungen')]
        ], state.teamMode, function (mode) {
            state.teamMode = mode;
            storage('team-mode', mode);
            show('team');
        }));
        toolbarExtra.appendChild(h('button', {
            type: 'button',
            class: 'wc-button',
            'aria-pressed': state.compact ? 'true' : 'false',
            text: t('Kompakt'),
            onclick: function () {
                state.compact = !state.compact;
                storage('compact', state.compact ? '1' : '0');
                show('team');
            }
        }));
        renderTeam();
    };

    function matchesSearch(member) {
        var q = state.search.toLowerCase();
        if (!q) {
            return true;
        }
        return [member.name, member.number, member.department, member.email].concat(member.groups).some(function (value) {
            return String(value || '').toLowerCase().indexOf(q) !== -1;
        });
    }

    function renderTeam() {
        if (state.view !== 'team') {
            return;
        }
        var members = state.members.filter(matchesSearch);
        if (state.teamMode === 'favorites') {
            members = members.filter(function (m) {
                return m.favorite;
            });
        }
        root.textContent = '';
        if (members.length === 0) {
            root.appendChild(empty(state.teamMode === 'favorites'
                ? t('Noch keine Favoriten. Mit dem Stern bei einer Person hinzufügen.')
                : t('Niemand gefunden.')));
            return;
        }
        if (state.teamMode === 'departments') {
            var groups = {};
            members.forEach(function (m) {
                var keys = m.department ? [m.department] : (m.groups.length ? m.groups : [t('Ohne Abteilung')]);
                keys.forEach(function (key) {
                    (groups[key] = groups[key] || []).push(m);
                });
            });
            Object.keys(groups).sort(function (a, b) {
                return a.localeCompare(b, locale);
            }).forEach(function (key) {
                root.appendChild(h('h3', { class: 'wc-section-title', text: key + ' (' + groups[key].length + ')' }));
                root.appendChild(tiles(groups[key]));
            });
            return;
        }
        root.appendChild(tiles(members));
    }

    function tiles(members) {
        var grid = h('div', { class: 'wc-tiles' + (state.compact ? ' wc-tiles--compact' : '') });
        members.forEach(function (m) {
            // Der Präsenzpunkt sitzt neben (nicht in) dem runden Avatar, damit der Kreis ihn nicht abschneidet.
            var av = h('span', { class: 'wc-tile__avatar' },
                avatar(m.name, m.avatar_url),
                h('span', { class: 'wc-presence wc-tile__presence wc-presence--' + presenceClass(m) }));
            var meta = [m.position, m.department || m.groups.join(', ')].filter(Boolean).join(' · ');
            var actions = h('div', { class: 'wc-tile__actions' });
            if (!m.is_me) {
                actions.appendChild(iconButton('phone', t('{name} anrufen', { name: m.name }), function () {
                    phone.call(m.number, m.name);
                }));
                if (m.mobile) {
                    actions.appendChild(iconButton('mobile', t('Mobil anrufen: {number}', { number: m.mobile }), function () {
                        phone.call(m.mobile, m.name);
                    }));
                }
            }
            actions.appendChild(iconButton('star', m.favorite ? t('Aus Favoriten entfernen') : t('Zu Favoriten'), function () {
                m.favorite = !m.favorite;
                api('favorite', { extension_id: m.id, favorite: m.favorite ? '1' : '0' }).catch(failed);
                renderTeam();
            }, { 'aria-pressed': m.favorite ? 'true' : 'false' }));
            grid.appendChild(h('article', { class: 'wc-tile' + (m.is_me ? ' wc-tile--me' : ''), 'data-number': m.number },
                av,
                h('div', { class: 'wc-tile__body' },
                    h('span', { class: 'wc-tile__name', text: m.name.indexOf(m.number) === -1 ? m.name + ' ' + m.number : m.name, title: m.name }),
                    h('span', { class: 'wc-tile__status', text: statusText(m) }),
                    meta ? h('span', { class: 'wc-tile__meta', text: meta }) : null),
                actions));
        });
        return grid;
    }

    // Anrufliste (F-WC-15)
    var callFilter = 'all';
    views.calls = function () {
        toolbarExtra.appendChild(segment([
            ['all', t('Alle')],
            ['missed', t('Verpasst')],
            ['in', t('Eingehend')],
            ['out', t('Ausgehend')]
        ], callFilter, function (filter) {
            callFilter = filter;
            show('calls');
        }));
        if (!state.boot.extension) {
            root.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
            return;
        }
        api('calls?filter=' + encodeURIComponent(callFilter)).then(function (data) {
            if (state.view !== 'calls') {
                return;
            }
            if (data.calls.length === 0) {
                root.appendChild(empty(t('Keine Anrufe.')));
                return;
            }
            var list = h('ul', { class: 'wc-list' });
            data.calls.forEach(function (call) {
                var who = lookupName(call.number) || call.name;
                var dir = call.missed ? 'missed' : call.direction;
                var arrow = { in: '↙', out: '↗', missed: '↙' }[dir];
                var label = call.missed ? t('Verpasst') : (call.direction === 'in' ? t('Eingehend') : t('Ausgehend'));
                list.appendChild(h('li', null,
                    h('span', { class: 'wc-dir wc-dir--' + dir, title: label, text: arrow }),
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: who || call.number || t('Unbekannt') }),
                        h('span', { class: 'wc-list__sub', text: (who ? call.number + ' · ' : '') + label + (call.answered ? ' · ' + duration(call.duration) : '') })),
                    h('span', { class: 'wc-list__side', text: formatTime(call.time) }),
                    h('div', { class: 'wc-list__actions' },
                        call.number ? iconButton('phone', t('Zurückrufen'), function () {
                            phone.call(call.number, who);
                        }) : null,
                        call.number && !who ? iconButton('add', t('Als Kontakt speichern'), function () {
                            contactDialog({ phone_business: call.number });
                        }) : null)));
            });
            root.appendChild(list);
        }).catch(failed);
        if (state.counters.missed > 0) {
            api('calls/seen', {}).then(function () {
                state.counters.missed = 0;
                renderBadges();
            }).catch(function () {});
        }
    };

    function lookupName(number) {
        var n = cleanNumber(number);
        if (!n) {
            return '';
        }
        for (var i = 0; i < state.members.length; i++) {
            if (state.members[i].number === n) {
                return state.members[i].name;
            }
        }
        return '';
    }

    // Kontakte (F-WC-16)
    var contactBook = 'all';
    views.contacts = function () {
        toolbarExtra.appendChild(segment([
            ['all', t('Alle')],
            ['company', t('Firma')],
            ['personal', t('Persönlich')]
        ], contactBook, function (book) {
            contactBook = book;
            show('contacts');
        }));
        toolbarExtra.appendChild(h('button', {
            type: 'button',
            class: 'wc-button wc-button--primary',
            text: t('Neuer Kontakt'),
            onclick: function () {
                contactDialog({});
            }
        }));
        loadContacts();
    };

    var contactTimer = null;
    function loadContacts() {
        api('contacts?book=' + contactBook + '&q=' + encodeURIComponent(state.search)).then(function (data) {
            if (state.view !== 'contacts') {
                return;
            }
            root.textContent = '';
            if (data.contacts.length === 0) {
                root.appendChild(empty(t('Keine Kontakte gefunden.')));
                return;
            }
            var list = h('ul', { class: 'wc-list' });
            data.contacts.forEach(function (c) {
                var phones = h('div', { class: 'wc-list__actions' });
                [['phone_business', t('Geschäftlich'), 'phone'], ['phone_mobile', t('Mobil'), 'mobile'], ['phone_other', t('Andere'), 'phone']].forEach(function (p) {
                    if (c[p[0]]) {
                        phones.appendChild(iconButton(p[2], p[1] + ': ' + c[p[0]], function () {
                            phone.call(c[p[0]], c.name);
                        }));
                    }
                });
                if (c.email) {
                    phones.appendChild(h('a', { class: 'wc-icon-button', href: 'mailto:' + c.email, title: c.email }, icon('mail')));
                }
                // Firmeneinträge nur mit Recht „Firmentelefonbuch bearbeiten“
                if (c.editable) {
                    phones.appendChild(iconButton('edit', t('Bearbeiten'), function () {
                        contactDialog(c);
                    }));
                    phones.appendChild(iconButton('trash', t('Löschen'), function () {
                        var question = c.personal
                            ? t('Kontakt {name} löschen?', { name: c.name })
                            : t('{name} aus dem Firmentelefonbuch löschen? Das betrifft alle Benutzer.', { name: c.name });
                        if (window.confirm(question)) {
                            api('contacts/delete', { id: c.id }).then(function (result) {
                                if (result.warning) {
                                    toast(result.warning, true);
                                }
                                loadContacts();
                            }).catch(failed);
                        }
                    }));
                }
                var sub = [c.company !== c.name ? c.company : '', c.department, c.phone_business || c.phone_mobile || c.phone_other].filter(Boolean).join(' · ');
                list.appendChild(h('li', null,
                    avatar(c.name, null, 'wc-avatar--small'),
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: c.name }),
                        h('span', { class: 'wc-list__sub', text: sub })),
                    h('span', { class: 'wc-tag', text: c.personal ? t('Persönlich') : t('Firma') }),
                    phones));
            });
            root.appendChild(list);
        }).catch(failed);
    }

    var CONTACT_FIELDS = [
        ['first_name', t('Vorname')],
        ['last_name', t('Nachname')],
        ['company', t('Firma')],
        ['department', t('Abteilung')],
        ['phone_business', t('Telefon geschäftlich')],
        ['phone_mobile', t('Mobil')],
        ['phone_other', t('Telefon andere')],
        ['email', t('E-Mail')],
        ['notes', t('Notizen')]
    ];

    function contactDialog(contact) {
        var fields = {};
        var grid = h('div', { class: 'wc-form' });
        // Neuer Eintrag: Wer das Firmentelefonbuch pflegen darf, wählt das Telefonbuch
        var bookSelect = null;
        if (!contact.id && state.boot.user.can_edit_phonebook) {
            bookSelect = h('select', { name: 'book' },
                h('option', { value: 'personal', text: t('Persönliches Telefonbuch') }),
                h('option', { value: 'company', text: t('Firmentelefonbuch (für alle sichtbar)') }));
            bookSelect.value = contactBook === 'company' ? 'company' : 'personal';
            grid.appendChild(h('label', null, h('span', { text: t('Telefonbuch') }), bookSelect));
        }
        CONTACT_FIELDS.forEach(function (f) {
            fields[f[0]] = f[0] === 'notes'
                ? h('textarea', { name: f[0] })
                : h('input', { name: f[0], type: f[0] === 'email' ? 'email' : (f[0].indexOf('phone') === 0 ? 'tel' : 'text') });
            fields[f[0]].value = contact[f[0]] || '';
            grid.appendChild(h('label', null, h('span', { text: f[1] }), fields[f[0]]));
        });
        dialog(contact.id ? t('Kontakt bearbeiten') : t('Neuer Kontakt'), grid, t('Speichern'), function () {
            var data = { id: contact.id || '', book: bookSelect ? bookSelect.value : 'personal' };
            Object.keys(fields).forEach(function (key) {
                data[key] = fields[key].value;
            });
            return api('contacts/save', data).then(function (result) {
                toast(result.warning || t('Kontakt gespeichert.'), Boolean(result.warning));
                if (state.view === 'contacts') {
                    loadContacts();
                }
            });
        });
    }

    // Voicemail (F-WC-17)
    views.voicemail = function () {
        if (!state.boot.extension) {
            root.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
            return;
        }
        api('voicemail').then(function (data) {
            if (state.view !== 'voicemail') {
                return;
            }
            if (!data.available) {
                root.appendChild(empty(t('Für diese Nebenstelle ist keine Mailbox eingerichtet.')));
                return;
            }
            if (data.messages.length === 0) {
                root.appendChild(empty(t('Keine Sprachnachrichten.')));
                return;
            }
            var list = h('ul', { class: 'wc-list' });
            data.messages.forEach(function (msg) {
                var src = '/app/voicemail/audio?folder=' + encodeURIComponent(msg.folder) + '&file=' + encodeURIComponent(msg.file);
                var who = msg.caller || lookupName(msg.number) || msg.number || t('Unbekannt');
                var item;
                var player = h('audio', { controls: true, preload: 'none', src: src });
                player.addEventListener('play', function () {
                    if (msg.folder === 'INBOX') {
                        msg.folder = 'Old';
                        item.classList.remove('wc-unread');
                        api('voicemail/heard', { id: msg.id }).then(function () {
                            state.counters.voicemail = Math.max(0, state.counters.voicemail - 1);
                            renderBadges();
                        }).catch(function () {});
                    }
                });
                item = h('li', { class: msg.folder === 'INBOX' ? 'wc-unread' : '' },
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: who }),
                        h('span', { class: 'wc-list__sub', text: (msg.caller && msg.number ? msg.number + ' · ' : '') + formatTime(msg.time) + ' · ' + duration(msg.duration) })),
                    player,
                    h('div', { class: 'wc-list__actions' },
                        msg.number ? iconButton('phone', t('Zurückrufen'), function () {
                            phone.call(msg.number, who);
                        }) : null,
                        h('a', { class: 'wc-icon-button', href: src + '&download=1', title: t('Herunterladen') }, icon('download')),
                        iconButton('trash', t('Löschen'), function () {
                            if (window.confirm(t('Sprachnachricht löschen?'))) {
                                api('voicemail/delete', { id: msg.id }).then(function () {
                                    show('voicemail');
                                }).catch(failed);
                            }
                        })));
                list.appendChild(item);
            });
            root.appendChild(list);
            root.appendChild(h('p', { class: 'wc-empty', text: t('Eigene Ansage der Mailbox: am Telefon {code} wählen und „Optionen“ wählen.', { code: document.body.getAttribute('data-voicemail-code') || '*97' }) }));
        }).catch(failed);
    };

    // Warteschlangen (F-WC-24)
    views.queues = function () {
        if (!state.boot.extension) {
            root.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
            return;
        }
        api('queues').then(function (data) {
            if (state.view !== 'queues') {
                return;
            }
            if (data.queues.length === 0) {
                root.appendChild(empty(t('Es gibt keine Warteschlangen.')));
                return;
            }
            var list = h('ul', { class: 'wc-list' });
            data.queues.forEach(function (q) {
                var control;
                if (q.static) {
                    control = h('span', { class: 'wc-tag', text: t('fest zugeordnet') });
                } else {
                    control = h('button', {
                        type: 'button',
                        class: 'wc-button' + (q.logged_in ? '' : ' wc-button--primary'),
                        text: q.logged_in ? t('Abmelden') : t('Anmelden'),
                        onclick: function () {
                            api('queues/login', { queue_id: q.id, login: q.logged_in ? '0' : '1' }).then(function () {
                                toast(q.logged_in ? t('Von {name} abgemeldet.', { name: q.name }) : t('Bei {name} angemeldet.', { name: q.name }));
                                show('queues');
                            }).catch(failed);
                        }
                    });
                }
                list.appendChild(h('li', null,
                    h('span', { class: 'wc-presence wc-presence--' + (q.logged_in ? 'available' : 'unavailable') }),
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: q.name + ' · ' + q.number }),
                        h('span', { class: 'wc-list__sub', text: t('{waiting} wartend, längste Wartezeit {wait}, {agents} Agenten', { waiting: q.waiting, wait: duration(q.longest_wait), agents: q.agents }) })),
                    control));
            });
            root.appendChild(list);
        }).catch(failed);
    };

    function placeholder(iconName, title, text) {
        return h('div', { class: 'wc-placeholder' }, icon(iconName), h('h2', { text: title }), h('p', { text: text }));
    }

    views.chat = function () {
        root.appendChild(placeholder('mail', t('Chat'), t('Der interne Chat kommt in der nächsten Ausbaustufe des Webclients.')));
    };

    // Meet: Videokonferenzen mit Jitsi Meet (bis 12 Personen)
    var meeting = { session: null, stage: null, back: null, title: '' };

    function meetStage() {
        if (!meeting.stage) {
            meeting.stage = h('div', { class: 'wc-meet-stage' });
            root.parentNode.insertBefore(meeting.stage, root.nextSibling);
            meeting.back = h('button', {
                type: 'button',
                class: 'wc-button wc-button--primary wc-meet-back',
                onclick: function () {
                    window.location.hash = 'meet';
                    show('meet');
                }
            }, icon('video'), h('span', { text: t('Zurück zum Meeting') }));
            document.body.appendChild(meeting.back);
        }
        return meeting.stage;
    }

    function leaveMeeting() {
        if (meeting.session) {
            var session = meeting.session;
            meeting.session = null;
            session.leave();
        }
        if (meeting.stage) {
            meeting.stage.textContent = '';
        }
        document.body.classList.remove('wc-in-meeting');
        if (state.view === 'meet') {
            show('meet');
        }
    }

    function joinMeeting(params) {
        if (meeting.session) {
            toast(t('Es läuft bereits ein Meeting.'), true);
            return;
        }
        if (!window.CenxMeet) {
            failed(new Error(t('Der Videokonferenz-Server ist nicht erreichbar.')));
            return;
        }
        api('meetings/join', params).then(function (data) {
            meeting.title = data.title;
            document.body.classList.add('wc-in-meeting');
            window.location.hash = 'meet';
            show('meet');
            return window.CenxMeet.open(meetStage(), data, { onClose: function () {
                meeting.session = null;
                leaveMeeting();
            } }).then(function (session) {
                meeting.session = session;
            });
        }).catch(function (error) {
            document.body.classList.remove('wc-in-meeting');
            if (error && error.message === 'jitsi-unreachable') {
                error = new Error(t('Der Videokonferenz-Server ist nicht erreichbar.'));
            }
            failed(error);
            if (state.view === 'meet') {
                show('meet');
            }
        });
    }

    function copyLink(link) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(link).then(function () {
                toast(t('Einladungslink kopiert.'));
            }).catch(function () {
                window.prompt(t('Einladungslink'), link);
            });
        } else {
            window.prompt(t('Einladungslink'), link);
        }
    }

    views.meet = function () {
        if (document.body.classList.contains('wc-in-meeting')) {
            $('[data-view-title]').textContent = t('Meet') + ' · ' + meeting.title;
            toolbarExtra.appendChild(h('button', {
                type: 'button',
                class: 'wc-button wc-button--danger',
                text: t('Meeting verlassen'),
                onclick: leaveMeeting
            }));
            return;
        }
        api('meetings').then(function (data) {
            if (state.view !== 'meet' || document.body.classList.contains('wc-in-meeting')) {
                return;
            }
            root.textContent = '';
            if (!data.enabled) {
                root.appendChild(placeholder('video', t('Meet'), t('Videokonferenzen sind auf dieser Anlage noch nicht eingerichtet. Bitte an die Administration wenden.')));
                return;
            }
            var title = h('input', { type: 'text', name: 'title', maxlength: '120', placeholder: t('Titel, z. B. Projektbesprechung') });
            var form = h('form', { class: 'wc-meet-new' },
                title,
                h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: t('Meeting anlegen') }),
                h('button', {
                    type: 'button',
                    class: 'wc-button',
                    text: t('Sofort starten'),
                    onclick: function () {
                        api('meetings/create', { title: title.value }).then(function (created) {
                            joinMeeting({ id: created.meeting.id });
                        }).catch(failed);
                    }
                }));
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                api('meetings/create', { title: title.value }).then(function (created) {
                    toast(t('Meeting {title} angelegt.', { title: created.meeting.title }));
                    show('meet');
                }).catch(failed);
            });
            root.appendChild(form);
            root.appendChild(h('p', { class: 'wc-hint', text: t('Bis zu {max} Personen mit Video. Gäste ohne Konto kommen über den Einladungslink hinein.', { max: data.max_participants }) }));

            if (data.meetings.length === 0) {
                root.appendChild(empty(t('Noch keine Meetings angelegt.')));
                return;
            }
            var list = h('ul', { class: 'wc-list' });
            data.meetings.forEach(function (m) {
                var actions = h('div', { class: 'wc-list__actions' });
                if (data.guests) {
                    actions.appendChild(iconButton('link', t('Einladungslink kopieren'), function () {
                        copyLink(m.link);
                    }));
                    actions.appendChild(iconButton('refresh', t('Neuen Einladungslink erzeugen'), function () {
                        if (window.confirm(t('Neuen Link erzeugen? Der bisherige Link funktioniert danach nicht mehr.'))) {
                            api('meetings/link', { id: m.id }).then(function (renewed) {
                                copyLink(renewed.meeting.link);
                                show('meet');
                            }).catch(failed);
                        }
                    }));
                }
                actions.appendChild(iconButton('trash', t('Löschen'), function () {
                    if (window.confirm(t('Meeting {title} löschen?', { title: m.title }))) {
                        api('meetings/delete', { id: m.id }).then(function () {
                            show('meet');
                        }).catch(failed);
                    }
                }));
                list.appendChild(h('li', null,
                    h('span', { class: 'wc-avatar wc-avatar--small wc-meet-icon' }, icon('video')),
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: m.title }),
                        h('span', { class: 'wc-list__sub', text: m.last_used_at
                            ? t('Zuletzt {time}', { time: formatTime(m.last_used_at) })
                            : t('Angelegt {time}', { time: formatTime(m.created_at) }) })),
                    h('button', {
                        type: 'button',
                        class: 'wc-button wc-button--primary',
                        text: t('Beitreten'),
                        onclick: function () {
                            joinMeeting({ id: m.id });
                        }
                    }),
                    actions));
            });
            root.appendChild(list);
        }).catch(failed);
    };

    // Einstellungen: Umleitungen (F-WC-13), Gerät, Klingelton, Darstellung
    views.settings = function () {
        if (state.boot.extension) {
            var fw = state.boot.extension.forwarding;
            var inputs = {};
            var form = h('form', { class: 'wc-form' });
            [
                ['forward_always', t('Sofort umleiten an'), t('Leer = keine Umleitung. Hat Vorrang vor allem anderen.')],
                ['forward_busy', t('Bei besetzt oder „Nicht stören“ an'), t('Leer = Mailbox')],
                ['forward_no_answer', t('Bei Nichtmelden an'), t('Leer = Mailbox')],
                ['forward_unavailable', t('Wenn kein Gerät angemeldet ist, an'), t('Leer = Mailbox')],
                ['away_target', t('Bei Abwesend, Mittagspause oder Dienstreise an'), t('Gilt sofort, solange der Status nicht „Verfügbar“ ist. Leer = normal klingeln.')]
            ].forEach(function (f) {
                inputs[f[0]] = h('input', { name: f[0], type: 'tel', placeholder: t('Nummer oder Nebenstelle') });
                inputs[f[0]].value = fw[f[0]] || '';
                form.appendChild(h('label', null, h('span', { text: f[1] }), inputs[f[0]], h('span', { class: 'wc-hint', text: f[2] })));
            });
            inputs.ring_timeout_seconds = h('input', { name: 'ring_timeout_seconds', type: 'number', min: '5', max: '120' });
            inputs.ring_timeout_seconds.value = fw.ring_timeout_seconds;
            form.appendChild(h('label', null, h('span', { text: t('Klingeldauer in Sekunden') }), inputs.ring_timeout_seconds));
            form.appendChild(h('div', { class: 'wc-form__actions' }, h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: t('Speichern') })));
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var data = {};
                Object.keys(inputs).forEach(function (key) {
                    data[key] = inputs[key].value;
                });
                api('forwarding', data).then(function (result) {
                    state.boot.extension.forwarding = result.forwarding;
                    toast(result.warning || t('Umleitungen gespeichert.'), Boolean(result.warning));
                }).catch(failed);
            });
            root.appendChild(h('div', { class: 'wc-card' },
                h('h2', { text: t('Umleitungen für Nebenstelle {number}', { number: state.boot.extension.number }) }), form));
        }

        var device = h('select', { onchange: function () {
            setDevice(device.value);
        } }, h('option', { value: 'browser', text: t('Browser') }), h('option', { value: 'phone', text: t('Tischtelefon') }));
        device.value = state.device;
        var theme = h('select', { onchange: function () {
            storage('theme', theme.value);
            applyTheme();
        } }, h('option', { value: '', text: t('wie das System') }), h('option', { value: 'light', text: t('hell') }), h('option', { value: 'dark', text: t('dunkel') }));
        theme.value = storage('theme') || '';
        var ringer = h('input', { type: 'checkbox', onchange: function () {
            setRinger(ringer.checked);
        } });
        ringer.checked = state.ringer;
        var notify = h('button', {
            type: 'button',
            class: 'wc-button',
            text: notificationsAllowed() ? t('Benachrichtigungen sind erlaubt') : t('Benachrichtigungen erlauben'),
            disabled: notificationsAllowed() || !('Notification' in window),
            onclick: function () {
                requestNotifications(true);
            }
        });
        var speaker = h('select', { onchange: function () {
            storage('speaker', speaker.value);
            phone.applySpeaker();
        } }, h('option', { value: '', text: t('Standard') }));
        if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
            navigator.mediaDevices.enumerateDevices().then(function (devices) {
                devices.filter(function (d) {
                    return d.kind === 'audiooutput' && d.deviceId && d.deviceId !== 'default';
                }).forEach(function (d) {
                    speaker.appendChild(h('option', { value: d.deviceId, text: d.label || d.deviceId.slice(0, 8) }));
                });
                speaker.value = storage('speaker') || '';
            }).catch(function () {});
        }
        root.appendChild(h('div', { class: 'wc-card' },
            h('h2', { text: t('Telefon und Darstellung') }),
            h('div', { class: 'wc-form' },
                h('label', null, h('span', { text: t('Anrufen über') }), device),
                h('label', null, h('span', { text: t('Lautsprecher bzw. Headset') }), speaker),
                h('label', { class: 'wc-switch' }, ringer, h('span', { text: t('Klingelton im Browser') })),
                h('label', null, h('span', { text: t('Darstellung') }), theme),
                notify)));
    };

    function applyTheme() {
        var theme = storage('theme');
        if (theme === 'light' || theme === 'dark') {
            document.documentElement.setAttribute('data-theme', theme);
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
    }

    // --- Dialog ------------------------------------------------------------------
    var dialogEl = $('[data-dialog]');
    var dialogForm = $('[data-dialog-form]');
    function dialog(title, body, submitLabel, onsubmit) {
        dialogForm.textContent = '';
        var error = h('p', { class: 'wc-banner wc-banner--error', hidden: true });
        dialogForm.appendChild(h('h3', { text: title }));
        dialogForm.appendChild(error);
        dialogForm.appendChild(body);
        dialogForm.appendChild(h('div', { class: 'wc-form__actions' },
            h('button', { type: 'button', class: 'wc-button', text: t('Abbrechen'), onclick: function () {
                dialogEl.close();
            } }),
            h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: submitLabel })));
        dialogForm.onsubmit = function (event) {
            event.preventDefault();
            Promise.resolve(onsubmit()).then(function () {
                dialogEl.close();
            }).catch(function (e) {
                error.textContent = e.message;
                error.hidden = false;
            });
        };
        dialogEl.showModal();
    }

    // --- Status (F-WC-12) ---------------------------------------------------------
    var meToggle = $('[data-me-toggle]');
    var meMenu = $('[data-me-menu]');
    function setMenu(open) {
        meMenu.hidden = !open;
        meToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    meToggle.addEventListener('click', function (event) {
        event.stopPropagation();
        setMenu(meMenu.hidden);
    });
    document.addEventListener('click', function (event) {
        if (!meMenu.hidden && !meMenu.contains(event.target)) {
            setMenu(false);
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setMenu(false);
            hideSuggest();
        }
    });
    meMenu.querySelectorAll('[data-status]').forEach(function (button) {
        button.addEventListener('click', function () {
            setMenu(false);
            setPresence({ status: button.getAttribute('data-status'), message: '' });
        });
    });
    meMenu.querySelector('[data-status-dialog]').addEventListener('click', function () {
        setMenu(false);
        var select = h('select', { name: 'status' });
        state.boot.statuses.forEach(function (s) {
            select.appendChild(h('option', { value: s.id, text: s.label }));
        });
        select.value = state.presence && state.presence.status !== 'available' ? state.presence.status : 'away';
        var message = h('input', { type: 'text', maxlength: '128', placeholder: t('z. B. Im Termin bis 15 Uhr') });
        message.value = state.presence ? state.presence.message : '';
        var minutes = h('select', null,
            h('option', { value: '30', text: t('30 Minuten') }),
            h('option', { value: '60', text: t('1 Stunde') }),
            h('option', { value: '120', text: t('2 Stunden') }),
            h('option', { value: '240', text: t('4 Stunden') }),
            h('option', { value: 'today', text: t('bis heute Abend') }),
            h('option', { value: '0', text: t('bis ich ihn ändere') }));
        dialog(t('Status vorübergehend setzen'), h('div', { class: 'wc-form' },
            h('label', null, h('span', { text: t('Status') }), select),
            h('label', null, h('span', { text: t('Statusnachricht') }), message),
            h('label', null, h('span', { text: t('Danach wieder „Verfügbar“') }), minutes)), t('Übernehmen'), function () {
            var value = minutes.value;
            if (value === 'today') {
                var end = new Date();
                end.setHours(23, 59, 0, 0);
                value = String(Math.max(1, Math.round((end - new Date()) / 60000)));
            }
            return setPresence({ status: select.value, message: message.value, minutes: value });
        });
    });

    function setPresence(data) {
        return api('presence', data).then(function (result) {
            state.presence = result.presence;
            renderMe();
            refreshTeam();
        }).catch(function (e) {
            failed(e);
            throw e;
        });
    }

    function renderMe() {
        var p = state.presence || { status: 'available', message: '' };
        var dot = $('[data-me-presence]');
        dot.className = 'wc-presence wc-presence--' + p.status;
        meMenu.querySelectorAll('[data-status]').forEach(function (button) {
            button.setAttribute('aria-checked', button.getAttribute('data-status') === p.status ? 'true' : 'false');
        });
        var text = p.label || '';
        if (p.message) {
            text += ' · ' + p.message;
        }
        if (p.until) {
            text += ' · ' + t('bis {time}', { time: new Date(p.until).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' }) });
        }
        $('[data-me-message]').textContent = text;
        var avatarEl = $('[data-me-avatar]');
        if (state.boot && state.boot.user.avatar_url && !avatarEl.querySelector('img')) {
            avatarEl.textContent = '';
            avatarEl.appendChild(h('img', { src: state.boot.user.avatar_url, alt: '' }));
        }
    }

    function setRinger(on) {
        state.ringer = on;
        storage('ringer', on ? '1' : '0');
        $('[data-ringer-label]').textContent = on ? t('Klingelton aus') : t('Klingelton ein');
        if (!on) {
            ringtone.stop();
        }
    }
    $('[data-ringer-toggle]').addEventListener('click', function () {
        setRinger(!state.ringer);
        setMenu(false);
    });
    document.querySelectorAll('[data-go]').forEach(function (el) {
        el.addEventListener('click', function () {
            setMenu(false);
            window.location.hash = el.getAttribute('data-go');
        });
    });

    // --- Team laden, Zähler -------------------------------------------------------
    var teamTimer = null;
    function refreshTeam() {
        clearTimeout(teamTimer);
        return api('team').then(function (data) {
            state.members = data.members;
            state.presence = data.presence;
            state.counters = data.counters;
            renderMe();
            renderBadges();
            renderTeam();
        }).catch(function () {}).then(function () {
            teamTimer = setTimeout(refreshTeam, document.hidden ? 20000 : 2500);
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshTeam();
            // iOS unterbricht den Ton im Hintergrund („interrupted“)
            if (audioContext && audioContext.state !== 'running') {
                audioContext.resume().catch(function () {});
            }
            phone.resume();
        }
    });
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', function (event) {
            var data = event.data || {};
            if (data.type === 'cenx-notification') {
                phone.notificationAction(data.action, data.call);
            }
        });
    }

    function renderBadges() {
        [['calls', state.counters.missed], ['voicemail', state.counters.voicemail]].forEach(function (b) {
            var el = $('[data-badge="' + b[0] + '"]');
            el.hidden = !b[1];
            el.textContent = b[1] > 99 ? '99+' : String(b[1]);
        });
        var total = state.counters.missed + state.counters.voicemail + phone.ringingCount();
        document.title = (total ? '(' + total + ') ' : '') + document.title.replace(/^\(\d+\+?\)\s/, '');
    }

    // --- Suche und Wählfeld (F-WC-04) ----------------------------------------------
    var searchInput = $('[data-search]');
    var suggestList = $('[data-suggest]');
    var suggestions = [];
    var selected = -1;
    var suggestTimer = null;

    function hideSuggest() {
        suggestList.hidden = true;
        selected = -1;
    }

    function renderSuggest() {
        suggestList.textContent = '';
        if (suggestions.length === 0) {
            hideSuggest();
            return;
        }
        suggestions.forEach(function (s, i) {
            var li = h('li', { role: 'option', 'aria-selected': i === selected ? 'true' : 'false' },
                avatar(s.name, s.avatar, 'wc-avatar--small'),
                h('span', { text: s.name }),
                h('small', { text: s.number + (s.kind ? ' · ' + s.kind : '') }));
            li.addEventListener('mousedown', function (event) {
                event.preventDefault();
                choose(s);
            });
            suggestList.appendChild(li);
        });
        suggestList.hidden = false;
    }

    function choose(s) {
        hideSuggest();
        searchInput.value = '';
        state.search = '';
        phone.call(s.number, s.name);
        if (state.view === 'team') {
            renderTeam();
        }
    }

    searchInput.addEventListener('input', function () {
        state.search = searchInput.value.trim();
        if (state.view === 'team') {
            renderTeam();
        }
        clearTimeout(suggestTimer);
        var q = state.search;
        if (q.length < 2) {
            suggestions = [];
            renderSuggest();
            return;
        }
        var ql = q.toLowerCase();
        suggestions = state.members.filter(function (m) {
            return !m.is_me && (m.name.toLowerCase().indexOf(ql) !== -1 || m.number.indexOf(q) === 0 || (m.email || '').toLowerCase().indexOf(ql) === 0);
        }).slice(0, 6).map(function (m) {
            return { name: m.name, number: m.number, avatar: m.avatar_url, kind: t('Team') };
        });
        renderSuggest();
        suggestTimer = setTimeout(function () {
            if (state.view === 'contacts') {
                loadContacts();
            }
            api('contacts?q=' + encodeURIComponent(q)).then(function (data) {
                if (searchInput.value.trim() !== q) {
                    return;
                }
                data.contacts.slice(0, 8).forEach(function (c) {
                    [['phone_business', t('Geschäftlich')], ['phone_mobile', t('Mobil')], ['phone_other', t('Andere')]].forEach(function (p) {
                        if (c[p[0]] && suggestions.length < 12) {
                            suggestions.push({ name: c.name, number: c[p[0]], kind: p[1] });
                        }
                    });
                });
                renderSuggest();
            }).catch(function () {});
        }, 250);
    });

    searchInput.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (suggestions.length) {
                selected = (selected + (event.key === 'ArrowDown' ? 1 : -1) + suggestions.length) % suggestions.length;
                renderSuggest();
            }
        }
    });
    searchInput.addEventListener('blur', function () {
        setTimeout(hideSuggest, 150);
    });

    $('[data-search-form]').addEventListener('submit', function (event) {
        event.preventDefault();
        if (selected >= 0 && suggestions[selected]) {
            choose(suggestions[selected]);
            return;
        }
        var value = searchInput.value.trim();
        if (isDialable(value)) {
            searchInput.value = '';
            state.search = '';
            hideSuggest();
            phone.call(cleanNumber(value), '');
            if (state.view === 'team') {
                renderTeam();
            }
        } else if (suggestions.length) {
            choose(suggestions[0]);
        } else {
            toast(t('Bitte eine Nummer eingeben oder eine Person auswählen.'), true);
        }
    });

    function setDevice(value) {
        state.device = value === 'phone' ? 'phone' : 'browser';
        storage('device', state.device);
        $('[data-device]').value = state.device;
    }
    $('[data-device]').addEventListener('change', function (event) {
        setDevice(event.target.value);
    });

    // --- Benachrichtigungen (F-WC-09) ------------------------------------------
    function notificationsAllowed() {
        return 'Notification' in window && Notification.permission === 'granted';
    }

    function requestNotifications(explicit) {
        if (!('Notification' in window) || Notification.permission !== 'default') {
            return;
        }
        if (!explicit && storage('notify-asked') === '1') {
            return;
        }
        storage('notify-asked', '1');
        Notification.requestPermission().then(function () {
            if (state.view === 'settings') {
                show('settings');
            }
        });
    }

    // Service Worker (Smartphone): Android zeigt Benachrichtigungen nur darüber an,
    // als installierte Web-App auch iOS ab 16.4. Er gibt Tipps darauf an die Seite zurück.
    var swRegistration = null;
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/webclient-sw.js', { scope: '/app' }).then(function (registration) {
            swRegistration = registration;
        }).catch(function () {});
    }

    function notify(title, body, onclick, options) {
        if (!notificationsAllowed() || (!document.hidden && document.hasFocus())) {
            return null;
        }
        options = options || {};
        if (swRegistration && typeof swRegistration.showNotification === 'function') {
            var tag = options.tag || 'cenx-call';
            swRegistration.showNotification(title, {
                body: body,
                tag: tag,
                renotify: true,
                requireInteraction: true,
                icon: '/assets/img/app-icon-192.png',
                vibrate: [400, 200, 400],
                data: options.data || {},
                actions: options.actions || []
            }).catch(function () {});
            return {
                close: function () {
                    swRegistration.getNotifications({ tag: tag }).then(function (list) {
                        list.forEach(function (n) {
                            n.close();
                        });
                    }).catch(function () {});
                }
            };
        }
        try {
            var n = new Notification(title, { body: body, tag: 'cenx-call', requireInteraction: true, icon: '/branding/logo' });
            n.onclick = function () {
                window.focus();
                n.close();
                if (onclick) {
                    onclick();
                }
            };
            return n;
        } catch (e) {
            return null;
        }
    }

    // --- Klingelton (WebAudio, keine Audiodatei nötig) ---------------------------
    var audioContext = null;
    function context() {
        var Ctx = window.AudioContext || window.webkitAudioContext;
        if (!audioContext && Ctx) {
            audioContext = new Ctx();
        }
        if (audioContext && audioContext.state === 'suspended') {
            audioContext.resume().catch(function () {});
        }
        return audioContext;
    }
    // Browser erlauben Ton erst nach einer Bedienung: beim ersten Klick vorbereiten.
    // Auf Touch-Geräten zählt erst das Loslassen (touchend/click) als Bedienung.
    var unlockEvents = ['pointerdown', 'touchend', 'click', 'keydown'];
    function firstInteraction(event) {
        if (event.type === 'pointerdown' && event.pointerType !== 'mouse') {
            return;
        }
        context();
        requestNotifications(false);
        unlockEvents.forEach(function (type) {
            document.removeEventListener(type, firstInteraction, true);
        });
    }
    unlockEvents.forEach(function (type) {
        document.addEventListener(type, firstInteraction, true);
    });

    var ringtone = (function () {
        var timer = null;
        function burst() {
            if (typeof navigator.vibrate === 'function' && !document.hidden) {
                try {
                    navigator.vibrate([400, 200, 400]);
                } catch (e) { /* ohne Bedienung erlaubt Chrome keine Vibration */ }
            }
            var ctx = context();
            if (!ctx) {
                return;
            }
            var now = ctx.currentTime;
            [0, 0.45].forEach(function (offset) {
                var gain = ctx.createGain();
                gain.gain.setValueAtTime(0.0001, now + offset);
                gain.gain.exponentialRampToValueAtTime(0.18, now + offset + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + 0.38);
                gain.connect(ctx.destination);
                [440, 480].forEach(function (freq) {
                    var osc = ctx.createOscillator();
                    osc.frequency.value = freq;
                    osc.connect(gain);
                    osc.start(now + offset);
                    osc.stop(now + offset + 0.4);
                });
            });
        }
        return {
            start: function () {
                if (timer || !state.ringer) {
                    return;
                }
                burst();
                timer = setInterval(burst, 3000);
            },
            stop: function () {
                clearInterval(timer);
                timer = null;
                if (typeof navigator.vibrate === 'function') {
                    try {
                        navigator.vibrate(0);
                    } catch (e) { /* egal */ }
                }
            }
        };
    })();

    // --- Telefon (WebRTC über SIP.js) -------------------------------------------
    var phone = (function () {
        var panel = $('[data-phone]');
        var callsEl = $('[data-calls]');
        var dialInput = $('[data-dial-input]');
        var regEl = $('[data-registration]');
        var regText = $('[data-registration-text]');
        var remoteAudio = $('[data-remote-audio]');
        var ua = null;
        var registerer = null;
        var domain = '';
        var calls = [];
        var nextId = 1;
        var reconnectDelay = 2000;
        var mixer = null;
        var tick = null;
        var audioBlocked = false;
        var wakeLock = null;
        // Smartphone/Tablet: Wähltasten statt Bildschirmtastatur
        var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
        if (touch) {
            dialInput.setAttribute('inputmode', 'none');
        }

        // Verständliche Meldungen für Mikrofon-Fehler des Browsers (getUserMedia),
        // statt englischer Texte wie „The object can not be found here.“
        function mediaError(error) {
            var name = error && error.name ? error.name : '';
            var message = error && error.message ? error.message : String(error);
            var text;
            if (!window.isSecureContext || /insecure context/i.test(message) || name === 'SecurityError') {
                text = t('Telefonieren im Browser ist nur über eine sichere Verbindung (HTTPS) möglich. Bitte den Webclient über https:// aufrufen.');
            } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
                text = t('Kein Mikrofon gefunden. Bitte ein Headset oder Mikrofon anschließen und erneut versuchen.');
            } else if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                text = t('Der Zugriff auf das Mikrofon wurde verweigert. Bitte das Mikrofon für diese Seite erlauben (Symbol links in der Adresszeile) und erneut versuchen.');
            } else if (name === 'NotReadableError' || name === 'TrackStartError') {
                text = t('Das Mikrofon kann nicht verwendet werden, vermutlich ist es von einem anderen Programm belegt (z. B. Teams oder Zoom).');
            } else if (name === 'OverconstrainedError') {
                text = t('Das eingestellte Mikrofon ist nicht verfügbar. Bitte ein anderes Mikrofon wählen.');
            } else if (name === 'AbortError') {
                text = t('Das Mikrofon konnte nicht gestartet werden.');
            } else {
                return error instanceof Error ? error : new Error(message);
            }
            var translated = new Error(text);
            translated.name = name || 'MediaError';
            return translated;
        }

        // Stille Tonspur, wenn kein Mikrofon vorhanden ist: Das Gespräch kommt
        // trotzdem zustande, man hört die Gegenseite, sie hört aber nichts.
        function silentStream() {
            var ctx = context();
            if (!ctx || typeof ctx.createMediaStreamDestination !== 'function') {
                return null;
            }
            return ctx.createMediaStreamDestination().stream;
        }

        function mediaStreamFactory(constraints) {
            if (!constraints.audio && !constraints.video) {
                return Promise.resolve(new MediaStream());
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                return Promise.reject(mediaError(new Error('insecure context')));
            }
            return navigator.mediaDevices.getUserMedia(constraints).catch(function (error) {
                if (error && (error.name === 'NotFoundError' || error.name === 'DevicesNotFoundError')) {
                    var silent = silentStream();
                    if (silent) {
                        toast(t('Kein Mikrofon gefunden: Sie hören die Gegenseite, aber sie hört Sie nicht. Bitte ein Headset oder Mikrofon anschließen.'), true);
                        return silent;
                    }
                }
                throw mediaError(error);
            });
        }

        // Ablehnungen der Telefonanlage (SIP-Statuscodes) in Klartext
        function rejectText(code, reason, number) {
            switch (code) {
                case 404:
                case 484:
                case 604:
                    return t('Die Rufnummer {number} ist nicht vergeben.', { number: number });
                case 480:
                case 408:
                    return t('{number} ist zurzeit nicht erreichbar.', { number: number });
                case 486:
                case 600:
                    return t('{number} ist besetzt.', { number: number });
                case 603:
                    return t('{number} hat den Anruf abgelehnt.', { number: number });
                case 401:
                case 403:
                case 407:
                    return t('Dieser Anruf ist nicht erlaubt.');
                case 488:
                case 606:
                    return t('Die Gegenstelle unterstützt die Gesprächsart nicht.');
                case 500:
                case 502:
                case 503:
                    return t('Die Leitung ist zurzeit nicht verfügbar. Bitte später erneut versuchen.');
                default:
                    return t('Der Anruf ist fehlgeschlagen ({code} {reason}).', { code: code, reason: reason || '' }).replace(' )', ')');
            }
        }

        function setRegistration(stateName, text) {
            regEl.setAttribute('data-state', stateName);
            regText.textContent = text;
        }

        function open() {
            panel.hidden = false;
        }

        $('[data-phone-toggle]').addEventListener('click', function () {
            panel.hidden = !panel.hidden;
            if (!panel.hidden && !touch) {
                dialInput.focus();
            }
        });
        $('[data-phone-close]').addEventListener('click', function () {
            panel.hidden = true;
        });
        panel.querySelectorAll('[data-dialpad] [data-key]').forEach(function (key) {
            var digit = key.getAttribute('data-key');
            var pressTimer = null;
            var longPressed = false;
            // „0“ lange drücken ergibt „+“ wie am Handy
            if (digit === '0') {
                key.addEventListener('pointerdown', function () {
                    longPressed = false;
                    pressTimer = setTimeout(function () {
                        longPressed = true;
                        dialInput.value += '+';
                    }, 600);
                });
                ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (type) {
                    key.addEventListener(type, function () {
                        clearTimeout(pressTimer);
                    });
                });
                key.addEventListener('contextmenu', function (event) {
                    event.preventDefault();
                });
            }
            key.addEventListener('click', function () {
                if (longPressed) {
                    longPressed = false;
                    return;
                }
                dialInput.value += digit;
                if (!touch) {
                    dialInput.focus();
                }
            });
        });
        $('[data-backspace]').addEventListener('click', function () {
            dialInput.value = dialInput.value.slice(0, -1);
        });
        function dialFromPad() {
            var value = cleanNumber(dialInput.value);
            if (isDialable(value)) {
                dialInput.value = '';
                call(value, lookupName(value));
            }
        }
        $('[data-dial]').addEventListener('click', dialFromPad);
        dialInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                dialFromPad();
            }
        });

        function start(sip) {
            if (!window.SIP) {
                setRegistration('error', t('Telefon-Bibliothek fehlt'));
                return;
            }
            if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                var banner = $('[data-banner]');
                banner.textContent = t('Das Browser-Telefon braucht eine sichere Verbindung (HTTPS). Ohne HTTPS gibt der Browser das Mikrofon nicht frei.');
                banner.className = 'wc-banner wc-banner--error';
                banner.hidden = false;
            }
            domain = sip.uri.split('@')[1];
            ua = new window.SIP.UserAgent({
                uri: window.SIP.UserAgent.makeURI(sip.uri),
                transportOptions: { server: sip.ws_url, traceSip: false },
                authorizationUsername: sip.username,
                authorizationPassword: sip.password,
                displayName: sip.display_name,
                userAgentString: 'CENX Webclient',
                logLevel: 'error',
                sessionDescriptionHandlerFactory: window.SIP.Web.defaultSessionDescriptionHandlerFactory(mediaStreamFactory),
                sessionDescriptionHandlerFactoryOptions: {
                    peerConnectionConfiguration: { iceServers: sip.ice_servers },
                    iceGatheringTimeout: 1000
                },
                delegate: {
                    onInvite: incoming,
                    onDisconnect: function (error) {
                        setRegistration('error', t('Verbindung getrennt'));
                        if (error) {
                            scheduleReconnect();
                        }
                    },
                    onConnect: function () {
                        reconnectDelay = 2000;
                        register();
                    }
                }
            });
            registerer = new window.SIP.Registerer(ua, { expires: 300 });
            registerer.stateChange.addListener(function (s) {
                if (s === window.SIP.RegistererState.Registered) {
                    setRegistration('registered', t('Bereit'));
                } else if (s === window.SIP.RegistererState.Unregistered) {
                    setRegistration('', t('Nicht angemeldet'));
                }
            });
            setRegistration('', t('Verbinde …'));
            ua.start().catch(function () {
                setRegistration('error', t('Keine Verbindung zur Telefonanlage'));
                scheduleReconnect();
            });
            window.addEventListener('online', function () {
                if (ua && !ua.isConnected()) {
                    ua.reconnect().catch(scheduleReconnect);
                }
            });
            window.addEventListener('pagehide', function (event) {
                // persisted: Seite bleibt im Zwischenspeicher (Smartphone, Tab-Wechsel) und
                // meldet sich beim Zurückkehren wieder an
                if (!event.persisted && registerer && registerer.state === window.SIP.RegistererState.Registered) {
                    registerer.unregister().catch(function () {});
                }
            });
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    resume();
                }
            });
        }

        // Smartphones trennen die Verbindung, wenn der Browser im Hintergrund war
        // oder der Bildschirm gesperrt wurde: beim Zurückkehren sofort neu anmelden.
        function resume() {
            if (!ua) {
                return;
            }
            if (!ua.isConnected()) {
                clearTimeout(reconnectTimer);
                reconnectDelay = 2000;
                setRegistration('', t('Verbinde …'));
                ua.reconnect().catch(scheduleReconnect);
            } else if (!registered()) {
                register();
            }
            if (calls.some(function (c) {
                return c.established;
            })) {
                keepAwake(true);
                remoteAudio.play().catch(function () {});
            }
        }

        function register() {
            registerer.register({
                requestDelegate: {
                    onReject: function (response) {
                        setRegistration('error', t('Anmeldung abgelehnt ({code})', { code: response.message.statusCode }));
                    }
                }
            }).catch(function () {
                setRegistration('error', t('Anmeldung fehlgeschlagen'));
            });
        }

        var reconnectTimer = null;
        function scheduleReconnect() {
            clearTimeout(reconnectTimer);
            reconnectTimer = setTimeout(function () {
                if (ua && !ua.isConnected()) {
                    ua.reconnect().catch(scheduleReconnect);
                }
            }, reconnectDelay);
            reconnectDelay = Math.min(reconnectDelay * 2, 60000);
        }

        function target(number) {
            return window.SIP.UserAgent.makeURI('sip:' + encodeURIComponent(number).replace(/%2B/g, '+').replace(/%23/g, '%23') + '@' + domain);
        }

        function registered() {
            return registerer && registerer.state === window.SIP.RegistererState.Registered;
        }

        // Anruf starten: im Browser oder über das Tischtelefon (Klick-zum-Wählen)
        function call(number, name) {
            number = cleanNumber(number);
            if (!isDialable(number)) {
                toast(t('Ungültige Rufnummer: {number}', { number: number }), true);
                return;
            }
            if (state.device === 'phone') {
                api('dial', { number: number }).then(function () {
                    toast(t('Ihr Telefon klingelt gleich. Abheben, dann wird {number} gewählt.', { number: number }));
                }).catch(failed);
                return;
            }
            if (!ua || !registered()) {
                toast(t('Das Browser-Telefon ist nicht angemeldet.'), true);
                return;
            }
            context();
            primeAudio();
            open();
            calls.forEach(function (c) {
                if (c.established && !c.held) {
                    hold(c, true);
                }
            });
            var inviter = new window.SIP.Inviter(ua, target(number), {
                sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } }
            });
            var c = track(inviter, 'out', number, name || lookupName(number));
            inviter.invite({
                requestDelegate: {
                    onReject: function (response) {
                        var code = response.message.statusCode;
                        c.reason = response.message.reasonPhrase;
                        if (code !== 487) {
                            toast(rejectText(code, c.reason, number), true);
                        }
                    }
                }
            }).catch(function (e) {
                e = mediaError(e);
                c.reason = e.message;
                remove(c);
                mediaFailed(e);
            });
        }

        // Ton auf Smartphones: iOS spielt das Gespräch nur ab, wenn das Audio-Element
        // während einer Bedienung (Tippen auf Anrufen/Annehmen) gestartet wurde.
        function primeAudio() {
            if (navigator.audioSession) {
                try {
                    navigator.audioSession.type = 'play-and-record';
                } catch (e) { /* ältere Safari-Versionen */ }
            }
            if (!remoteAudio.srcObject) {
                remoteAudio.srcObject = new MediaStream();
            }
            remoteAudio.play().then(function () {
                audioBlocked = false;
            }).catch(function () {});
        }

        function mediaFailed(e) {
            failed(mediaError(e && !e.name && e.error ? e.error : e));
        }

        // Während eines Gesprächs den Bildschirm anlassen: gesperrte Smartphones
        // halten den Browser an, das Gespräch bricht dann ab.
        function keepAwake(on) {
            if (!('wakeLock' in navigator)) {
                return;
            }
            if (on && !wakeLock && !document.hidden) {
                navigator.wakeLock.request('screen').then(function (lock) {
                    wakeLock = lock;
                    lock.addEventListener('release', function () {
                        if (wakeLock === lock) {
                            wakeLock = null;
                        }
                    });
                }).catch(function () {});
            } else if (!on && wakeLock) {
                wakeLock.release().catch(function () {});
                wakeLock = null;
            }
        }

        function incoming(invitation) {
            var identity = invitation.remoteIdentity;
            var number = identity.uri.user || '';
            var name = identity.displayName && identity.displayName !== number ? identity.displayName : lookupName(number);
            var c = track(invitation, 'in', number, name);
            open();
            ringtone.start();
            c.notification = notify(t('Anruf von {name}', { name: name || number }), name ? number : '', function () {
                open();
            }, {
                tag: 'cenx-call-' + c.id,
                data: { call: c.id },
                actions: [{ action: 'answer', title: t('Annehmen') }, { action: 'decline', title: t('Ablehnen') }]
            });
            renderBadges();
        }

        function track(session, direction, number, name) {
            var c = {
                id: nextId++,
                session: session,
                direction: direction,
                number: number,
                name: name,
                established: false,
                held: false,
                muted: false,
                keypad: false,
                startedAt: null,
                reason: ''
            };
            calls.push(c);
            session.stateChange.addListener(function (s) {
                if (s === window.SIP.SessionState.Established) {
                    c.established = true;
                    c.startedAt = Date.now();
                    stopRinging(c);
                    attachMedia();
                    keepAwake(true);
                } else if (s === window.SIP.SessionState.Terminated) {
                    stopRinging(c);
                    remove(c);
                }
                render();
            });
            render();
            return c;
        }

        function stopRinging(c) {
            if (c.notification) {
                c.notification.close();
                c.notification = null;
            }
            if (!calls.some(function (other) {
                return other !== c && other.direction === 'in' && !other.established;
            })) {
                ringtone.stop();
            }
        }

        function remove(c) {
            calls = calls.filter(function (other) {
                return other !== c;
            });
            if (mixer && mixer.members.indexOf(c) !== -1) {
                unmix();
            }
            attachMedia();
            if (calls.length === 0) {
                keepAwake(false);
                audioBlocked = false;
                if (navigator.audioSession) {
                    try {
                        navigator.audioSession.type = 'auto';
                    } catch (e) { /* egal */ }
                }
            }
            render();
            renderBadges();
        }

        function peer(c) {
            var sdh = c.session.sessionDescriptionHandler;
            return sdh && sdh.peerConnection ? sdh.peerConnection : null;
        }

        // Ton der Gegenstellen: alle nicht gehaltenen Gespräche hörbar
        function attachMedia() {
            var stream = new MediaStream();
            calls.forEach(function (c) {
                var pc = peer(c);
                if (!pc || !c.established) {
                    return;
                }
                pc.getReceivers().forEach(function (receiver) {
                    if (receiver.track && receiver.track.kind === 'audio' && (!c.held || (mixer && mixer.members.indexOf(c) !== -1))) {
                        stream.addTrack(receiver.track);
                    }
                });
            });
            remoteAudio.srcObject = stream;
            applySpeaker();
            remoteAudio.play().then(function () {
                if (audioBlocked) {
                    audioBlocked = false;
                    render();
                }
            }).catch(function (e) {
                // Ohne Bedienung blockiert (v. a. iOS): Hinweis mit Knopf im Gespräch
                if (e && e.name === 'NotAllowedError' && stream.getTracks().length) {
                    audioBlocked = true;
                    render();
                }
            });
        }

        function applySpeaker() {
            var id = storage('speaker');
            if (id && typeof remoteAudio.setSinkId === 'function') {
                remoteAudio.setSinkId(id).catch(function () {});
            }
        }

        function setLocalEnabled(c, enabled) {
            var pc = peer(c);
            if (!pc) {
                return;
            }
            pc.getSenders().forEach(function (sender) {
                if (sender.track && sender.track.kind === 'audio') {
                    sender.track.enabled = enabled;
                }
            });
        }

        function hold(c, on) {
            if (!c.established || c.held === on) {
                return;
            }
            var options = c.session.sessionDescriptionHandlerOptionsReInvite || {};
            options.hold = on;
            c.session.sessionDescriptionHandlerOptionsReInvite = options;
            c.session.invite({
                requestDelegate: {
                    onAccept: function () {
                        c.held = on;
                        setLocalEnabled(c, !on && !c.muted);
                        attachMedia();
                        render();
                    },
                    onReject: function () {
                        toast(t('Halten nicht möglich.'), true);
                    }
                }
            }).catch(failed);
        }

        function hangup(c) {
            var s = c.session;
            var States = window.SIP.SessionState;
            if (s.state === States.Established) {
                s.bye().catch(function () {});
            } else if (c.direction === 'out') {
                s.cancel().catch(function () {});
            } else {
                s.reject({ statusCode: 486 }).catch(function () {});
            }
        }

        function answer(c) {
            if (c.established || c.session.state !== window.SIP.SessionState.Initial) {
                return;
            }
            context();
            primeAudio();
            open();
            calls.forEach(function (other) {
                if (other !== c && other.established && !other.held) {
                    hold(other, true);
                }
            });
            c.session.accept({
                sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } }
            }).catch(mediaFailed);
        }

        function dtmf(c, key) {
            var sdh = c.session.sessionDescriptionHandler;
            if (sdh && typeof sdh.sendDtmf === 'function' && sdh.sendDtmf(key)) {
                return;
            }
            c.session.info({
                requestOptions: { body: { contentDisposition: 'render', contentType: 'application/dtmf-relay', content: 'Signal=' + key + '\r\nDuration=160' } }
            }).catch(function () {});
        }

        // Weiterverbinden blind (F-WC-05)
        function blindTransfer(c) {
            var input = h('input', { type: 'tel', placeholder: t('Nummer oder Nebenstelle') });
            dialog(t('Weiterverbinden an'), h('div', { class: 'wc-form' }, input), t('Weiterverbinden'), function () {
                var number = cleanNumber(input.value);
                if (!isDialable(number)) {
                    return Promise.reject(new Error(t('Ungültige Rufnummer: {number}', { number: number })));
                }
                return c.session.refer(target(number), {
                    requestDelegate: {
                        onReject: function () {
                            toast(t('Weiterverbinden abgelehnt.'), true);
                        }
                    }
                });
            });
            setTimeout(function () {
                input.focus();
            }, 50);
        }

        // Weiterverbinden mit Rückfrage: zweites Gespräch aufbauen, dann verbinden
        function attendedTransfer(c) {
            var other = calls.filter(function (o) {
                return o !== c && o.established;
            })[0];
            if (!other) {
                toast(t('Zuerst den Rückfrage-Anruf starten (Gespräch wird gehalten).'));
                hold(c, true);
                dialInput.focus();
                return;
            }
            c.session.refer(other.session, {
                requestDelegate: {
                    onReject: function () {
                        toast(t('Weiterverbinden abgelehnt.'), true);
                    }
                }
            }).catch(failed);
        }

        // Dreierkonferenz (F-WC-05): beide Gespräche im Browser zusammenmischen
        function merge() {
            var active = calls.filter(function (c) {
                return c.established;
            }).slice(0, 2);
            var ctx = context();
            if (active.length < 2 || !ctx) {
                return;
            }
            var pcs = active.map(peer);
            var micTracks = pcs.map(function (pc) {
                var sender = pc.getSenders().filter(function (s) {
                    return s.track && s.track.kind === 'audio';
                })[0];
                return sender ? sender.track : null;
            });
            if (micTracks.indexOf(null) !== -1) {
                return;
            }
            var mic = ctx.createMediaStreamSource(new MediaStream([micTracks[0]]));
            var remotes = pcs.map(function (pc) {
                var receiver = pc.getReceivers().filter(function (r) {
                    return r.track && r.track.kind === 'audio';
                })[0];
                return ctx.createMediaStreamSource(new MediaStream([receiver.track]));
            });
            var originals = [];
            pcs.forEach(function (pc, i) {
                var dest = ctx.createMediaStreamDestination();
                mic.connect(dest);
                remotes[1 - i].connect(dest);
                var sender = pc.getSenders().filter(function (s) {
                    return s.track && s.track.kind === 'audio';
                })[0];
                originals.push({ sender: sender, track: sender.track });
                sender.replaceTrack(dest.stream.getAudioTracks()[0]);
            });
            mixer = { members: active, originals: originals, nodes: [mic].concat(remotes) };
            active.forEach(function (c) {
                if (c.held) {
                    hold(c, false);
                }
            });
            attachMedia();
            render();
        }

        function unmix() {
            if (!mixer) {
                return;
            }
            mixer.originals.forEach(function (o) {
                o.sender.replaceTrack(o.track).catch(function () {});
            });
            mixer.nodes.forEach(function (n) {
                n.disconnect();
            });
            mixer = null;
        }

        function button(label, iconName, onclick, cls, pressed) {
            var b = h('button', { type: 'button', class: 'wc-button' + (cls ? ' ' + cls : ''), onclick: onclick, 'aria-pressed': pressed === undefined ? null : (pressed ? 'true' : 'false') });
            if (iconName) {
                b.appendChild(icon(iconName));
            }
            b.appendChild(document.createTextNode(label));
            return b;
        }

        function render() {
            callsEl.textContent = '';
            calls.forEach(function (c) {
                var ringing = c.direction === 'in' && !c.established;
                var stateText;
                if (ringing) {
                    stateText = t('Eingehender Anruf');
                } else if (!c.established) {
                    stateText = t('Wählt …');
                } else if (c.held) {
                    stateText = t('Gehalten') + ' · ' + duration((Date.now() - c.startedAt) / 1000);
                } else {
                    stateText = (mixer && mixer.members.indexOf(c) !== -1 ? t('Konferenz') + ' · ' : '') + duration((Date.now() - c.startedAt) / 1000);
                }
                var buttons = h('div', { class: 'wc-call__buttons' });
                if (ringing) {
                    buttons.appendChild(button(t('Annehmen'), 'phone', function () {
                        answer(c);
                    }, 'wc-button--primary'));
                    buttons.appendChild(button(t('Ablehnen'), 'hangup', function () {
                        hangup(c);
                    }, 'wc-button--hangup'));
                } else {
                    if (c.established) {
                        buttons.appendChild(button(c.muted ? t('Ton an') : t('Stumm'), 'mic', function () {
                            c.muted = !c.muted;
                            setLocalEnabled(c, !c.muted && !c.held);
                            render();
                        }, '', c.muted));
                        buttons.appendChild(button(c.held ? t('Fortsetzen') : t('Halten'), 'pause', function () {
                            hold(c, !c.held);
                        }, '', c.held));
                        buttons.appendChild(button(t('Tastatur'), 'keypad', function () {
                            c.keypad = !c.keypad;
                            render();
                        }, '', c.keypad));
                        buttons.appendChild(button(t('Weiterverbinden'), 'transfer', function () {
                            blindTransfer(c);
                        }));
                        buttons.appendChild(button(t('Mit Rückfrage'), 'transfer', function () {
                            attendedTransfer(c);
                        }));
                        if (!mixer && calls.filter(function (o) {
                            return o.established;
                        }).length >= 2) {
                            buttons.appendChild(button(t('Konferenz'), 'merge', merge));
                        }
                    }
                    buttons.appendChild(button(t('Auflegen'), 'hangup', function () {
                        hangup(c);
                    }, 'wc-button--hangup'));
                }
                var card = h('div', { class: 'wc-call' + (ringing ? ' wc-call--ringing' : '') + (c.held ? ' wc-call--held' : '') },
                    h('div', { class: 'wc-call__who' },
                        avatar(c.name || c.number, null, 'wc-avatar--small'),
                        h('div', null,
                            h('div', { class: 'wc-call__name', text: c.name || c.number || t('Unbekannt') }),
                            h('div', { class: 'wc-call__state', text: (c.name ? c.number + ' · ' : '') + stateText }))),
                    buttons);
                if (audioBlocked && c.established && !c.held) {
                    card.appendChild(h('div', { class: 'wc-audio-hint' },
                        h('span', { text: t('Der Browser hat den Ton blockiert.') }),
                        h('button', { type: 'button', class: 'wc-button wc-button--primary', text: t('Ton einschalten'), onclick: function () {
                            remoteAudio.play().then(function () {
                                audioBlocked = false;
                                render();
                            }).catch(failed);
                        } })));
                }
                if (c.keypad && c.established) {
                    var keys = h('div', { class: 'wc-dialpad__keys' });
                    ['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'].forEach(function (k) {
                        keys.appendChild(h('button', { type: 'button', class: 'wc-key', text: k, onclick: function () {
                            dtmf(c, k);
                        } }));
                    });
                    card.appendChild(keys);
                }
                callsEl.appendChild(card);
            });
            clearInterval(tick);
            if (calls.some(function (c) {
                return c.established;
            })) {
                tick = setInterval(function () {
                    callsEl.querySelectorAll('.wc-call').forEach(function (card, i) {
                        var c = calls[i];
                        if (c && c.established) {
                            var el = card.querySelector('.wc-call__state');
                            var prefix = c.held ? t('Gehalten') + ' · ' : (mixer && mixer.members.indexOf(c) !== -1 ? t('Konferenz') + ' · ' : '');
                            el.textContent = (c.name ? c.number + ' · ' : '') + prefix + duration((Date.now() - c.startedAt) / 1000);
                        }
                    });
                }, 1000);
            }
        }

        // Tastatur: Ziffern während eines Gesprächs als DTMF
        document.addEventListener('keydown', function (event) {
            var active = event.target;
            if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT')) {
                return;
            }
            var c = calls.filter(function (o) {
                return o.established && !o.held;
            })[0];
            if (c && /^[0-9*#]$/.test(event.key)) {
                dtmf(c, event.key);
            }
        });

        window.addEventListener('beforeunload', function (event) {
            if (calls.length) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        // Tipp auf die Benachrichtigung eines eingehenden Anrufs (Service Worker)
        function notificationAction(action, id) {
            var c = calls.filter(function (o) {
                return o.id === id;
            })[0];
            open();
            if (!c || c.established) {
                return;
            }
            if (action === 'answer') {
                answer(c);
            } else if (action === 'decline') {
                hangup(c);
            }
        }

        return {
            start: start,
            call: call,
            resume: resume,
            notificationAction: notificationAction,
            applySpeaker: applySpeaker,
            ringingCount: function () {
                return calls.filter(function (c) {
                    return c.direction === 'in' && !c.established;
                }).length;
            }
        };
    })();

    // --- Start --------------------------------------------------------------------
    applyTheme();
    setRinger(state.ringer);
    setDevice(state.device);
    window.addEventListener('hashchange', function () {
        show(window.location.hash.slice(1));
    });

    api('bootstrap').then(function (boot) {
        state.boot = boot;
        state.presence = boot.presence;
        renderMe();
        if (boot.sip) {
            phone.start(boot.sip);
        } else {
            $('[data-registration-text]').textContent = t('Keine Nebenstelle');
            var banner = $('[data-banner]');
            banner.textContent = t('Diesem Konto ist keine Nebenstelle zugeordnet. Telefonieren ist erst möglich, wenn ein Administrator eine Nebenstelle zuordnet.');
            banner.hidden = false;
        }
        show(window.location.hash.slice(1) || 'team');
        refreshTeam();
    }).catch(function (e) {
        var banner = $('[data-banner]');
        banner.textContent = e.message;
        banner.className = 'wc-banner wc-banner--error';
        banner.hidden = false;
    });
})();
