<?php
/**
 * @var string $active
 */
$tabs = array_map(t(...), \Cenx\Navigation\AdminNavigation::settingsTabs());
?>
<nav class="tabs" aria-label="<?= e(t('Bereiche der Einstellungen')) ?>">
    <?php foreach ($tabs as $path => $label) : ?>
        <a href="<?= e($path) ?>" <?= $path === $active ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
