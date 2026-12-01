/*
 * CENX Admin-Webinterface
 * - Navigation ein-/ausklappen (F-UI-11)
 * - Dashboard ohne Neuladen aktualisieren (F-UI-08, NF-PER-04)
 * - Sprachauswahl und Übersetzungen (F-ADM-08)
 * - Formulare der Verwaltung (Ziele), Drucken von Berichten
 * Kein Framework, keine Inline-Skripte (Content-Security-Policy).
 */
(function () {
    'use strict';

    // --- Übersetzungen ----------------------------------------------------
    // Das Layout legt die Texte der aktuellen Sprache als JSON in #cenx-i18n ab
    // (deutsch => übersetzt, wie lang/<code>.php). window.cenxT('Text', {name: 'x'}).
    var messages = {};
    var catalog = document.getElementById('cenx-i18n');
    if (catalog) {
        try {
            messages = JSON.parse(catalog.textContent) || {};
        } catch (e) {
            messages = {};
        }
    }
    var t = function (text, params) {
        var result = Object.prototype.hasOwnProperty.call(messages, text) ? messages[text] : text;
        Object.keys(params || {}).forEach(function (key) {
            result = result.split('{' + key + '}').join(String(params[key]));
        });
        return result;
    };
    window.cenxT = t;
    window.cenxLocale = document.documentElement.lang || 'de';

    document.querySelectorAll('form[data-lang-switch] select').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.submit();
        });
    });

    var POLL_MS = 5000;
    var HISTORY = 60;
    var CIRCUMFERENCE = 263.9;
    var SEVERITY_LABELS = { info: t('Information'), warning: t('Warnung'), error: t('Fehler') };

    // --- Navigation -------------------------------------------------------
    var toggle = document.querySelector('[data-nav-toggle]');
    if (toggle) {
        var saved = window.localStorage.getItem('cenx-nav-collapsed');
        var collapsed = saved === null ? window.matchMedia('(max-width: 760px)').matches : saved === '1';
        var apply = function () {
            document.body.classList.toggle('nav-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        };
        apply();
        toggle.addEventListener('click', function () {
            collapsed = !collapsed;
            window.localStorage.setItem('cenx-nav-collapsed', collapsed ? '1' : '0');
            apply();
        });
    }

    // --- Bestätigung vor destruktiven Formularen --------------------------
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // --- Ziele: Feld für die externe Rufnummer nur bei "Externe Nummer" ----
    document.querySelectorAll('[data-destination]').forEach(function (box) {
        var select = box.querySelector('[data-destination-type]');
        if (!select) {
            return;
        }
        var update = function () {
            box.setAttribute('data-external', select.value.indexOf('external') === 0 ? '1' : '0');
        };
        select.addEventListener('change', update);
        update();
    });

    // --- Drucken / PDF (Anrufliste, Berichte) ------------------------------
    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    // --- Dashboard --------------------------------------------------------
    var dashboard = document.querySelector('[data-dashboard]');
    if (!dashboard) {
        return;
    }

    var loadHistory = [];
    var filter = document.querySelector('[data-event-filter]');

    function formatBytes(bytes) {
        if (bytes === null || bytes === undefined) {
            return '–';
        }
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = 0;
        while (bytes >= 1024 && i < units.length - 1) {
            bytes /= 1024;
            i++;
        }
        return bytes.toLocaleString(window.cenxLocale === 'de' ? 'de-AT' : window.cenxLocale, { maximumFractionDigits: i === 0 ? 0 : 1 }) + ' ' + units[i];
    }

    function level(percent) {
        if (percent === null || percent === undefined) {
            return 'unknown';
        }
        return percent >= 90 ? 'error' : (percent >= 75 ? 'warning' : 'ok');
    }

    function setGauge(key, percent, detail) {
        var el = dashboard.querySelector('[data-gauge="' + key + '"]');
        if (!el) {
            return;
        }
        el.className = 'gauge gauge--' + level(percent);
        var filled = percent === null ? 0 : (CIRCUMFERENCE * percent / 100).toFixed(1);
        el.querySelector('.gauge__value').setAttribute('stroke-dasharray', filled + ' ' + CIRCUMFERENCE);
        el.querySelector('[data-gauge-text]').textContent = percent === null ? '–' : Math.round(percent) + ' %';
        el.querySelector('[data-gauge-detail]').textContent = detail;
    }

    function setStatus(key, value, state) {
        var el = dashboard.querySelector('[data-status="' + key + '"]');
        if (el) {
            el.textContent = value;
            el.className = 'pill pill--' + state;
        }
    }

    function setInfo(key, value) {
        var el = dashboard.querySelector('[data-info="' + key + '"]');
        if (el) {
            el.textContent = value === null || value === undefined || value === '' ? '–' : String(value);
        }
    }

    function drawLoad(percent) {
        if (percent === null || percent === undefined) {
            return;
        }
        loadHistory.push(Math.min(percent, 100));
        if (loadHistory.length > HISTORY) {
            loadHistory.shift();
        }
        var step = 300 / (HISTORY - 1);
        var offset = HISTORY - loadHistory.length;
        var points = loadHistory.map(function (value, i) {
            return ((offset + i) * step).toFixed(1) + ',' + (80 - value * 0.8).toFixed(1);
        });
        dashboard.querySelector('[data-load-line]').setAttribute('points', points.join(' '));
        dashboard.querySelector('[data-load-value]').textContent = percent + ' %';
    }

    function ratioState(a, b, connected) {
        if (!connected || b === 0) {
            return 'unknown';
        }
        return a === b ? 'ok' : 'error';
    }

    function renderEvents(events) {
        var body = document.querySelector('[data-event-rows]');
        if (!body) {
            return;
        }
        body.textContent = '';
        if (events.length === 0) {
            var empty = document.createElement('tr');
            empty.className = 'table__empty';
            var cell = document.createElement('td');
            cell.colSpan = 5;
            cell.textContent = t('Keine Ereignisse.');
            empty.appendChild(cell);
            body.appendChild(empty);
            return;
        }
        events.forEach(function (event) {
            var row = document.createElement('tr');
            row.className = 'severity--' + event.severity;
            var pill = document.createElement('span');
            pill.className = 'pill pill--' + event.severity;
            pill.textContent = SEVERITY_LABELS[event.severity] || event.severity;
            [event.created_at, pill, event.source, event.event_code, event.message].forEach(function (value) {
                var td = document.createElement('td');
                if (value instanceof Node) {
                    td.appendChild(value);
                } else {
                    td.textContent = value;
                }
                row.appendChild(td);
            });
            body.appendChild(row);
        });
    }

    function render(data) {
        var s = data.snapshot;
        drawLoad(s.system.load_percent);
        setGauge('disk', s.system.disk ? s.system.disk.used_percent : null,
            s.system.disk ? t('{size} frei', { size: formatBytes(s.system.disk.available) }) : '–');
        setGauge('memory', s.system.memory ? s.system.memory.used_percent : null,
            s.system.memory ? t('{size} frei', { size: formatBytes(s.system.memory.available) }) : '–');
        setGauge('cpu', s.system.cpu_percent, t('Auslastung'));

        var p = s.pbx;
        var on = p.engine_connected;
        var warning = document.querySelector('[data-engine-warning]');
        if (warning) {
            warning.hidden = on;
        }
        setStatus('trunks', p.trunks.active + '/' + p.trunks.total, ratioState(p.trunks.active, p.trunks.total, on));
        setStatus('extensions', p.extensions.registered + '/' + p.extensions.total,
            !on || p.extensions.total === 0 ? 'unknown' : 'ok');
        setStatus('calls', p.calls.active + '/' + p.calls.max,
            !on ? 'unknown' : (p.calls.max > 0 && p.calls.active >= p.calls.max ? 'error' : 'ok'));
        setStatus('blocked_ips', String(p.blocked_ips), 'ok');
        setStatus('event_log_entries', String(p.event_log_entries), 'ok');
        setStatus('call_log_entries', String(p.call_log_entries), 'ok');
        Object.keys(p.services).forEach(function (name) {
            setStatus('service_' + name, p.services[name] ? t('läuft') : t('gestoppt'), p.services[name] ? 'ok' : 'error');
        });

        Object.keys(s.info).forEach(function (key) {
            setInfo(key, s.info[key]);
        });
        if (!s.info.engine_version) {
            setInfo('engine_version', t('nicht verbunden'));
        }

        renderEvents(data.events);
    }

    function poll() {
        var url = '/api/dashboard';
        if (filter && filter.value) {
            url += '?severity=' + encodeURIComponent(filter.value);
        }
        fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                if (response.status === 401) {
                    window.location.href = '/login';
                    return null;
                }
                return response.ok ? response.json() : null;
            })
            .then(function (data) {
                if (data) {
                    render(data);
                }
            })
            .catch(function () { /* nächster Versuch beim nächsten Intervall */ });
    }

    if (filter) {
        filter.addEventListener('change', poll);
    }
    poll();
    window.setInterval(function () {
        if (!document.hidden) {
            poll();
        }
    }, POLL_MS);
}());
