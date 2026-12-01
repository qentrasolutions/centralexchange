<?php
/**
 * Dashboard (F-UI-03 bis F-UI-09). Werte kommen beim ersten Aufruf vom Server
 * und werden danach von admin.js über /api/dashboard aktualisiert.
 *
 * @var \Cenx\View\View $view
 * @var array<string, mixed> $snapshot
 * @var list<array<string, mixed>> $events
 * @var callable(): string $csrfToken
 */
$system = $snapshot['system'];
$pbx = $snapshot['pbx'];
$info = $snapshot['info'];
$memory = $system['memory'];
$disk = $system['disk'];
$connected = (bool) $pbx['engine_connected'];
// Ohne Engine gibt es keine Live-Werte: grau statt grün oder rot.
$ratio = static fn (int $a, int $b): string => !$connected || $b === 0 ? 'unknown' : ($a === $b ? 'ok' : 'error');
$severityLabels = ['info' => 'Information', 'warning' => 'Warnung', 'error' => 'Fehler'];
?>
<h1 class="page-title">Dashboard</h1>

<?php if (!$pbx['engine_connected']) : ?>
    <p class="alert alert--warning" data-engine-warning>
        Die SIP-Engine ist noch nicht angebunden. Registrierungen und Gespräche werden angezeigt,
        sobald die Asterisk-Anbindung aktiv ist.
    </p>
<?php endif; ?>

