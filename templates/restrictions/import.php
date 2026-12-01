<?php
/**
 * Sperrliste importieren (CSV oder einfache Liste).
 *
 * @var \Cenx\View\View $view
 * @var \Cenx\Admin\Modules\BlockedNumbersModule $module
 * @var array<string, string> $directions
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => $module->path()]) ?>
<p><a href="<?= e($module->path()) ?>">← <?= e(t('Sperrliste')) ?></a></p>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <pre class="alert alert--error prewrap" role="alert"><?= e($error) ?></pre>
<?php endif; ?>
<section class="card">
    <h2><?= e(t('Sperrliste importieren')) ?></h2>
    <p><?= e(t('Eine Datei hochladen oder Nummern einfügen. Erkannt werden:')) ?></p>
    <ul class="muted">
        <li><?= e(t('CSV mit Kopfzeile, Trennzeichen Semikolon oder Komma: number;direction;description (wie der Export, auch Rufnummer;Richtung;Grund)')) ?></li>
        <li><?= e(t('Einfache Liste: eine Nummer pro Zeile, optional mit Grund nach einem Semikolon. Zeilen mit # werden übersprungen.')) ?></li>
    </ul>
    <form method="post" action="/blocked-numbers/import" enctype="multipart/form-data" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <div class="form-grid">
            <label><?= e(t('Datei (CSV oder Text)')) ?>
                <input type="file" name="file" accept=".csv,.txt,text/csv,text/plain">
            </label>
            <label><?= e(t('Sperren, wenn in der Datei nicht angegeben')) ?>
                <select name="direction">
                    <?php foreach ($directions as $value => $label) : ?>
                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-grid__wide"><?= e(t('oder Nummern einfügen')) ?>
                <textarea name="numbers" rows="8" placeholder="+43 664 1234567; Werbeanrufe&#10;0900123456&#10;anonym"></textarea>
            </label>
            <label class="check form-grid__wide">
                <input type="checkbox" name="update" value="1">
                <span><?= e(t('Vorhandene Nummern mit Richtung und Grund aus der Datei überschreiben')) ?></span>
            </label>
        </div>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Importieren')) ?></button>
            <a class="button" href="/blocked-numbers/export"><?= e(t('Aktuelle Liste exportieren')) ?></a>
        </div>
    </form>
</section>
