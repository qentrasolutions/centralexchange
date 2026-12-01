<?php
/**
 * Tasten eines Sprachmenüs.
 *
 * @var array<string, array{choice: string, number: string}>|null $value
 * @var array<string, array<string, string>> $destinations
 */
$value = is_array($value) ? $value : [];
?>
<fieldset class="ivr-options">
    <legend><?= e(t('Tasten')) ?></legend>
    <p class="hint"><?= e(t('Nicht belegte Tasten führen zur Meldung „ungültige Eingabe“.')) ?></p>
    <?php foreach (\Cenx\Admin\Modules\IvrModule::DIGITS as $digit) : ?>
        <?php $current = $value[$digit] ?? ['choice' => '', 'number' => '']; ?>
        <div class="ivr-options__row" data-destination>
            <span class="ivr-options__digit"><?= e($digit) ?></span>
            <label><span class="visually-hidden"><?= e(t('Ziel für Taste {digit}', ['digit' => $digit])) ?></span>
                <select name="option[<?= e($digit) ?>]" data-destination-type>
                    <option value=""><?= e(t('– nicht belegt –')) ?></option>
                    <?php foreach ($destinations as $group => $options) : ?>
                        <optgroup label="<?= e($group) ?>">
                            <?php foreach ($options as $k => $text) : ?>
                                <option value="<?= e($k) ?>" <?= $k === $current['choice'] ? 'selected' : '' ?>><?= e($text) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <label data-destination-number><span class="visually-hidden"><?= e(t('Externe Rufnummer')) ?></span>
                <input type="text" name="option_number[<?= e($digit) ?>]" value="<?= e($current['number']) ?>"
                       placeholder="<?= e(t('Externe Rufnummer')) ?>" inputmode="tel">
            </label>
        </div>
    <?php endforeach; ?>
</fieldset>
