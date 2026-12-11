/*
 * TX9 Admin-Webinterface
 * - Navigation ein-/ausklappen (F-UI-11)
 * - Dashboard ohne Neuladen aktualisieren (F-UI-08, NF-PER-04)
 * - Sprachauswahl und Übersetzungen (F-ADM-08)
 * - Formulare der Verwaltung (Ziele), Drucken von Berichten
 * Kein Framework, keine Inline-Skripte (Content-Security-Policy).
 */
(function () {
    'use strict';

    // --- Übersetzungen ----------------------------------------------------
    // Das Layout legt die Texte der aktuellen Sprache als JSON in #tx9-i18n ab
    // (deutsch => übersetzt, wie lang/<code>.php). window.tx9T('Text', {name: 'x'}).
    var messages = {};
    var catalog = document.getElementById('tx9-i18n');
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
    window.tx9T = t;
    window.tx9Locale = document.documentElement.lang || 'de';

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
        var saved = window.localStorage.getItem('tx9-nav-collapsed');
        if (saved === null) {
            saved = window.localStorage.getItem('cenx-nav-collapsed'); // vor der Umbenennung gemerkt
        }
        var collapsed = saved === null ? window.matchMedia('(max-width: 760px)').matches : saved === '1';
        var apply = function () {
            document.body.classList.toggle('nav-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        };
        apply();
        toggle.addEventListener('click', function () {
            collapsed = !collapsed;
            window.localStorage.setItem('tx9-nav-collapsed', collapsed ? '1' : '0');
            apply();
        });
    }

    // --- Schnellsuche oben im Menü -----------------------------------------
    // Fragt /api/search ab (Seiten, Reiter und Einträge wie Nebenstellen oder
    // Benutzer) und zeigt die Treffer statt der Menüpunkte. Pfeiltasten wählen,
    // Enter öffnet, Esc leert. Strg+K oder "/" springt ins Suchfeld.
    var searchInput = document.querySelector('[data-quicksearch-input]');
    var searchResults = document.querySelector('[data-quicksearch-results]');
    var searchMenu = document.querySelector('[data-quicksearch-menu]');
    if (searchInput && searchResults && searchMenu) {
        var searchTimer = null;
        var searchRequest = 0;
        var searchItems = [];
        var selected = -1;

        var icon = function (name) {
            var source = document.querySelector('svg[data-icon="' + name + '"]')
                || document.querySelector('svg[data-icon="search"]');
            return source ? source.cloneNode(true) : document.createElement('span');
        };

        var select = function (index) {
            if (searchItems.length === 0) {
                selected = -1;
                searchInput.removeAttribute('aria-activedescendant');
                return;
            }
            selected = (index + searchItems.length) % searchItems.length;
            searchItems.forEach(function (item, i) {
                item.classList.toggle('is-selected', i === selected);
                item.setAttribute('aria-selected', i === selected ? 'true' : 'false');
            });
            searchInput.setAttribute('aria-activedescendant', searchItems[selected].id);
            searchItems[selected].scrollIntoView({ block: 'nearest' });
        };

        var showMenu = function () {
            searchResults.hidden = true;
            searchResults.textContent = '';
            searchMenu.hidden = false;
            searchItems = [];
            selected = -1;
            searchInput.setAttribute('aria-expanded', 'false');
            searchInput.removeAttribute('aria-activedescendant');
        };

        var render = function (results) {
            searchResults.textContent = '';
            searchItems = [];
            var group = null;
            results.forEach(function (result, i) {
                if (result.group !== group) {
                    group = result.group;
                    var heading = document.createElement('div');
                    heading.className = 'quicksearch__group';
                    heading.setAttribute('role', 'presentation');
                    heading.textContent = group;
                    searchResults.appendChild(heading);
                }
                var link = document.createElement('a');
                link.className = 'quicksearch__item';
                link.id = 'quicksearch-item-' + i;
                link.href = result.url;
                link.setAttribute('role', 'option');
                link.setAttribute('tabindex', '-1');
                link.appendChild(icon(result.icon));
                var text = document.createElement('span');
                text.className = 'quicksearch__text';
                var label = document.createElement('span');
                label.className = 'quicksearch__label';
                label.textContent = result.label;
                text.appendChild(label);
                if (result.detail) {
                    var detail = document.createElement('span');
                    detail.className = 'quicksearch__detail';
                    detail.textContent = result.detail;
                    text.appendChild(detail);
                }
                link.appendChild(text);
                link.addEventListener('mousemove', function () {
                    if (selected !== i) {
                        select(i);
                    }
                });
                searchResults.appendChild(link);
                searchItems.push(link);
            });
            if (results.length === 0) {
                var empty = document.createElement('p');
                empty.className = 'quicksearch__empty';
                empty.textContent = t('Keine Treffer.');
                searchResults.appendChild(empty);
            }
            searchMenu.hidden = true;
            searchResults.hidden = false;
            searchInput.setAttribute('aria-expanded', 'true');
            select(0);
        };

        var run = function () {
            var query = searchInput.value.trim();
            if (query === '') {
                showMenu();
                return;
            }
            var id = ++searchRequest;
            fetch('/api/search?q=' + encodeURIComponent(query), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })
                .then(function (response) {
                    if (response.status === 401) {
                        window.location.href = '/login';
                        throw new Error('unauthenticated');
                    }
                    return response.json();
                })
                .then(function (data) {
                    // Nur die Antwort auf die letzte Eingabe zählt
                    if (id === searchRequest && searchInput.value.trim() !== '') {
                        render(data.results || []);
                    }
                })
                .catch(function () {
                    if (id === searchRequest) {
                        searchResults.textContent = '';
                        var error = document.createElement('p');
                        error.className = 'quicksearch__empty';
                        error.textContent = t('Die Suche ist gerade nicht möglich.');
                        searchResults.appendChild(error);
                        searchMenu.hidden = true;
                        searchResults.hidden = false;
                    }
                });
        };

        searchInput.addEventListener('input', function () {
            window.clearTimeout(searchTimer);
            if (searchInput.value.trim() === '') {
                searchRequest++;
                showMenu();
                return;
            }
            searchTimer = window.setTimeout(run, 150);
        });

        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                select(selected + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (selected >= 0 && searchItems[selected]) {
                    window.location.href = searchItems[selected].href;
                } else if (searchInput.value.trim() !== '') {
                    window.clearTimeout(searchTimer);
                    run();
                }
            } else if (event.key === 'Escape') {
                if (searchInput.value !== '') {
                    event.preventDefault();
                    searchInput.value = '';
                    searchRequest++;
                    showMenu();
                } else {
                    searchInput.blur();
                }
            }
        });

        var focusSearch = function () {
            if (document.body.classList.contains('nav-collapsed') && toggle) {
                toggle.click();
            }
            searchInput.focus();
            searchInput.select();
        };

        var opener = document.querySelector('[data-quicksearch-open]');
        if (opener) {
            opener.addEventListener('click', focusSearch);
        }

        document.addEventListener('keydown', function (event) {
            var target = event.target;
            var typing = target instanceof HTMLElement
                && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                focusSearch();
            } else if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                focusSearch();
            }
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

    // --- Sortierbare Tabellen: Klick auf <th data-sort-key> -------------
    // Zellen dürfen mit data-sort einen eigenen Sortierwert tragen.
    document.querySelectorAll('table[data-sortable]').forEach(function (table) {
        var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'));
        headers.forEach(function (th, index) {
            var type = th.getAttribute('data-sort-key');
            if (!type) {
                return;
            }
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'table__sort';
            button.title = t('Sortieren');
            while (th.firstChild) {
                button.appendChild(th.firstChild);
            }
            th.appendChild(button);
            button.addEventListener('click', function () {
                var ascending = th.getAttribute('aria-sort') !== 'ascending';
                headers.forEach(function (other) {
                    other.removeAttribute('aria-sort');
                });
                th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                var body = table.tBodies[0];
                var value = function (row) {
                    var cell = row.cells[index];
                    var raw = cell.hasAttribute('data-sort') ? cell.getAttribute('data-sort') : cell.textContent.trim();
                    return type === 'number' ? parseFloat(raw) || 0 : raw.toLowerCase();
                };
                Array.prototype.slice.call(body.rows).map(function (row, position) {
                    return {row: row, key: value(row), position: position};
                }).sort(function (a, b) {
                    var cmp = a.key < b.key ? -1 : (a.key > b.key ? 1 : 0);
                    return (ascending ? cmp : -cmp) || a.position - b.position;
                }).forEach(function (entry) {
                    body.appendChild(entry.row);
                });
            });
        });
    });

    // --- Sammelaktionen: markieren (auch nach Kategorie) und ausführen -----
    // Tabelle mit data-bulk-table="<form-id>", Kästchen name="ids[]" form="<form-id>",
    // Zeilen mit data-bulk-cat='{"Status": "gesperrt", ...}'.
    document.querySelectorAll('table[data-bulk-table]').forEach(function (table) {
        var form = document.getElementById(table.getAttribute('data-bulk-table'));
        if (!form) {
            return;
        }
        form.hidden = false;
        var boxes = function () {
            return Array.prototype.slice.call(table.querySelectorAll('tbody input[name="ids[]"]'));
        };
        var all = table.querySelector('[data-bulk-all]');
        var count = form.querySelector('[data-bulk-count]');
        var mark = form.querySelector('[data-bulk-mark]');
        var action = form.querySelector('[data-bulk-action]');
        var submit = form.querySelector('[data-bulk-submit]');
        var update = function () {
            var checked = boxes().filter(function (box) { return box.checked; }).length;
            count.textContent = t('{count} markiert', {count: checked});
            submit.disabled = checked === 0 || action.value === '';
            if (all) {
                all.checked = checked > 0 && checked === boxes().length;
                all.indeterminate = checked > 0 && checked < boxes().length;
            }
            boxes().forEach(function (box) {
                box.closest('tr').classList.toggle('is-selected', box.checked);
            });
        };

        // Kategorien aus den Zeilen sammeln: Gruppe -> Wert -> Anzahl
        var groups = {};
        boxes().forEach(function (box) {
            var raw = box.closest('tr').getAttribute('data-bulk-cat');
            var cats = {};
            try {
                cats = raw ? JSON.parse(raw) : {};
            } catch (e) {
                cats = {};
            }
            Object.keys(cats).forEach(function (group) {
                groups[group] = groups[group] || {};
                groups[group][cats[group]] = (groups[group][cats[group]] || 0) + 1;
            });
        });
        Object.keys(groups).forEach(function (group) {
            var values = Object.keys(groups[group]);
            if (values.length < 2 && boxes().length > 1 && group !== t('Status')) {
                return; // nur ein Wert: bringt nichts gegenüber „Alle“
            }
            var optgroup = document.createElement('optgroup');
            optgroup.label = group;
            values.sort().forEach(function (value) {
                var option = document.createElement('option');
                option.value = JSON.stringify([group, value]);
                option.textContent = value + ' (' + groups[group][value] + ')';
                optgroup.appendChild(option);
            });
            mark.appendChild(optgroup);
        });

        mark.addEventListener('change', function () {
            var value = mark.value;
            mark.value = '';
            if (value === '') {
                return;
            }
            boxes().forEach(function (box) {
                if (value === '*' || value === '-') {
                    box.checked = value === '*';
                    return;
                }
                var pair = JSON.parse(value);
                var cats = JSON.parse(box.closest('tr').getAttribute('data-bulk-cat') || '{}');
                if (cats[pair[0]] === pair[1]) {
                    box.checked = true; // zur Auswahl hinzufügen, so lassen sich Kategorien kombinieren
                }
            });
            update();
        });
        if (all) {
            all.addEventListener('change', function () {
                boxes().forEach(function (box) { box.checked = all.checked; });
                update();
            });
        }
        table.addEventListener('change', function (event) {
            if (event.target.name === 'ids[]') {
                update();
            }
        });
        action.addEventListener('change', update);
        form.addEventListener('submit', function (event) {
            var option = action.options[action.selectedIndex];
            var question = option ? option.getAttribute('data-confirm') : '';
            var checked = boxes().filter(function (box) { return box.checked; }).length;
            if (question && !window.confirm(question + ' (' + t('{count} markiert', {count: checked}) + ')')) {
                event.preventDefault();
            }
        });
        update();
    });

    // --- Lange Aktionen: Knopf sperren und Hinweis zeigen -----------------
    document.querySelectorAll('form[data-busy]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = form.getAttribute('data-busy');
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

    // --- SIP-Trunk: Vorlage eines Anbieters ins Formular übernehmen -------
    document.querySelectorAll('[data-trunk-template]').forEach(function (box) {
        var select = box.querySelector('[data-trunk-template-select]');
        var notes = box.querySelector('[data-trunk-template-notes]');
        var form = box.closest('form');
        var templates = {};
        try {
            templates = JSON.parse(box.getAttribute('data-templates') || '{}');
        } catch (e) {
            return;
        }
        var field = function (name) {
            return form.querySelector('[name="' + name + '"]');
        };
        var set = function (name, value) {
            var input = field(name);
            if (!input) {
                return;
            }
            if (input.type === 'checkbox') {
                input.checked = value === '1';
            } else {
                input.value = value;
            }
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        var syncFromUser = false;
        select.addEventListener('change', function () {
            var template = templates[select.value];
            if (!template) {
                notes.hidden = true;
                syncFromUser = false;
                return;
            }
            Object.keys(template.values).forEach(function (name) {
                set(name, template.values[name]);
            });
            var name = field('name');
            if (name && name.value === '') {
                name.value = template.name;
            }
            var username = field('username');
            var fromUser = field('from_user');
            if (username) {
                username.placeholder = template.username;
            }
            syncFromUser = template.from_user === 'username';
            if (fromUser) {
                fromUser.placeholder = syncFromUser ? '' : template.from_user;
                if (syncFromUser && username) {
                    fromUser.value = username.value;
                }
            }
            notes.textContent = template.notes;
            notes.hidden = template.notes === '';
        });
        var username = field('username');
        if (username) {
            username.addEventListener('input', function () {
                var fromUser = field('from_user');
                if (syncFromUser && fromUser) {
                    fromUser.value = username.value;
                }
            });
        }
    });

    // --- Listen filtern (z. B. Länder bei den Anrufbeschränkungen) ---------
    document.querySelectorAll('input[data-filter]').forEach(function (input) {
        var list = document.querySelector(input.getAttribute('data-filter'));
        if (!list) {
            return;
        }
        input.addEventListener('input', function () {
            var query = input.value.trim().toLowerCase();
            list.querySelectorAll('[data-filter-text]').forEach(function (item) {
                item.hidden = query !== '' && item.getAttribute('data-filter-text').indexOf(query) === -1;
            });
        });
    });

    // --- Nebenstellen ankreuzen (Mitglieder von Gruppen, Durchsagen) -------
    // Suche, Filter nach Abteilung/Gruppe, „Nur ausgewählte“, Alle/Keine
    // (wirken auf die gerade angezeigten Zeilen) und Zähler.
    document.querySelectorAll('[data-members]').forEach(function (box) {
        var items = Array.prototype.slice.call(box.querySelectorAll('[data-members-item]'));
        if (items.length === 0) {
            return;
        }
        var search = box.querySelector('[data-members-search]');
        var filter = box.querySelector('[data-members-filter]');
        var only = box.querySelector('[data-members-only]');
        var count = box.querySelector('[data-members-count]');
        var empty = box.querySelector('[data-members-empty]');
        var countText = box.getAttribute('data-count-text') || '{count} / {total}';
        var checkbox = function (item) {
            return item.querySelector('input[type="checkbox"]');
        };
        var update = function () {
            var query = search ? search.value.trim().toLowerCase() : '';
            var tag = filter ? filter.value : '';
            var visible = 0;
            var chosen = 0;
            items.forEach(function (item) {
                var on = checkbox(item).checked;
                item.classList.toggle('is-selected', on);
                if (on) {
                    chosen++;
                }
                var show = (query === '' || item.getAttribute('data-search').indexOf(query) !== -1)
                    && (tag === '' || ('|' + item.getAttribute('data-tags') + '|').indexOf('|' + tag + '|') !== -1)
                    && (!only || !only.checked || on);
                item.hidden = !show;
                if (show) {
                    visible++;
                }
            });
            if (empty) {
                empty.hidden = visible > 0;
            }
            if (count) {
                count.textContent = countText.split('{count}').join(String(chosen))
                    .split('{total}').join(String(items.length));
            }
        };
        var setVisible = function (on) {
            items.forEach(function (item) {
                if (!item.hidden) {
                    checkbox(item).checked = on;
                }
            });
            update();
        };
        box.addEventListener('change', function (event) {
            if (event.target.matches('input[type="checkbox"]') && !event.target.hasAttribute('data-members-only')) {
                // Abgewählte Zeilen bleiben bei „Nur ausgewählte“ sichtbar, bis man den Filter ändert.
                items.forEach(function (item) {
                    item.classList.toggle('is-selected', checkbox(item).checked);
                });
                var chosen = items.filter(function (item) {
                    return checkbox(item).checked;
                }).length;
                if (count) {
                    count.textContent = countText.split('{count}').join(String(chosen))
                        .split('{total}').join(String(items.length));
                }
                return;
            }
            update();
        });
        if (search) {
            search.addEventListener('input', update);
            // Enter in der Suche soll das Formular nicht abschicken.
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });
        }
        var all = box.querySelector('[data-members-all]');
        var none = box.querySelector('[data-members-none]');
        if (all) {
            all.addEventListener('click', function () {
                setVisible(true);
            });
        }
        if (none) {
            none.addEventListener('click', function () {
                setVisible(false);
            });
        }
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
        return bytes.toLocaleString(window.tx9Locale === 'de' ? 'de-AT' : window.tx9Locale, { maximumFractionDigits: i === 0 ? 0 : 1 }) + ' ' + units[i];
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
        renderWidgets(data.widgets || {});
    }

    // Kacheln Telefone und Knotenverbund kommen vom Server fertig gerendert
    // (dieselbe Vorlage wie beim ersten Aufruf, Inhalte dort escaped).
    var widgetHtml = {};
    function renderWidgets(widgets) {
        Object.keys(widgets).forEach(function (key) {
            var box = document.querySelector('[data-health-widget="' + key + '"]');
            if (box && typeof widgets[key] === 'string' && widgetHtml[key] !== widgets[key]) {
                box.innerHTML = widgets[key];
                widgetHtml[key] = widgets[key];
            }
        });
        if (tipTarget && !document.body.contains(tipTarget)) {
            hideTip();
        }
    }

    // Tooltip für Balken und Verlaufsstreifen (data-tip), auch per Antippen
    var tip = document.createElement('div');
    tip.className = 'charttip';
    tip.hidden = true;
    tip.setAttribute('role', 'tooltip');
    document.body.appendChild(tip);
    var tipTarget = null;

    function showTip(target) {
        var mark = target.querySelector('.healthchart__bar, .healthchart__zero') || target;
        var box = mark.getBoundingClientRect();
        if (box.width === 0) {
            box = target.getBoundingClientRect();
        }
        tipTarget = target;
        tip.textContent = target.getAttribute('data-tip');
        tip.hidden = false;
        var width = tip.offsetWidth;
        var left = Math.min(Math.max(8, box.left + box.width / 2 - width / 2), window.innerWidth - width - 8);
        var top = box.top - tip.offsetHeight - 8;
        tip.style.left = (left + window.scrollX) + 'px';
        tip.style.top = (Math.max(8, top) + window.scrollY) + 'px';
        target.classList.add('is-hover');
    }

    function hideTip() {
        if (tipTarget) {
            tipTarget.classList.remove('is-hover');
        }
        tipTarget = null;
        tip.hidden = true;
    }

    document.addEventListener('pointerover', function (event) {
        var target = event.target.closest ? event.target.closest('[data-tip]') : null;
        if (target && target !== tipTarget) {
            hideTip();
            showTip(target);
        } else if (!target && tipTarget) {
            hideTip();
        }
    });
    document.addEventListener('scroll', hideTip, { passive: true });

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

/*
 * Dashboard anpassen: Kacheln je Konto anordnen, ein- und ausblenden und in der
 * Breite einstellen. Verschieben per Ziehen am Griff (Maus, Stift, Finger über
 * Pointer Events), mit den Pfeiltasten am Griff oder mit den Knöpfen ‹ und ›.
 * Jede Änderung wird nach kurzer Pause unter /api/dashboard/layout gespeichert.
 */
(function () {
    'use strict';

    var dashboard = document.querySelector('[data-dashboard]');
    var editButton = document.querySelector('[data-dashboard-edit]');
    var editor = document.querySelector('[data-dashboard-editor]');
    if (!dashboard || !editButton || !editor) {
        return;
    }
    var t = window.tx9T || function (text) { return text; };
    var csrf = dashboard.getAttribute('data-csrf') || '';
    var statusLine = editor.querySelector('[data-dashboard-status]');
    var SIZES = ['third', 'half', 'two-thirds', 'full'];
    var editing = false;
    var saveTimer = null;

    function tiles() {
        return Array.prototype.filter.call(dashboard.children, function (el) {
            return el.hasAttribute('data-tile');
        });
    }

    function visibleTiles() {
        return tiles().filter(function (tile) { return !tile.hidden; });
    }

    function title(tile) {
        return tile.getAttribute('data-tile-title') || '';
    }

    function announce(text) {
        if (!statusLine) {
            return;
        }
        statusLine.textContent = '';
        window.setTimeout(function () { statusLine.textContent = text; }, 50);
    }

    function announcePosition(tile) {
        var list = visibleTiles();
        announce(t('{title}: Position {n} von {total}', {
            title: title(tile), n: list.indexOf(tile) + 1, total: list.length
        }));
    }

    function layout() {
        return tiles().map(function (tile) {
            return { id: tile.getAttribute('data-tile'), visible: !tile.hidden, size: tile.getAttribute('data-size') };
        });
    }

    function send(fields) {
        var body = new URLSearchParams();
        body.append('_csrf', csrf);
        Object.keys(fields).forEach(function (key) { body.append(key, fields[key]); });
        return fetch('/api/dashboard/layout', {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            return response.json();
        }).catch(function () {
            announce(t('Die Anordnung konnte nicht gespeichert werden.'));
            return null;
        });
    }

    function save() {
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(function () {
            send({ layout: JSON.stringify(layout()) });
        }, 400);
    }

    function setSize(tile, size) {
        if (SIZES.indexOf(size) < 0) {
            return;
        }
        SIZES.forEach(function (s) { tile.classList.remove('tile--' + s); });
        tile.classList.add('tile--' + size);
        tile.setAttribute('data-size', size);
        var select = tile.querySelector('[data-tile-size]');
        if (select) {
            select.value = size;
        }
    }

    function setVisible(tile, visible) {
        tile.hidden = !visible;
        var box = editor.querySelector('[data-tile-toggle="' + tile.getAttribute('data-tile') + '"]');
        if (box) {
            box.checked = visible;
        }
    }

    // Kachel unter den sichtbaren um delta Plätze verschieben (Home/End: ganz nach vorne/hinten)
    function move(tile, delta) {
        var list = visibleTiles();
        var from = list.indexOf(tile);
        var to = Math.max(0, Math.min(list.length - 1, from + delta));
        if (from < 0 || from === to) {
            return false;
        }
        var target = list[to];
        var focused = document.activeElement;
        dashboard.insertBefore(tile, delta < 0 ? target : target.nextSibling);
        if (focused && tile.contains(focused)) {
            focused.focus({ preventScroll: true });
            focused.scrollIntoView({ block: 'nearest' });
        }
        announcePosition(tile);
        save();
        return true;
    }

    // Reihenfolge, Sichtbarkeit und Breite aus einer Anordnung übernehmen
    function apply(items) {
        var byId = {};
        tiles().forEach(function (tile) { byId[tile.getAttribute('data-tile')] = tile; });
        items.forEach(function (item) {
            var tile = byId[item.id];
            if (tile) {
                dashboard.appendChild(tile);
                setVisible(tile, !!item.visible);
                setSize(tile, item.size);
            }
        });
        // Häkchen in der Reihenfolge der Kacheln
        var list = editor.querySelector('.dashboard-editor__tiles');
        items.forEach(function (item) {
            var box = editor.querySelector('[data-tile-toggle="' + item.id + '"]');
            if (box && list) {
                list.appendChild(box.closest('label'));
            }
        });
    }

    function setEditing(on) {
        editing = on;
        dashboard.classList.toggle('is-editing', on);
        editor.hidden = !on;
        editButton.setAttribute('aria-pressed', on ? 'true' : 'false');
        var label = editButton.querySelector('[data-dashboard-edit-label]');
        if (label) {
            label.textContent = editButton.getAttribute(on ? 'data-label-done' : 'data-label-edit');
        }
        tiles().forEach(function (tile) {
            var tools = tile.querySelector('[data-tile-tools]');
            if (tools) {
                tools.hidden = !on;
            }
        });
    }

    editButton.addEventListener('click', function () {
        setEditing(!editing);
        if (editing) {
            editor.scrollIntoView({ block: 'nearest' });
        }
    });
    editor.querySelector('[data-dashboard-done]').addEventListener('click', function () {
        setEditing(false);
        editButton.focus();
    });
    editor.querySelector('[data-dashboard-reset]').addEventListener('click', function () {
        window.clearTimeout(saveTimer);
        send({ reset: '1' }).then(function (data) {
            if (data && data.layout) {
                apply(data.layout);
                announce(t('Standard-Anordnung wiederhergestellt.'));
            }
        });
    });
    editor.addEventListener('change', function (event) {
        var box = event.target.closest('[data-tile-toggle]');
        if (!box) {
            return;
        }
        var tile = dashboard.querySelector('[data-tile="' + box.getAttribute('data-tile-toggle') + '"]');
        if (tile) {
            setVisible(tile, box.checked);
            announce(t(box.checked ? '{title} eingeblendet' : '{title} ausgeblendet', { title: title(tile) }));
            save();
        }
    });

    dashboard.addEventListener('click', function (event) {
        var button = event.target.closest('[data-tile-move], [data-tile-hide]');
        if (!button || !editing) {
            return;
        }
        var tile = button.closest('[data-tile]');
        if (button.hasAttribute('data-tile-move')) {
            move(tile, parseInt(button.getAttribute('data-tile-move'), 10));
            return;
        }
        setVisible(tile, false);
        announce(t('{title} ausgeblendet', { title: title(tile) }));
        save();
        // Fokus nicht verlieren: zum Häkchen der Kachel, dort lässt sie sich wieder einblenden
        var box = editor.querySelector('[data-tile-toggle="' + tile.getAttribute('data-tile') + '"]');
        if (box) {
            box.focus();
        }
    });
    dashboard.addEventListener('change', function (event) {
        var select = event.target.closest('[data-tile-size]');
        if (select) {
            setSize(select.closest('[data-tile]'), select.value);
            save();
        }
    });

    // Tastatur am Griff
    dashboard.addEventListener('keydown', function (event) {
        var grip = event.target.closest('[data-tile-grip]');
        if (!grip) {
            return;
        }
        var tile = grip.closest('[data-tile]');
        var keys = { ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1, Home: -1000, End: 1000 };
        if (Object.prototype.hasOwnProperty.call(keys, event.key)) {
            event.preventDefault();
            move(tile, keys[event.key]);
        }
    });

    // Ziehen am Griff: Die Kachel wandert beim Ziehen mit, die anderen rücken nach
    var drag = null;
    dashboard.addEventListener('pointerdown', function (event) {
        var grip = event.target.closest('[data-tile-grip]');
        if (!grip || !editing || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }
        event.preventDefault();
        var tile = grip.closest('[data-tile]');
        drag = { tile: tile, grip: grip, pointer: event.pointerId, start: layout().map(function (i) { return i.id; }).join() };
        grip.setPointerCapture(event.pointerId);
        tile.classList.add('is-dragging');
        dashboard.classList.add('is-dragging');
        grip.focus({ preventScroll: true });
    });
    dashboard.addEventListener('pointermove', function (event) {
        if (!drag || event.pointerId !== drag.pointer) {
            return;
        }
        // Am Rand des Fensters mitrollen (Smartphone)
        var edge = 60;
        if (event.clientY < edge) {
            window.scrollBy(0, -12);
        } else if (event.clientY > window.innerHeight - edge) {
            window.scrollBy(0, 12);
        }
        var el = document.elementFromPoint(event.clientX, event.clientY);
        var over = el && el.closest ? el.closest('[data-tile]') : null;
        if (!over || over === drag.tile || over.parentNode !== dashboard) {
            return;
        }
        var box = over.getBoundingClientRect();
        // Breite Kacheln (eigene Zeile): oben/unten entscheidet, sonst links/rechts
        var wide = box.width > dashboard.getBoundingClientRect().width * 0.6;
        var after = wide ? event.clientY > box.top + box.height / 2 : event.clientX > box.left + box.width / 2;
        var reference = after ? over.nextSibling : over;
        if (reference === drag.tile || drag.tile.nextSibling === reference) {
            return;
        }
        dashboard.insertBefore(drag.tile, reference);
    });
    function endDrag(event) {
        if (!drag || event.pointerId !== drag.pointer) {
            return;
        }
        var tile = drag.tile;
        var changed = layout().map(function (i) { return i.id; }).join() !== drag.start;
        if (drag.grip.hasPointerCapture && drag.grip.hasPointerCapture(event.pointerId)) {
            drag.grip.releasePointerCapture(event.pointerId);
        }
        tile.classList.remove('is-dragging');
        dashboard.classList.remove('is-dragging');
        drag = null;
        if (changed) {
            announcePosition(tile);
            save();
        }
    }
    dashboard.addEventListener('pointerup', endDrag);
    dashboard.addEventListener('pointercancel', endDrag);
}());

/*
 * Ansagen im Browser aufnehmen (Sprachmenü > Ansagen und Wartemusik).
 * Das Mikrofon wird als PCM mitgeschnitten, auf 8 kHz mono heruntergerechnet
 * und als WAV (16 bit) in das Dateifeld gelegt. So braucht der Server kein
 * sox und Asterisk spielt die Datei direkt ab.
 */
(function () {
    'use strict';

    var box = document.querySelector('[data-recorder]');
    var t = window.tx9T || function (text) { return text; };
    if (!box) {
        return;
    }
    var AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.DataTransfer) {
        return; // Browser kann nicht aufnehmen: nur Hochladen anbieten
    }
    box.hidden = false;
    var form = box.closest('form');
    var fileInput = form.querySelector('[data-recorder-file]');
    var source = form.querySelector('[data-recorder-source]');
    var start = box.querySelector('[data-recorder-start]');
    var stop = box.querySelector('[data-recorder-stop]');
    var status = box.querySelector('[data-recorder-status]');
    var preview = box.querySelector('[data-recorder-preview]');
    var TARGET_RATE = 8000;
    var MAX_SECONDS = 300;
    var state = null;

    function setStatus(text) {
        status.textContent = text;
    }

    function downsample(chunks, rate) {
        var length = 0;
        chunks.forEach(function (c) { length += c.length; });
        var input = new Float32Array(length);
        var offset = 0;
        chunks.forEach(function (c) { input.set(c, offset); offset += c.length; });
        var ratio = rate / TARGET_RATE;
        var out = new Int16Array(Math.floor(length / ratio));
        for (var i = 0; i < out.length; i++) {
            // Mittelwert über das Fenster wirkt als einfacher Tiefpass
            var from = Math.floor(i * ratio);
            var to = Math.min(length, Math.floor((i + 1) * ratio));
            var sum = 0;
            for (var j = from; j < to; j++) {
                sum += input[j];
            }
            var v = Math.max(-1, Math.min(1, sum / Math.max(1, to - from)));
            out[i] = v < 0 ? v * 0x8000 : v * 0x7FFF;
        }
        return out;
    }

    function wav(samples) {
        var buffer = new ArrayBuffer(44 + samples.length * 2);
        var view = new DataView(buffer);
        var text = function (pos, s) {
            for (var i = 0; i < s.length; i++) {
                view.setUint8(pos + i, s.charCodeAt(i));
            }
        };
        text(0, 'RIFF');
        view.setUint32(4, 36 + samples.length * 2, true);
        text(8, 'WAVE');
        text(12, 'fmt ');
        view.setUint32(16, 16, true);
        view.setUint16(20, 1, true);              // PCM
        view.setUint16(22, 1, true);              // mono
        view.setUint32(24, TARGET_RATE, true);
        view.setUint32(28, TARGET_RATE * 2, true);
        view.setUint16(32, 2, true);
        view.setUint16(34, 16, true);
        text(36, 'data');
        view.setUint32(40, samples.length * 2, true);
        for (var i = 0; i < samples.length; i++) {
            view.setInt16(44 + i * 2, samples[i], true);
        }
        return new Blob([view], { type: 'audio/wav' });
    }

    function finish() {
        if (!state) {
            return;
        }
        var s = state;
        state = null;
        window.clearInterval(s.timer);
        s.processor.disconnect();
        s.input.disconnect();
        s.stream.getTracks().forEach(function (track) { track.stop(); });
        s.context.close();
        start.disabled = false;
        stop.disabled = true;
        var samples = downsample(s.chunks, s.context.sampleRate);
        if (samples.length < TARGET_RATE / 2) {
            setStatus(t('Die Aufnahme ist zu kurz.'));
            return;
        }
        var blob = wav(samples);
        var file = new File([blob], 'aufnahme.wav', { type: 'audio/wav' });
        var transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
        fileInput.required = false;
        source.value = 'browser';
        if (preview.src) {
            URL.revokeObjectURL(preview.src);
        }
        preview.src = URL.createObjectURL(blob);
        preview.hidden = false;
        setStatus(t('Aufgenommen: {seconds} s. Zum Übernehmen „Speichern“ wählen.', {
            seconds: Math.round(samples.length / TARGET_RATE)
        }));
    }

    start.addEventListener('click', function () {
        setStatus(t('Mikrofon wird geöffnet …'));
        navigator.mediaDevices.getUserMedia({
            audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true }
        }).then(function (stream) {
            var context = new AudioCtx();
            var input = context.createMediaStreamSource(stream);
            var processor = context.createScriptProcessor(4096, 1, 1);
            var began = Date.now();
            state = { stream: stream, context: context, input: input, processor: processor, chunks: [] };
            processor.onaudioprocess = function (event) {
                if (state) {
                    state.chunks.push(new Float32Array(event.inputBuffer.getChannelData(0)));
                }
            };
            input.connect(processor);
            processor.connect(context.destination);
            state.timer = window.setInterval(function () {
                var seconds = Math.round((Date.now() - began) / 1000);
                setStatus(t('Aufnahme läuft: {seconds} s', { seconds: seconds }));
                if (seconds >= MAX_SECONDS) {
                    finish();
                }
            }, 500);
            start.disabled = true;
            stop.disabled = false;
            setStatus(t('Aufnahme läuft: {seconds} s', { seconds: 0 }));
        }).catch(function () {
            setStatus(t('Kein Zugriff auf das Mikrofon. Bitte im Browser erlauben (nur über HTTPS möglich).'));
        });
    });
    stop.addEventListener('click', finish);
    fileInput.addEventListener('change', function () {
        if (source.value === 'browser' && fileInput.files.length && fileInput.files[0].name !== 'aufnahme.wav') {
            source.value = '';
            preview.hidden = true;
        }
    });
}());

