<?php
/**
 * @var string $active
 */
$tabs = [
    '/settings' => t('Allgemein'),
    '/settings/feature-codes' => t('Funktionscodes'),
    '/settings/network' => t('Netzwerk und Server-Firewall'),
    '/settings/certificate' => t('Zertifikat'),
    '/settings/meetings' => t('Videokonferenzen'),
];
?>
<nav class="tabs" aria-label="<?= e(t('Bereiche der Einstellungen')) ?>">
    <?php foreach ($tabs as $path => $label) : ?>
        <a href="<?= e($path) ?>" <?= $path === $active ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
