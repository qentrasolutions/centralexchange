<?php
/**
 * Einstellungen > Farben: Farbschema für Tag und Nacht ohne CSS-Kenntnisse.
 * Fertige Schemen zur Auswahl, Farbwähler je Grundfarbe, Vorschau und
 * Kontrastprüfung. admin.js aktualisiert Vorschau und Prüfung beim Ändern.
 *
 * @var \Tx9\View\View $view
 * @var array<string, array{preset: string, colors: array<string, string>, presets: array<string, array{label: string, hint: string, colors: array<string, string>, extra?: array<string, string>}>, report: list<array{label: string, fg: string, bg: string, ratio: float, ok: bool}>}> $modes
 * @var array<string, string> $labels
 * @var array<string, string> $hints
 * @var bool $canEdit
 * @var bool $logoBox
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */

use Tx9\View\ColorScheme;

$titles = [
    ColorScheme::DAY => t('Tag (hell)'),
    ColorScheme::NIGHT => t('Nachtmodus (dunkel)'),
];
$intros = [
    ColorScheme::DAY => t('Das normale Erscheinungsbild am Tag.'),
    ColorScheme::NIGHT => t('Gilt, wenn jemand den Nachtmodus einschaltet. Gedämpfte, dunkle Farben blenden nicht; Rotlicht erhält die Dunkelanpassung der Augen.'),
];
$editorData = [
    'presets' => [],
    'status' => ColorScheme::statusColors(),
    'min' => ColorScheme::MIN_CONTRAST,
];
foreach ($modes as $mode => $info) {
    foreach ($info['presets'] as $key => $preset) {
        $editorData['presets'][$mode][$key] = ['colors' => $preset['colors'], 'extra' => $preset['extra'] ?? []];
    }
}
$swatch = static function (array $c): string {
    $parts = [['chrome', 0, 14], ['accent', 14, 10], ['bg', 24, 8], ['surface', 32, 8], ['text', 40, 8]];
    $svg = '<svg class="scheme-choice__swatch" viewBox="0 0 48 20" aria-hidden="true">';
    foreach ($parts as [$key, $x, $w]) {
        $svg .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="20" fill="' . e($c[$key]) . '"/>';
    }

    return $svg . '</svg>';
};
$disabled = $canEdit ? '' : ' disabled';
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/colors']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($logoBox ?? false) : ?>
    <p class="alert alert--warning" role="status">
        <?= e(t('Das eigene Logo hat einen einfarbigen Hintergrund und steht deshalb als Kasten in der Kopfleiste, egal welches Farbschema gilt.')) ?>
        <a href="/settings/branding#logo"><?= e(t('Unter „Logo und Kopfleiste“ den Hintergrund entfernen')) ?></a>
    </p>
<?php endif; ?>

<p class="muted colors__intro">
    <?= e(t('Farben für Admin-Webinterface, Anmeldung und Webclient, für alle Benutzer. Ein fertiges Schema wählen oder einzelne Farben mit dem Farbwähler anpassen; die Vorschau zeigt das Ergebnis sofort. Das gewählte Design (klassisch oder modern) bestimmt weiterhin Formen und Schrift.')) ?>
</p>