<div class="tiles" data-dashboard>
    <section class="card tile" aria-labelledby="tile-system">
        <h2 id="tile-system">Systemstatus</h2>
        <div class="loadchart">
            <div class="loadchart__head">
                <span>Systemlast</span>
                <strong data-load-value><?= $system['load_percent'] === null ? '–' : e($system['load_percent']) . ' %' ?></strong>
            </div>
            <svg viewBox="0 0 300 80" preserveAspectRatio="none" role="img" aria-label="Verlauf der Systemlast">
                <line class="loadchart__grid" x1="0" y1="40" x2="300" y2="40"/>
                <polyline class="loadchart__line" data-load-line points=""/>
            </svg>
        </div>
        <div class="gauges">
            <?= $view->partial('partials/gauge', [
                'key' => 'disk', 'label' => 'Festplatte',
                'percent' => $disk['used_percent'] ?? null,
                'detail' => $disk === null ? '–' : format_bytes($disk['available']) . ' frei',
            ]) ?>
            <?= $view->partial('partials/gauge', [
                'key' => 'memory', 'label' => 'Arbeitsspeicher',
                'percent' => $memory['used_percent'] ?? null,
                'detail' => $memory === null ? '–' : format_bytes($memory['available']) . ' frei',
            ]) ?>
            <?= $view->partial('partials/gauge', [
                'key' => 'cpu', 'label' => 'CPU',
                'percent' => $system['cpu_percent'],
                'detail' => 'Auslastung',
            ]) ?>
        </div>
    </section>

    <section class="card tile" aria-labelledby="tile-pbx">
        <h2 id="tile-pbx">Anlagenstatus</h2>
        <ul class="statuslist">
            <?= $view->partial('partials/status-row', [
                'key' => 'trunks', 'label' => 'Trunks aktiv', 'href' => '/trunks',
                'value' => $pbx['trunks']['active'] . '/' . $pbx['trunks']['total'],
                'state' => $ratio($pbx['trunks']['active'], $pbx['trunks']['total']),
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'extensions', 'label' => 'Nebenstellen registriert', 'href' => '/extensions',
                'value' => $pbx['extensions']['registered'] . '/' . $pbx['extensions']['total'],
                'state' => !$connected || $pbx['extensions']['total'] === 0 ? 'unknown' : 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'calls', 'label' => 'Laufende Gespräche', 'href' => '/call-log',
                'value' => $pbx['calls']['active'] . '/' . $pbx['calls']['max'],
                'state' => !$connected ? 'unknown'
                    : ($pbx['calls']['max'] > 0 && $pbx['calls']['active'] >= $pbx['calls']['max'] ? 'error' : 'ok'),
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'blocked_ips', 'label' => 'Gesperrte IPs', 'href' => '/settings',
                'value' => (string) $pbx['blocked_ips'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'event_log_entries', 'label' => 'Ereignisprotokoll (Einträge)', 'href' => '#events',
                'value' => (string) $pbx['event_log_entries'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'call_log_entries', 'label' => 'Anrufprotokoll (Einträge)', 'href' => '/call-log',
                'value' => (string) $pbx['call_log_entries'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'backup', 'label' => 'Automatisches Backup', 'href' => '/backup',
                'value' => $pbx['backup']['value'], 'state' => $pbx['backup']['state'],
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'firewall_check', 'label' => 'Firewall-Test', 'href' => '/settings',
                'value' => 'nicht ausgeführt', 'state' => 'unknown',
            ]) ?>
            <?php foreach ($pbx['services'] as $service => $running) : ?>
                <?= $view->partial('partials/status-row', [
                    'key' => 'service_' . $service, 'label' => 'Dienst ' . ucfirst($service), 'href' => '/settings',
                    'value' => $running ? 'läuft' : 'gestoppt', 'state' => $running ? 'ok' : 'error',
                ]) ?>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card tile" aria-labelledby="tile-info">
        <h2 id="tile-info">Informationen</h2>
        <dl class="infolist">
            <dt>Hostname (FQDN)</dt><dd data-info="fqdn"><?= e($info['fqdn'] ?: '–') ?></dd>
            <dt>Öffentliche IP</dt><dd data-info="public_ip"><?= e($info['public_ip'] ?? '–') ?></dd>
            <dt>Version</dt><dd data-info="version"><?= e($info['version']) ?></dd>
            <dt>SIP-Engine</dt><dd data-info="engine_version"><?= e($info['engine_version'] ?: 'nicht verbunden') ?></dd>
            <dt>Wartung / Support</dt><dd>Eigenbetrieb</dd>
            <dt>Max. gleichzeitige Gespräche</dt><dd data-info="max_concurrent_calls"><?= e($info['max_concurrent_calls']) ?></dd>
            <dt>Ausgehende Regeln</dt><dd data-info="outbound_rules"><?= e($info['outbound_rules'] ?? '–') ?></dd>
        </dl>
    </section>
</div>

<nav class="quicklinks" aria-label="Schnellzugriff">
    <?php foreach ([
        ['/trunks', 'trunk', 'Trunks'],
        ['/phones', 'phone', 'Telefone'],
        ['/settings', 'shield', 'IP-Sperrliste'],
        ['#events', 'events', 'Ereignisse'],
        ['/settings', 'activity', 'Aktivitätsprotokoll'],
        ['/settings', 'update', 'Updates'],
    ] as [$href, $icon, $label]) : ?>
        <a class="quicklink" href="<?= e($href) ?>">
            <?= $view->partial('partials/icon', ['name' => $icon]) ?>
            <span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<section class="card" id="events" aria-labelledby="events-title">
    <div class="card__head">
        <h2 id="events-title">Ereignisprotokoll</h2>
        <div class="card__actions">
            <label>
                <span class="visually-hidden">Schweregrad</span>
                <select data-event-filter>
                    <option value="">Alle</option>
                    <option value="error">Fehler</option>
                    <option value="warning">Warnungen</option>
                    <option value="info">Informationen</option>
                </select>
            </label>
            <form method="post" action="/events/clear" data-confirm="Ereignisprotokoll wirklich bereinigen?">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="button">Bereinigen</button>
            </form>
        </div>
    </div>
    <table class="table">
        <thead>
        <tr><th>Zeit (UTC)</th><th>Schweregrad</th><th>Quelle</th><th>Ereignis-ID</th><th>Meldung</th></tr>
        </thead>
        <tbody data-event-rows>
        <?php if ($events === []) : ?>
            <tr class="table__empty"><td colspan="5">Keine Ereignisse.</td></tr>
        <?php endif; ?>
        <?php foreach ($events as $event) : ?>
            <tr class="severity--<?= e($event['severity']) ?>">
                <td><?= e($event['created_at']) ?></td>
                <td><span class="pill pill--<?= e($event['severity']) ?>"><?= e($severityLabels[$event['severity']] ?? $event['severity']) ?></span></td>
                <td><?= e($event['source']) ?></td>
                <td><?= e($event['event_code']) ?></td>
                <td><?= e($event['message']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
