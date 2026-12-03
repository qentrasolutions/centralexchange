<?php
/**
 * Follow-Me-Ziele einer Nebenstelle: Nummer und Klingeldauer je Zeile.
 *
 * @var \Cenx\Admin\Field $field
 * @var list<array{number: string, ring_seconds: int|string}>|null $value
 */
$entries = is_array($value) ? array_values($value) : [];
?>
<fieldset class="followme">
    <legend><?= e($field->label) ?></legend>
    <p class="hint"><?= e(t('Zuerst klingeln die eigenen Geräte, danach (oder gleichzeitig) diese Ziele. Interne Nebenstelle oder externe Nummer mit Amtsholung, z. B. 00664…')) ?></p>
    <?php for ($i = 0; $i < \Cenx\Telephony\FollowMe::MAX_ENTRIES; $i++) : ?>
        <?php $entry = $entries[$i] ?? ['number' => '', 'ring_seconds' => '']; ?>
        <div class="followme__row">
            <span class="followme__pos"><?= e($i + 1) ?>.</span>
            <label><span class="visually-hidden"><?= e(t('Ziel {nr}', ['nr' => $i + 1])) ?></span>
                <input type="text" name="followme_number[<?= e($i) ?>]" value="<?= e($entry['number']) ?>"
                       placeholder="<?= e(t('Nummer oder Nebenstelle')) ?>" inputmode="tel" maxlength="32">
            </label>
            <label><span class="visually-hidden"><?= e(t('Klingeldauer in Sekunden')) ?></span>
                <input type="number" name="followme_seconds[<?= e($i) ?>]" value="<?= e($entry['ring_seconds']) ?>"
                       min="<?= e(\Cenx\Telephony\FollowMe::MIN_SECONDS) ?>" max="<?= e(\Cenx\Telephony\FollowMe::MAX_SECONDS) ?>"
                       placeholder="<?= e(\Cenx\Telephony\FollowMe::DEFAULT_SECONDS) ?>">
            </label>
            <span class="muted"><?= e(t('Sek.')) ?></span>
        </div>
    <?php endfor; ?>
</fieldset>
