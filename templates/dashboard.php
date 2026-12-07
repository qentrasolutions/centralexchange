<?php
/**
 * Dashboard (F-UI-03 bis F-UI-09). Werte kommen beim ersten Aufruf vom Server
 * und werden danach von admin.js über /api/dashboard aktualisiert.
 *
 * @var \Tx9\View\View $view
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
$severityLabels = ['info' => t('Information'), 'warning' => t('Warnung'), 'error' => t('Fehler')];
?>
<h1 class="page-title"><?= e(t('Dashboard')) ?></h1>

<?php if (!$pbx['engine_connected']) : ?>
    <p class="alert alert--warning" data-engine-warning>
        <?= e(t('Die SIP-Engine ist noch nicht angebunden. Registrierungen und Gespräche werden angezeigt, sobald die Asterisk-Anbindung aktiv ist.')) ?>
    </p>
<?php endif; ?>

<div class="tiles" data-dashboard>
    <section class="card tile" aria-labelledby="tile-system">
        <h2 id="tile-system"><?= e(t('Systemstatus')) ?></h2>
        <div class="loadchart">
            <div class="loadchart__head">
                <span><?= e(t('Systemlast')) ?></span>
                <strong data-load-value><?= $system['load_percent'] === null ? '–' : e($system['load_percent']) . ' %' ?></strong>
            </div>
            <svg viewBox="0 0 300 80" preserveAspectRatio="none" role="img" aria-label="<?= e(t('Verlauf der Systemlast')) ?>">
                <line class="loadchart__grid" x1="0" y1="40" x2="300" y2="40"/>
                <polyline class="loadchart__line" data-load-line points=""/>
            </svg>
        </div>
        <div class="gauges">
            <?= $view->partial('partials/gauge', [
                'key' => 'disk', 'label' => t('Festplatte'),
                'percent' => $disk['used_percent'] ?? null,
                'detail' => $disk === null ? '–' : t('{size} frei', ['size' => format_bytes($disk['available'])]),
            ]) ?>
            <?= $view->partial('partials/gauge', [
                'key' => 'memory', 'label' => t('Arbeitsspeicher'),
                'percent' => $memory['used_percent'] ?? null,
                'detail' => $memory === null ? '–' : t('{size} frei', ['size' => format_bytes($memory['available'])]),
            ]) ?>
            <?= $view->partial('partials/gauge', [
                'key' => 'cpu', 'label' => 'CPU',
                'percent' => $system['cpu_percent'],
                'detail' => t('Auslastung'),
            ]) ?>
        </div>
    </section>

    <section class="card tile" aria-labelledby="tile-pbx">
        <h2 id="tile-pbx"><?= e(t('Anlagenstatus')) ?></h2>
        <ul class="statuslist">
            <?= $view->partial('partials/status-row', [
                'key' => 'trunks', 'label' => t('Trunks aktiv'), 'href' => '/trunks',
                'value' => $pbx['trunks']['active'] . '/' . $pbx['trunks']['total'],
                'state' => $ratio($pbx['trunks']['active'], $pbx['trunks']['total']),
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'extensions', 'label' => t('Nebenstellen registriert'), 'href' => '/extensions',
                'value' => $pbx['extensions']['registered'] . '/' . $pbx['extensions']['total'],
                'state' => !$connected || $pbx['extensions']['total'] === 0 ? 'unknown' : 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'calls', 'label' => t('Laufende Gespräche'), 'href' => '/call-log',
                'value' => $pbx['calls']['active'] . '/' . $pbx['calls']['max'],
                'state' => !$connected ? 'unknown'
                    : ($pbx['calls']['max'] > 0 && $pbx['calls']['active'] >= $pbx['calls']['max'] ? 'error' : 'ok'),
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'blocked_ips', 'label' => t('Gesperrte IPs'), 'href' => '/settings/network',
                'value' => (string) $pbx['blocked_ips'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'event_log_entries', 'label' => t('Ereignisprotokoll (Einträge)'), 'href' => '#events',
                'value' => (string) $pbx['event_log_entries'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'call_log_entries', 'label' => t('Anrufprotokoll (Einträge)'), 'href' => '/call-log',
                'value' => (string) $pbx['call_log_entries'], 'state' => 'ok',
            ]) ?>
            <?= $view->partial('partials/status-row', [
                'key' => 'backup', 'label' => t('Automatisches Backup'), 'href' => '/backup',
                'value' => $pbx['backup']['value'], 'state' => $pbx['backup']['state'],
            ]) ?>
            <?php foreach ($pbx['services'] as $service => $running) : ?>
                <?= $view->partial('partials/status-row', [
                    'key' => 'service_' . $service, 'label' => t('Dienst {name}', ['name' => ucfirst($service)]), 'href' => '/settings',
                    'value' => $running ? t('läuft') : t('gestoppt'), 'state' => $running ? 'ok' : 'error',
                ]) ?>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card tile" aria-labelledby="tile-info">
        <h2 id="tile-info"><?= e(t('Informationen')) ?></h2>
        <dl class="infolist">
            <dt><?= e(t('Hostname (FQDN)')) ?></dt><dd data-info="fqdn"><?= e($info['fqdn'] ?: '–') ?></dd>
            <dt><?= e(t('Öffentliche IP')) ?></dt><dd data-info="public_ip"><?= e($info['public_ip'] ?? '–') ?></dd>
            <dt><?= e(t('Version')) ?></dt><dd data-info="version"><?= e($info['version']) ?></dd>
            <dt><?= e(t('SIP-Engine')) ?></dt><dd data-info="engine_version"><?= e($info['engine_version'] ?: t('nicht verbunden')) ?></dd>
            <dt><?= e(t('Wartung / Support')) ?></dt><dd><?= e(t('Eigenbetrieb')) ?></dd>
            <dt><?= e(t('Max. gleichzeitige Gespräche')) ?></dt><dd data-info="max_concurrent_calls"><?= e($info['max_concurrent_calls']) ?></dd>
            <dt><?= e(t('Ausgehende Regeln')) ?></dt><dd data-info="outbound_rules"><?= e($info['outbound_rules'] ?? '–') ?></dd>
        </dl>
    </section>
</div>

<div class="tiles tiles--health">
    <section class="card tile health" aria-labelledby="tile-health-phones" data-health-widget="phones">
        <?= $view->partial('partials/health-phones', ['phones' => $snapshot['health']['phones']]) ?>
    </section>
    <section class="card tile health" aria-labelledby="tile-health-nodes" data-health-widget="nodes">
        <?= $view->partial('partials/health-nodes', ['nodes' => $snapshot['health']['nodes']]) ?>
    </section>
</div>

<nav class="quicklinks" aria-label="<?= e(t('Schnellzugriff')) ?>">
    <?php foreach ([
        ['/trunks', 'trunk', t('Trunks')],
        ['/phones', 'phone', t('Telefone')],
        ['/settings/network', 'shield', t('Server-Firewall')],
        ['#events', 'events', t('Ereignisse')],
        ['/call-log', 'calllog', t('Anrufliste')],
        ['/backup', 'backup', t('Backup')],
    ] as [$href, $icon, $label]) : ?>
        <a class="quicklink" href="<?= e($href) ?>">
            <?= $view->partial('partials/icon', ['name' => $icon]) ?>
            <span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<section class="card" id="events" aria-labelledby="events-title">
    <div class="card__head">
        <h2 id="events-title"><?= e(t('Ereignisprotokoll')) ?></h2>
        <div class="card__actions">
            <label>
                <span class="visually-hidden"><?= e(t('Schweregrad')) ?></span>
                <select data-event-filter>
                    <option value=""><?= e(t('Alle')) ?></option>
                    <option value="error"><?= e(t('Fehler')) ?></option>
                    <option value="warning"><?= e(t('Warnungen')) ?></option>
                    <option value="info"><?= e(t('Informationen')) ?></option>
                </select>
            </label>
            <form method="post" action="/events/clear" data-confirm="<?= e(t('Ereignisprotokoll wirklich bereinigen?')) ?>">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="button"><?= e(t('Bereinigen')) ?></button>
            </form>
        </div>
    </div>
    <table class="table">
        <thead>
        <tr><th><?= e(t('Zeit (UTC)')) ?></th><th><?= e(t('Schweregrad')) ?></th><th><?= e(t('Quelle')) ?></th><th><?= e(t('Ereignis-ID')) ?></th><th><?= e(t('Meldung')) ?></th></tr>
        </thead>
        <tbody data-event-rows>
        <?php if ($events === []) : ?>
            <tr class="table__empty"><td colspan="5"><?= e(t('Keine Ereignisse.')) ?></td></tr>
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
