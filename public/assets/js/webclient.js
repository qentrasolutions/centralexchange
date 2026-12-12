/*
 * TX9 Benutzer-Webclient (Lastenheft 5.12)
 *
 * - Team mit Live-Präsenz und Favoriten (F-WC-11), eigener Status (F-WC-12)
 * - Browser-Telefon über WebRTC mit SIP.js (F-WC-04, F-WC-05), Benachrichtigungen (F-WC-09)
 * - Anrufliste (F-WC-15), Kontakte (F-WC-16), Voicemail (F-WC-17), Warteschlangen (F-WC-24)
 * - Interner Chat: Einzel- und Gruppenchats, feste Gruppenchats vom Admin (Alle, Abteilungen,
 *   Ankündigungen), ungelesen-Zähler, Lesebestätigung, Long-Polling
 * - Anruf parken und geparkte Anrufe abholen, Audio-Konferenzräume mit Moderation
 * - Umleitungen selbst einstellen (F-WC-13), hell/dunkel (F-WC-25)
 *
 * Kein Framework, keine Inline-Skripte (Content-Security-Policy). Texte laufen
 * über die Funktion t(); die Übersetzungen legt das Template als JSON in #tx9-i18n ab.
 */
(function () {
    'use strict';

    // --- Übersetzungen und Hilfen ---------------------------------------------
    var messages = {};
    var catalog = document.getElementById('tx9-i18n');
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
        refresh: 'M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7',
        chat: 'M4 4h16v12H9l-5 4z',
        megaphone: 'M3 10v4h3l8 5V5l-8 5zM17.5 9a4 4 0 0 1 0 6M20 6.5a8 8 0 0 1 0 11',
        groups: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2 20c0-3.5 3.1-5.5 7-5.5s7 2 7 5.5M16 4.3a3.5 3.5 0 0 1 0 6.4M18 14.8c2.4.6 4 2.3 4 5.2',
        send: 'M4 12l16-8-6 16-2.5-6.5zM11.5 13.5L20 4',
        bell: 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4',
        'bell-off': 'M6 16V11a6 6 0 0 1 9.5-4.9M18 11v5l2 2H8M10 21h4M3 3l18 18',
        back: 'M15 5l-7 7 7 7',
        parking: 'M5 3h9a5 5 0 0 1 0 10H9v8H5zM9 7v2h5a1 1 0 0 0 0-2z',
        conference: 'M12 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM4 9a2.5 2.5 0 1 0 0 5M20 9a2.5 2.5 0 1 0 0 5M7 21v-3a5 5 0 0 1 10 0v3',
        lock: 'M6 11h12v10H6zM9 11V7a3 3 0 0 1 6 0v4',
        logout: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
        headset: 'M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v6H4zM17 14h3v6h-3z',
        fax: 'M7 9V3h10v6M5 9h14a2 2 0 0 1 2 2v6h-4v4H7v-4H3v-6a2 2 0 0 1 2-2zM7 14h10v7H7z',
        inbox: 'M3 13l3-8h12l3 8v6H3zM3 13h5l1 2h6l1-2h5',
        close: 'M6 6l12 12M18 6L6 18',
        filter: 'M3 4h18l-7 8.5V19l-4 2v-8.5z',
        chevron: 'M6 9l6 6 6-6',
        check: 'M5 12.5l4.5 4.5L19 7',
        alert: 'M12 3l10 18H2zM12 10v5M12 18h.01',
        alarm: 'M12 21a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM12 9v4l2.5 2M3 6l3-3M21 6l-3-3'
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
        // Als Variable, damit ein Farbschema (Rotlicht) einheitliche Avatare erzwingen kann
        el.style.setProperty('--wc-avatar-auto', AVATAR_COLORS[sum % AVATAR_COLORS.length]);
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
                var stored = window.localStorage.getItem('tx9-wc-' + key);
                // Gemerktes aus der Zeit vor der Umbenennung (cenx-wc-…) weiter verwenden
                return stored !== null ? stored : window.localStorage.getItem('cenx-wc-' + key);
            }
            window.localStorage.setItem('tx9-wc-' + key, value);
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
        counters: { missed: 0, voicemail: 0, chat: 0, fax: 0 },
        view: document.body.getAttribute('data-start-view') || 'team',
        parked: [],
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
        reception: t('Empfang'),
        team: t('Team'),
        calls: t('Anrufe'),
        contacts: t('Kontakte'),
        voicemail: t('Voicemail'),
        queues: t('Warteschlangen'),
        conferences: t('Konferenzen'),
        fax: t('Fax'),
        chat: t('Chat'),
        meet: t('Meet'),
        settings: t('Einstellungen')
    };
    var views = {};
    var startView = document.body.getAttribute('data-start-view') || 'team';

    function show(view) {
        if (!TITLES[view]) {
            view = startView;
        }
        clearTimeout(rx.timer);
        rx.els = null;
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
        document.body.classList.remove('wc-chat-open');
        chatEls = null;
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
        toolbarExtra.appendChild(teamFilter());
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

    // Filter der Team-Ansicht wie bei 3CX: Alle, Favoriten, nach Abteilung
    // gruppiert oder genau eine Abteilung. Abteilungen sind die Gruppen der
    // Nebenstelle (Admin > Gruppen, aus 3CX übernommen) und das Feld
    // „Abteilung“ im Benutzerkonto.
    var DEPT_PREFIX = 'dept:';

    function memberDepartments(m) {
        var keys = (m.groups || []).slice();
        if (m.department && keys.indexOf(m.department) === -1) {
            keys.unshift(m.department);
        }
        return keys;
    }

    function teamDepartments() {
        var counts = {};
        state.members.forEach(function (m) {
            memberDepartments(m).forEach(function (key) {
                counts[key] = (counts[key] || 0) + 1;
            });
        });
        return Object.keys(counts).sort(function (a, b) {
            return a.localeCompare(b, locale);
        }).map(function (name) {
            return { name: name, count: counts[name] };
        });
    }

    function selectedDepartment() {
        return state.teamMode.indexOf(DEPT_PREFIX) === 0 ? state.teamMode.slice(DEPT_PREFIX.length) : null;
    }

    function teamFilterLabel() {
        var dept = selectedDepartment();
        if (dept !== null) {
            return dept;
        }
        return { favorites: t('Favoriten'), departments: t('Nach Abteilung') }[state.teamMode] || t('Alle');
    }

    var filterMenu = null;
    function closeFilterMenu() {
        if (filterMenu) {
            filterMenu.menu.remove();
            filterMenu.button.setAttribute('aria-expanded', 'false');
            filterMenu = null;
        }
    }
    document.addEventListener('click', function (event) {
        if (filterMenu && !filterMenu.wrap.contains(event.target)) {
            closeFilterMenu();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && filterMenu) {
            var button = filterMenu.button;
            closeFilterMenu();
            button.focus();
        }
    });

    function teamFilter() {
        var wrap = h('div', { class: 'wc-filter' });
        var button = h('button', {
            type: 'button',
            class: 'wc-button wc-filter__toggle' + (state.teamMode !== 'all' ? ' wc-filter__toggle--active' : ''),
            'aria-haspopup': 'menu',
            'aria-expanded': 'false',
            title: t('Filter'),
            onclick: function (event) {
                event.stopPropagation();
                if (filterMenu) {
                    closeFilterMenu();
                    return;
                }
                openFilterMenu(wrap, button);
            }
        }, icon('filter'), h('span', { class: 'wc-filter__label', text: teamFilterLabel() }), icon('chevron'));
        wrap.appendChild(button);
        return wrap;
    }

    function openFilterMenu(wrap, button) {
        var menu = h('div', { class: 'wc-filter__menu', role: 'menu', 'aria-label': t('Filter') });
        function item(mode, label, count) {
            var checked = state.teamMode === mode;
            menu.appendChild(h('button', {
                type: 'button',
                class: 'wc-filter__item',
                role: 'menuitemradio',
                'aria-checked': checked ? 'true' : 'false',
                onclick: function () {
                    closeFilterMenu();
                    state.teamMode = mode;
                    storage('team-mode', mode);
                    show(state.view === 'reception' ? 'reception' : 'team');
                }
            }, h('span', { class: 'wc-filter__name', text: label }),
                count === undefined ? null : h('span', { class: 'wc-filter__count', text: String(count) }),
                h('span', { class: 'wc-filter__check' }, checked ? icon('check') : null)));
        }
        item('all', t('Alle'), state.members.length);
        item('favorites', t('Favoriten'), state.members.filter(function (m) {
            return m.favorite;
        }).length);
        item('departments', t('Nach Abteilung gruppiert'));
        menu.appendChild(h('div', { class: 'wc-filter__heading', role: 'presentation', text: t('Abteilungen') }));
        var depts = teamDepartments();
        if (depts.length === 0) {
            menu.appendChild(h('p', { class: 'wc-filter__hint', text: t('Noch keine Abteilungen. Sie entstehen aus den Gruppen im Admin-Webinterface und dem Feld „Abteilung“ im Benutzerkonto.') }));
        }
        depts.forEach(function (d) {
            item(DEPT_PREFIX + d.name, d.name, d.count);
        });
        wrap.appendChild(menu);
        button.setAttribute('aria-expanded', 'true');
        filterMenu = { wrap: wrap, button: button, menu: menu };
        var current = menu.querySelector('[aria-checked="true"]') || menu.querySelector('.wc-filter__item');
        if (current) {
            current.focus();
        }
        menu.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
                return;
            }
            event.preventDefault();
            var items = Array.prototype.slice.call(menu.querySelectorAll('.wc-filter__item'));
            var index = items.indexOf(document.activeElement);
            var next = items[(index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length];
            next.focus();
        });
    }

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
        var dept = selectedDepartment();
        if (state.teamMode === 'favorites') {
            members = members.filter(function (m) {
                return m.favorite;
            });
        } else if (dept !== null) {
            members = members.filter(function (m) {
                return memberDepartments(m).indexOf(dept) !== -1;
            });
        }
        root.textContent = '';
        if (members.length === 0) {
            var text = t('Niemand gefunden.');
            if (state.teamMode === 'favorites' && !state.search) {
                text = t('Noch keine Favoriten. Mit dem Stern bei einer Person hinzufügen.');
            } else if (dept !== null && !state.search) {
                text = t('In der Abteilung {name} ist niemand.', { name: dept });
            }
            root.appendChild(empty(text));
            return;
        }
        if (state.teamMode === 'departments') {
            var groups = {};
            members.forEach(function (m) {
                var keys = memberDepartments(m);
                if (keys.length === 0) {
                    keys = [t('Ohne Abteilung')];
                }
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
                if (m.user_id) {
                    actions.appendChild(iconButton('chat', t('Chat mit {name}', { name: m.name }), function () {
                        startChatWith(m.user_id).catch(failed);
                    }));
                }
                actions.appendChild(iconButton('phone', t('{name} anrufen', { name: m.name }), function () {
                    phone.call(m.number, m.name);
                }));
                if (m.mobile) {
                    actions.appendChild(iconButton('mobile', t('Mobil anrufen: {number}', { number: m.mobile }), function () {
                        phone.call(m.mobile, m.name);
                    }));
                }
                if (m.can_spy && (m.live === 'inuse' || m.live === 'busy' || m.live === 'onhold')) {
                    actions.appendChild(iconButton('headset', t('Gespräch von {name} mithören', { name: m.name }), function () {
                        spyDialog(m);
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

    // Mithören, Flüstern, Aufschalten: wählt Funktionscode + Nebenstelle; die
    // Anlage prüft die Berechtigung noch einmal selbst.
    var SPY_MODES = [
        ['listen', t('Mithören'), t('Sie hören still mit, niemand hört Sie.')],
        ['whisper', t('Flüstern'), t('Nur {name} hört Sie, der Gesprächspartner nicht.')],
        ['barge', t('Aufschalten'), t('Sie sind im Gespräch, beide Seiten hören Sie.')]
    ];
    function spyDialog(m) {
        var codes = (state.boot.extension && state.boot.extension.supervision && state.boot.extension.supervision.codes) || {};
        var list = h('div', { class: 'wc-spy' });
        SPY_MODES.forEach(function (mode) {
            if (!codes[mode[0]]) {
                return;
            }
            list.appendChild(h('button', {
                type: 'button',
                class: 'wc-button wc-spy__mode',
                onclick: function () {
                    dialogEl.close();
                    phone.call(codes[mode[0]] + m.number, mode[1] + ': ' + m.name);
                }
            }, h('strong', { text: mode[1] }), h('span', { class: 'wc-hint', text: mode[2].replace('{name}', m.name) })));
        });
        dialog(t('Gespräch von {name}', { name: m.name }), list, null, function () {});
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
                root.appendChild(voicemailMailHint());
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
            root.appendChild(voicemailMailHint());
        }).catch(failed);
    };

    // Hinweis unter der Mailbox, ob neue Nachrichten auch per E-Mail kommen
    function voicemailMailHint() {
        var n = state.boot.extension.notifications || {};
        if (!n.voicemail_available) {
            return document.createTextNode('');
        }
        var text = n.email && n.voicemail_email
            ? t('Neue Sprachnachrichten kommen auch per E-Mail an {email}.', { email: n.email })
            : t('Sprachnachrichten können Sie sich auch per E-Mail zusenden lassen.');
        return h('p', { class: 'wc-empty', 'data-voicemail-mail': '' }, text + ' ', h('a', { href: '#', text: t('In den Einstellungen ändern'), onclick: function (event) {
            event.preventDefault();
            window.location.hash = 'settings';
        } }));
    }

    // Fax: Faxe der eigenen Boxen, PDF als Fax senden
    var faxFilter = storage('fax-filter') || 'all';
    var faxTimer = null;
    var FAX_PILLS = { received: 'ok', sent: 'ok', failed: 'error', cancelled: 'muted', queued: 'busy', sending: 'busy', retry: 'busy' };
    views.fax = function () {
        clearTimeout(faxTimer);
        toolbarExtra.appendChild(segment([
            ['all', t('Alle')],
            ['in', t('Empfangen')],
            ['out', t('Gesendet')]
        ], faxFilter, function (value) {
            faxFilter = value;
            storage('fax-filter', value);
            show('fax');
        }));
        loadFax();
    };

    function loadFax() {
        clearTimeout(faxTimer);
        api('fax').then(function (data) {
            if (state.view !== 'fax') {
                return;
            }
            renderFax(data);
            var pending = data.jobs.some(function (job) {
                return job.status === 'queued' || job.status === 'sending' || job.status === 'retry';
            });
            faxTimer = setTimeout(loadFax, pending ? 5000 : (document.hidden ? 60000 : 20000));
        }).catch(failed);
    }

    function renderFax(data) {
        root.textContent = '';
        var senders = data.boxes.filter(function (box) {
            return box.may_send;
        });
        if (senders.length && !toolbarExtra.querySelector('[data-fax-send]')) {
            toolbarExtra.appendChild(h('button', {
                type: 'button',
                class: 'wc-button wc-button--primary',
                'data-fax-send': true,
                text: t('Fax senden'),
                onclick: function () {
                    faxDialog(senders, data.max_mb);
                }
            }));
        }
        if (data.boxes.length === 0 && data.jobs.length === 0) {
            root.appendChild(placeholder('fax', t('Kein Faxzugang'), t('Sie sind noch keiner Faxbox zugeordnet. Ein Administrator kann Ihre Nebenstelle unter Fax als Mitglied eintragen.')));
            return;
        }
        if (data.boxes.length) {
            root.appendChild(h('p', { class: 'wc-list__sub', text: t('Faxboxen: {list}', {
                list: data.boxes.map(function (box) {
                    return box.name + (box.station_id ? ' (' + box.station_id + ')' : '');
                }).join(', ')
            }) }));
        }
        var jobs = data.jobs.filter(function (job) {
            return faxFilter === 'all' || job.direction === faxFilter;
        });
        if (jobs.length === 0) {
            root.appendChild(empty(t('Keine Faxe.')));
            return;
        }
        var list = h('ul', { class: 'wc-list' });
        jobs.forEach(function (job) {
            list.appendChild(faxItem(job));
        });
        root.appendChild(list);
    }

    function faxItem(job) {
        var incoming = job.direction === 'in';
        var who = job.number ? (lookupName(job.number) || job.number) : (job.station || t('Unbekannt'));
        var href = '/app/fax/file?id=' + job.id;
        var details = [
            (incoming ? t('an {box}', { box: job.box || '?' }) : t('aus {box}', { box: job.box || '?' })),
            formatTime(job.time),
            job.pages === 1 ? t('1 Seite') : t('{count} Seiten', { count: job.pages })
        ];
        if (!incoming && job.user && job.user !== state.boot.user.name) {
            details.push(job.user);
        }
        if (job.name) {
            details.push(job.name);
        }
        var status = job.status_label;
        if (!incoming && job.attempts > 0 && job.status !== 'sent') {
            status += ' · ' + t('Versuch {n} von {max}', { n: job.attempts, max: job.max_attempts });
        }
        if (job.next_attempt) {
            status += ' · ' + t('nächster Versuch {time}', { time: formatTime(job.next_attempt) });
        }
        var actions = h('div', { class: 'wc-list__actions' });
        if (job.has_file) {
            actions.appendChild(h('a', {
                class: 'wc-icon-button', href: href, target: '_blank', rel: 'noopener', title: t('Ansehen'),
                onclick: function () {
                    if (incoming && !job.seen) {
                        job.seen = true;
                        item.classList.remove('wc-unread');
                        state.counters.fax = Math.max(0, (state.counters.fax || 0) - 1);
                        renderBadges();
                    }
                }
            }, icon('fax')));
            actions.appendChild(h('a', { class: 'wc-icon-button', href: href + '&download=1', title: t('Herunterladen') }, icon('download')));
        }
        if (job.number) {
            actions.appendChild(iconButton('phone', t('Anrufen'), function () {
                phone.call(job.number, who);
            }));
        }
        if (job.can_retry) {
            actions.appendChild(iconButton('refresh', t('Erneut senden'), function () {
                faxAction(job, 'retry', t('Das Fax wird erneut gesendet.'));
            }));
        }
        if (job.can_cancel) {
            actions.appendChild(iconButton('close', t('Sendung abbrechen'), function () {
                if (window.confirm(t('Sendung an {number} abbrechen?', { number: job.number }))) {
                    faxAction(job, 'cancel', t('Die Sendung wurde abgebrochen.'));
                }
            }));
        }
        var item = h('li', { class: incoming && job.status === 'received' && !job.seen ? 'wc-unread' : '' },
            h('span', { class: 'wc-avatar wc-avatar--small', title: incoming ? t('Empfangen') : t('Gesendet') }, icon(incoming ? 'inbox' : 'send')),
            h('div', { class: 'wc-list__main' },
                h('span', { class: 'wc-list__title', text: who }),
                h('span', { class: 'wc-list__sub', text: details.join(' · ') }),
                h('span', { class: 'wc-list__sub' },
                    h('span', { class: 'wc-tag wc-tag--' + (FAX_PILLS[job.status] || 'muted'), text: status }),
                    job.error && job.status !== 'sent' ? ' ' + job.error : '')),
            actions);
        return item;
    }

    function faxAction(job, action, message) {
        return api('fax/action', { id: job.id, action: action }).then(function () {
            toast(message);
            loadFax();
        }).catch(failed);
    }

    function faxDialog(boxes, maxMb) {
        var box = h('select', { name: 'box_id', required: true });
        boxes.forEach(function (b) {
            box.appendChild(h('option', { value: b.id, text: b.name + (b.station_id ? ' (' + b.station_id + ')' : '') }));
        });
        var number = h('input', { name: 'number', type: 'tel', required: true, autocomplete: 'off', placeholder: '+43 1 234 56 78' });
        var file = h('input', { name: 'document', type: 'file', accept: 'application/pdf,.pdf', required: true });
        var form = h('div', { class: 'wc-form' },
            boxes.length > 1 ? h('label', null, h('span', { text: t('Faxbox') }), box) : null,
            h('label', null, h('span', { text: t('Faxnummer') }), number),
            h('label', null, h('span', { text: t('PDF-Datei (höchstens {mb} MB)', { mb: maxMb }) }), file),
            h('p', { class: 'wc-list__sub', text: t('Das PDF wird auf A4 umgerechnet und gesendet. Bei besetzt oder ohne Annahme versucht es die Anlage erneut.') }));
        dialog(t('Fax senden'), form, t('Senden'), function () {
            if (!file.files.length) {
                throw new Error(t('Bitte eine PDF-Datei auswählen.'));
            }
            if (file.files[0].size > maxMb * 1024 * 1024) {
                throw new Error(t('Die PDF-Datei ist größer als 20 MB.'));
            }
            var body = new FormData();
            body.append('box_id', boxes.length > 1 ? box.value : boxes[0].id);
            body.append('number', number.value);
            body.append('document', file.files[0]);
            return upload('fax/send', body).then(function () {
                toast(t('Fax an {number} wird gesendet.', { number: number.value }));
                if (state.view === 'fax') {
                    loadFax();
                }
            });
        });
    }

    // Datei hochladen (multipart), Antwort wie api()
    function upload(path, body) {
        return fetch('/app/api/' + path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
            body: body
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok) {
                    throw new Error(data.error || t('Fehler {status}', { status: response.status }));
                }
                return data;
            });
        });
    }

    // Warteschlangen (F-WC-24): anmelden, pausieren, Wartende und Rückrufe live
    var queueTimer = null;
    views.queues = function () {
        clearTimeout(queueTimer);
        if (!state.boot.extension) {
            root.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
            return;
        }
        var box = h('div');
        root.appendChild(box);
        function reload() {
            clearTimeout(queueTimer);
            load();
        }
        function load() {
            api('queues').then(function (data) {
                if (state.view !== 'queues') {
                    return;
                }
                box.textContent = '';
                if (data.queues.length === 0) {
                    box.appendChild(empty(t('Es gibt keine Warteschlangen.')));
                    return;
                }
                var list = h('ul', { class: 'wc-list wc-queues' });
                data.queues.forEach(function (q) {
                    var controls = h('div', { class: 'wc-queue__actions' });
                    if (q.logged_in) {
                        controls.appendChild(h('button', {
                            type: 'button',
                            class: 'wc-button' + (q.paused ? ' wc-button--primary' : ''),
                            text: q.paused ? t('Weiter') : t('Pause'),
                            onclick: function () {
                                api('queues/pause', { queue_id: q.id, paused: q.paused ? '0' : '1' }).then(function () {
                                    toast(q.paused ? t('Sie bekommen wieder Anrufe aus {name}.', { name: q.name }) : t('Pause in {name}: keine Anrufe, Sie bleiben angemeldet.', { name: q.name }));
                                    reload();
                                }).catch(failed);
                            }
                        }));
                    }
                    if (q.static) {
                        controls.appendChild(h('span', { class: 'wc-tag', text: t('fest zugeordnet') }));
                    } else {
                        controls.appendChild(h('button', {
                            type: 'button',
                            class: 'wc-button' + (q.logged_in ? '' : ' wc-button--primary'),
                            text: q.logged_in ? t('Abmelden') : t('Anmelden'),
                            onclick: function () {
                                api('queues/login', { queue_id: q.id, login: q.logged_in ? '0' : '1' }).then(function () {
                                    toast(q.logged_in ? t('Von {name} abgemeldet.', { name: q.name }) : t('Bei {name} angemeldet.', { name: q.name }));
                                    reload();
                                }).catch(failed);
                            }
                        }));
                    }
                    var presence = !q.logged_in ? 'unavailable' : (q.paused ? 'away' : 'available');
                    var sub = t('{waiting} wartend, längste Wartezeit {wait}, {free} von {agents} Agenten frei', { waiting: q.waiting, wait: duration(q.longest_wait), free: q.free, agents: q.agents });
                    if (q.callbacks > 0) {
                        sub += ' · ' + t('{count} Rückrufe offen', { count: q.callbacks });
                    }
                    var main = h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: q.name + ' · ' + q.number + (q.paused ? ' · ' + t('Pause') : '') }),
                        h('span', { class: 'wc-list__sub', text: sub }));
                    if (q.callers.length > 0) {
                        var callers = h('ol', { class: 'wc-queue__callers' });
                        q.callers.slice(0, 5).forEach(function (c) {
                            callers.appendChild(h('li', null,
                                h('span', { text: c.number || t('unbekannt') }),
                                c.callback ? h('span', { class: 'wc-tag', text: t('Rückruf') }) : null,
                                h('span', { class: 'wc-list__sub', text: duration(c.wait) })));
                        });
                        main.appendChild(callers);
                    }
                    list.appendChild(h('li', null,
                        h('span', { class: 'wc-presence wc-presence--' + presence }),
                        main,
                        controls));
                });
                box.appendChild(list);
                queueTimer = setTimeout(function tick() {
                    if (state.view !== 'queues') {
                        return;
                    }
                    if (document.hidden) {
                        queueTimer = setTimeout(tick, 5000);
                        return;
                    }
                    load();
                }, 5000);
            }).catch(failed);
        }
        load();
    };

    // Audio-Konferenzräume: Beitreten per Anruf, Moderatoren steuern und laden ein
    var conferenceTimer = null;
    views.conferences = function () {
        clearTimeout(conferenceTimer);
        if (!state.boot.extension) {
            root.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
            return;
        }
        function load() {
            api('conferences').then(function (data) {
                if (state.view !== 'conferences') {
                    return;
                }
                renderConferences(data.rooms);
                conferenceTimer = setTimeout(load, document.hidden ? 20000 : 4000);
            }).catch(failed);
        }
        load();
    };

    function conferenceAction(room, action, channel) {
        return api('conferences/action', { room_id: room.id, action: action, channel: channel || '' }).then(function () {
            show('conferences');
        }).catch(failed);
    }

    function inviteToConference(room) {
        var input = h('input', { type: 'tel', placeholder: t('Nummer oder Nebenstelle') });
        dialog(t('In „{name}“ einladen', { name: room.name }), h('div', { class: 'wc-form' }, input,
            h('p', { class: 'wc-list__sub', text: t('Die Nummer wird angerufen und kommt nach dem Abheben in die Konferenz.') })),
        t('Einladen'), function () {
            var number = cleanNumber(input.value);
            return api('conferences/invite', { room_id: room.id, number: number }).then(function () {
                toast(t('{number} wird angerufen.', { number: number }));
            });
        });
        setTimeout(function () {
            input.focus();
        }, 50);
    }

    function renderConferences(rooms) {
        root.textContent = '';
        if (rooms.length === 0) {
            root.appendChild(empty(t('Es gibt keine Konferenzräume.')));
            return;
        }
        var list = h('ul', { class: 'wc-list wc-conferences' });
        rooms.forEach(function (room) {
            var sub = room.count === 0
                ? t('leer')
                : (room.count === 1 ? t('1 Teilnehmer') : t('{count} Teilnehmer', { count: room.count }));
            if (room.has_pin) {
                sub += ' · ' + t('mit PIN');
            }
            if (room.locked) {
                sub += ' · ' + t('gesperrt');
            }
            var controls = h('div', { class: 'wc-list__actions' });
            if (room.moderator) {
                controls.appendChild(iconButton('add', t('Einladen'), function () {
                    inviteToConference(room);
                }));
                if (room.count > 0) {
                    controls.appendChild(iconButton('lock', room.locked ? t('Konferenz entsperren') : t('Konferenz sperren'), function () {
                        conferenceAction(room, room.locked ? 'unlock' : 'lock');
                    }, { 'aria-pressed': room.locked ? 'true' : 'false' }));
                }
            }
            controls.appendChild(h('button', {
                type: 'button',
                class: 'wc-button wc-button--primary',
                text: t('Beitreten'),
                onclick: function () {
                    phone.call(room.number, room.name);
                }
            }));
            var item = h('li', null,
                h('span', { class: 'wc-avatar wc-avatar--small' }, icon('conference')),
                h('div', { class: 'wc-list__main' },
                    h('span', { class: 'wc-list__title', text: room.name + ' · ' + room.number }),
                    h('span', { class: 'wc-list__sub', text: sub })),
                controls);
            list.appendChild(item);
            if (room.participants.length > 0) {
                var people = h('ul', { class: 'wc-list wc-conference__people' });
                room.participants.forEach(function (p) {
                    var who = p.name && p.name !== p.number ? p.name + ' · ' + p.number : (p.number || t('Unbekannt'));
                    people.appendChild(h('li', null,
                        avatar(p.name || p.number, null, 'wc-avatar--small'),
                        h('div', { class: 'wc-list__main' },
                            h('span', { class: 'wc-list__title', text: who }),
                            h('span', { class: 'wc-list__sub', text: [p.moderator ? t('Moderator') : '', p.muted ? t('stumm') : '', duration(p.duration)].filter(Boolean).join(' · ') })),
                        h('div', { class: 'wc-list__actions' },
                            iconButton('mic', p.muted ? t('Ton an') : t('Stumm'), function () {
                                conferenceAction(room, p.muted ? 'unmute' : 'mute', p.channel);
                            }, { 'aria-pressed': p.muted ? 'true' : 'false' }),
                            iconButton('hangup', t('Entfernen'), function () {
                                conferenceAction(room, 'kick', p.channel);
                            }))));
                });
                list.appendChild(h('li', { class: 'wc-conference__sub' }, people));
            }
        });
        root.appendChild(list);
        root.appendChild(h('p', { class: 'wc-empty', text: t('Am Telefon öffnet * in der Konferenz das Menü: 1 stumm, 4/6 leiser/lauter hören, 8 verlassen; Moderatoren: 2 sperren, 3 letzten entfernen.') }));
    }

    // --- Empfang: Vermittlungsplatz und Weckrufe ---------------------------------
    // Alle Nebenstellen als Tasten mit Besetztzustand; mit eigenem Gespräch
    // verbindet ein Klick weiter (über die Anlage, also auch am Tischtelefon),
    // klingelt eine Nebenstelle, holt ein Klick den Anruf heran.
    var rx = { data: null, timer: null, selected: null, channel: null, els: null };

    function canReception() {
        return !!(state.boot && state.boot.user && state.boot.user.reception);
    }

    views.reception = function () {
        if (state.boot && !canReception()) {
            show('team');
            return;
        }
        toolbarExtra.appendChild(teamFilter());
        toolbarExtra.appendChild(h('button', {
            type: 'button',
            class: 'wc-button wc-button--primary',
            onclick: function () {
                wakeupDialog(null);
            }
        }, icon('alarm'), h('span', { text: t('Weckruf stellen') })));
        var target = h('input', {
            type: 'tel',
            class: 'wc-rx-call__target',
            placeholder: t('Nummer oder Nebenstelle'),
            'aria-label': t('Weiterverbinden an'),
            autocomplete: 'off'
        });
        var transferForm = h('form', {
            class: 'wc-rx-call__transfer',
            onsubmit: function (event) {
                event.preventDefault();
                if (cleanNumber(target.value)) {
                    rxTransfer(cleanNumber(target.value), target.value);
                    target.value = '';
                }
            }
        }, target, h('button', { type: 'submit', class: 'wc-button' }, icon('transfer'), h('span', { text: t('Weiterverbinden') })));
        var els = {
            calls: h('div', { class: 'wc-rx-call__list' }),
            transfer: transferForm,
            grid: h('div', { class: 'wc-rx-grid', role: 'list' }),
            parked: h('div', { class: 'wc-rx-side__body' }),
            wakeups: h('div', { class: 'wc-rx-side__body' }),
            wakeupSig: ''
        };
        rx.els = els;
        var legend = h('ul', { class: 'wc-rx-legend', 'aria-label': t('Legende') });
        [['available', t('Frei')], ['ringing', t('Klingelt')], ['inuse', t('Im Gespräch')], ['onhold', t('Gehalten')], ['dnd', t('Nicht stören')], ['away', t('Abwesend')], ['unavailable', t('Nicht angemeldet')]].forEach(function (l) {
            legend.appendChild(h('li', null, h('span', { class: 'wc-presence wc-presence--' + l[0] }), h('span', { text: l[1] })));
        });
        root.appendChild(h('div', { class: 'wc-rx' },
            h('div', { class: 'wc-rx__main' },
                h('section', { class: 'wc-rx-call', 'aria-label': t('Mein Gespräch') },
                    h('h3', { class: 'wc-rx__title', text: t('Mein Gespräch') }),
                    els.calls,
                    els.transfer),
                h('section', { class: 'wc-rx-keys', 'aria-label': t('Nebenstellen') },
                    h('div', { class: 'wc-rx__head' }, h('h3', { class: 'wc-rx__title', text: t('Nebenstellen') }), legend),
                    els.grid)),
            h('aside', { class: 'wc-rx__side' },
                h('section', { class: 'wc-rx-side' },
                    h('h3', { class: 'wc-rx__title' }, icon('parking'), h('span', { text: t('Geparkt') })),
                    els.parked),
                h('section', { class: 'wc-rx-side' },
                    h('div', { class: 'wc-rx__head' },
                        h('h3', { class: 'wc-rx__title' }, icon('alarm'), h('span', { text: t('Weckrufe') })),
                        iconButton('add', t('Weckruf stellen'), function () {
                            wakeupDialog(null);
                        })),
                    els.wakeups))));
        renderReception();
        loadReception();
    };

    function loadReception() {
        clearTimeout(rx.timer);
        if (state.view !== 'reception') {
            return Promise.resolve();
        }
        return api('reception').then(function (data) {
            rx.data = data;
            renderReception();
        }).catch(function () {}).then(function () {
            if (state.view === 'reception') {
                rx.timer = setTimeout(loadReception, document.hidden ? 15000 : 2000);
            }
        });
    }

    function rxMine() {
        return rx.data ? rx.data.calls.mine : [];
    }

    // Gespräch, das ein Klick weiterverbindet: das ausgewählte, sonst das älteste verbundene
    function rxActive() {
        var up = rxMine().filter(function (c) {
            return c.state === 'up' && c.bridged;
        });
        var chosen = up.filter(function (c) {
            return c.channel === rx.channel;
        })[0];
        if (chosen) {
            return chosen;
        }
        return up.sort(function (a, b) {
            return b.duration - a.duration;
        })[0] || null;
    }

    function rxAction(action, extra) {
        var c = rxActive();
        if (!c) {
            toast(t('Kein verbundenes Gespräch zum Vermitteln.'), true);
            return Promise.resolve();
        }
        var data = { action: action, channel: c.channel };
        Object.keys(extra || {}).forEach(function (k) {
            data[k] = extra[k];
        });
        return api('reception/action', data).then(function () {
            rx.selected = null;
            setTimeout(loadReception, 600);
            setTimeout(refreshTeam, 900);
        });
    }

    function rxTransfer(number, label) {
        rxAction('transfer', { target: number }).then(function () {
            toast(t('Verbunden mit {name}.', { name: label || number }));
        }).catch(failed);
    }

    function rxWho(c) {
        if (c.name && c.name !== c.number) {
            return c.name + ' ' + c.number;
        }
        return c.number || t('Unbekannt');
    }

    function renderReception() {
        if (state.view !== 'reception' || !rx.els) {
            return;
        }
        var els = rx.els;
        var focused = document.activeElement && document.activeElement.closest ? document.activeElement.closest('[data-rx-number]') : null;
        var focusNumber = focused ? focused.getAttribute('data-rx-number') : null;
        var focusAction = document.activeElement && document.activeElement.getAttribute ? document.activeElement.getAttribute('data-rx-action') : null;

        // Mein Gespräch
        var mine = rxMine();
        var active = rxActive();
        els.calls.textContent = '';
        if (!state.boot || !state.boot.extension) {
            els.calls.appendChild(empty(t('Diesem Konto ist keine Nebenstelle zugeordnet.')));
        } else if (mine.length === 0) {
            els.calls.appendChild(h('p', { class: 'wc-rx-call__idle', text: t('Kein Gespräch. Anruf annehmen (Browser oder Tischtelefon), dann eine Nebenstelle anklicken, um weiterzuverbinden.') }));
        }
        mine.forEach(function (c) {
            var isActive = active && active.channel === c.channel;
            var stateText = c.state === 'ringing' ? t('Klingelt') : (c.state === 'up' ? duration(c.duration) : t('Wählt …'));
            var buttons = h('div', { class: 'wc-rx-call__buttons' });
            if (c.state === 'up' && c.bridged && state.boot.extension.can_park) {
                buttons.appendChild(h('button', { type: 'button', class: 'wc-button', onclick: function () {
                    rx.channel = c.channel;
                    rxAction('park').then(function () {
                        toast(t('Geparkt. Abholen rechts unter „Geparkt“.'));
                    }).catch(failed);
                } }, icon('parking'), h('span', { text: t('Parken') })));
            }
            buttons.appendChild(h('button', { type: 'button', class: 'wc-button wc-button--hangup', onclick: function () {
                rx.channel = c.channel;
                rxAction('hangup').catch(failed);
            } }, icon('hangup'), h('span', { text: t('Auflegen') })));
            els.calls.appendChild(h('div', {
                class: 'wc-rx-call__item' + (isActive ? ' wc-rx-call__item--active' : ''),
                onclick: function (event) {
                    if (event.target.closest('button')) {
                        return;
                    }
                    rx.channel = c.channel;
                    renderReception();
                }
            },
            avatar(c.name || c.number, null, 'wc-avatar--small'),
            h('div', { class: 'wc-rx-call__who' },
                h('strong', { text: rxWho(c) }),
                h('span', { text: (isActive && mine.length > 1 ? t('wird vermittelt') + ' · ' : '') + stateText })),
            buttons));
        });
        if (phone.canConnect()) {
            els.calls.appendChild(h('div', { class: 'wc-rx-call__connect' },
                h('span', { text: t('Rückfrage läuft. Gehaltenen Anrufer jetzt durchstellen?') }),
                h('button', { type: 'button', class: 'wc-button wc-button--primary', onclick: function () {
                    phone.connect();
                } }, icon('merge'), h('span', { text: t('Durchstellen') }))));
        }
        els.transfer.hidden = !active;

        // Nebenstellen-Tasten
        var busy = rx.data ? rx.data.calls.busy : {};
        var dept = selectedDepartment();
        var members = state.members.filter(matchesSearch).filter(function (m) {
            if (state.teamMode === 'favorites') {
                return m.favorite;
            }
            return dept === null || memberDepartments(m).indexOf(dept) !== -1;
        });
        els.grid.textContent = '';
        if (members.length === 0) {
            els.grid.appendChild(empty(state.members.length ? t('Niemand gefunden.') : t('Lädt …')));
        }
        members.forEach(function (m) {
            var cls = presenceClass(m);
            var info = busy[m.number];
            var line = statusText(m);
            if (info && (m.live === 'inuse' || m.live === 'busy' || m.live === 'onhold') && info.with) {
                line = t('mit {who}', { who: info.with }) + ' · ' + duration(info.duration);
            }
            var selected = rx.selected === m.number;
            var key = h('div', {
                class: 'wc-rx-key wc-rx-key--' + cls + (selected ? ' wc-rx-key--selected' : '') + (m.is_me ? ' wc-rx-key--me' : ''),
                role: 'listitem',
                'data-rx-number': m.number
            });
            key.appendChild(h('button', {
                type: 'button',
                class: 'wc-rx-key__main',
                'aria-expanded': selected ? 'true' : 'false',
                title: m.name + ' · ' + statusText(m),
                onclick: function () {
                    rx.selected = selected ? null : m.number;
                    renderReception();
                }
            },
            h('span', { class: 'wc-rx-key__number', text: m.number }),
            h('span', { class: 'wc-presence wc-rx-key__lamp wc-presence--' + cls }),
            h('span', { class: 'wc-rx-key__name', text: m.name }),
            h('span', { class: 'wc-rx-key__status', text: line })));
            if (selected && !m.is_me) {
                key.appendChild(rxKeyActions(m, active));
            }
            els.grid.appendChild(key);
        });
        if (focusNumber) {
            var again = els.grid.querySelector('[data-rx-number="' + focusNumber + '"] ' + (focusAction ? '[data-rx-action="' + focusAction + '"]' : '.wc-rx-key__main'));
            if (again) {
                again.focus();
            }
        }

        renderRxParked();
        renderRxWakeups();
    }

    function rxKeyActions(m, active) {
        var box = h('div', { class: 'wc-rx-key__actions' });
        function add(id, label, iconName, onclick, primary) {
            box.appendChild(h('button', {
                type: 'button',
                class: 'wc-button' + (primary ? ' wc-button--primary' : ''),
                'data-rx-action': id,
                onclick: onclick
            }, icon(iconName), h('span', { text: label })));
        }
        if (active) {
            add('transfer', t('Durchstellen'), 'transfer', function () {
                rxTransfer(m.number, m.name);
            }, true);
            if (state.device !== 'phone') {
                add('consult', t('Rückfrage'), 'phone', function () {
                    rx.selected = null;
                    phone.call(m.number, m.name);
                });
            }
        }
        if (m.live === 'ringing' && state.boot.extension && state.boot.extension.pickup_code) {
            add('pickup', t('Heranholen'), 'phone', function () {
                rx.selected = null;
                phone.call(state.boot.extension.pickup_code + m.number, t('Heranholen von {name}', { name: m.name }));
            }, !active);
        }
        if (!active) {
            add('call', t('Anrufen'), 'phone', function () {
                rx.selected = null;
                phone.call(m.number, m.name);
            }, m.live !== 'ringing');
        }
        if (m.user_id) {
            add('chat', t('Chat'), 'chat', function () {
                startChatWith(m.user_id).catch(failed);
            });
        }
        add('wakeup', t('Weckruf'), 'alarm', function () {
            wakeupDialog(m);
        });
        return box;
    }

    function renderRxParked() {
        var body = rx.els.parked;
        body.textContent = '';
        var calls = state.parked || [];
        if (calls.length === 0) {
            body.appendChild(h('p', { class: 'wc-rx-side__empty', text: state.boot && state.boot.extension && state.boot.extension.can_park ? t('Niemand geparkt.') : t('Kein Parkplatz eingerichtet.') }));
            return;
        }
        calls.forEach(function (c) {
            var who = c.name && c.name !== c.number ? c.name + ' ' + c.number : (c.number || t('Unbekannt'));
            body.appendChild(h('div', { class: 'wc-rx-row' },
                h('strong', { class: 'wc-rx-row__lead', text: c.space }),
                h('span', { class: 'wc-rx-row__text' }, h('span', { text: who }), h('small', { text: c.lot + ' · ' + duration(c.duration) })),
                h('button', { type: 'button', class: 'wc-button wc-button--primary', text: t('Abholen'), onclick: function () {
                    phone.call(c.space, t('Geparkt: {who}', { who: who }));
                } })));
        });
    }

    function rxDay(dateTime) {
        var now = rx.data ? rx.data.now.slice(0, 10) : '';
        var day = dateTime.slice(0, 10);
        if (day === now) {
            return t('heute');
        }
        var tomorrow = new Date(now + 'T12:00:00');
        tomorrow.setDate(tomorrow.getDate() + 1);
        var pad = function (n) {
            return (n < 10 ? '0' : '') + n;
        };
        if (day === tomorrow.getFullYear() + '-' + pad(tomorrow.getMonth() + 1) + '-' + pad(tomorrow.getDate())) {
            return t('morgen');
        }
        return new Date(day + 'T12:00:00').toLocaleDateString(locale, { weekday: 'short', day: 'numeric', month: 'numeric' });
    }

    function renderRxWakeups() {
        var list = rx.data ? rx.data.wakeups : null;
        var sig = JSON.stringify([list, rx.data && rx.data.wakeup.runner]);
        if (sig === rx.els.wakeupSig) {
            return;
        }
        rx.els.wakeupSig = sig;
        var body = rx.els.wakeups;
        body.textContent = '';
        if (!list) {
            return;
        }
        if (rx.data.wakeup.runner !== 'ok') {
            body.appendChild(h('p', { class: 'wc-banner wc-banner--error', role: 'alert', text: t('Der Dienst für Weckrufe läuft nicht. Gestellte Weckrufe klingeln erst, wenn ein Administrator ihn einrichtet (Einstellungen > Weckrufe).') }));
        }
        if (list.length === 0) {
            body.appendChild(h('p', { class: 'wc-rx-side__empty', text: t('Keine Weckrufe. Eine Nebenstelle anklicken oder „Weckruf stellen“.') }));
            return;
        }
        list.forEach(function (w) {
            var chip;
            if (w.status === 'calling') {
                chip = ['calling', t('ruft an (Versuch {n})', { n: w.attempts })];
            } else if (w.status === 'done' && w.result === 'confirmed') {
                chip = ['confirmed', t('bestätigt {time}', { time: w.result_at.slice(11, 16) })];
            } else if (w.status === 'done') {
                chip = ['missed', t('nicht bestätigt')];
            } else if (w.status === 'cancelled') {
                chip = ['cancelled', t('storniert')];
            } else if (w.snoozes > 0) {
                chip = ['snoozed', t('schlummert bis {time}', { time: w.due_at.slice(11, 16) })];
            } else if (w.attempts > 0) {
                chip = ['calling', t('nächster Versuch {time}', { time: w.due_at.slice(11, 16) })];
            } else {
                chip = ['scheduled', t('geplant')];
            }
            var meta = [w.status === 'done' ? '' : rxDay(w.due_at), w.repeat_label].filter(Boolean).join(' · ');
            var extra = [];
            if (w.repeat !== 'once' && w.result === 'missed' && w.status === 'scheduled') {
                extra.push(h('span', { class: 'wc-rx-chip wc-rx-chip--missed', text: t('zuletzt nicht bestätigt') }));
            }
            var open = w.status === 'scheduled' || w.status === 'calling';
            body.appendChild(h('div', { class: 'wc-rx-row wc-rx-wakeup wc-rx-wakeup--' + chip[0] },
                h('strong', { class: 'wc-rx-row__lead wc-rx-wakeup__time', text: w.time }),
                h('span', { class: 'wc-rx-row__text' },
                    h('span', { text: w.name + ' ' + w.number }),
                    h('small', { text: meta + (w.note ? ' · ' + w.note : '') }),
                    h('span', { class: 'wc-rx-row__chips' }, h('span', { class: 'wc-rx-chip wc-rx-chip--' + chip[0], text: chip[1] }), extra)),
                open
                    ? iconButton('close', t('Weckruf stornieren'), function () {
                        api('wakeup/action', { action: 'cancel', id: w.id }).then(function () {
                            toast(t('Weckruf storniert.'));
                            loadReception();
                        }).catch(failed);
                    })
                    : iconButton('trash', t('Aus der Liste entfernen'), function () {
                        api('wakeup/action', { action: 'dismiss', id: w.id }).then(loadReception).catch(failed);
                    })));
        });
    }

    function wakeupDialog(member) {
        var select = h('select', { name: 'extension_id', required: true });
        if (!member) {
            select.appendChild(h('option', { value: '', text: t('Nebenstelle wählen …') }));
        }
        state.members.slice().sort(function (a, b) {
            return a.number.localeCompare(b.number, locale, { numeric: true });
        }).forEach(function (m) {
            var option = h('option', { value: String(m.id), text: m.number + ' · ' + m.name });
            if (member && member.id === m.id) {
                option.selected = true;
            }
            select.appendChild(option);
        });
        var time = h('input', { type: 'time', name: 'time', required: true, value: '07:00' });
        var date = h('input', { type: 'date', name: 'date' });
        var repeat = h('select', { name: 'repeat' });
        var repeats = (rx.data && rx.data.wakeup.repeats) || { once: t('Einmalig') };
        Object.keys(repeats).forEach(function (key) {
            repeat.appendChild(h('option', { value: key, text: repeats[key] }));
        });
        var note = h('input', { type: 'text', name: 'note', maxlength: '255', placeholder: t('z. B. Zimmer 12, bitte zweimal klingeln') });
        var snooze = rx.data ? rx.data.wakeup.snooze_minutes : 10;
        var body = h('div', { class: 'wc-form' },
            h('label', null, h('span', { text: t('Nebenstelle') }), select),
            h('div', { class: 'wc-form__row' },
                h('label', null, h('span', { text: t('Uhrzeit') }), time),
                h('label', null, h('span', { text: t('Datum (leer: nächstes Mal)') }), date)),
            h('label', null, h('span', { text: t('Wiederholung') }), repeat),
            h('label', null, h('span', { text: t('Notiz') }), note),
            h('p', { class: 'wc-form__hint', text: t('Die Nebenstelle klingelt auf allen Geräten. Taste 1 bestätigt, Taste 2 schlummert {minutes} Minuten. Ohne Bestätigung wird wiederholt, danach ist der Weckruf hier rot markiert.', { minutes: snooze }) }));
        dialog(t('Weckruf stellen'), body, t('Weckruf stellen'), function () {
            return api('wakeup/save', {
                extension_id: select.value,
                time: time.value,
                date: date.value,
                repeat: repeat.value,
                note: note.value
            }).then(function (result) {
                toast(t('Weckruf gestellt: {when}.', { when: rxDay(result.due_at) + ' ' + result.due_at.slice(11, 16) }));
                rx.selected = null;
                rx.els && (rx.els.wakeupSig = '');
                loadReception();
            });
        });
        setTimeout(function () {
            (member ? time : select).focus();
        }, 50);
    }

    // Geparkte Anrufe: Leiste über jeder Ansicht, Abholen = Parkposition anrufen
    var parkedEl = $('[data-parked]');
    function renderParked(calls) {
        if (!parkedEl) {
            return;
        }
        parkedEl.textContent = '';
        parkedEl.hidden = !calls || calls.length === 0;
        (calls || []).forEach(function (c) {
            var who = c.name && c.name !== c.number ? c.name + ' ' + c.number : (c.number || t('Unbekannt'));
            parkedEl.appendChild(h('div', { class: 'wc-parked__call', title: c.lot },
                icon('parking'),
                h('strong', { text: c.space }),
                h('span', { class: 'wc-parked__who', text: who }),
                h('span', { class: 'wc-parked__time', text: duration(c.duration) }),
                h('button', {
                    type: 'button',
                    class: 'wc-button wc-button--primary',
                    text: t('Abholen'),
                    onclick: function () {
                        phone.call(c.space, t('Geparkt: {who}', { who: who }));
                    }
                })));
        });
    }

    // Notrufe: rote Leiste, solange jemand eine Notrufnummer gewählt hat, die
    // diese Nebenstelle melden soll (Admin > Ausgehende Regeln > Notrufnummern)
    var emergencyEl = $('[data-emergency]');
    var emergencySeen = {};
    function renderEmergency(calls) {
        if (!emergencyEl) {
            return;
        }
        emergencyEl.textContent = '';
        emergencyEl.hidden = !calls || calls.length === 0;
        (calls || []).forEach(function (c) {
            var text = t('Notruf {number} {label}: {who}', { number: c.number, label: c.label, who: c.who });
            emergencyEl.appendChild(h('div', { class: 'wc-emergency__call', role: 'alert' },
                icon('alert'),
                h('strong', { text: text }),
                h('span', { class: 'wc-emergency__time', text: duration(c.duration) })));
            if (c.id && !emergencySeen[c.id]) {
                emergencySeen[c.id] = true;
                notify(t('Notruf {number} {label}', { number: c.number, label: c.label }),
                    t('{who} hat den Notruf gewählt.', { who: c.who }), null,
                    { tag: 'tx9-emergency-' + c.id, vibrate: [800, 200, 800, 200, 800] });
            }
        });
    }

    function placeholder(iconName, title, text) {
        return h('div', { class: 'wc-placeholder' }, icon(iconName), h('h2', { text: title }), h('p', { text: text }));
    }

    // Chat: Einzel- und Gruppenchats mit Präsenz, ungelesen-Zählern und
    // Zustellung in Echtzeit (Long-Polling auf /app/api/chat/poll)
    var chat = {
        ready: false,
        conversations: [],
        people: [],
        cursor: 0,
        read: '',
        active: null,
        pages: {},
        polling: false,
        backoff: 0,
        sending: false,
        drafts: {}
    };
    var chatEls = null;

    function chatById(id) {
        for (var i = 0; i < chat.conversations.length; i++) {
            if (chat.conversations[i].id === id) {
                return chat.conversations[i];
            }
        }
        return null;
    }

    function myId() {
        return state.boot ? state.boot.user.id : 0;
    }

    // Präsenz einer Person: live aus der Team-Liste (mit Gesprächszustand), sonst der selbst gesetzte Status
    function personPresence(userId) {
        for (var i = 0; i < state.members.length; i++) {
            if (state.members[i].user_id === userId) {
                return { cls: presenceClass(state.members[i]), text: statusText(state.members[i]) };
            }
        }
        for (var j = 0; j < chat.people.length; j++) {
            if (chat.people[j].id === userId) {
                var p = chat.people[j];
                return { cls: STATUS_COLORS[p.status] ? p.status : 'unavailable', text: p.status_label + (p.message ? ' · ' + p.message : '') };
            }
        }
        return { cls: 'unavailable', text: t('Kein aktives Konto mehr') };
    }

    function chatAvatar(c, cls) {
        var wrap = h('span', { class: 'wc-chat__avatar' });
        if (c.type === 'group') {
            var el = avatar(c.title, null, cls);
            el.className += ' wc-avatar--group';
            if (c.channel) {
                // Fester Gruppenchat vom Admin: Symbol statt Initialen
                el.className += ' wc-avatar--channel';
                el.textContent = '';
                el.appendChild(icon(c.channel.announce ? 'megaphone' : 'groups'));
            }
            wrap.appendChild(el);
            return wrap;
        }
        wrap.appendChild(avatar(c.title, c.avatar_url, cls));
        if (c.peer) {
            wrap.appendChild(h('span', { class: 'wc-presence wc-chat__presence wc-presence--' + personPresence(c.peer.id).cls, 'data-presence-user': c.peer.id }));
        }
        return wrap;
    }

    function setChatUnread(total) {
        state.counters.chat = total;
        renderBadges();
    }

    function loadChats() {
        return api('chat').then(function (data) {
            chat.conversations = data.conversations;
            chat.people = data.people;
            if (!chat.ready) {
                chat.cursor = data.cursor;
                chat.read = data.read;
            }
            chat.ready = true;
            setChatUnread(data.unread);
            if (chat.active && !chatById(chat.active)) {
                // Gruppe verlassen oder kein Mitglied mehr
                chat.active = null;
                if (state.view === 'chat' && window.location.hash !== '#chat') {
                    window.location.hash = 'chat';
                }
            }
            renderChatList();
            renderChatHeader();
            return data;
        });
    }

    function pollChat() {
        if (chat.polling) {
            return;
        }
        chat.polling = true;
        var started = Date.now();
        api('chat/poll?wait=25&since=' + chat.cursor + '&read=' + encodeURIComponent(chat.read)).then(function (data) {
            chat.polling = false;
            chat.backoff = 0;
            var changed = data.cursor !== chat.cursor || data.read !== chat.read;
            chat.cursor = data.cursor;
            chat.read = data.read;
            setChatUnread(data.unread);
            if (data.messages.length) {
                receive(data.messages);
            }
            if (changed) {
                // Liste, Kopf und Lesebestätigungen auffrischen
                loadChats().then(function () {
                    renderMessages(true);
                }).catch(function () {});
            }
            // Antwortet der Server ohne zu warten (Long-Polling abgeschaltet), nicht im Dauerlauf fragen
            setTimeout(pollChat, changed || Date.now() - started > 1000 ? 0 : 2000);
        }).catch(function () {
            // Server oder Netz weg: mit wachsendem Abstand erneut versuchen
            chat.polling = false;
            chat.backoff = Math.min(30000, (chat.backoff || 1500) * 2);
            setTimeout(pollChat, chat.backoff);
        });
    }

    function receive(messages) {
        var activeVisible = state.view === 'chat' && !document.hidden;
        messages.forEach(function (m) {
            var page = chat.pages[m.conversation_id];
            if (page && !page.list.some(function (o) {
                return o.id === m.id;
            })) {
                page.list.push(m);
            }
            if (m.kind !== 'text' || m.user_id === myId()) {
                return;
            }
            var c = chatById(m.conversation_id);
            if (c && c.muted) {
                return;
            }
            var looking = activeVisible && chat.active === m.conversation_id && document.hasFocus();
            if (!looking) {
                chatSound();
                var title = c && c.type === 'group' ? m.sender + ' · ' + c.title : m.sender;
                notify(title, m.text.length > 140 ? m.text.slice(0, 140) + '…' : m.text, function () {
                    openChat(m.conversation_id);
                }, { tag: 'tx9-chat-' + m.conversation_id, data: { chat: m.conversation_id }, requireInteraction: false, vibrate: [120] });
            }
        });
        if (chat.active && chat.pages[chat.active]) {
            renderMessages(true);
        }
    }

    // Kurzer, leiser Zweiklang (WebAudio, keine Audiodatei nötig)
    function chatSound() {
        if (storage('chat-sound') === '0') {
            return;
        }
        var ctx = context();
        if (!ctx || ctx.state !== 'running') {
            return;
        }
        [[880, 0], [1320, 0.09]].forEach(function (tone) {
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            var start = ctx.currentTime + tone[1];
            osc.frequency.value = tone[0];
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.12, start + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.18);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start);
            osc.stop(start + 0.2);
        });
    }

    function openChat(id) {
        if (window.location.hash === '#chat/' + id) {
            if (state.view !== 'chat') {
                route();
            }
            return;
        }
        window.location.hash = 'chat/' + id;
    }

    function startChatWith(userId) {
        return api('chat/direct', { user_id: userId }).then(function (data) {
            upsertConversation(data.conversation);
            openChat(data.conversation.id);
        });
    }

    function upsertConversation(c) {
        chat.conversations = chat.conversations.filter(function (o) {
            return o.id !== c.id;
        });
        chat.conversations.unshift(c);
    }

    function markActiveRead() {
        var c = chat.active ? chatById(chat.active) : null;
        var page = chat.active ? chat.pages[chat.active] : null;
        if (!c || !page || state.view !== 'chat' || document.hidden || page.list.length === 0) {
            return;
        }
        var last = page.list[page.list.length - 1].id;
        if (c.last_read_id >= last && !c.unread) {
            return;
        }
        c.last_read_id = last;
        c.unread = 0;
        renderChatList();
        api('chat/read', { conversation_id: c.id, message_id: last }).then(function (data) {
            setChatUnread(data.unread);
        }).catch(function () {});
    }

    views.chat = function () {
        document.body.classList.toggle('wc-chat-open', Boolean(chat.active));
        chatEls = {
            list: h('ul', { class: 'wc-chat__items' }),
            head: h('div', { class: 'wc-chat__head' }),
            log: h('div', { class: 'wc-chat__messages', role: 'log', 'aria-live': 'polite' }),
            compose: null
        };
        var input = h('textarea', {
            rows: '1',
            maxlength: '4000',
            placeholder: t('Nachricht schreiben …'),
            'aria-label': t('Nachricht'),
            enterkeyhint: 'send'
        });
        var sendButton = h('button', { type: 'submit', class: 'wc-button wc-button--primary wc-chat__send', title: t('Senden'), 'aria-label': t('Senden') }, icon('send'));
        var compose = h('form', { class: 'wc-chat__compose' }, input, sendButton);
        chatEls.compose = compose;
        chatEls.input = input;
        function grow() {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 160) + 'px';
        }
        input.addEventListener('input', function () {
            if (chat.active) {
                chat.drafts[chat.active] = input.value;
            }
            grow();
        });
        input.addEventListener('keydown', function (event) {
            // Am Computer schickt Enter ab, Umschalt+Enter macht eine neue Zeile.
            // Auf dem Smartphone bleibt Enter ein Zeilenumbruch (Senden-Taste daneben).
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !window.matchMedia('(pointer: coarse)').matches) {
                event.preventDefault();
                compose.requestSubmit ? compose.requestSubmit() : sendMessage();
            }
        });
        compose.addEventListener('submit', function (event) {
            event.preventDefault();
            sendMessage();
        });
        function sendMessage() {
            var text = input.value.trim();
            var id = chat.active;
            if (!text || !id || chat.sending) {
                return;
            }
            chat.sending = true;
            sendButton.disabled = true;
            api('chat/send', { conversation_id: id, text: text }).then(function (data) {
                input.value = '';
                delete chat.drafts[id];
                grow();
                var page = chat.pages[id];
                if (page && !page.list.some(function (o) {
                    return o.id === data.message.id;
                })) {
                    page.list.push(data.message);
                }
                var c = chatById(id);
                if (c) {
                    c.last = data.message;
                    c.last_read_id = data.message.id;
                    upsertConversation(c);
                }
                renderChatList();
                renderMessages(true, true);
            }).catch(failed).then(function () {
                chat.sending = false;
                sendButton.disabled = false;
                input.focus();
            });
        }

        chatEls.readonly = h('p', { class: 'wc-chat__readonly', hidden: true }, icon('megaphone'),
            h('span', { text: t('Hier schreiben nur Administratoren und Teamleitungen.') }));
        var pane = h('section', { class: 'wc-chat__pane' }, chatEls.head, chatEls.log, compose, chatEls.readonly);
        var listHead = h('div', { class: 'wc-chat__list-head' },
            h('h2', { text: t('Chats') }),
            iconButton('chat', t('Neuer Chat'), function () {
                peopleDialog(t('Neuer Chat'), [], false, function (ids) {
                    return startChatWith(ids[0]);
                });
            }),
            iconButton('groups', t('Neue Gruppe'), groupDialog));
        root.appendChild(h('div', { class: 'wc-chat' + (chat.active ? ' wc-chat--open' : '') },
            h('aside', { class: 'wc-chat__list' }, listHead, chatEls.list),
            pane));

        renderChatList();
        renderChatHeader();
        if (!chat.ready) {
            loadChats().catch(failed);
        }
        if (chat.active) {
            input.value = chat.drafts[chat.active] || '';
            grow();
            loadMessages(chat.active, false);
            if (!window.matchMedia('(pointer: coarse)').matches) {
                input.focus();
            }
        }
    };

    function renderChatList() {
        if (state.view !== 'chat' || !chatEls) {
            return;
        }
        var list = chatEls.list;
        list.textContent = '';
        var q = state.search.toLowerCase();
        var items = chat.conversations.filter(function (c) {
            return !q || c.title.toLowerCase().indexOf(q) !== -1 || c.members.some(function (m) {
                return m.name.toLowerCase().indexOf(q) !== -1 || m.number.indexOf(q) === 0;
            });
        });
        if (chat.ready && items.length === 0) {
            list.appendChild(h('li', { class: 'wc-chat__hint' },
                h('p', { text: q ? t('Kein Chat gefunden.') : t('Noch keine Chats. Einen Chat über „Neuer Chat“ oder die Sprechblase bei einer Person im Team beginnen.') })));
        }
        items.forEach(function (c) {
            var last = c.last;
            var preview = '';
            if (last) {
                preview = last.kind === 'system' ? last.text
                    : (last.user_id === myId() ? t('Du') + ': ' : (c.type === 'group' ? last.sender + ': ' : '')) + last.text.replace(/\s+/g, ' ');
            }
            var item = h('button', {
                type: 'button',
                class: 'wc-chat__item' + (c.unread ? ' wc-chat__item--unread' : ''),
                'aria-current': c.id === chat.active ? 'true' : null,
                onclick: function () {
                    openChat(c.id);
                }
            },
            chatAvatar(c),
            h('span', { class: 'wc-chat__item-body' },
                h('span', { class: 'wc-chat__item-top' },
                    h('span', { class: 'wc-chat__item-title', text: c.title }),
                    last ? h('span', { class: 'wc-chat__item-time', text: chatTime(last.time) }) : null),
                h('span', { class: 'wc-chat__item-bottom' },
                    h('span', { class: 'wc-chat__item-preview', text: preview || (c.channel && c.channel.description) || (c.type === 'group' ? t('Gruppe mit {count} Personen', { count: c.members.length }) : '') }),
                    c.muted ? h('span', { class: 'wc-chat__muted', title: t('Stumm geschaltet') }, icon('bell-off')) : null,
                    c.unread ? h('span', { class: 'wc-chat__badge', text: c.unread > 99 ? '99+' : String(c.unread) }) : null)));
            list.appendChild(h('li', null, item));
        });
    }

    function renderChatHeader() {
        if (state.view !== 'chat' || !chatEls) {
            return;
        }
        var head = chatEls.head;
        head.textContent = '';
        var c = chat.active ? chatById(chat.active) : null;
        chatEls.compose.hidden = !c || c.can_write === false;
        chatEls.readonly.hidden = !c || c.can_write !== false;
        if (!c) {
            if (!chat.active) {
                chatEls.log.textContent = '';
                chatEls.log.appendChild(placeholder('chat', t('Chat'), t('Links einen Chat auswählen oder einen neuen beginnen.')));
            }
            return;
        }
        var sub;
        var names = '';
        if (c.type === 'direct') {
            sub = c.peer ? personPresence(c.peer.id).text + (c.peer.number ? ' · ' + c.peer.number : '') : '';
        } else if (c.channel) {
            // Feste Gruppen können groß sein (alle): Beschreibung und Anzahl statt aller Namen
            names = c.members.map(function (m) {
                return m.id === myId() ? t('Du') : m.name;
            }).join(', ');
            sub = [c.channel.description, t('{count} Personen', { count: c.members.length })].filter(Boolean).join(' · ');
        } else {
            sub = c.members.map(function (m) {
                return m.id === myId() ? t('Du') : m.name;
            }).join(', ');
        }
        var actions = h('div', { class: 'wc-chat__actions' });
        if (c.peer && c.peer.number) {
            actions.appendChild(iconButton('phone', t('{name} anrufen', { name: c.title }), function () {
                phone.call(c.peer.number, c.title);
            }));
        }
        actions.appendChild(iconButton(c.muted ? 'bell-off' : 'bell', c.muted ? t('Benachrichtigungen einschalten') : t('Stumm schalten'), function () {
            c.muted = !c.muted;
            api('chat/mute', { conversation_id: c.id, muted: c.muted ? '1' : '0' }).catch(failed);
            renderChatHeader();
            renderChatList();
        }, { 'aria-pressed': c.muted ? 'true' : 'false' }));
        if (c.channel) {
            actions.appendChild(iconButton('groups', t('Mitglieder anzeigen'), function () {
                channelMembers(c);
            }));
        }
        if (c.type === 'group' && !c.channel) {
            actions.appendChild(iconButton('add', t('Personen hinzufügen'), function () {
                var current = c.members.map(function (m) {
                    return m.id;
                });
                peopleDialog(t('Personen hinzufügen'), current, true, function (ids) {
                    return api('chat/members', { conversation_id: c.id, members: ids.join(',') }).then(function (data) {
                        upsertConversation(data.conversation);
                        renderChatList();
                        renderChatHeader();
                    });
                });
            }));
            actions.appendChild(iconButton('edit', t('Gruppe umbenennen'), function () {
                var title = h('input', { type: 'text', maxlength: '100', required: true });
                title.value = c.title;
                dialog(t('Gruppe umbenennen'), h('div', { class: 'wc-form' }, h('label', null, h('span', { text: t('Name der Gruppe') }), title)), t('Speichern'), function () {
                    return api('chat/rename', { conversation_id: c.id, title: title.value }).then(function (data) {
                        upsertConversation(data.conversation);
                        renderChatList();
                        renderChatHeader();
                    });
                });
            }));
            actions.appendChild(iconButton('logout', t('Gruppe verlassen'), function () {
                if (window.confirm(t('Gruppe „{title}“ verlassen? Danach kommen keine Nachrichten aus dieser Gruppe mehr an.', { title: c.title }))) {
                    api('chat/leave', { conversation_id: c.id }).then(function () {
                        chat.conversations = chat.conversations.filter(function (o) {
                            return o.id !== c.id;
                        });
                        delete chat.pages[c.id];
                        chat.active = null;
                        window.location.hash = 'chat';
                    }).catch(failed);
                }
            }));
        }
        head.appendChild(iconButton('back', t('Zurück zur Liste'), function () {
            window.location.hash = 'chat';
        }, { class: 'wc-icon-button wc-chat__back' }));
        head.appendChild(chatAvatar(c, 'wc-avatar--small'));
        head.appendChild(h('div', { class: 'wc-chat__title' },
            h('strong', { text: c.title }),
            h('span', { text: sub, title: names || sub, 'data-status-user': c.type === 'direct' && c.peer ? c.peer.id : null })));
        head.appendChild(actions);
    }

    // Mitglieder eines festen Gruppenchats (Liste mit Präsenz, Klick öffnet den Einzelchat)
    function channelMembers(c) {
        var list = h('ul', { class: 'wc-picker wc-picker--readonly' });
        c.members.slice().sort(function (a, b) {
            return a.name.localeCompare(b.name, locale);
        }).forEach(function (m) {
            var me = m.id === myId();
            var presence = personPresence(m.id);
            list.appendChild(h('li', null, h('button', {
                type: 'button',
                class: 'wc-picker__item',
                disabled: me ? true : null,
                onclick: function () {
                    dialogEl.close();
                    startChatWith(m.id).catch(failed);
                }
            },
            h('span', { class: 'wc-chat__avatar' }, avatar(m.name, m.avatar_url, 'wc-avatar--small'),
                h('span', { class: 'wc-presence wc-chat__presence wc-presence--' + presence.cls })),
            h('span', { class: 'wc-picker__name' },
                h('strong', { text: me ? m.name + ' (' + t('Du') + ')' : m.name }),
                h('small', { text: [m.number, presence.text].filter(Boolean).join(' · ') })))));
        });
        var note = c.channel.audience === 'all'
            ? t('Alle Benutzer gehören automatisch dazu.')
            : t('Wer zur Abteilung gehört, ist automatisch dabei. Die Mitglieder legt die Administration fest.');
        dialog(t('{title}: {count} Personen', { title: c.title, count: c.members.length }),
            h('div', { class: 'wc-form wc-form--picker' }, h('p', { class: 'wc-chat__note', text: note }), list), null, null);
    }

    // Nach jeder Team-Abfrage nur die Präsenzpunkte und den Status im Kopf auffrischen
    function updateChatPresence() {
        if (state.view !== 'chat') {
            return;
        }
        root.querySelectorAll('[data-presence-user]').forEach(function (dot) {
            dot.className = 'wc-presence wc-chat__presence wc-presence--' + personPresence(Number(dot.getAttribute('data-presence-user'))).cls;
        });
        root.querySelectorAll('[data-status-user]').forEach(function (el) {
            var c = chatById(chat.active);
            el.textContent = personPresence(Number(el.getAttribute('data-status-user'))).text + (c && c.peer && c.peer.number ? ' · ' + c.peer.number : '');
            el.title = el.textContent;
        });
    }

    function loadMessages(id, older) {
        var page = chat.pages[id];
        if (page && !older) {
            renderMessages(false, true);
            markActiveRead();
            return;
        }
        var before = older && page && page.list.length ? page.list[0].id : 0;
        api('chat/messages?id=' + id + (before ? '&before=' + before : '')).then(function (data) {
            var current = chat.pages[id];
            if (older && current) {
                current.list = data.messages.concat(current.list);
                current.hasMore = data.has_more;
            } else {
                chat.pages[id] = { list: data.messages, hasMore: data.has_more };
            }
            var known = chatById(id);
            if (!known) {
                upsertConversation(data.conversation);
                renderChatList();
            }
            if (chat.active === id) {
                renderChatHeader();
                renderMessages(false, !older);
                markActiveRead();
            }
        }).catch(function (e) {
            failed(e);
            if (chat.active === id) {
                chat.active = null;
                window.location.hash = 'chat';
            }
        });
    }

    function sameDay(a, b) {
        return a.toDateString() === b.toDateString();
    }

    function chatTime(iso) {
        var date = new Date(iso);
        var now = new Date();
        if (sameDay(date, now)) {
            return date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
        }
        var yesterday = new Date(now.getTime() - 86400000);
        if (sameDay(date, yesterday)) {
            return t('Gestern');
        }
        return date.toLocaleDateString(locale, { day: '2-digit', month: '2-digit' });
    }

    function dayLabel(date) {
        var now = new Date();
        if (sameDay(date, now)) {
            return t('Heute');
        }
        if (sameDay(date, new Date(now.getTime() - 86400000))) {
            return t('Gestern');
        }
        return date.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }

    // Text mit anklickbaren Links (nur http/https), alles andere bleibt Text
    function linkify(text) {
        var parts = [];
        var re = /\bhttps?:\/\/[^\s<>"]+[^\s<>".,;:!?)\]]/gi;
        var last = 0;
        var match;
        while ((match = re.exec(text)) !== null) {
            if (match.index > last) {
                parts.push(text.slice(last, match.index));
            }
            parts.push(h('a', { href: match[0], target: '_blank', rel: 'noopener noreferrer', text: match[0] }));
            last = match.index + match[0].length;
        }
        if (last < text.length) {
            parts.push(text.slice(last));
        }
        return parts;
    }

    function renderMessages(keepPosition, toBottom) {
        if (state.view !== 'chat' || !chatEls || !chat.active) {
            return;
        }
        var page = chat.pages[chat.active];
        var c = chatById(chat.active);
        if (!page || !c) {
            return;
        }
        var log = chatEls.log;
        var nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 80;
        var oldHeight = log.scrollHeight;
        var oldTop = log.scrollTop;
        log.textContent = '';
        if (page.hasMore) {
            log.appendChild(h('div', { class: 'wc-chat__more' }, h('button', {
                type: 'button',
                class: 'wc-button',
                text: t('Ältere Nachrichten laden'),
                onclick: function () {
                    loadMessages(c.id, true);
                }
            })));
        } else if (page.list.length === 0) {
            log.appendChild(empty(t('Noch keine Nachrichten.')));
        }
        // Lesebestätigung für die eigene letzte Nachricht
        var mine = page.list.filter(function (m) {
            return m.kind === 'text' && m.user_id === myId();
        });
        var lastMine = mine.length ? mine[mine.length - 1].id : 0;
        var readers = (c.read_by || []).filter(function (r) {
            return r.read_id >= lastMine;
        }).length;

        var previous = null;
        page.list.forEach(function (m) {
            var date = new Date(m.time);
            if (!previous || !sameDay(new Date(previous.time), date)) {
                log.appendChild(h('div', { class: 'wc-chat__day' }, h('span', { text: dayLabel(date) })));
                previous = null;
            }
            if (m.kind === 'system') {
                log.appendChild(h('div', { class: 'wc-chat__system', text: m.text }));
                previous = m;
                return;
            }
            var own = m.user_id === myId();
            // Folgenachrichten derselben Person innerhalb von fünf Minuten zusammenfassen
            var follow = previous && previous.kind === 'text' && previous.user_id === m.user_id
                && date - new Date(previous.time) < 300000;
            var bubble = h('div', { class: 'wc-msg' + (own ? ' wc-msg--own' : '') + (follow ? ' wc-msg--follow' : '') },
                !own && c.type === 'group' && !follow ? h('span', { class: 'wc-msg__sender', text: m.sender }) : null,
                h('div', { class: 'wc-msg__text' }, linkify(m.text)),
                h('span', { class: 'wc-msg__meta' },
                    h('time', { datetime: m.time, title: date.toLocaleString(locale), text: date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' }) }),
                    own && m.id === lastMine ? h('span', {
                        class: 'wc-msg__receipt' + (readers ? ' wc-msg__receipt--read' : ''),
                        text: readers === 0 ? '✓' : '✓✓',
                        title: readers === 0 ? t('Zugestellt')
                            : (c.type === 'group' ? t('Gelesen von {count} von {total}', { count: readers, total: c.read_by.length }) : t('Gelesen'))
                    }) : null));
            log.appendChild(bubble);
            previous = m;
        });
        if (toBottom || (keepPosition && nearBottom)) {
            log.scrollTop = log.scrollHeight;
        } else if (keepPosition) {
            log.scrollTop = oldTop;
        } else {
            // Ältere Seite oben eingefügt: Blick auf dieselbe Nachricht halten
            log.scrollTop = log.scrollHeight - oldHeight + oldTop;
        }
        if (keepPosition) {
            markActiveRead();
        }
    }

    // Personen auswählen: eine (neuer Einzelchat) oder mehrere (Gruppe, hinzufügen)
    function peopleDialog(title, exclude, multiple, onsubmit, extra) {
        var chosen = {};
        var filter = h('input', { type: 'search', placeholder: t('Name oder Nebenstelle …'), 'aria-label': t('Personen suchen'), autocomplete: 'off' });
        var list = h('ul', { class: 'wc-picker' });
        function render() {
            list.textContent = '';
            var q = filter.value.trim().toLowerCase();
            var people = chat.people.filter(function (p) {
                return exclude.indexOf(p.id) === -1 && (!q || p.name.toLowerCase().indexOf(q) !== -1 || p.number.indexOf(q) === 0
                    || (p.department || '').toLowerCase().indexOf(q) !== -1);
            });
            if (people.length === 0) {
                list.appendChild(h('li', { class: 'wc-picker__empty', text: t('Niemand gefunden.') }));
            }
            people.forEach(function (p) {
                var presence = personPresence(p.id);
                var body = [
                    h('span', { class: 'wc-chat__avatar' }, avatar(p.name, p.avatar_url, 'wc-avatar--small'),
                        h('span', { class: 'wc-presence wc-chat__presence wc-presence--' + presence.cls, title: presence.text })),
                    h('span', { class: 'wc-picker__name' }, h('strong', { text: p.name }),
                        h('small', { text: [p.number, p.department].filter(Boolean).join(' · ') }))
                ];
                if (multiple) {
                    var box = h('input', { type: 'checkbox', value: String(p.id) });
                    box.checked = Boolean(chosen[p.id]);
                    box.addEventListener('change', function () {
                        chosen[p.id] = box.checked;
                    });
                    list.appendChild(h('li', null, h('label', { class: 'wc-picker__item' }, box, body)));
                } else {
                    list.appendChild(h('li', null, h('button', {
                        type: 'button',
                        class: 'wc-picker__item',
                        onclick: function () {
                            Promise.resolve(onsubmit([p.id])).then(function () {
                                dialogEl.close();
                            }).catch(failed);
                        }
                    }, body)));
                }
            });
        }
        filter.addEventListener('input', render);
        filter.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });
        render();
        if (!chat.ready) {
            loadChats().then(render).catch(failed);
        }
        dialog(title, h('div', { class: 'wc-form wc-form--picker' }, extra || null, filter, list), multiple ? t('Übernehmen') : null, function () {
            var ids = Object.keys(chosen).filter(function (id) {
                return chosen[id];
            }).map(Number);
            if (ids.length === 0) {
                return Promise.reject(new Error(t('Bitte mindestens eine weitere Person auswählen.')));
            }
            return onsubmit(ids);
        });
        if (!window.matchMedia('(pointer: coarse)').matches) {
            filter.focus();
        }
    }

    function groupDialog() {
        var title = h('input', { type: 'text', maxlength: '100', placeholder: t('z. B. Vertrieb oder Projekt Nord') });
        peopleDialog(t('Neue Gruppe'), [], true, function (ids) {
            return api('chat/group', { title: title.value, members: ids.join(',') }).then(function (data) {
                upsertConversation(data.conversation);
                openChat(data.conversation.id);
            });
        }, h('label', null, h('span', { text: t('Name der Gruppe') }), title));
    }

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
        if (!window.Tx9Meet) {
            failed(new Error(t('Der Videokonferenz-Server ist nicht erreichbar.')));
            return;
        }
        api('meetings/join', params).then(function (data) {
            meeting.title = data.title;
            document.body.classList.add('wc-in-meeting');
            window.location.hash = 'meet';
            show('meet');
            return window.Tx9Meet.open(meetStage(), data, { onClose: function () {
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
                h('h2', { text: t('Umleitungen für Nebenstelle {number}', { number: state.boot.extension.number }) }), form));            root.appendChild(followMeCard());
            root.appendChild(notificationsCard());
            root.appendChild(mobileCard());
        } else {
            // Ohne Nebenstelle keine Umleitungen und keine E-Mail-Benachrichtigungen; sagen, warum
            root.appendChild(h('div', { class: 'wc-card', 'data-notifications-card': '' },
                h('h2', { text: t('E-Mail-Benachrichtigungen') }),
                h('p', { class: 'wc-hint', text: t('Diesem Konto ist keine Nebenstelle zugeordnet.') })));
        }

        var device = h('select', { onchange: function () {
            setDevice(device.value);
        } }, h('option', { value: 'browser', text: t('Browser') }), h('option', { value: 'phone', text: t('Tischtelefon') }));
        device.value = state.device;
        var theme = h('select', { 'data-theme-select': '', onchange: function () {
            setTheme(theme.value);
        } }, h('option', { value: 'auto', text: t('wie das System') }), h('option', { value: 'light', text: t('Tag (hell)') }), h('option', { value: 'dark', text: t('Nacht (dunkel)') }));
        theme.value = currentTheme();
        var design = h('select', { 'data-design-select': '', onchange: function () {
            setDesign(design.value);
        } }, h('option', { value: 'classic', text: t('Klassisch') }), h('option', { value: 'modern', text: t('Modern') }));
        design.value = currentDesign();
        var ringer = h('input', { type: 'checkbox', onchange: function () {
            setRinger(ringer.checked);
        } });
        ringer.checked = state.ringer;
        var autoAnswerBox = h('input', { type: 'checkbox', onchange: function () {
            storage('autoanswer', autoAnswerBox.checked ? '1' : '0');
        } });
        autoAnswerBox.checked = storage('autoanswer') !== '0';
        var chatSoundBox = h('input', { type: 'checkbox', onchange: function () {
            storage('chat-sound', chatSoundBox.checked ? '1' : '0');
        } });
        chatSoundBox.checked = storage('chat-sound') !== '0';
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
                h('label', { class: 'wc-switch' }, autoAnswerBox, h('span', { text: t('Durchsagen und Gegensprechen automatisch annehmen') })),
                h('label', { class: 'wc-switch' }, chatSoundBox, h('span', { text: t('Ton bei neuen Chatnachrichten') })),
                h('label', null, h('span', { text: t('Darstellung') }), theme),
                h('label', null, h('span', { text: t('Design') }), design),
                notify)));
    };

    // Follow Me: nach den eigenen Geräten weitere Nummern klingeln lassen
    function followMeCard() {
        var fm = state.boot.extension.followme;
        var form = h('form', { class: 'wc-form' });
        var enabled = h('input', { type: 'checkbox' });
        enabled.checked = fm.enabled;
        var strategy = h('select', null,
            h('option', { value: 'sequential', text: t('nacheinander') }),
            h('option', { value: 'simultaneous', text: t('gleichzeitig') }));
        strategy.value = fm.strategy;
        var confirm = h('input', { type: 'checkbox' });
        confirm.checked = fm.confirm;
        form.appendChild(h('label', { class: 'wc-switch' }, enabled, h('span', { text: t('Follow Me aktiv') })));
        if (fm.paused) {
            form.appendChild(h('p', { class: 'wc-hint', text: t('Am Telefon mit {code} vorübergehend ausgeschaltet. Speichern schaltet es wieder ein.', { code: fm.toggle_code }) }));
        }
        form.appendChild(h('label', null, h('span', { text: t('Ziele klingeln') }), strategy,
            h('span', { class: 'wc-hint', text: t('Zuerst klingeln immer Ihre eigenen Geräte. Nacheinander: danach jedes Ziel der Reihe nach.') })));
        var rows = [];
        for (var i = 0; i < fm.max_entries; i++) {
            var entry = fm.entries[i] || { number: '', ring_seconds: '' };
            var number = h('input', { type: 'tel', placeholder: t('Nummer oder Nebenstelle'), 'aria-label': t('Ziel {nr}', { nr: i + 1 }) });
            number.value = entry.number;
            var seconds = h('input', { type: 'number', min: '5', max: '120', placeholder: '20', 'aria-label': t('Klingeldauer in Sekunden') });
            seconds.value = entry.ring_seconds;
            rows.push([number, seconds]);
            form.appendChild(h('div', { class: 'wc-followme__row' }, h('span', { text: (i + 1) + '.' }), number, seconds, h('span', { class: 'wc-hint', text: t('Sek.') })));
        }
        form.appendChild(h('label', { class: 'wc-switch' }, confirm, h('span', { text: t('Externe Ziele nehmen mit Taste 1 an') })));
        form.appendChild(h('p', { class: 'wc-hint', text: t('Mit {code} am Telefon aus- und wieder einschalten. „Sofort umleiten“ und „Nicht stören“ haben Vorrang.', { code: fm.toggle_code }) }));
        form.appendChild(h('div', { class: 'wc-form__actions' }, h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: t('Speichern') })));
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var data = { enabled: enabled.checked ? '1' : '0', strategy: strategy.value, confirm: confirm.checked ? '1' : '0' };
            rows.forEach(function (row, index) {
                data['numbers[' + index + ']'] = row[0].value;
                data['seconds[' + index + ']'] = row[1].value;
            });
            api('followme', data).then(function (result) {
                state.boot.extension.followme = result.followme;
                toast(result.warning || t('Follow Me gespeichert.'), Boolean(result.warning));
                show('settings');
            }).catch(failed);
        });
        return h('div', { class: 'wc-card' }, h('h2', { text: t('Follow Me') }), form);
    }

    // E-Mail-Benachrichtigungen: Sprachnachrichten als Anhang, verpasste Anrufe
    function notificationsCard() {
        var n = state.boot.extension.notifications || { reason: 'smtp' };
        var card = h('div', { class: 'wc-card', 'data-notifications-card': '' }, h('h2', { text: t('E-Mail-Benachrichtigungen') }));
        if (!n.voicemail_available && !n.missed_available) {
            var reason = n.reason === 'disabled'
                ? t('Der Administrator hat Sprachnachrichten und verpasste Anrufe per E-Mail unter Einstellungen > E-Mail abgeschaltet.')
                : n.mailbox === false && n.reason !== 'smtp'
                    ? t('Für diese Nebenstelle ist keine Mailbox eingerichtet.')
                    : t('Der E-Mail-Versand ist auf dieser Anlage noch nicht eingerichtet. Der Administrator richtet ihn im Admin-Webinterface unter Einstellungen > E-Mail ein (SMTP-Server und Absender).');
            card.appendChild(h('p', { class: 'wc-hint', 'data-notifications-reason': n.reason || '', text: reason }));
            return card;
        }
        if (!n.email) {
            card.appendChild(h('p', { class: 'wc-hint', text: t('Für Ihre Nebenstelle ist keine E-Mail-Adresse hinterlegt. Bitte wenden Sie sich an Ihren Administrator.') }));
            return card;
        }
        var form = h('form', { class: 'wc-form' });
        form.appendChild(h('p', { class: 'wc-hint', text: t('Die E-Mails gehen an {email}.', { email: n.email }) }));
        var voicemail = h('input', { type: 'checkbox', name: 'voicemail_email' });
        var remove = h('input', { type: 'checkbox', name: 'voicemail_email_delete' });
        var missed = h('input', { type: 'checkbox', name: 'missed_call_email' });
        voicemail.checked = n.voicemail_email;
        remove.checked = n.voicemail_email_delete;
        missed.checked = n.missed_call_email;
        if (n.voicemail_available) {
            var syncRemove = function () {
                remove.disabled = !voicemail.checked;
                if (!voicemail.checked) {
                    remove.checked = false;
                }
            };
            voicemail.addEventListener('change', syncRemove);
            syncRemove();
            form.appendChild(h('label', { class: 'wc-switch' }, voicemail, h('span', { text: t('Sprachnachrichten per E-Mail zusenden') })));
            form.appendChild(h('p', { class: 'wc-hint', text: t('Jede neue Sprachnachricht kommt als Audiodatei (WAV) im Anhang.') }));
            form.appendChild(h('label', { class: 'wc-switch' }, remove, h('span', { text: t('Nach dem Versand aus der Mailbox löschen') })));
            form.appendChild(h('p', { class: 'wc-hint', text: t('Die Nachricht ist dann nur noch in der E-Mail, nicht mehr am Telefon oder im Webclient.') }));
        }
        if (!n.voicemail_available && !n.mailbox) {
            form.appendChild(h('p', { class: 'wc-hint', text: t('Für diese Nebenstelle ist keine Mailbox eingerichtet.') }));
        }
        if (n.missed_available) {
            form.appendChild(h('label', { class: 'wc-switch' }, missed, h('span', { text: t('Verpasste Anrufe per E-Mail melden') })));
        }
        form.appendChild(h('div', { class: 'wc-form__actions' }, h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: t('Speichern') })));
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            api('notifications', {
                voicemail_email: voicemail.checked ? '1' : '0',
                voicemail_email_delete: remove.checked ? '1' : '0',
                missed_call_email: missed.checked ? '1' : '0'
            }).then(function (result) {
                state.boot.extension.notifications = result.notifications;
                toast(result.warning || t('E-Mail-Benachrichtigungen gespeichert.'), Boolean(result.warning));
            }).catch(failed);
        });
        card.appendChild(form);
        return card;
    }

    // Smartphone per QR-Code verbinden (Softphone-App, z. B. Linphone)
    function mobileCard() {
        var list = h('ul', { class: 'wc-list', hidden: true });
        var none = h('p', { class: 'wc-hint', text: t('Noch kein Smartphone verbunden.') });
        var card = h('div', { class: 'wc-card', 'data-mobile-card': '' },
            h('h2', { text: t('Smartphone verbinden') }),
            h('p', { class: 'wc-hint', text: t('Mit einer Softphone-App wie Linphone telefonieren Sie auch unterwegs über Ihre Nebenstelle. Jedes Smartphone bekommt einen eigenen Zugang.') }),
            none,
            list,
            h('div', { class: 'wc-form__actions' },
                h('button', { type: 'button', class: 'wc-button wc-button--primary', 'data-mobile-add': '', onclick: function () {
                    startMobilePairing(load);
                } }, icon('mobile'), t('Smartphone hinzufügen'))));

        function render(devices) {
            var active = devices.filter(function (d) {
                return d.status === 'active';
            });
            list.textContent = '';
            list.hidden = active.length === 0;
            none.hidden = active.length > 0;
            active.forEach(function (device) {
                list.appendChild(h('li', null,
                    icon('mobile'),
                    h('div', { class: 'wc-list__main' },
                        h('span', { class: 'wc-list__title', text: device.label }),
                        h('span', { class: 'wc-list__sub', text: t('verbunden am {date}', { date: formatTime(utcDate(device.enrolled_at)) }) + (device.user_agent ? ' · ' + device.user_agent.split(' ')[0] : '') })),
                    h('div', { class: 'wc-list__actions' },
                        iconButton('trash', t('Entfernen'), function () {
                            dialog(t('Smartphone entfernen?'), h('p', { text: t('„{label}“ kann danach nicht mehr über Ihre Nebenstelle telefonieren.', { label: device.label }) }), t('Entfernen'), function () {
                                return api('mobile/delete', { id: device.id }).then(function (result) {
                                    render(result.devices);
                                    toast(result.warning || t('Smartphone entfernt.'), Boolean(result.warning));
                                });
                            });
                        }))));
            });
        }

        function load() {
            api('mobile').then(function (result) {
                render(result.devices || []);
            }).catch(failed);
        }
        load();
        return card;
    }

    function utcDate(value) {
        return value ? new Date(value.replace(' ', 'T') + 'Z').toISOString() : '';
    }

    function startMobilePairing(onDone) {
        var label = h('input', { type: 'text', maxlength: '64', placeholder: t('z. B. iPhone oder Diensthandy'), 'data-mobile-label': '' });
        var created = null;
        dialog(t('Smartphone verbinden'), h('div', { class: 'wc-form' },
            h('label', null, h('span', { text: t('Name des Smartphones') }), label)), t('QR-Code anzeigen'), function () {
            return api('mobile/create', { label: label.value }).then(function (result) {
                created = result;
                // Erst nach dem Schließen dieses Dialogs (close kommt asynchron) den QR-Code öffnen
                dialogEl.addEventListener('close', function next() {
                    dialogEl.removeEventListener('close', next);
                    showMobileQr(created, onDone);
                });
            });
        });
        setTimeout(function () {
            label.focus();
        }, 50);
    }

    function showMobileQr(created, onDone) {
        var qr = h('div', { class: 'wc-qr', 'data-mobile-qr': '' });
        qr.innerHTML = created.qr_svg; // vom Server erzeugtes SVG
        var timer = h('p', { class: 'wc-hint wc-qr__timer' });
        var status = h('p', { class: 'wc-qr__status', 'data-mobile-status': '' }, t('Warte auf das Smartphone …'));
        var link = h('input', { type: 'text', readonly: true, value: created.url, class: 'wc-qr__url', onfocus: function () {
            link.select();
        } });
        var steps = h('ol', { class: 'wc-qr__steps' },
            h('li', { text: t('Linphone aus dem App Store oder Google Play installieren.') }),
            h('li', { text: t('In Linphone „QR-Code scannen“ wählen (Einrichtung bzw. Fernkonfiguration) und diesen Code scannen.') }),
            h('li', { text: t('Android: Linphone Benachrichtigungen erlauben und unter App-Info > Akku „Nicht eingeschränkt“ wählen, sonst klingelt es nur bei offener App.') }),
            h('li', { text: t('Fertig: Das Smartphone klingelt ab jetzt mit, wenn Ihre Nebenstelle angerufen wird.') }));
        var body = h('div', { class: 'wc-qr__body' }, qr, h('div', null, steps, status, timer,
            h('details', null, h('summary', { text: t('Adresse statt QR-Code') }),
                h('p', { class: 'wc-hint', text: t('Für Apps ohne QR-Scanner: diese Adresse als Fernkonfiguration (Provisioning-URL) eintragen.') }), link)));
        var deadline = Date.now() + created.expires_in * 1000;
        var done = false;
        var poll = null;
        function stop() {
            clearInterval(poll);
            dialogEl.removeEventListener('close', stop);
        }
        function tick() {
            var left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
            if (left === 0) {
                stop();
                qr.classList.add('wc-qr--expired');
                status.textContent = t('Der QR-Code ist abgelaufen. Bitte einen neuen erzeugen.');
                timer.textContent = '';
                return;
            }
            timer.textContent = t('Gilt noch {time} und nur für ein Smartphone.', { time: Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') });
        }
        var polls = 0;
        poll = setInterval(function () {
            tick();
            if (++polls % 3 !== 0 || done) {
                return;
            }
            api('mobile').then(function (result) {
                var device = (result.devices || []).filter(function (d) {
                    return d.id === created.device.id;
                })[0];
                if (device && device.status === 'active' && !done) {
                    done = true;
                    stop();
                    qr.classList.add('wc-qr--done');
                    status.textContent = t('„{label}“ ist verbunden.', { label: device.label });
                    status.classList.add('wc-qr__status--ok');
                    timer.textContent = '';
                    onDone();
                }
            }).catch(function () {});
        }, 1000);
        tick();
        dialog(t('QR-Code mit dem Smartphone scannen'), body, null, function () {});
        var closeButton = dialogForm.querySelector('.wc-form__actions button');
        if (closeButton) {
            closeButton.textContent = t('Schließen');
        }
        dialogEl.addEventListener('close', stop);
        dialogEl.addEventListener('close', function reload() {
            dialogEl.removeEventListener('close', reload);
            onDone();
        });
    }

    // Nachtmodus je Browser im Cookie tx9_theme (gilt auch im Admin-Webinterface
    // und auf der Anmeldeseite). Früher stand die Wahl nur im localStorage.
    function readThemeCookie() {
        var m = /(?:^|;\s*)tx9_theme=(light|dark|auto)(?:;|$)/.exec(document.cookie)
            || /(?:^|;\s*)cenx_theme=(light|dark|auto)(?:;|$)/.exec(document.cookie);
        return m ? m[1] : null;
    }
    function currentTheme() {
        var theme = readThemeCookie() || storage('theme') || 'auto';
        return theme === 'light' || theme === 'dark' ? theme : 'auto';
    }
    function applyTheme() {
        var theme = currentTheme();
        var root = document.documentElement;
        root.setAttribute('data-theme', theme);
        var dark = theme === 'dark' || (theme === 'auto' && window.matchMedia
            && window.matchMedia('(prefers-color-scheme: dark)').matches);
        var label = $('[data-theme-label]');
        if (label) {
            label.textContent = dark ? t('Nachtmodus ausschalten') : t('Nachtmodus einschalten');
        }
        document.querySelectorAll('[data-theme-select]').forEach(function (select) {
            select.value = theme;
        });
        // Statusleiste am Smartphone in der Farbe der Kopfleiste
        var meta = document.querySelector('meta[name="theme-color"]');
        var chrome = window.getComputedStyle(root).getPropertyValue('--wc-chrome').trim();
        if (meta && chrome) {
            meta.setAttribute('content', chrome);
        }
        return dark;
    }
    function setTheme(theme) {
        theme = theme === 'light' || theme === 'dark' ? theme : 'auto';
        document.cookie = 'tx9_theme=' + theme + '; Path=/; Max-Age=31536000; SameSite=Lax'
            + (window.location.protocol === 'https:' ? '; Secure' : '');
        storage('theme', theme);
        applyTheme();
    }
    if (!readThemeCookie() && storage('theme')) {
        setTheme(storage('theme'));
    }
    if (window.matchMedia) {
        var darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
        if (darkQuery.addEventListener) {
            darkQuery.addEventListener('change', applyTheme);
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
            h('button', { type: 'button', class: 'wc-button', text: submitLabel ? t('Abbrechen') : t('Schließen'), onclick: function () {
                dialogEl.close();
            } }),
            submitLabel ? h('button', { type: 'submit', class: 'wc-button wc-button--primary', text: submitLabel }) : null));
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
    // Design (klassisch/modern) am Konto speichern und sofort umschalten, ohne
    // Neuladen: Ein laufendes Gespräch bleibt bestehen.
    function currentDesign() {
        return document.documentElement.getAttribute('data-design') === 'modern' ? 'modern' : 'classic';
    }
    function applyDesign(design) {
        if (design === 'modern') {
            document.documentElement.setAttribute('data-design', 'modern');
        } else {
            document.documentElement.removeAttribute('data-design');
        }
        var toggle = $('[data-design-toggle]');
        if (toggle) {
            $('[data-design-label]').textContent = design === 'modern'
                ? toggle.getAttribute('data-label-classic')
                : toggle.getAttribute('data-label-modern');
        }
        applyTheme();
        document.querySelectorAll('[data-design-select]').forEach(function (select) {
            select.value = design;
        });
    }
    function setDesign(design) {
        var previous = currentDesign();
        applyDesign(design);
        return api('design', { design: design }).catch(function (error) {
            applyDesign(previous);
            failed(error);
        });
    }
    // Umschalter lassen sich unter Einstellungen > Logo und Kopfleiste ausblenden
    var designToggle = $('[data-design-toggle]');
    if (designToggle) designToggle.addEventListener('click', function () {
        setDesign(currentDesign() === 'modern' ? 'classic' : 'modern');
        setMenu(false);
    });
    var themeToggle = $('[data-theme-toggle]');
    if (themeToggle) themeToggle.addEventListener('click', function () {
        var dark = document.documentElement.getAttribute('data-theme') === 'dark'
            || (document.documentElement.getAttribute('data-theme') !== 'light' && window.matchMedia
                && window.matchMedia('(prefers-color-scheme: dark)').matches);
        setTheme(dark ? 'light' : 'dark');
        setMenu(false);
    });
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
            state.parked = data.parked || [];
            renderParked(data.parked);
            renderEmergency(data.emergency);
            renderMe();
            renderBadges();
            renderTeam();
            renderReception();
            updateChatPresence();
        }).catch(function () {}).then(function () {
            teamTimer = setTimeout(refreshTeam, document.hidden ? 20000 : 2500);
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshTeam();
            markActiveRead();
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
            if (data.type === 'tx9-notification') {
                if (data.chat) {
                    openChat(Number(data.chat));
                    return;
                }
                phone.notificationAction(data.action, data.call);
            }
        });
    }

    function renderBadges() {
        [['calls', state.counters.missed], ['voicemail', state.counters.voicemail], ['chat', state.counters.chat || 0], ['fax', state.counters.fax || 0]].forEach(function (b) {
            var el = $('[data-badge="' + b[0] + '"]');
            el.hidden = !b[1];
            el.textContent = b[1] > 99 ? '99+' : String(b[1]);
        });
        var total = state.counters.missed + state.counters.voicemail + (state.counters.chat || 0) + (state.counters.fax || 0) + phone.ringingCount();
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
        if (state.view === 'reception') {
            renderReception();
        }
        if (state.view === 'chat') {
            renderChatList();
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
            var tag = options.tag || 'tx9-call';
            swRegistration.showNotification(title, {
                body: body,
                tag: tag,
                renotify: true,
                requireInteraction: options.requireInteraction !== false,
                icon: '/assets/img/app-icon-192.png',
                vibrate: options.vibrate || [400, 200, 400],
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
            var n = new Notification(title, { body: body, tag: options.tag || 'tx9-call', requireInteraction: options.requireInteraction !== false, icon: '/branding/logo' });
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
                userAgentString: 'TX9 Webclient',
                logLevel: 'error',
                sessionDescriptionHandlerFactory: window.SIP.Web.defaultSessionDescriptionHandlerFactory(mediaStreamFactory),
                sessionDescriptionHandlerFactoryOptions: {
                    peerConnectionConfiguration: { iceServers: sip.ice_servers },
                    // Asterisk kennt kein Trickle-ICE: Alle Kandidaten müssen im SDP
                    // stehen. Smartphones im Mobilfunk brauchen für die Antwort des
                    // STUN-Servers oft länger als 1 s, ohne sie fehlt die öffentliche
                    // Adresse und man hört nichts. Fertig ist meist viel früher.
                    iceGatheringTimeout: sip.ice_servers && sip.ice_servers.length ? 3000 : 1000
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

        // Durchsage oder Gegensprechen: Die Anlage setzt X-TX9-Autoanswer (page|intercom)
        // zusätzlich zu Call-Info answer-after=0 für Tischtelefone.
        function autoAnswerKind(invitation) {
            var request = invitation.request;
            if (!request || typeof request.getHeader !== 'function') {
                return '';
            }
            var kind = request.getHeader('X-TX9-Autoanswer') || '';
            if (kind === 'page' || kind === 'intercom') {
                return kind;
            }
            return /answer-after=0/.test(request.getHeader('Call-Info') || '') ? 'intercom' : '';
        }

        function incoming(invitation) {
            var identity = invitation.remoteIdentity;
            var number = identity.uri.user || '';
            var name = identity.displayName && identity.displayName !== number ? identity.displayName : lookupName(number);
            var c = track(invitation, 'in', number, name);
            var kind = autoAnswerKind(invitation);
            var busy = calls.some(function (other) {
                return other !== c && other.established && !other.held;
            });
            if (kind && !busy && storage('autoanswer') !== '0') {
                // Kein Klingeln: sofort annehmen, bei Durchsagen mit stummem Mikrofon
                c.autoAnswer = kind;
                open();
                toast(kind === 'page'
                    ? t('Durchsage von {name}', { name: name || number })
                    : t('Gegensprechen mit {name}', { name: name || number }));
                answer(c);
                return;
            }
            open();
            ringtone.start();
            c.notification = notify(t('Anruf von {name}', { name: name || number }), name ? number : '', function () {
                open();
            }, {
                tag: 'tx9-call-' + c.id,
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
                    if (c.autoAnswer === 'page') {
                        // Zuhören; „Ton an“ schaltet das Mikrofon frei (Durchsage mit Gegensprechen)
                        c.muted = true;
                        setLocalEnabled(c, false);
                    }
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

        // Parken: blind an den Funktionscode weiterverbinden; die Position zeigt die Leiste
        function park(c) {
            c.session.refer(target(state.boot.extension.park_code), {
                requestDelegate: {
                    onAccept: function () {
                        toast(t('Geparkt. Abholen über die Parkposition oben.'));
                        setTimeout(refreshTeam, 1200);
                    },
                    onReject: function () {
                        toast(t('Parken nicht möglich.'), true);
                    }
                }
            }).catch(failed);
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
                        if (state.boot && state.boot.extension && state.boot.extension.can_park) {
                            buttons.appendChild(button(t('Parken'), 'parking', function () {
                                park(c);
                            }));
                        }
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

        // Empfang: gehaltenen Anrufer an das Rückfrage-Gespräch übergeben
        function heldForConnect() {
            var established = calls.filter(function (c) {
                return c.established;
            });
            if (established.length < 2 || mixer) {
                return null;
            }
            return established.filter(function (c) {
                return c.held;
            })[0] || null;
        }

        return {
            start: start,
            call: call,
            canConnect: function () {
                return heldForConnect() !== null;
            },
            connect: function () {
                var held = heldForConnect();
                if (held) {
                    attendedTransfer(held);
                }
            },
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
    // Adressen wie #team oder #chat/12 (ein Chat direkt geöffnet)
    function route() {
        var parts = window.location.hash.slice(1).split('/');
        chat.active = parts[0] === 'chat' && /^[0-9]+$/.test(parts[1] || '') ? Number(parts[1]) : null;
        show(parts[0] || startView);
    }
    window.addEventListener('hashchange', route);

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
        route();
        refreshTeam();
        loadChats().catch(function () {}).then(pollChat);
    }).catch(function (e) {
        var banner = $('[data-banner]');
        banner.textContent = e.message;
        banner.className = 'wc-banner wc-banner--error';
        banner.hidden = false;
    });
})();
