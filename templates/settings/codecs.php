<?php
/**
 * Einstellungen > Codecs.
 *
 * @var \Tx9\View\View $view
 * @var array<string, string> $lists Kommalisten: default und je Gerätetyp ('' = wie Standard)
 * @var \Tx9\Telephony\Codecs $codecs
 * @var array<string, bool>|null $modules geladene Asterisk-Module, null = unbekannt
 * @var array{columns: array<string, string>, rows: array<string, array<string, array{kind: string, from: string, to: string, missing: list<string>}>>} $matrix
 * @var list<array{number: string, name: string, codecs: string, mobile_codecs: string}> $overrides
 * @var string $g729Command
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */

use Tx9\Controller\CodecsController;
use Tx9\Telephony\Codecs;

$labels = CodecsController::typeLabels();
$catalog = Codecs::CATALOG;
$split = static fn (string $list): array => array_values(array_filter(explode(',', $list)));
$typeHints = [
    'default' => t('Gilt für alle Gerätetypen, die unten „wie Standard“ haben. Die Reihenfolge ist die Priorität.'),
    Codecs::DESK => t('Tischtelefone (Yealink, Snom, Grandstream) und andere SIP-Geräte am Tischtelefon-Konto.'),
    Codecs::MOBILE => t('Per QR-Code verbundene Smartphones (Linphone). Für Mobilfunk mit wenig Bandbreite eignet sich G.729 (8 kbit/s) oder Opus.'),
    Codecs::WEBRTC => t('Browser können nur Opus, G.722 und G.711. G.711 bleibt immer als Rückfall erhalten.'),
];
$moduleState = static fn (string $codec): array => match (Codecs::available($codec, $modules)) {
    null => ['unknown', t('unbekannt')],
    true => ['ok', t('Umkodieren möglich')],
    false => ['warning', t('nur Durchleitung')],
};
$checklist = static function (string $key, array $selected, bool $webrtcOnly) use ($catalog, $moduleState): string {
    $out = '<div class="members__list codec-list">';
    foreach ($catalog as $codec => $info) {
        if ($webrtcOnly && !in_array($codec, Codecs::WEBRTC_CODECS, true)) {
            continue;
        }
        $pos = array_search($codec, $selected, true);
        [$state] = $moduleState($codec);
        $out .= '<div class="members__row">'
            . '<label class="check"><input type="checkbox" name="' . e($key) . '_on[]" value="' . e($codec) . '"'
            . ($pos !== false ? ' checked' : '') . '><span>' . e($info['label'])
            . ' <small class="muted">' . e($info['kbit']) . ' kbit/s</small>'
            . ($state === 'warning' ? ' <span class="pill pill--warning" title="' . e(t('Modul {module} fehlt', ['module' => $info['module']])) . '">!</span>' : '')
            . '</span></label>'
            . '<label class="members__pos"><span class="visually-hidden">' . e(t('Reihenfolge')) . '</span>'
            . '<input type="number" min="1" max="20" name="' . e($key) . '_pos[' . e($codec) . ']" value="'
            . ($pos !== false ? e((string) ($pos + 1)) : '') . '" placeholder="' . e(t('Nr.')) . '"></label>'
            . '</div>';
    }

    return $out . '</div>';
};
$pathText = static function (array $path): array {
    $label = static fn (string $c): string => Codecs::CATALOG[$c]['label'] ?? $c;

    return match ($path['kind']) {
        'direct' => ['ok', t('direkt ({codec})', ['codec' => $label($path['from'])])],
        'transcode' => ['info', t('Umkodierung {from} ↔ {to}', ['from' => $label($path['from']), 'to' => $label($path['to'])])],
        'unknown' => ['unknown', t('Umkodierung {from} ↔ {to}', ['from' => $label($path['from']), 'to' => $label($path['to'])])],
        default => ['error', $path['missing'] === []
            ? t('kein gemeinsamer Codec')
            : t('{from} ↔ {to}: {modules} fehlt', [
                'from' => $label($path['from']),
                'to' => $label($path['to']),
                'modules' => implode(', ', $path['missing']),
            ])],
    };
};
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/codecs']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="/settings/codecs" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Codecs')) ?></h2>
            <p class="muted"><?= e(t('Welche Audio-Codecs Telefone, Smartphones und Webclient anbieten, in welcher Reihenfolge. Haken setzen und mit der Nummer die Reihenfolge festlegen (1 = bevorzugt). Je Nebenstelle geht es zusätzlich unter Nebenstellen > Codecs. Trunks behalten ihre eigene Liste beim Trunk.')) ?></p>

            <fieldset class="members codec-type">
                <legend><?= e($labels['default']) ?></legend>
                <p class="muted"><?= e($typeHints['default']) ?></p>
                <?= $checklist('default', $split($lists['default'] ?? ''), false) ?>
            </fieldset>

            <?php foreach (Codecs::TYPES as $type) : ?>
                <?php $own = ($lists[$type] ?? '') !== ''; ?>
                <fieldset class="members codec-type">
                    <legend><?= e($labels[$type]) ?></legend>
                    <p class="muted"><?= e($typeHints[$type]) ?></p>
                    <div class="codec-type__mode">
                        <label class="check">
                            <input type="radio" name="<?= e($type) ?>_mode" value="inherit" <?= $own ? '' : 'checked' ?>>
                            <span><?= e(t('wie Standard')) ?>
                                <small class="muted">(<?= e(Codecs::labels($type === Codecs::WEBRTC ? Codecs::webrtcSafe($codecs->standard()) : $codecs->standard())) ?>)</small></span>
                        </label>
                        <label class="check">
                            <input type="radio" name="<?= e($type) ?>_mode" value="own" <?= $own ? 'checked' : '' ?>>
                            <span><?= e(t('eigene Auswahl')) ?></span>
                        </label>
                    </div>
                    <?= $checklist($type, $split($lists[$type] ?? ''), $type === Codecs::WEBRTC) ?>
                    <p class="muted codec-type__effective"><?= e(t('Wirksam: {codecs}', ['codecs' => Codecs::labels($codecs->forType($type))])) ?></p>
                </fieldset>
            <?php endforeach; ?>

            <?php if ($canEdit) : ?>
                <div class="form__actions">
                    <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
                </div>
            <?php else : ?>
                <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
            <?php endif; ?>
        </section>
    </fieldset>
