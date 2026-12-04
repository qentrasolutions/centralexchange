<?php
/**
 * Vorschau eines Farbschemas als kleines Bild der Oberfläche. Die Farben
 * stehen als SVG-Attribute (fill/stroke) im Markup, damit die Vorschau
 * ohne Inline-Styles auskommt (Content-Security-Policy). admin.js setzt sie
 * bei jeder Änderung neu; data-fill/data-stroke nennen den abgeleiteten Wert.
 *
 * @var array<string, string> $d abgeleitete Farben (ColorScheme::derive)
 * @var string $label
 */
$f = static fn (string $key): string => ' fill="' . e($d[$key]) . '" data-fill="' . e($key) . '"';
$s = static fn (string $key): string => ' stroke="' . e($d[$key]) . '" data-stroke="' . e($key) . '"';
?>
<svg class="scheme-preview" viewBox="0 0 360 230" role="img" aria-label="<?= e($label) ?>" data-scheme-preview
     font-family="system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif">
    <rect x="0" y="0" width="360" height="230"<?= $f('bg') ?>/>
    <!-- Kopfleiste -->
    <rect x="0" y="0" width="360" height="30"<?= $f('chrome') ?>/>
    <rect x="9" y="8" width="14" height="14"<?= $f('chrome_accent') ?>/>
    <text x="30" y="20" font-size="11" font-weight="700"<?= $f('chrome_text') ?>>CENX</text>
    <circle cx="300" cy="15" r="5" fill="none" stroke-width="1.5"<?= $s('chrome_muted') ?>/>
    <circle cx="318" cy="15" r="5" fill="none" stroke-width="1.5"<?= $s('chrome_muted') ?>/>
    <text x="352" y="19" font-size="9" text-anchor="end"<?= $f('chrome_text') ?>><?= e(t('Admin')) ?></text>
    <!-- Navigation -->
    <rect x="0" y="30" width="88" height="200"<?= $f('surface') ?>/>
    <line x1="88" y1="30" x2="88" y2="230" stroke-width="1"<?= $s('border') ?>/>
    <text x="12" y="52" font-size="9"<?= $f('text') ?>><?= e(t('Dashboard')) ?></text>
    <rect x="5" y="60" width="78" height="19" rx="2"<?= $f('accent') ?>/>
    <text x="12" y="73" font-size="9" font-weight="600"<?= $f('on_accent') ?>><?= e(t('Nebenstellen')) ?></text>
    <text x="12" y="96" font-size="9"<?= $f('text') ?>><?= e(t('Telefone')) ?></text>
    <text x="12" y="116" font-size="9"<?= $f('text') ?>><?= e(t('Warteschlangen')) ?></text>
    <text x="12" y="136" font-size="9"<?= $f('muted') ?>><?= e(t('Einstellungen')) ?></text>
    <!-- Karte -->
    <rect x="100" y="42" width="248" height="176" rx="2" stroke-width="1"<?= $f('surface') ?><?= $s('border') ?>/>
    <text x="114" y="64" font-size="12" font-weight="700"<?= $f('text') ?>><?= e(t('Nebenstelle')) ?> 101</text>
    <text x="114" y="80" font-size="9"<?= $f('muted') ?>><?= e(t('Anna Huber · Vertrieb')) ?></text>
    <rect x="114" y="90" width="150" height="22" stroke-width="1"<?= $f('surface') ?><?= $s('field_border') ?>/>
    <text x="121" y="105" font-size="9"<?= $f('text') ?>>anna.huber@example.at</text>
    <text x="114" y="130" font-size="9" text-decoration="underline"<?= $f('accent') ?>><?= e(t('Details anzeigen')) ?></text>
    <rect x="114" y="140" width="48" height="15" rx="7"<?= $f('ok_bg') ?>/>
    <text x="138" y="151" font-size="8" font-weight="700" text-anchor="middle"<?= $f('ok') ?>><?= e(t('Online')) ?></text>
    <rect x="168" y="140" width="52" height="15" rx="7"<?= $f('warning_bg') ?>/>
    <text x="194" y="151" font-size="8" font-weight="700" text-anchor="middle"<?= $f('warning') ?>><?= e(t('Warnung')) ?></text>
    <rect x="226" y="140" width="48" height="15" rx="7"<?= $f('error_bg') ?>/>
    <text x="250" y="151" font-size="8" font-weight="700" text-anchor="middle"<?= $f('error') ?>><?= e(t('Fehler')) ?></text>
    <rect x="114" y="172" width="78" height="26" rx="2"<?= $f('accent') ?>/>
    <text x="153" y="189" font-size="10" font-weight="600" text-anchor="middle"<?= $f('on_accent') ?>><?= e(t('Speichern')) ?></text>
    <rect x="200" y="172" width="78" height="26" rx="2" fill="none" stroke-width="1"<?= $s('ink') ?>/>
    <text x="239" y="189" font-size="10" font-weight="600" text-anchor="middle"<?= $f('text') ?>><?= e(t('Abbrechen')) ?></text>
</svg>
