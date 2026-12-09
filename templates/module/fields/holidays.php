<?php
/**
 * Eigene Feiertage und Schließtage einer Geschäftszeiten-Gruppe (wie bei 3CX):
 * Liste mit Neu/Ändern/Entfernen, bearbeitet in einem Dialog (admin.js).
 * Gespeichert wird mit dem Formular.
 *
 * @var list<array<string, string>>|null $value
 * @var array<string, string> $promptChoices
 */
$value = is_array($value) ? $value : [];
$fields = ['name', 'date_from', 'date_to', 'time_from', 'time_to', 'yearly', 'prompt_id'];
?>
<div class="holidays" data-holidays data-holidays-next="<?= e(count($value)) ?>">
    <p class="hint"><?= e(t('In diesen Zeiträumen gilt geschlossen, auch während der Öffnungszeiten. Anrufe hören die Ansage des Feiertags (sonst die Feiertagsansage des SIP-Trunks bzw. die Ansage außerhalb der Geschäftszeiten) und gehen an das Ziel außerhalb der Geschäftszeiten.')) ?></p>
    <div class="holidays__toolbar" role="toolbar" aria-label="<?= e(t('Feiertage')) ?>">
        <button type="button" class="button button--primary" data-holiday-add>+ <?= e(t('Neu')) ?></button>
        <button type="button" class="button" data-holiday-edit disabled><?= e(t('Ändern')) ?></button>
        <button type="button" class="button" data-holiday-delete disabled><?= e(t('Entfernen')) ?></button>
    </div>
    <div class="table-wrap">
        <table class="table holidays__table">
            <thead>
            <tr>
                <th scope="col" class="holidays__check"><input type="checkbox" data-holiday-all aria-label="<?= e(t('Alle auswählen')) ?>"></th>
                <th scope="col"><?= e(t('Bezeichnung')) ?></th>
                <th scope="col"><?= e(t('Datum')) ?></th>
                <th scope="col"><?= e(t('Uhrzeit')) ?></th>
                <th scope="col"><?= e(t('Jährlich')) ?></th>
                <th scope="col"><?= e(t('Ansage')) ?></th>
            </tr>
            </thead>
            <tbody data-holiday-rows>
            <?php foreach ($value as $i => $holiday) : ?>
                <?php
                try {
                    $shown = \Tx9\Telephony\BusinessHours::describeHoliday([
                        'date_from' => \Tx9\Telephony\BusinessHours::parseDate((string) ($holiday['date_from'] ?? '')),
                        'date_to' => \Tx9\Telephony\BusinessHours::parseDate((string) ($holiday['date_to'] ?? ''))
                            ?? \Tx9\Telephony\BusinessHours::parseDate((string) ($holiday['date_from'] ?? '')),
                        'time_from' => $holiday['time_from'] ?? '',
                        'time_to' => $holiday['time_to'] ?? '',
                        'yearly' => $holiday['yearly'] ?? '0',
                    ]);
                } catch (\Throwable) {
                    $shown = ['date' => (string) ($holiday['date_from'] ?? ''), 'time' => ''];
                }
                ?>
                <tr data-holiday>
                    <td class="holidays__check"><input type="checkbox" data-holiday-select aria-label="<?= e(t('{name} auswählen', ['name' => $holiday['name'] ?? ''])) ?>"></td>
                    <td data-label="<?= e(t('Bezeichnung')) ?>"><button type="button" class="link-button" data-holiday-open data-col="name"><?= e($holiday['name'] ?? '') ?></button>
                        <?php foreach ($fields as $f) : ?>
                            <input type="hidden" name="holidays[<?= e($i) ?>][<?= e($f) ?>]" value="<?= e($holiday[$f] ?? '') ?>" data-holiday-field="<?= e($f) ?>">
                        <?php endforeach; ?>
                    </td>
                    <td data-label="<?= e(t('Datum')) ?>" data-col="date"><?= e($shown['date']) ?></td>
                    <td data-label="<?= e(t('Uhrzeit')) ?>" data-col="time"><?= e($shown['time']) ?></td>
                    <td data-label="<?= e(t('Jährlich')) ?>" data-col="yearly"><?= ($holiday['yearly'] ?? '') === '1' ? e(t('ja')) : e(t('nein')) ?></td>
                    <td data-label="<?= e(t('Ansage')) ?>" data-col="prompt"><?= e(($holiday['prompt_id'] ?? '') !== '' ? ($promptChoices[$holiday['prompt_id']] ?? '–') : $promptChoices['']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="holidays__empty" data-holiday-empty <?= $value === [] ? '' : 'hidden' ?>>
                <td colspan="6" class="muted"><?= e(t('Noch keine eigenen Feiertage oder Schließtage. Mit „Neu“ z. B. Betriebsurlaub oder den 24.12. ab 12:00 eintragen.')) ?></td>
            </tr>
            </tbody>
        </table>
    </div>

    <dialog class="bh-dialog" data-holiday-dialog aria-labelledby="holiday-dialog-title">
        <div class="bh-dialog__form holiday-form">
            <h3 id="holiday-dialog-title" data-holiday-title data-title-new="<?= e(t('Feiertag oder Schließtag eintragen')) ?>"
                data-title-edit="<?= e(t('Feiertag oder Schließtag ändern')) ?>"></h3>
            <label class="holiday-form__wide"><?= e(t('Bezeichnung')) ?>
                <input type="text" maxlength="64" data-h="name" placeholder="<?= e(t('z. B. Betriebsurlaub')) ?>">
            </label>
            <label><?= e(t('Datum (erster Tag)')) ?>
                <input type="date" data-h="date_from">
            </label>
            <label><?= e(t('Bis einschließlich')) ?>
                <input type="date" data-h="date_to">
                <span class="hint"><?= e(t('Leer = nur dieser eine Tag.')) ?></span>
            </label>
            <label class="check holiday-form__wide">
                <input type="checkbox" data-h="allday" checked>
                <span><?= e(t('Ganztägig')) ?></span>
            </label>
            <label data-h-time><?= e(t('Beginn am ersten Tag')) ?>
                <input type="time" data-h="time_from">
            </label>
            <label data-h-time><?= e(t('Ende am letzten Tag')) ?>
                <input type="time" data-h="time_to">
                <span class="hint"><?= e(t('Leer = bis Tagesende.')) ?></span>
            </label>
            <label class="check holiday-form__wide">
                <input type="checkbox" data-h="yearly">
                <span><?= e(t('Jedes Jahr wiederholen')) ?></span>
            </label>
            <label class="holiday-form__wide"><?= e(t('Ansage')) ?>
                <select data-h="prompt_id">
                    <?php foreach ($promptChoices as $id => $name) : ?>
                        <option value="<?= e($id) ?>"><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint"><?= e(t('Ansagen stehen unter Ansagen. Standard: Feiertagsansage des SIP-Trunks oder Ansage außerhalb der Geschäftszeiten.')) ?></span>
            </label>
            <p class="alert alert--error holiday-form__wide" data-holiday-error role="alert" hidden></p>
            <div class="bh-dialog__actions holiday-form__wide">
                <button type="button" class="button button--primary" data-holiday-apply><?= e(t('Übernehmen')) ?></button>
                <button type="button" class="button" data-holiday-cancel><?= e(t('Abbrechen')) ?></button>
            </div>
        </div>
    </dialog>
    <p class="hint"><?= e(t('Änderungen an Zeiten und Feiertagen gelten erst nach „Speichern“.')) ?></p>
</div>
