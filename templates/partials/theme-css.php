<?php
/**
 * Farbschema der Anlage (Einstellungen > Farben), nach den Stylesheets der
 * Designs eingebunden, damit es deren Farben überschreibt.
 *
 * @var string|null $themeVersion
 */
if (($themeVersion ?? null) !== null) : ?>
    <link rel="stylesheet" href="/theme.css?v=<?= e($themeVersion) ?>">
<?php endif;
