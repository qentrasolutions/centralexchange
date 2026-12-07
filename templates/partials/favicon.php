<?php
/**
 * Browser- und Homescreen-Symbol: eigenes Symbol, sonst eigenes Logo, sonst das TX9-Symbol.
 *
 * @var array{iconUrl: string, touchIconUrl: string}|null $branding
 */
$branding ??= null;
?>
<link rel="icon" href="<?= e($branding['iconUrl'] ?? '/favicon.png') ?>">
<link rel="apple-touch-icon" href="<?= e($branding['touchIconUrl'] ?? '/assets/img/app-icon-180.png') ?>">