// Vorschau eines gewählten Profilbilds (Benutzer)
(function () {
    'use strict';

    var input = document.querySelector('[data-avatar-input]');
    var preview = document.querySelector('[data-avatar-preview]');
    if (!input || !preview || !window.URL) {
        return;
    }
    input.addEventListener('change', function () {
        if (!input.files.length) {
            return;
        }
        preview.src = URL.createObjectURL(input.files[0]);
        preview.hidden = false;
    });
}());

/*
 * Einstellungen > Farben: Schema wählen oder Farben per Farbwähler ändern,
 * Vorschau und Kontrastprüfung sofort aktualisieren. Die Ableitung der Farben
 * entspricht ColorScheme::derive() auf dem Server.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-color-editor]');
    if (!form) {
        return;
    }
    var data;
    try {
        data = JSON.parse(form.getAttribute('data-editor'));
    } catch (e) {
        return;
    }

    function rgb(hex) {
        var m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
        var v = m ? parseInt(m[1], 16) : 0;
        return [(v >> 16) & 255, (v >> 8) & 255, v & 255];
    }
    function luminance(hex) {
        var c = rgb(hex).map(function (v) {
            v = v / 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }
    function contrast(a, b) {
        var la = luminance(a);
        var lb = luminance(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }
    function mix(a, b, w) {
        var ca = rgb(a);
        var cb = rgb(b);
        return '#' + [0, 1, 2].map(function (i) {
            var v = Math.round(ca[i] * (1 - w) + cb[i] * w);
            return (v < 16 ? '0' : '') + v.toString(16);
        }).join('');
    }
    function readableOn(hex) {
        return contrast('#ffffff', hex) >= contrast('#111111', hex) ? '#ffffff' : '#111111';
    }
    function isDark(hex) {
        return luminance(hex) < 0.2;
    }
    function derive(c, extra) {
        var dark = isDark(c.bg);
        var status = data.status[dark ? 'night' : 'day'];
        var d = {
            accent: c.accent,
            on_accent: readableOn(c.accent),
            chrome: c.chrome,
            chrome_text: c.chrome_text,
            chrome_muted: mix(c.chrome_text, c.chrome, 0.25),
            chrome_accent: contrast(c.accent, c.chrome) >= 3 ? c.accent : c.chrome_text,
            bg: c.bg,
            surface: c.surface,
            border: c.border,
            field_border: mix(c.border, c.text, 0.15),
            text: c.text,
            muted: c.muted
        };
        var chromeInk = contrast(c.chrome, c.surface) >= data.min && !dark;
        d.ink = chromeInk ? c.chrome : c.text;
        Object.keys(status).forEach(function (k) {
            d[k] = status[k];
        });
        Object.keys(extra || {}).forEach(function (k) {
            d[k] = extra[k];
        });
        ['ok', 'warning', 'error', 'info'].forEach(function (k) {
            d[k + '_bg'] = mix(c.surface, d[k], dark ? 0.16 : 0.12);
        });
        return d;
    }
    function formatRatio(r) {
        var text = (Math.round(r * 10) / 10).toFixed(1);
        return (document.documentElement.lang === 'de' ? text.replace('.', ',') : text) + ':1';
    }

    form.querySelectorAll('[data-color-mode]').forEach(function (section) {
        var mode = section.getAttribute('data-color-mode');
        var presets = data.presets[mode] || {};
        var pickers = {};
        var hexes = {};
        section.querySelectorAll('[data-color-token]').forEach(function (input) {
            pickers[input.getAttribute('data-color-token')] = input;
        });
        section.querySelectorAll('[data-color-hex]').forEach(function (input) {
            hexes[input.getAttribute('data-color-hex')] = input;
        });
        var custom = section.querySelector('[data-scheme-preset][value="custom"]');
        var customSwatch = custom ? custom.parentNode.querySelector('svg') : null;

        function current() {
            var c = {};
            Object.keys(pickers).forEach(function (k) {
                c[k] = pickers[k].value.toLowerCase();
            });
            return c;
        }
        function chosenPreset() {
            var checked = section.querySelector('[data-scheme-preset]:checked');
            return checked ? checked.value : 'custom';
        }
        function render() {
            var preset = chosenPreset();
            var c = current();
            var d = derive(c, presets[preset] ? presets[preset].extra : {});
            section.querySelectorAll('[data-fill]').forEach(function (el) {
                var v = d[el.getAttribute('data-fill')];
                if (v) {
                    el.setAttribute('fill', v);
                }
            });
            section.querySelectorAll('[data-stroke]').forEach(function (el) {
                var v = d[el.getAttribute('data-stroke')];
                if (v) {
                    el.setAttribute('stroke', v);
                }
            });
            section.querySelectorAll('[data-contrast-fg]').forEach(function (row) {
                var fg = d[row.getAttribute('data-contrast-fg')];
                var bg = d[row.getAttribute('data-contrast-bg')];
                var ratio = contrast(fg, bg);
                var ok = ratio >= data.min;
                row.querySelector('rect').setAttribute('fill', bg);
                row.querySelector('text').setAttribute('fill', fg);
                row.querySelector('[data-contrast-ratio]').textContent = formatRatio(ratio);
                var verdict = row.querySelector('[data-contrast-verdict]');
                verdict.textContent = verdict.getAttribute(ok ? 'data-label-ok' : 'data-label-low');
                verdict.className = 'pill ' + (ok ? 'pill--ok' : 'pill--warning');
                row.className = 'contrast__row ' + (ok ? 'is-ok' : 'is-low');
            });
            if (preset === 'custom' && customSwatch) {
                var rects = customSwatch.querySelectorAll('rect');
                ['chrome', 'accent', 'bg', 'surface', 'text'].forEach(function (k, i) {
                    if (rects[i]) {
                        rects[i].setAttribute('fill', c[k]);
                    }
                });
            }
        }
        function setColor(token, value) {
            pickers[token].value = value;
            if (hexes[token]) {
                hexes[token].value = value;
            }
        }

        section.querySelectorAll('[data-scheme-preset]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                var preset = presets[radio.value];
                if (preset) {
                    Object.keys(preset.colors).forEach(function (k) {
                        if (pickers[k]) {
                            setColor(k, preset.colors[k]);
                        }
                    });
                }
                render();
            });
        });
        // Eine geänderte Farbe macht aus dem fertigen Schema „Eigene Farben“
        function toCustom() {
            if (custom && !custom.checked) {
                custom.checked = true;
            }
        }
        Object.keys(pickers).forEach(function (k) {
            pickers[k].addEventListener('input', function () {
                if (hexes[k]) {
                    hexes[k].value = pickers[k].value.toLowerCase();
                }
                toCustom();
                render();
            });
        });
        Object.keys(hexes).forEach(function (k) {
            hexes[k].addEventListener('input', function () {
                var v = hexes[k].value.trim().toLowerCase();
                if (v.charAt(0) !== '#') {
                    v = '#' + v;
                }
                if (/^#[0-9a-f]{6}$/.test(v)) {
                    pickers[k].value = v;
                    toCustom();
                    render();
                }
            });
        });
        render();
    });
}());

/*
 * Formulare mit Reitern (Benutzer und Nebenstellen), Webclient-Adresse, QR-Code fürs Smartphone.
 */
