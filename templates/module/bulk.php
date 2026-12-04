<?php
/**
 * Leiste für Sammelaktionen über markierte Zeilen. Die Kästchen in der Tabelle
 * gehören per form="…" zu diesem Formular (die Zeilen haben eigene Formulare).
 * Zeilen mit data-bulk-cat lassen sich nach Kategorie auf einmal markieren
 * (admin.js baut daraus die Auswahl „Markieren …“).
 *
 * @var string $formId
 * @var string $action URL
 * @var array<string, string> $actions Schlüssel => Beschriftung
 * @var array<string, string> $confirms Schlüssel => Rückfrage
 * @var callable(): string $csrfToken
 */
?>
<form id="<?= e($formId) ?>" method="post" action="<?= e($action) ?>" class="bulk" data-bulk hidden>
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <label class="bulk__mark">
        <span class="visually-hidden"><?= e(t('Markieren')) ?></span>
        <select data-bulk-mark>
            <option value=""><?= e(t('Markieren …')) ?></option>
            <option value="*"><?= e(t('Alle')) ?></option>
            <option value="-"><?= e(t('Keine')) ?></option>
        </select>
    </label>
    <span class="bulk__count muted" data-bulk-count aria-live="polite"><?= e(t('{count} markiert', ['count' => 0])) ?></span>
    <label class="bulk__action">
        <span class="visually-hidden"><?= e(t('Aktion')) ?></span>
        <select name="action" data-bulk-action required>
            <option value=""><?= e(t('Aktion für markierte …')) ?></option>
            <?php foreach ($actions as $key => $label) : ?>
                <option value="<?= e($key) ?>" data-confirm="<?= e($confirms[$key] ?? '') ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit" class="button" data-bulk-submit disabled><?= e(t('Ausführen')) ?></button>
</form>
