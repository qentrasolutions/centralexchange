<?php
/**
 * Bürozeiten je Wochentag.
 *
 * @var array<int, string>|null $value
 * @var array<int, string> $dayLabels
 */
$value = is_array($value) ? $value : [];
?>
<fieldset class="hours">
    <legend><?= e(t('Bürozeiten')) ?></legend>
    <p class="hint"><?= e(t('Zeitspannen durch Komma getrennt, z. B. 08:00-12:00, 13:00-17:00. Leer = geschlossen.')) ?></p>
    <?php foreach ($dayLabels as $day => $label) : ?>
        <label class="hours__row">
            <span><?= e($label) ?></span>
            <input type="text" name="hours[<?= e($day) ?>]" value="<?= e($value[$day] ?? '') ?>" placeholder="<?= e(t('geschlossen')) ?>">
        </label>
    <?php endforeach; ?>
</fieldset>