(function () {
    'use strict';

    var t = window.tx9T || function (text) { return text; };

    // --- Formulare mit Reitern (Benutzer) --------------------------------
    // Ohne JavaScript stehen alle Reiter untereinander. Der zuletzt gewählte
    // Reiter bleibt je Datensatz für die Sitzung erhalten (auch nach einem
    // Fehler beim Speichern); ungültige Felder holen ihren Reiter nach vorn.
    document.querySelectorAll('form[data-form-tabs]').forEach(function (form) {
        var links = Array.prototype.slice.call(form.querySelectorAll('[data-form-tab]'));
        var panels = Array.prototype.slice.call(form.querySelectorAll('[data-form-panel]'));
        if (!links.length) {
            return;
        }
        var storageKey = 'tx9-tab:' + form.getAttribute('data-form-tabs');
        var show = function (name, focus) {
            if (!panels.some(function (p) { return p.getAttribute('data-form-panel') === name; })) {
                name = links[0].getAttribute('data-form-tab');
            }
            links.forEach(function (link) {
                var active = link.getAttribute('data-form-tab') === name;
                link.setAttribute('aria-selected', active ? 'true' : 'false');
                if (active) {
                    link.setAttribute('aria-current', 'page');
                    if (focus) {
                        link.focus();
                    }
                } else {
                    link.removeAttribute('aria-current');
                }
            });
            panels.forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-form-panel') !== name;
            });
            try {
                sessionStorage.setItem(storageKey, name);
            } catch (e) { /* ohne Speicher eben ohne Erinnerung */ }
        };
        links.forEach(function (link, i) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                show(link.getAttribute('data-form-tab'));
                if (history.replaceState) {
                    history.replaceState(null, '', '#' + link.getAttribute('data-form-tab'));
                }
            });
            link.addEventListener('keydown', function (event) {
                var next = event.key === 'ArrowRight' ? i + 1 : (event.key === 'ArrowLeft' ? i - 1 : null);
                if (next === null) {
                    return;
                }
                event.preventDefault();
                show(links[(next + links.length) % links.length].getAttribute('data-form-tab'), true);
            });
        });
        form.addEventListener('invalid', function (event) {
            var panel = event.target.closest('[data-form-panel]');
            if (panel && panel.hidden) {
                show(panel.getAttribute('data-form-panel'));
            }
        }, true);
        var initial = (location.hash || '').replace('#', '');
        if (!initial) {
            try {
                initial = sessionStorage.getItem(storageKey) || '';
            } catch (e) {
                initial = '';
            }
        }
        show(initial);

        // Abschnitte, die nur mit einem Wert in einem Feld Sinn ergeben (z. B. Profil nur mit Konto)
        form.querySelectorAll('[data-shown-with]').forEach(function (section) {
            var field = form.querySelector('[name="' + section.getAttribute('data-shown-with') + '"]');
            if (!field) {
                return;
            }
            var update = function () {
                section.hidden = field.value === '';
            };
            field.addEventListener('change', update);
            update();
        });
    });

    // Adresse des Webclients vollständig anzeigen und kopieren
    document.querySelectorAll('a[data-absolute-url]').forEach(function (link) {
        link.textContent = link.href;
        var copy = link.parentNode.querySelector('[data-copy-url]');
        if (!copy) {
            return;
        }
        copy.addEventListener('click', function () {
            if (!navigator.clipboard) {
                return;
            }
            navigator.clipboard.writeText(link.href).then(function () {
                copy.textContent = t('Kopiert');
            });
        });
    });

    // Wert kopieren (z. B. DHCP-Option 66); ohne Zwischenablage-API den Text markieren
    document.querySelectorAll('button[data-copy-text]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-copy-text');
            var source = button.parentNode.querySelector('[data-copy-source]');
            var done = function () {
                button.textContent = t('Kopiert');
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done, function () {
                    if (source) {
                        source.select();
                    }
                });
            } else if (source) {
                source.select();
            }
        });
    });

    // QR-Code für ein Smartphone eines Benutzers (Admin, wie im Webclient)
    document.querySelectorAll('[data-mobile-qr-create]').forEach(function (button) {
        var box = button.closest('[data-mobile-qr]');
        var result = box.querySelector('[data-mobile-qr-result]');
        var code = box.querySelector('[data-mobile-qr-code]');
        var hint = box.querySelector('[data-mobile-qr-hint]');
        var error = box.querySelector('[data-mobile-qr-error]');
        var label = box.querySelector('[data-mobile-qr-label]');
        button.addEventListener('click', function () {
            var body = new FormData();
            body.append('_csrf', button.getAttribute('data-csrf'));
            body.append('id', button.getAttribute('data-mobile-qr-create'));
            body.append('label', label ? label.value : '');
            button.disabled = true;
            error.hidden = true;
            fetch('/extensions/mobile-qr', {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }).then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok || data.error) {
                        throw new Error(data.error || t('Der QR-Code konnte nicht erzeugt werden.'));
                    }
                    return data;
                });
            }).then(function (data) {
                // SVG kommt vom eigenen Server (Tx9\Security\QrCode), enthält keine fremden Daten
                code.innerHTML = data.qr_svg;
                hint.textContent = t('Gültig für {minutes} Minuten, nur einmal. Danach erscheint das Smartphone unter Telefone.', {
                    minutes: Math.round(data.expires_in / 60)
                });
                result.hidden = false;
            }).catch(function (e) {
                error.textContent = e.message;
                error.hidden = false;
            }).then(function () {
                button.disabled = false;
            });
        });
    });
}());