</form>

<section class="card">
    <h2><?= e(t('Verfügbarkeit in Asterisk')) ?></h2>
    <?php if ($modules === null) : ?>
        <p class="alert alert--warning" role="status"><?= e(t('Asterisk ist nicht erreichbar. Welche Codec-Module geladen sind, lässt sich gerade nicht prüfen.')) ?></p>
    <?php endif; ?>
    <div class="table-wrap">
        <table class="table codec-table">
            <thead>
            <tr>
                <th scope="col"><?= e(t('Codec')) ?></th>
                <th scope="col"><?= e(t('Bitrate')) ?></th>
                <th scope="col"><?= e(t('Modul')) ?></th>
                <th scope="col"><?= e(t('Status')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($catalog as $codec => $info) : ?>
                <?php [$state, $text] = $moduleState($codec); ?>
                <tr>
                    <th scope="row"><?= e($info['label']) ?></th>
                    <td><?= e($info['kbit']) ?> kbit/s</td>
                    <td><code><?= e(implode(' / ', [$info['module'], ...(Codecs::MODULE_ALTERNATIVES[$info['module']] ?? [])])) ?></code></td>
                    <td><span class="pill pill--<?= e($state) ?>"><?= e($text) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted"><?= e(t('„Nur Durchleitung“: Sprechen beide Seiten diesen Codec, geht das Gespräch durch. Spricht die Gegenseite etwas anderes, muss Asterisk umkodieren, und dafür fehlt das Modul: Der Anruf bleibt stumm oder scheitert. Deshalb sollte G.711 (A-law) in jeder Liste als Rückfall stehen.')) ?></p>
    <?php if (Codecs::available('g729', $modules) === false) : ?>
        <p class="alert alert--info"><?= e(t('G.729 ist nicht installiert. Die Patente sind abgelaufen, das Modul gehört aber nicht zu den Asterisk-Paketen. TX9 baut es aus dem freien bcg729 mit: auf dem Server „sudo {command}“ ausführen (oder install.sh mit --g729). Danach ist G.729 hier als verfügbar markiert.', ['command' => $g729Command])) ?></p>
    <?php endif; ?>
</section>

<section class="card">
    <h2><?= e(t('Wo umkodiert wird')) ?></h2>
    <p class="muted"><?= e(t('Voraussichtlich, wenn das Gerät links anruft: Jede Seite spricht ihren bevorzugten Codec, Asterisk bietet der Gegenseite zuerst die gemeinsamen an. Umkodieren kostet Rechenzeit (G.729 und Opus spürbar mehr als G.711) und etwas Sprachqualität.')) ?></p>
    <div class="table-wrap">
        <table class="table codec-table codec-matrix">
            <thead>
            <tr>
                <th scope="col"><?= e(t('Von')) ?></th>
                <?php foreach ($matrix['columns'] as $column) : ?>
                    <th scope="col"><?= e($column) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($matrix['rows'] as $type => $cells) : ?>
                <tr>
                    <th scope="row"><?= e($labels[$type]) ?></th>
                    <?php foreach (array_keys($matrix['columns']) as $key) : ?>
                        <?php [$state, $text] = $pathText($cells[$key]); ?>
                        <td><span class="pill pill--<?= e($state) ?>"><?= e($text) ?></span></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2><?= e(t('Eigene Listen je Nebenstelle')) ?></h2>
    <?php if ($overrides === []) : ?>
        <p class="muted"><?= e(t('Keine. Alle Nebenstellen verwenden die Vorgaben oben.')) ?></p>
    <?php else : ?>
        <div class="table-wrap">
            <table class="table codec-table">
                <thead>
                <tr>
                    <th scope="col"><?= e(t('Nebenstelle')) ?></th>
                    <th scope="col"><?= e(t('Tischtelefon')) ?></th>
                    <th scope="col"><?= e(t('Smartphone-App')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($overrides as $row) : ?>
                    <tr>
                        <th scope="row"><?= e($row['number']) ?> <?= e($row['name']) ?></th>
                        <td><?= e($row['codecs'] === '' ? t('Vorgabe') : Codecs::labels($split($row['codecs']))) ?></td>
                        <td><?= e($row['mobile_codecs'] === '' ? t('Vorgabe') : Codecs::labels($split($row['mobile_codecs']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
