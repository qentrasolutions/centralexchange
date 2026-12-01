<?php
/**
 * @var array<string, string> $tabs Pfad => Text
 * @var string $active
 */
if ($tabs === []) {
    return;
}
?>
<nav class="tabs" aria-label="<?= e(t('Bereiche')) ?>">
    <?php foreach ($tabs as $path => $label) : ?>
        <a href="<?= e($path) ?>" <?= $path === $active ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
