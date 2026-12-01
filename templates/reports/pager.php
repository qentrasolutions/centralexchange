<?php
/**
 * @var int $page
 * @var int $total
 * @var int $perPage
 * @var array<string, string> $filter
 * @var string $action
 */
$pages = max(1, (int) ceil($total / $perPage));
if ($pages <= 1) {
    return;
}
$link = static fn (int $p): string => $action . '?' . http_build_query($filter + ['page' => $p]);
?>
<nav class="pager" aria-label="<?= e(t('Seiten')) ?>">
    <?php if ($page > 1) : ?><a class="button" href="<?= e($link($page - 1)) ?>">← <?= e(t('Neuere')) ?></a><?php endif; ?>
    <span class="muted"><?= e(t('Seite {page} von {pages}', ['page' => $page, 'pages' => $pages])) ?></span>
    <?php if ($page < $pages) : ?><a class="button" href="<?= e($link($page + 1)) ?>"><?= e(t('Ältere')) ?> →</a><?php endif; ?>
</nav>
