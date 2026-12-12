<?php
/**
 * Live-Ansicht der Warteschlangen (F-CC-03). Der Inhalt wird alle paar Sekunden
 * über /queues/live?partial=1 neu geladen (admin.js, data-queue-live).
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Admin\Modules\QueuesModule $module
 * @var int $filter
 * @var array<int|string, string> $queueNames
 * @var string|null $notice
 * @var string|null $error
 */
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => '/queues/live']) ?>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="get" action="/queues/live" class="form form--inline filter queue-live__filter">
    <label><?= e(t('Warteschlange')) ?>
        <select name="queue" data-autosubmit>
            <option value="0"><?= e(t('alle')) ?></option>
            <?php foreach ($queueNames as $id => $name) : ?>
                <option value="<?= e((string) $id) ?>" <?= $filter === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <noscript><button type="submit" class="button"><?= e(t('Anzeigen')) ?></button></noscript>
    <span class="muted queue-live__hint"><?= e(t('Aktualisiert sich alle 3 Sekunden.')) ?></span>
</form>

<div data-queue-live="/queues/live?partial=1<?= $filter > 0 ? '&amp;queue=' . e((string) $filter) : '' ?>" aria-live="polite">
    <?= $view->partial('queues/live-content', get_defined_vars()) ?>
</div>
