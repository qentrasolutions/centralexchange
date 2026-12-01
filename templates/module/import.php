<?php
/**
 * CSV-Import (F-ADM-02).
 *
 * @var \Cenx\Admin\Module $module
 * @var string $columns
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e($module->title()) ?>: <?= e(t('CSV-Import')) ?></h1>
<p><a href="<?= e($module->path()) ?>">← <?= e($module->title()) ?></a></p>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <pre class="alert alert--error prewrap" role="alert"><?= e($error) ?></pre>
<?php endif; ?>
<section class="card">
    <p><?= e(t('Erste Zeile mit den Spaltennamen, Trennzeichen Semikolon oder Komma, UTF-8. Erkannte Spalten:')) ?></p>
    <pre class="output"><?= e($columns) ?></pre>
    <p class="muted"><?= e(t('Der CSV-Export hat dasselbe Format und eignet sich als Vorlage. Bestehende Einträge werden nicht verändert; fehlerhafte Zeilen werden übersprungen und unten aufgelistet.')) ?></p>
    <form method="post" action="<?= e($module->path()) ?>/import" enctype="multipart/form-data" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label><?= e(t('CSV-Datei')) ?>
            <input type="file" name="file" accept=".csv,text/csv" required>
        </label>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Importieren')) ?></button>
        </div>
    </form>
</section>
