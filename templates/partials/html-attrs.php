<?php
/**
 * Attribute für <html>: Design (klassisch/modern) und Nachtmodus.
 * Admin-Webinterface und Anmeldung sind ohne Wahl hell, der Webclient folgt
 * dann wie bisher dem Gerät.
 *
 * @var string $context admin oder webclient
 * @var string|null $uiDesign
 * @var string|null $uiTheme light, dark, auto oder null
 */
$theme = $uiTheme ?? null;
if ($theme === null) {
    $theme = ($context ?? 'admin') === 'admin' ? 'light' : 'auto';
}
echo ($uiDesign ?? 'classic') === 'modern' ? ' data-design="modern"' : '';
echo ' data-theme="' . e($theme) . '"';
