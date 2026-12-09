<?php
/**
 * Geschäftszeiten je Wochentag: Öffnungszeiten und Pausen (wie bei 3CX).
 * Ohne JavaScript stehen die Zeitspannen als Textfelder da; admin.js macht
 * daraus je Tag eine Kurzfassung mit „Festlegen“ und einem Dialog.
 *
 * @var array{hours?: array<int, string>, breaks?: array<int, string>}|null $value
 * @var array<int, string> $dayLabels
 */
$value = is_array($value) ? $value : [];
$groups = [
    'hours' => [
        'title' => t('Öffnungszeiten'),
        'empty' => t('geschlossen'),
        'dialog' => static fn (string $day): string => t('Öffnungszeiten am {day}', ['day' => $day]),
    ],
    'breaks' => [
        'title' => t('Pausen'),
        'empty' => t('keine Pause'),
        'dialog' => static fn (string $day): string => t('Pausen am {day}', ['day' => $day]),
    ],
];
?>
<div class="bh" data-business-hours>
    <p class="hint"><?= e(t('Außerhalb der Öffnungszeiten und während der Pausen gilt geschlossen: Anrufe gehen dann an das Ziel außerhalb der Geschäftszeiten der eingehenden Regel bzw. des SIP-Trunks.')) ?></p>
    <?php foreach ($groups as $key => $group) : ?>
        <fieldset class="bh__group">
            <legend><?= e($group['title']) ?></legend>
            <div class="bh__days">
                <?php foreach ($dayLabels as $day => $label) : ?>
                    <?php $ranges = (string) (($value[$key] ?? [])[$day] ?? ''); ?>
                    <div class="bh__day" data-bh-day data-bh-label="<?= e($label) ?>"
                         data-bh-empty="<?= e($group['empty']) ?>" data-bh-title="<?= e($group['dialog']($label)) ?>">
                        <label class="bh__name" for="bh-<?= e($key . '-' . $day) ?>"><?= e($label) ?></label>
                        <input type="text" class="bh__input" id="bh-<?= e($key . '-' . $day) ?>"
                               name="<?= e($key) ?>[<?= e($day) ?>]" value="<?= e($ranges) ?>"
                               placeholder="<?= e($group['empty']) ?>" data-bh-input>
                        <span class="bh__summary" data-bh-summary hidden></span>
                        <button type="button" class="link-button bh__edit" data-bh-edit hidden><?= e(t('Festlegen')) ?></button>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>
    <p class="hint" data-bh-nojs><?= e(t('Zeitspannen durch Komma getrennt, z. B. 08:00-12:00, 13:00-17:00. Leer = geschlossen bzw. keine Pause.')) ?></p>

    <dialog class="bh-dialog" data-bh-dialog aria-labelledby="bh-dialog-title">
        <div class="bh-dialog__form">
            <h3 id="bh-dialog-title" data-bh-dialog-title></h3>
            <ol class="bh-dialog__ranges" data-bh-ranges></ol>
            <p class="muted" data-bh-ranges-empty></p>
            <p><button type="button" class="button" data-bh-add>+ <?= e(t('Zeitspanne hinzufügen')) ?></button></p>
            <p class="alert alert--error" data-bh-error role="alert" hidden></p>
            <div class="bh-dialog__actions">
                <button type="button" class="button button--primary" data-bh-apply><?= e(t('Übernehmen')) ?></button>
                <button type="button" class="button" data-bh-apply-weekdays><?= e(t('Für Mo–Fr übernehmen')) ?></button>
                <button type="button" class="button" data-bh-cancel><?= e(t('Abbrechen')) ?></button>
            </div>
        </div>
        <template data-bh-range-template>
            <li class="bh-dialog__range">
                <label><span class="visually-hidden"><?= e(t('von')) ?></span><input type="time" data-bh-from></label>
                <span aria-hidden="true">–</span>
                <label><span class="visually-hidden"><?= e(t('bis')) ?></span><input type="time" data-bh-to></label>
                <button type="button" class="button button--small" data-bh-remove aria-label="<?= e(t('Zeitspanne entfernen')) ?>">✕</button>
            </li>
        </template>
    </dialog>
</div>
