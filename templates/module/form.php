<?php
/**
 * Formular eines Verwaltungsbereichs.
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Admin\Module $module
 * @var array<string, mixed>|null $row
 * @var array<string, mixed> $values
 * @var string|null $error
 * @var bool $canEdit
 * @var string $title
 * @var callable(): string $csrfToken
 * @var array<string, array<string, string>> $destinations
 * @var list<array<string, mixed>> $extensionChoices Nebenstellen (Module::extensionChoices)
 */
$sections = [];
foreach ($module->fields() as $field) {
    $sections[$field->section][] = $field;
}
$data = get_defined_vars();
?>
<h1 class="page-title"><?= e($title) ?></h1>
<p><a href="<?= e($module->path()) ?>">← <?= e($module->title()) ?></a></p>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($module->formNotice($row) !== '') : ?>
    <p class="alert alert--warning"><?= e($module->formNotice($row)) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($module->path()) ?>/save" class="form" enctype="multipart/form-data" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <?php if ($row !== null) : ?>
        <input type="hidden" name="id" value="<?= e($row['id']) ?>">
    <?php endif; ?>
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <?php foreach ($sections as $section => $fields) : ?>
            <section class="card">
                <?php if ($section !== '') : ?>
                    <h2><?= e($section) ?></h2>
                <?php endif; ?>
                <div class="form-grid">
                    <?php foreach ($fields as $field) : ?>
                        <?= $view->partial('module/field', [
                            'field' => $field,
                            'module' => $module,
                            'values' => $values,
                            'row' => $row,
                            'destinations' => $destinations ?? [],
                            'extensionChoices' => $extensionChoices ?? [],
                            'data' => $data,
                        ]) ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </fieldset>
    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            <a class="button" href="<?= e($module->path()) ?>"><?= e(t('Abbrechen')) ?></a>
        </div>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Administratoren können das ändern.')) ?></p>
    <?php endif; ?>
</form>
