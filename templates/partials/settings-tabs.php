<?php
/**
 * @var string $active
 */
$tabs = [
    '/settings' => 'Allgemein',
    '/settings/network' => 'Netzwerk und Firewall',
    '/settings/certificate' => 'Zertifikat',
];
?>
<nav class="tabs" aria-label="Bereiche der Einstellungen">
    <?php foreach ($tabs as $path => $label) : ?>
        <a href="<?= e($path) ?>" <?= $path === $active ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
