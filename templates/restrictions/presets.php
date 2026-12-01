<?php
/**
 * Vorlagen und Länder für zentrale Anrufbeschränkungen.
 *
 * @var \Cenx\View\View $view
 * @var \Cenx\Admin\Modules\CallRestrictionsModule $module
 * @var array<string, array{name: string, description: string, prefixes: list<string>}> $presets
 * @var array<string, string> $countries Vorwahlen => Name
 * @var array<string, true> $used
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => $module->path()]) ?>
<p><a href="<?= e($module->path()) ?>">← <?= e(t('Beschränkungen')) ?></a></p>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="/call-restrictions/presets" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <section class="card">
        <h2><?= e(t('Vorlagen')) ?></h2>
        <p class="muted"><?= e(t('Jede Vorlage wird als eigener Eintrag angelegt und lässt sich danach anpassen, abschalten oder mit Ausnahmen versehen.')) ?></p>
        <?php foreach ($presets as $key => $preset) : ?>
            <label class="check">
                <input type="checkbox" name="preset[]" value="<?= e($key) ?>" <?= isset($used[$key]) ? 'checked disabled' : '' ?>>
                <span>
                    <strong><?= e($preset['name']) ?></strong>
                    <?php if (isset($used[$key])) : ?><span class="badge"><?= e(t('angelegt')) ?></span><?php endif; ?>
                    <br><span class="muted"><?= e($preset['description']) ?></span>
                </span>
            </label>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2><?= e(t('Länder')) ?></h2>
        <p class="muted"><?= e(t('Gespräche in die ausgewählten Länder werden gesperrt, je Land ein Eintrag. Inlandsgespräche sind nie betroffen.')) ?></p>
        <label><span class="visually-hidden"><?= e(t('Land suchen')) ?></span>
            <input type="search" placeholder="<?= e(t('Land suchen …')) ?>" data-filter="#country-list">
        </label>
        <div class="members__list country-list" id="country-list">
            <?php foreach ($countries as $codes => $name) : ?>
                <?php $key = 'country:' . $codes; ?>
                <label class="check" data-filter-text="<?= e(mb_strtolower($name) . ' +' . str_replace(',', ' +', $codes)) ?>">
                    <input type="checkbox" name="country[]" value="<?= e($codes) ?>" <?= isset($used[$key]) ? 'checked disabled' : '' ?>>
                    <span><?= e($name) ?> <span class="muted">+<?= e(str_replace(',', ', +', $codes)) ?></span></span>
                </label>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="form__actions">
        <button type="submit" class="button button--primary"><?= e(t('Ausgewählte sperren')) ?></button>
        <a class="button" href="<?= e($module->path()) ?>"><?= e(t('Abbrechen')) ?></a>
    </div>
</form>
