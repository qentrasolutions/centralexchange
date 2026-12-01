<?php
/**
 * Browser-Icon: das eigene Logo, falls hochgeladen, sonst das Standard-Icon.
 *
 * @var string|null $logoVersion
 */
$logoVersion ??= null;
?>
<?php if ($logoVersion !== null) : ?>
    <link rel="icon" href="/branding/logo?v=<?= e($logoVersion) ?>">
    <link rel="apple-touch-icon" href="/branding/logo?v=<?= e($logoVersion) ?>">
<?php else : ?>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
<?php endif; ?>