// --- Geschäftszeiten: Öffnungszeiten, Pausen, Feiertage (wie bei 3CX) ----
(function () {
    'use strict';

    var t = window.tx9T || function (text) { return text; };

    function parseRanges(text) {
        return String(text || '').split(/[,;\s]+/).filter(Boolean).map(function (part) {
            var m = part.match(/^(\d{1,2})[:.](\d{2})-(\d{1,2})[:.](\d{2})$/);
            return m ? [pad(m[1]) + ':' + m[2], pad(m[3]) + ':' + m[4]] : null;
        }).filter(Boolean);
    }

    function pad(n) {
        return String(n).length < 2 ? '0' + n : String(n);
    }

    function formatRanges(ranges) {
        return ranges.map(function (r) { return r[0] + '-' + r[1]; }).join(', ');
    }

    function openDialog(dialog) {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function closeDialog(dialog) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    // Öffnungszeiten und Pausen je Wochentag
    document.querySelectorAll('[data-business-hours]').forEach(function (root) {
        var dialog = root.querySelector('[data-bh-dialog]');
        if (!dialog) {
            return;
        }
        var list = dialog.querySelector('[data-bh-ranges]');
        var empty = dialog.querySelector('[data-bh-ranges-empty]');
        var error = dialog.querySelector('[data-bh-error]');
        var template = dialog.querySelector('[data-bh-range-template]');
        var current = null;

        root.classList.add('bh--enhanced');
        root.querySelectorAll('[data-bh-nojs]').forEach(function (el) { el.hidden = true; });

        function refresh(day) {
            var input = day.querySelector('[data-bh-input]');
            var summary = day.querySelector('[data-bh-summary]');
            var ranges = parseRanges(input.value);
            summary.textContent = ranges.length ? ranges.map(function (r) { return r[0] + '–' + r[1]; }).join('\n') : day.getAttribute('data-bh-empty');
            summary.classList.toggle('bh__summary--empty', ranges.length === 0);
        }

        function addRow(from, to) {
            var row = template.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-bh-from]').value = from || '';
            row.querySelector('[data-bh-to]').value = to || '';
            row.querySelector('[data-bh-remove]').addEventListener('click', function () {
                row.remove();
                updateEmpty();
            });
            list.appendChild(row);
            updateEmpty();
            return row;
        }

        function updateEmpty() {
            empty.hidden = list.children.length > 0;
        }

        function collect() {
            var ranges = [];
            var problem = '';
            list.querySelectorAll('li').forEach(function (row) {
                var from = row.querySelector('[data-bh-from]').value;
                var to = row.querySelector('[data-bh-to]').value;
                if (!from && !to) {
                    return;
                }
                if (!from || !to || from >= to) {
                    problem = t('Ungültige Zeitspanne: {range} (Beispiel: 08:00-12:00)', { range: (from || '?') + '-' + (to || '?') });
                }
                ranges.push([from, to]);
            });
            if (problem) {
                error.textContent = problem;
                error.hidden = false;
                return null;
            }
            ranges.sort(function (a, b) { return a[0] < b[0] ? -1 : 1; });
            return formatRanges(ranges);
        }

        root.querySelectorAll('[data-bh-day]').forEach(function (day) {
            var input = day.querySelector('[data-bh-input]');
            var summary = day.querySelector('[data-bh-summary]');
            var edit = day.querySelector('[data-bh-edit]');
            input.hidden = true;
            summary.hidden = false;
            edit.hidden = false;
            refresh(day);
            edit.addEventListener('click', function () {
                current = day;
                dialog.querySelector('[data-bh-dialog-title]').textContent = day.getAttribute('data-bh-title');
                empty.textContent = day.getAttribute('data-bh-empty');
                error.hidden = true;
                list.innerHTML = '';
                parseRanges(input.value).forEach(function (r) { addRow(r[0], r[1]); });
                updateEmpty();
                openDialog(dialog);
            });
        });

        dialog.querySelector('[data-bh-add]').addEventListener('click', function () {
            var last = list.lastElementChild;
            var start = last ? last.querySelector('[data-bh-to]').value : '';
            addRow(start, '').querySelector(start ? '[data-bh-to]' : '[data-bh-from]').focus();
        });

        function apply(days) {
            var value = collect();
            if (value === null) {
                return;
            }
            days.forEach(function (day) {
                day.querySelector('[data-bh-input]').value = value;
                refresh(day);
            });
            closeDialog(dialog);
            current.querySelector('[data-bh-edit]').focus();
        }

        dialog.querySelector('[data-bh-apply]').addEventListener('click', function () {
            apply([current]);
        });
        dialog.querySelector('[data-bh-apply-weekdays]').addEventListener('click', function () {
            // Montag bis Freitag derselben Gruppe (Öffnungszeiten oder Pausen)
            var days = Array.prototype.slice.call(current.parentNode.querySelectorAll('[data-bh-day]'), 0, 5);
            apply(days);
        });
        dialog.querySelector('[data-bh-cancel]').addEventListener('click', function () {
            closeDialog(dialog);
        });
    });

    // Feiertage und Schließtage
    document.querySelectorAll('[data-holidays]').forEach(function (root) {
        var dialog = root.querySelector('[data-holiday-dialog]');
        var rows = root.querySelector('[data-holiday-rows]');
        var emptyRow = root.querySelector('[data-holiday-empty]');
        var error = dialog.querySelector('[data-holiday-error]');
        var all = root.querySelector('[data-holiday-all]');
        var editButton = root.querySelector('[data-holiday-edit]');
        var deleteButton = root.querySelector('[data-holiday-delete]');
        var next = parseInt(root.getAttribute('data-holidays-next'), 10) || 0;
        var fields = ['name', 'date_from', 'date_to', 'time_from', 'time_to', 'yearly', 'prompt_id'];
        var editing = null;
        var h = function (name) { return dialog.querySelector('[data-h="' + name + '"]'); };
        var promptSelect = h('prompt_id');

        function selected() {
            return Array.prototype.filter.call(rows.querySelectorAll('[data-holiday]'), function (row) {
                return row.querySelector('[data-holiday-select]').checked;
            });
        }

        function updateToolbar() {
            var count = selected().length;
            var total = rows.querySelectorAll('[data-holiday]').length;
            editButton.disabled = count !== 1;
            deleteButton.disabled = count === 0;
            all.checked = total > 0 && count === total;
            all.indeterminate = count > 0 && count < total;
            emptyRow.hidden = total > 0;
        }

        function dateText(iso, yearly) {
            var p = String(iso || '').split('-');
            if (p.length !== 3) {
                return iso || '';
            }
            return p[2] + '.' + p[1] + '.' + (yearly ? '' : p[0]);
        }

        function describe(v) {
            var yearly = v.yearly === '1';
            var from = dateText(v.date_from, yearly);
            var to = v.date_to ? dateText(v.date_to, yearly) : from;
            var time;
            if (!v.time_from && !v.time_to) {
                time = t('ganztägig');
            } else if (!v.time_to) {
                time = t('ab {time}', { time: v.time_from });
            } else if (!v.time_from) {
                time = t('bis {time}', { time: v.time_to });
            } else {
                time = v.time_from + ' – ' + v.time_to;
            }
            return { date: from === to ? from : from + ' – ' + to, time: time };
        }

        function values(row) {
            var v = {};
            fields.forEach(function (f) {
                v[f] = row.querySelector('[data-holiday-field="' + f + '"]').value;
            });
            return v;
        }

        function promptName(id) {
            var option = Array.prototype.filter.call(promptSelect.options, function (o) { return o.value === id; })[0];
            return option ? option.textContent : promptSelect.options[0].textContent;
        }

        function render(row, v) {
            var shown = describe(v);
            fields.forEach(function (f) {
                row.querySelector('[data-holiday-field="' + f + '"]').value = v[f];
            });
            row.querySelector('[data-col="name"]').textContent = v.name;
            row.querySelector('[data-col="date"]').textContent = shown.date;
            row.querySelector('[data-col="time"]').textContent = shown.time;
            row.querySelector('[data-col="yearly"]').textContent = v.yearly === '1' ? t('ja') : t('nein');
            row.querySelector('[data-col="prompt"]').textContent = promptName(v.prompt_id);
            row.querySelector('[data-holiday-select]').setAttribute('aria-label', t('{name} auswählen', { name: v.name }));
        }

        function newRow() {
            var tr = document.createElement('tr');
            tr.setAttribute('data-holiday', '');
            var labels = [t('Bezeichnung'), t('Datum'), t('Uhrzeit'), t('Jährlich'), t('Ansage')];
            var check = document.createElement('td');
            check.className = 'holidays__check';
            check.innerHTML = '<input type="checkbox" data-holiday-select>';
            tr.appendChild(check);
            var nameCell = document.createElement('td');
            nameCell.setAttribute('data-label', labels[0]);
            var open = document.createElement('button');
            open.type = 'button';
            open.className = 'link-button';
            open.setAttribute('data-holiday-open', '');
            open.setAttribute('data-col', 'name');
            nameCell.appendChild(open);
            var index = next++;
            fields.forEach(function (f) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'holidays[' + index + '][' + f + ']';
                input.setAttribute('data-holiday-field', f);
                nameCell.appendChild(input);
            });
            tr.appendChild(nameCell);
            ['date', 'time', 'yearly', 'prompt'].forEach(function (col, i) {
                var td = document.createElement('td');
                td.setAttribute('data-label', labels[i + 1]);
                td.setAttribute('data-col', col);
                tr.appendChild(td);
            });
            rows.insertBefore(tr, emptyRow);
            bindRow(tr);
            return tr;
        }

        function bindRow(row) {
            row.querySelector('[data-holiday-select]').addEventListener('change', updateToolbar);
            row.querySelector('[data-holiday-open]').addEventListener('click', function () {
                edit(row);
            });
        }

        function toggleTimes() {
            var allDay = h('allday').checked;
            dialog.querySelectorAll('[data-h-time]').forEach(function (el) { el.hidden = allDay; });
        }

        function edit(row) {
            editing = row;
            var v = row ? values(row) : { name: '', date_from: '', date_to: '', time_from: '', time_to: '', yearly: '0', prompt_id: '' };
            var title = dialog.querySelector('[data-holiday-title]');
            title.textContent = title.getAttribute(row ? 'data-title-edit' : 'data-title-new');
            h('name').value = v.name;
            h('date_from').value = v.date_from;
            h('date_to').value = v.date_to;
            h('time_from').value = v.time_from;
            h('time_to').value = v.time_to;
            h('allday').checked = !v.time_from && !v.time_to;
            h('yearly').checked = v.yearly === '1';
            promptSelect.value = v.prompt_id;
            error.hidden = true;
            toggleTimes();
            openDialog(dialog);
            h('name').focus();
        }

        function fail(message, field) {
            error.textContent = message;
            error.hidden = false;
            if (field) {
                h(field).focus();
            }
        }

        h('allday').addEventListener('change', toggleTimes);

        dialog.querySelector('[data-holiday-apply]').addEventListener('click', function () {
            var allDay = h('allday').checked;
            var v = {
                name: h('name').value.trim(),
                date_from: h('date_from').value,
                date_to: h('date_to').value,
                time_from: allDay ? '' : h('time_from').value,
                time_to: allDay ? '' : h('time_to').value,
                yearly: h('yearly').checked ? '1' : '0',
                prompt_id: promptSelect.value
            };
            if (v.date_to === v.date_from) {
                v.date_to = '';
            }
            if (!v.name) {
                return fail(t('Bitte eine Bezeichnung für den Feiertag eintragen.'), 'name');
            }
            if (!v.date_from) {
                return fail(t('{name}: Bitte ein Datum eintragen.', { name: v.name }), 'date_from');
            }
            var start = v.date_from + ' ' + (v.time_from || '00:00');
            var end = (v.date_to || v.date_from) + ' ' + (v.time_to || '24:00');
            if (end <= start) {
                return fail(t('{name}: Das Ende liegt vor dem Beginn.', { name: v.name }), v.date_to ? 'date_to' : 'time_to');
            }
            var row = editing || newRow();
            render(row, v);
            closeDialog(dialog);
            updateToolbar();
            row.querySelector('[data-holiday-open]').focus();
        });
        dialog.querySelector('[data-holiday-cancel]').addEventListener('click', function () {
            closeDialog(dialog);
        });

        root.querySelector('[data-holiday-add]').addEventListener('click', function () {
            edit(null);
        });
        editButton.addEventListener('click', function () {
            var row = selected()[0];
            if (row) {
                edit(row);
            }
        });
        deleteButton.addEventListener('click', function () {
            selected().forEach(function (row) { row.remove(); });
            updateToolbar();
        });
        all.addEventListener('change', function () {
            rows.querySelectorAll('[data-holiday-select]').forEach(function (box) { box.checked = all.checked; });
            updateToolbar();
        });
        rows.querySelectorAll('[data-holiday]').forEach(bindRow);
        updateToolbar();
    });
}());

/*
 * Live-Ansicht der Warteschlangen: Inhalt alle 3 Sekunden als fertiges HTML
 * nachladen (Werte dort serverseitig escaped). Pausiert, solange der Tab
 * verdeckt ist oder ein Knopf darin den Fokus hat.
 */
(function () {
    'use strict';

    var box = document.querySelector('[data-queue-live]');
    if (!box) {
        return;
    }
    document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.submit();
        });
    });
    var url = box.getAttribute('data-queue-live');
    var last = '';

    function poll() {
        if (document.hidden || box.contains(document.activeElement)) {
            return;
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
                if (data && typeof data.html === 'string' && data.html !== last) {
                    box.innerHTML = data.html;
                    last = data.html;
                }
            })
            .catch(function () { /* nächster Versuch beim nächsten Intervall */ });
    }

    window.setInterval(poll, 3000);
}());
