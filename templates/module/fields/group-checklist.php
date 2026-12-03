<?php
/**
 * Gruppen zum Ankreuzen (z. B. Ausnahmen einer Anrufbeschränkung).
 *
 * @var \Cenx\Admin\Field $field
 * @var list<int>|null $value
 * @var \Cenx\Admin\Modules\CallRestrictionsModule|\Cenx\Admin\Modules\ExtensionsModule $module
 */
$selected = is_array($value) ? $value : [];
$groupChoices = $module->groupChoices();
?>
<fieldset class="members">
    <legend><?= e($field->label) ?></legend>
    <?php if ($groupChoices === []) : ?>
        <p class="muted"><?= e(t('Es gibt noch keine Gruppen.')) ?></p>
    <?php else : ?>
        <p class="hint"><?= e($field->hint !== '' ? $field->hint : t('Alle Mitglieder dieser Gruppen dürfen trotzdem wählen.')) ?></p>
        <div class="members__list">
            <?php foreach ($groupChoices as $id => $name) : ?>
                <label class="check">
                    <input type="checkbox" name="<?= e($field->name) ?>[]" value="<?= e($id) ?>" <?= in_array($id, $selected, true) ? 'checked' : '' ?>>
                    <span><?= e($name) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</fieldset>
