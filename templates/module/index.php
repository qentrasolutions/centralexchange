<?php
/**
 * Liste eines Verwaltungsbereichs (F-ADM-01).
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Admin\Module $module
 * @var list<array<string, mixed>> $rows
 * @var string $search
 * @var bool $canEdit
 * @var bool $canCreate
 * @var \Tx9\Auth\User $user
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 * @var string $currentPath
 */
$columns = $module->columns();
$bulkActions = $canEdit ? $module->bulkActions($user) : [];
$bulkForm = 'bulk-' . trim(str_replace('/', '-', $module->path()), '-');
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => $module->path()]) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<?php $top = $module->indexTop($user); ?>
<?php if ($top !== null) : ?>
    <?= $view->partial($top[0], $top[1] + ['csrfToken' => $csrfToken, 'canEdit' => $canEdit]) ?>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <form method="get" action="<?= e($module->path()) ?>" class="form form--inline" role="search">
            <label>
                <span class="visually-hidden"><?= e(t('Suchen')) ?></span>
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('Suchen …')) ?>">
            </label>
            <button type="submit" class="button"><?= e(t('Suchen')) ?></button>
        </form>
        <div class="card__actions">
            <?php foreach ($module->headerLinks($user) as $label => $href) : ?>
                <a class="button" href="<?= e($href) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($canCreate) : ?>
                <a class="button button--primary" href="<?= e($module->path()) ?>/edit"><?= e(t('Neu anlegen')) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($module->description() !== '') : ?>
        <p class="muted"><?= e($module->description()) ?></p>
    <?php endif; ?>

    <?php if ($bulkActions !== [] && $rows !== []) : ?>
        <?= $view->partial('module/bulk', [
            'formId' => $bulkForm,
            'action' => $module->path() . '/bulk',
            'actions' => $bulkActions,
            'confirms' => array_map($module->bulkConfirm(...), array_combine(array_keys($bulkActions), array_keys($bulkActions))),
            'csrfToken' => $csrfToken,
        ]) ?>
    <?php endif; ?>

    <div class="table-scroll">
        <table class="table"<?= $bulkActions !== [] ? ' data-bulk-table="' . e($bulkForm) . '"' : '' ?>>
            <thead>
            <tr>
                <?php if ($bulkActions !== []) : ?>
                    <th scope="col" class="table__select">
                        <input type="checkbox" data-bulk-all aria-label="<?= e(t('Alle markieren')) ?>">
                    </th>
                <?php endif; ?>
                <?php foreach ($columns as $label) : ?>
                    <th scope="col"><?= e($label) ?></th>
                <?php endforeach; ?>
                <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rows === []) : ?>
                <tr><td colspan="<?= count($columns) + ($bulkActions !== [] ? 2 : 1) ?>" class="table__empty">
                    <?= e($search !== '' ? t('Nichts gefunden.') : t('Noch keine Einträge.')) ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) : ?>
                <?php $categories = $bulkActions !== [] ? $module->bulkCategories($row) : []; ?>
                <tr<?= $categories !== [] ? ' data-bulk-cat="' . e((string) json_encode($categories, JSON_UNESCAPED_UNICODE)) . '"' : '' ?>>
                    <?php if ($bulkActions !== []) : ?>
                        <td class="table__select">
                            <input type="checkbox" name="ids[]" value="<?= e($row['id']) ?>" form="<?= e($bulkForm) ?>"
                                   aria-label="<?= e(t('Markieren: {name}', ['name' => $module->cell((string) array_key_first($columns), $row)])) ?>">
                        </td>
                    <?php endif; ?>
                    <?php $first = true; ?>
                    <?php foreach ($columns as $column => $label) : ?>
                        <td>
                            <?php if ($first) : ?>
                                <a href="<?= e($module->path()) ?>/edit?id=<?= e($row['id']) ?>"><?= e($module->cell($column, $row)) ?></a>
                            <?php elseif (($cellLink = $module->cellLink($column, $row)) !== null) : ?>
                                <a href="<?= e($cellLink) ?>" target="_blank" rel="noopener noreferrer"
                                   title="<?= e(t('In neuem Tab öffnen')) ?>"><?= e($module->cell($column, $row)) ?></a>
                            <?php else : ?>
                                <?= e($module->cell($column, $row)) ?>
                            <?php endif; ?>
                        </td>
                        <?php $first = false; ?>
                    <?php endforeach; ?>
                    <td class="table__actions">
                        <?php foreach ($module->rowLinks($row, $user) as $label => $href) : ?>
                            <a href="<?= e($href) ?>"><?= e($label) ?></a>
                        <?php endforeach; ?>
                        <?php if ($canEdit) : ?>
                            <form method="post" action="<?= e($module->path()) ?>/delete" class="inline-form"
                                  data-confirm="<?= e(t('Wirklich löschen?')) ?>">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e($row['id']) ?>">
                                <button type="submit" class="link-button link-button--danger"><?= e(t('Löschen')) ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php $extra = $module->indexExtra($user); ?>
<?php if ($extra !== null) : ?>
    <?= $view->partial($extra[0], $extra[1] + ['csrfToken' => $csrfToken, 'canEdit' => $canEdit]) ?>
<?php endif; ?>