<form method="post" action="/settings/colors" class="form colors" data-color-editor
      data-editor="<?= e(json_encode($editorData, JSON_THROW_ON_ERROR)) ?>">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">

    <?php foreach ($modes as $mode => $info) : ?>
        <?php $derived = ColorScheme::derive($info['colors'], ColorScheme::extraOf($info['preset'])); ?>
        <section class="card colors__mode" data-color-mode="<?= e($mode) ?>" id="colors-<?= e($mode) ?>">
            <div class="card__head">
                <h2><?= e($titles[$mode]) ?></h2>
            </div>
            <p class="muted"><?= e($intros[$mode]) ?></p>

            <fieldset class="scheme-choices">
                <legend><?= e(t('Schema')) ?></legend>
                <?php foreach ($info['presets'] as $key => $preset) : ?>
                    <label class="scheme-choice">
                        <input type="radio" name="<?= e($mode) ?>_preset" value="<?= e($key) ?>"
                               data-scheme-preset<?= $info['preset'] === $key ? ' checked' : '' ?><?= $disabled ?>>
                        <?= $swatch($preset['colors']) ?>
                        <span class="scheme-choice__text">
                            <strong><?= e(t($preset['label'])) ?></strong>
                            <small><?= e(t($preset['hint'])) ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
                <label class="scheme-choice">
                    <input type="radio" name="<?= e($mode) ?>_preset" value="<?= e(ColorScheme::CUSTOM) ?>"
                           data-scheme-preset<?= $info['preset'] === ColorScheme::CUSTOM ? ' checked' : '' ?><?= $disabled ?>>
                    <?= $swatch($info['colors']) ?>
                    <span class="scheme-choice__text">
                        <strong><?= e(t('Eigene Farben')) ?></strong>
                        <small><?= e(t('Mit dem Farbwähler unten zusammenstellen')) ?></small>
                    </span>
                </label>
            </fieldset>

            <div class="colors__body">
                <fieldset class="color-fields">
                    <legend><?= e(t('Farben anpassen')) ?></legend>
                    <?php foreach ($labels as $token => $label) : ?>
                        <?php $id = 'color-' . $mode . '-' . $token; ?>
                        <div class="color-field">
                            <input type="color" id="<?= e($id) ?>" name="<?= e($mode) ?>_colors[<?= e($token) ?>]"
                                   value="<?= e($info['colors'][$token]) ?>" data-color-token="<?= e($token) ?>"<?= $disabled ?>>
                            <label for="<?= e($id) ?>" class="color-field__label">
                                <span><?= e(t($label)) ?></span>
                                <span class="hint"><?= e(t($hints[$token])) ?></span>
                            </label>
                            <input type="text" class="color-field__hex" value="<?= e($info['colors'][$token]) ?>"
                                   maxlength="7" spellcheck="false" autocomplete="off" pattern="#?[0-9a-fA-F]{6}"
                                   aria-label="<?= e(t('{color} als Hex-Wert', ['color' => t($label)])) ?>"
                                   data-color-hex="<?= e($token) ?>"<?= $disabled ?>>
                        </div>
                    <?php endforeach; ?>
                </fieldset>

                <div class="colors__side">
                    <p class="colors__caption"><?= e(t('Vorschau')) ?></p>
                    <?= $view->partial('partials/scheme-preview', [
                        'd' => $derived,
                        'label' => t('Vorschau: {mode}', ['mode' => $titles[$mode]]),
                    ]) ?>

                    <p class="colors__caption"><?= e(t('Lesbarkeit (Kontrast nach WCAG, mindestens {min}:1)', ['min' => '4,5'])) ?></p>
                    <ul class="contrast" data-contrast>
                        <?php foreach ($info['report'] as $row) : ?>
                            <li class="contrast__row <?= $row['ok'] ? 'is-ok' : 'is-low' ?>"
                                data-contrast-fg="<?= e($row['fg']) ?>" data-contrast-bg="<?= e($row['bg']) ?>">
                                <svg class="contrast__sample" viewBox="0 0 32 20" aria-hidden="true">
                                    <rect width="32" height="20" fill="<?= e($derived[$row['bg']]) ?>"/>
                                    <text x="16" y="14.5" font-size="12" font-weight="700" text-anchor="middle"
                                          font-family="system-ui, sans-serif" fill="<?= e($derived[$row['fg']]) ?>">Aa</text>
                                </svg>
                                <span class="contrast__label"><?= e(t($row['label'])) ?></span>
                                <span class="contrast__ratio" data-contrast-ratio><?= e(number_format($row['ratio'], 1, ',', '')) ?>:1</span>
                                <span class="pill <?= $row['ok'] ? 'pill--ok' : 'pill--warning' ?>" data-contrast-verdict
                                      data-label-ok="<?= e(t('gut lesbar')) ?>" data-label-low="<?= e(t('zu schwach')) ?>">
                                    <?= e($row['ok'] ? t('gut lesbar') : t('zu schwach')) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </section>
    <?php endforeach; ?>

    <section class="card">
        <h2><?= e(t('Nachtmodus einschalten')) ?></h2>
        <p class="muted">
            <?= e(t('Jeder schaltet den Nachtmodus für seinen Browser selbst um: im Admin-Webinterface mit dem Mond-Symbol in der Kopfleiste oder unter Mein Konto, im Webclient im Statusmenü oder unter Einstellungen. „Wie das Gerät“ folgt der Hell/Dunkel-Einstellung des Betriebssystems.')) ?>
        </p>
    </section>

    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            <button type="submit" name="reset" value="1" class="button" formnovalidate>
                <?= e(t('Standardfarben wiederherstellen')) ?>
            </button>
        </div>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Systemadministratoren dürfen die Farben ändern.')) ?></p>
    <?php endif; ?>
</form>
