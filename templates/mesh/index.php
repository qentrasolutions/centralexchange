<?php
/**
 * Knotenverbund: Einstellungen dieses Knotens und Übersicht aller Knoten (M-KNO-08).
 *
 * @var \Cenx\View\View $view
 * @var array<string, string> $values
 * @var \Cenx\Mesh\MeshSettings $config
 * @var list<array<string, mixed>> $nodes
 * @var list<array<string, mixed>> $links
 * @var array<int, string> $prompts
 * @var array<string, int> $guests
 * @var array<string, string> $localGuests
 * @var list<string> $conflicts
 * @var bool $canEdit
 * @var bool $running
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
$ago = static function (?string $utc): string {
    if ($utc === null || $utc === '') {
        return '–';
    }
    $seconds = max(0, time() - (int) strtotime($utc . ' UTC'));

    return $seconds < 120
        ? t('vor {n} s', ['n' => $seconds])
        : ($seconds < 7200 ? t('vor {n} min', ['n' => intdiv($seconds, 60)]) : t('vor {n} h', ['n' => intdiv($seconds, 3600)]));
};
$checked = static fn (string $v): string => $v === '1' ? 'checked' : '';
$datasetLabels = [
    'contacts' => t('Firmentelefonbuch'),
    'feature_codes' => t('Funktionscodes'),
    'blocklist' => t('Sperrliste'),
];
?>
<h1 class="page-title"><?= e(t('Knotenverbund')) ?></h1>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php foreach ($conflicts as $conflict) : ?>
    <p class="alert alert--error" role="alert"><?= e(t('Nummernbereiche überschneiden sich: {detail}', ['detail' => $conflict])) ?></p>
<?php endforeach; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Knoten im Verbund')) ?></h2>
        <?php if (!$config->enabled) : ?>
            <span class="pill pill--unknown"><?= e(t('ausgeschaltet')) ?></span>
        <?php elseif ($running) : ?>
            <span class="pill pill--ok"><?= e(t('Dienst läuft')) ?></span>
        <?php else : ?>
            <span class="pill pill--error"><?= e(t('Dienst läuft nicht')) ?></span>
        <?php endif; ?>
    </div>
    <p class="muted">
        <?= e(t('Jeder Knoten ist eine vollständige Telefonanlage mit eigenem Nummernbereich. Die Knoten melden sich gegenseitig alle paar Sekunden, welche Nummern sie erreichen. Fällt die Verbindung weg, telefoniert jeder Knoten lokal weiter; Anrufe zu nicht erreichbaren Knoten hören eine Ansage. Kommen die Knoten wieder zusammen, finden sie sich ohne Eingriff.')) ?>
    </p>
    <?php if ($config->enabled && !$running) : ?>
        <p class="alert alert--error"><?= e(t('Der Dienst „bin/cenx mesh:run“ hat sich seit über einer Minute nicht gemeldet. Er wird minütlich per Cron gestartet (/etc/cron.d/cenx-telephony).')) ?></p>
    <?php endif; ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th scope="col"><?= e(t('Knoten')) ?></th>
                <th scope="col"><?= e(t('Nummern')) ?></th>
                <th scope="col"><?= e(t('Zustand')) ?></th>
                <th scope="col"><?= e(t('Weg')) ?></th>
                <th scope="col"><?= e(t('Laufzeit')) ?></th>
                <th scope="col"><?= e(t('Verlust')) ?></th>
                <th scope="col"><?= e(t('Zuletzt gehört')) ?></th>
                <th scope="col"><?= e(t('Abgleich')) ?></th>
                <th scope="col"></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($config->nodeId !== '') : ?>
                <tr>
                    <th scope="row"><?= e($config->name !== '' ? $config->name : $config->nodeId) ?> <span class="muted">(<?= e($config->nodeId) ?>)</span></th>
                    <td><?= e(implode(', ', $config->ranges)) ?><?php if ($localGuests !== []) : ?><br><span class="muted"><?= e(t('Gäste: {numbers}', ['numbers' => implode(', ', array_keys($localGuests))])) ?></span><?php endif; ?></td>
                    <td><span class="pill pill--info"><?= e(t('dieser Knoten')) ?></span></td>
                    <td colspan="6" class="muted"><?= e($config->address) ?></td>
                </tr>
            <?php endif; ?>
            <?php foreach ($nodes as $node) : ?>
                <?php $nodeGuests = json_decode((string) $node['guests'], true); ?>
                <tr>
                    <th scope="row"><?= e((string) $node['name'] !== '' ? $node['name'] : $node['node_id']) ?> <span class="muted">(<?= e($node['node_id']) ?>)</span></th>
                    <td>
                        <?= e(str_replace(',', ', ', (string) $node['ranges'])) ?>
                        <?php if (is_array($nodeGuests) && $nodeGuests !== []) : ?>
                            <br><span class="muted"><?= e(t('Gäste: {numbers}', ['numbers' => implode(', ', $nodeGuests)])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int) $node['reachable'] === 1) : ?>
                            <span class="pill pill--ok"><?= e(t('erreichbar')) ?></span>
                        <?php else : ?>
                            <span class="pill pill--error"><?= e(t('nicht erreichbar')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int) $node['reachable'] !== 1) : ?>
                            –
                        <?php elseif ((int) $node['hops'] === 1) : ?>
                            <?= e(t('direkt')) ?>
                        <?php else : ?>
                            <?= e(t('über {path}', ['path' => implode(' → ', array_slice(explode(',', (string) $node['path']), 0, -1))])) ?>
                        <?php endif; ?>
                        <?php if ((int) $node['reachable'] === 1) : ?>
                            <br><span class="muted"><?= e(t('Kosten {cost}, {hops} Sprung/Sprünge', ['cost' => $node['cost'], 'hops' => $node['hops']])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= $node['rtt_ms'] !== null && (int) $node['direct'] === 1 ? e($node['rtt_ms'] . ' ms') : '–' ?></td>
                    <td><?= (int) $node['direct'] === 1 || (int) $node['loss_pct'] > 0 ? e($node['loss_pct'] . ' %') : '–' ?></td>
                    <td><?= e($ago($node['last_heard'])) ?></td>
                    <td><?= e($ago($node['last_sync'])) ?></td>
                    <td>
                        <?php if ($canEdit && (int) $node['reachable'] !== 1) : ?>
                            <form method="post" action="/mesh/forget" class="inline-form"
                                  data-confirm="<?= e(t('Knoten aus der Liste entfernen? Seine Nummern gelten dann als unbekannt statt als nicht erreichbar.')) ?>">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="node_id" value="<?= e($node['node_id']) ?>">
                                <button type="submit" class="link-button"><?= e(t('Entfernen')) ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($nodes === []) : ?>
                <tr><td colspan="9" class="muted"><?= e(t('Noch keine anderen Knoten bekannt. Unter Standortverbindungen einen Nachbarn mit „CENX-Knoten im Verbund“ anlegen; es reicht eine Richtung.')) ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($guests !== []) : ?>
        <p class="muted">
            <?php foreach ($guests as $origin => $count) : ?>
                <?= e(t('Ausweich-Knoten für {node}: {count} Gerätezugang/Gerätezugänge hinterlegt.', ['node' => $origin, 'count' => $count])) ?><br>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <p class="hint">
        <?= e(t('Nachbarn (Erstkontakt):')) ?>
        <?php if ($links === []) : ?>
            <?= e(t('keine')) ?>
        <?php else : ?>
            <?= e(implode(', ', array_map(static fn (array $l): string => $l['name'] . ' (' . $l['host'] . ', ' . t('Kosten') . ' ' . $l['mesh_cost'] . ')', $links))) ?>
        <?php endif; ?>
        · <a href="/bridges"><?= e(t('Standortverbindungen')) ?></a>
    </p>
</section>

<form method="post" action="/mesh" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Dieser Knoten')) ?></h2>
            <label class="check">
                <input type="checkbox" name="enabled" value="1" <?= $checked($values['enabled']) ?>>
                <span><?= e(t('Knotenverbund einschalten')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Knotenkennung')) ?>
                    <input type="text" name="node_id" value="<?= e($values['node_id']) ?>" maxlength="32"
                           pattern="[a-z0-9][a-z0-9-]{0,30}[a-z0-9]?" placeholder="graz" autocomplete="off">
                    <span class="hint"><?= e(t('Eindeutig im ganzen Verbund, Kleinbuchstaben, Ziffern, Bindestrich.')) ?></span>
                </label>
                <label><?= e(t('Name')) ?>
                    <input type="text" name="name" value="<?= e($values['name']) ?>" maxlength="64" placeholder="<?= e(t('z. B. Gefechtsstand Nord')) ?>">
                </label>
            </div>
            <div class="form__row">
                <label><?= e(t('Eigene Nummernbereiche')) ?>
                    <input type="text" name="ranges" value="<?= e($values['ranges']) ?>" placeholder="41" inputmode="numeric">
                    <span class="hint"><?= e(t('Anfangsziffern der Nebenstellen dieses Knotens, mehrere durch Komma, z. B. 41 für 41000–41999.')) ?></span>
                </label>
                <label><?= e(t('Adresse dieses Knotens')) ?>
                    <input type="text" name="address" value="<?= e($values['address']) ?>" placeholder="10.0.0.11">
                    <span class="hint"><?= e(t('IP-Adresse oder Name, unter dem die anderen Knoten diesen erreichen (SIP und Web).')) ?></span>
                </label>
            </div>
            <div class="form__row">
                <label><?= e(t('Webadresse für die anderen Knoten')) ?>
                    <input type="text" name="api_url" value="<?= e($values['api_url']) ?>" placeholder="https://<?= e($values['address'] !== '' ? $values['address'] : '10.0.0.11') ?>">
                    <span class="hint"><?= e(t('Leer = https:// und die Adresse oben.')) ?></span>
                </label>
                <label><?= e(t('SIP zwischen den Knoten')) ?>
                    <select name="transport">
                        <?php foreach (['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS'] as $value => $label) : ?>
                            <option value="<?= e($value) ?>" <?= $values['transport'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label><?= e(t('Verbundschlüssel')) ?>
                <input type="text" name="key" value="<?= e($values['key']) ?>" autocomplete="off" spellcheck="false" class="mono">
                <span class="hint"><?= e(t('Auf allen Knoten derselbe. Verschlüsselt und signiert alle Meldungen zwischen den Knoten; daraus wird auch das SIP-Passwort zwischen den Knoten abgeleitet.')) ?></span>
            </label>
            <?php if ($canEdit) : ?>
                <p><button type="submit" name="generate_key" value="1" class="link-button" formnovalidate><?= e(t('Neuen Schlüssel erzeugen')) ?></button></p>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2><?= e(t('Notbetrieb')) ?></h2>
            <div class="form__row">
                <label><?= e(t('Ausweich-Knoten für die Geräte dieses Knotens')) ?>
                    <select name="backup_node">
                        <option value=""><?= e(t('keiner')) ?></option>
                        <?php foreach ($nodes as $node) : ?>
                            <option value="<?= e($node['node_id']) ?>" <?= $values['backup_node'] === $node['node_id'] ? 'selected' : '' ?>><?= e(((string) $node['name'] !== '' ? $node['name'] : $node['node_id']) . ' (' . $node['node_id'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint"><?= e(t('Tischtelefone bekommen ihn als zweiten SIP-Server, Smartphones (Linphone) als zweites Konto. Fällt dieser Knoten aus, melden sich die Geräte dort an und behalten ihre Nummer.')) ?></span>
                </label>
                <label><?= e(t('Ansage bei nicht erreichbarem Knoten')) ?>
                    <select name="unreachable_prompt_id">
                        <option value=""><?= e(t('Standard (Asterisk: „All circuits are busy now. Please try your call later.“)')) ?></option>
                        <?php foreach ($prompts as $id => $name) : ?>
                            <option value="<?= e($id) ?>" <?= $values['unreachable_prompt_id'] === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="form__row">
                <label><?= e(t('Herzschlag alle (Sekunden)')) ?>
                    <input type="number" name="interval" min="2" max="60" value="<?= e($values['interval']) ?>" required>
                </label>
                <label><?= e(t('Nicht erreichbar nach (Sekunden)')) ?>
                    <input type="number" name="down_after" min="6" max="600" value="<?= e($values['down_after']) ?>" required>
                    <span class="hint"><?= e(t('Mindestens drei Herzschläge.')) ?></span>
                </label>
            </div>
        </section>

        <section class="card">
            <h2><?= e(t('Gemeinsame Stammdaten abgleichen')) ?></h2>
            <p class="muted"><?= e(t('Jeder Knoten behält seine eigene Datenbank. Änderungen werden mit Zeitstempel und Ursprungsknoten an die anderen weitergegeben; nach einer Trennung gilt je Eintrag die jüngste Änderung, Konflikte stehen im Ereignisprotokoll. Nebenstellen, Gruppen und Trunks bleiben je Knoten.')) ?></p>
            <?php foreach ($datasetLabels as $dataset => $label) : ?>
                <label class="check">
                    <input type="checkbox" name="sync_<?= e($dataset) ?>" value="1" <?= $checked($values['sync_' . $dataset] ?? '') ?>>
                    <span><?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
        </section>

        <?php if ($canEdit) : ?>
            <div class="form__actions">
                <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            </div>
        <?php else : ?>
            <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
        <?php endif; ?>
    </fieldset>
</form>
