<?php
/**
 * Formular eines Verwaltungsbereichs. Mit formTabs() stehen die Abschnitte in
 * Reitern; ohne JavaScript erscheinen alle Reiter untereinander.
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Admin\Module $module
 * @var array<string, mixed>|null $row
 * @var array<string, mixed> $values
 * @var string|null $error
 * @var bool $canEdit
 * @var string $title
 * @var \Tx9\Auth\User $user
 * @var callable(): string $csrfToken
 * @var array<string, array<string, string>> $destinations
 * @var list<array<string, mixed>> $extensionChoices Nebenstellen (Module::extensionChoices)
 */
$sections = [];
foreach ($module->fields() as $field) {
    $sections[$field->section][] = $field;
}
$tabs = $module->formTabs();
$firstTab = (string) array_key_first($tabs);
$panels = [];
foreach ($sections as $section => $fields) {
    $tab = $tabs === [] ? '' : ($module->sectionTab((string) $section) ?: $firstTab);
    $panels[$tab][$section] = $fields;
}
if ($tabs !== []) {
    // Reihenfolge der Reiter, leere Reiter entfallen
    $panels = array_filter(array_replace(array_fill_keys(array_keys($tabs), []), $panels));
}
$heading = $module->formHeading($row);
$data = get_defined_vars();
?>
<?php if ($tabs !== []) : ?>
    <div class="form-head">
        <h1 class="page-title"><?= e($heading !== '' ? $heading : $title) ?></h1>
        <?php if ($canEdit) : ?>
            <div class="form-head__actions">
                <button type="submit" form="module-form" class="button button--primary"><?= e(t('Speichern')) ?></button>
                <a class="button" href="<?= e($module->path()) ?>"><?= e(t('Abbrechen')) ?></a>
            </div>
        <?php endif; ?>
    </div>
<?php else : ?>
    <h1 class="page-title"><?= e($heading !== '' ? $heading : $title) ?></h1>
<?php endif; ?>
<p><a href="<?= e($module->path()) ?>">← <?= e($module->title()) ?></a></p>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($module->formNotice($row) !== '') : ?>
    <p class="alert alert--warning"><?= e($module->formNotice($row)) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($module->path()) ?>/save" class="form" id="module-form" enctype="multipart/form-data" autocomplete="off"
      <?= $tabs !== [] ? 'data-form-tabs="' . e($module->path() . '#' . ($row['id'] ?? 'neu')) . '"' : '' ?>>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <?php if ($row !== null) : ?>
        <input type="hidden" name="id" value="<?= e($row['id']) ?>">
    <?php endif; ?>
    <?php if ($tabs !== []) : ?>
        <nav class="tabs form-tabs" role="tablist" aria-label="<?= e(t('Bereiche')) ?>">
            <?php foreach (array_keys($panels) as $i => $tab) : ?>
                <a href="#tab-<?= e($tab) ?>" role="tab" id="tab-link-<?= e($tab) ?>" data-form-tab="<?= e($tab) ?>"
                   aria-controls="tab-<?= e($tab) ?>" <?= $i === 0 ? 'aria-current="page" aria-selected="true"' : 'aria-selected="false"' ?>><?= e($tabs[$tab]) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <?php foreach ($panels as $tab => $tabSections) : ?>
            <?php if ($tabs !== []) : ?>
                <div class="form-tab" id="tab-<?= e($tab) ?>" role="tabpanel" aria-labelledby="tab-link-<?= e($tab) ?>" data-form-panel="<?= e($tab) ?>">
            <?php endif; ?>
            <?php foreach ($tabSections as $section => $fields) : ?>
                <?php
                $locked = $module->sectionLocked((string) $section, $user);
                $shownWith = $module->sectionShownWith((string) $section);
                ?>
                <section class="card" <?= $shownWith !== '' ? 'data-shown-with="' . e($shownWith) . '"' : '' ?>>
                    <?php if ($section !== '') : ?>
                        <h2><?= e($section) ?></h2>
                    <?php endif; ?>
                    <?php if ($locked !== '' && $canEdit) : ?>
                        <p class="hint"><?= e($locked) ?></p>
                    <?php endif; ?>
                    <fieldset class="form-section" <?= $locked !== '' ? 'disabled' : '' ?>>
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
                    </fieldset>
                </section>
            <?php endforeach; ?>
            <?php if ($tabs !== []) : ?>
                </div>
            <?php endif; ?>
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

<?php $formExtra = $module->formExtra($row, $user); ?>
<?php if ($formExtra !== null) : ?>
    <?= $view->partial($formExtra[0], $formExtra[1] + ['csrfToken' => $csrfToken, 'canEdit' => $canEdit]) ?>
<?php endif; ?>
