<?php
/**
 * Ein Formularfeld (siehe Cenx\Admin\Field).
 *
 * @var \Cenx\View\View $view
 * @var \Cenx\Admin\Field $field
 * @var \Cenx\Admin\Module $module
 * @var array<string, mixed> $values
 * @var array<string, mixed>|null $row
 * @var array<string, array<string, string>> $destinations
 * @var list<array{id: int, number: string, display_name: string}> $extensionChoices
 * @var array<string, mixed> $data
 */
$name = $field->name;
$value = $values[$name] ?? '';
$id = 'f-' . $name;
$required = $field->required ? 'required' : '';
$hint = $field->hint !== '' ? '<span class="hint">' . e($field->hint) . '</span>' : '';
?>
<?php if ($field->type === 'checkbox') : ?>
    <label class="check form-grid__wide">
        <input type="checkbox" name="<?= e($name) ?>" value="1" <?= (string) $value === '1' ? 'checked' : '' ?>>
        <span><?= e($field->label) ?></span>
        <?= $hint ?>
    </label>
<?php elseif ($field->type === 'textarea') : ?>
    <label class="form-grid__wide"><?= e($field->label) ?>
        <textarea name="<?= e($name) ?>" rows="4" <?= $required ?> placeholder="<?= e($field->placeholder) ?>"><?= e($value) ?></textarea>
        <?= $hint ?>
    </label>
<?php elseif ($field->type === 'select') : ?>
    <label><?= e($field->label) ?>
        <select name="<?= e($name) ?>" <?= $required ?>>
            <?php foreach ($field->options as $key => $option) : ?>
                <?php if (is_array($option)) : ?>
                    <optgroup label="<?= e($key) ?>">
                        <?php foreach ($option as $k => $text) : ?>
                            <option value="<?= e($k) ?>" <?= (string) $k === (string) $value ? 'selected' : '' ?>><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php else : ?>
                    <option value="<?= e($key) ?>" <?= (string) $key === (string) $value ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endif; ?>
            <?php endforeach; ?>
        </select>
        <?= $hint ?>
    </label>
<?php elseif ($field->type === 'destination') : ?>
    <div class="destination form-grid__wide" data-destination>
        <label><?= e($field->label) ?>
            <select name="<?= e($name) ?>" data-destination-type>
                <?php foreach ($destinations as $group => $options) : ?>
                    <optgroup label="<?= e($group) ?>">
                        <?php foreach ($options as $k => $text) : ?>
                            <option value="<?= e($k) ?>" <?= $k === $value ? 'selected' : '' ?>><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <?= $hint ?>
        </label>
        <label data-destination-number><?= e(t('Externe Rufnummer')) ?>
            <input type="text" name="<?= e($name) ?>_number" value="<?= e($values[$name . '_number'] ?? '') ?>"
                   placeholder="<?= e(t('z. B. 0664 1234567')) ?>" inputmode="tel">
        </label>
    </div>
<?php elseif ($field->type === 'members') : ?>
    <fieldset class="members form-grid__wide">
        <legend><?= e($field->label) ?></legend>
        <?= $hint ?>
        <?php if ($extensionChoices === []) : ?>
            <p class="muted"><?= e(t('Es gibt noch keine Nebenstellen.')) ?></p>
        <?php else : ?>
            <div class="members__list">
                <?php $selected = is_array($value) ? array_values($value) : []; ?>
                <?php foreach ($extensionChoices as $ext) : ?>
                    <?php $pos = array_search($ext['id'], $selected, true); ?>
                    <div class="members__row">
                        <label class="check">
                            <input type="checkbox" name="<?= e($name) ?>_on[]" value="<?= e($ext['id']) ?>" <?= $pos !== false ? 'checked' : '' ?>>
                            <span><?= e($ext['number']) ?> <?= e($ext['display_name']) ?></span>
                        </label>
                        <label class="members__pos"><span class="visually-hidden"><?= e(t('Reihenfolge')) ?></span>
                            <input type="number" min="1" max="999" name="<?= e($name) ?>_pos[<?= e($ext['id']) ?>]"
                                   value="<?= $pos !== false ? e($pos + 1) : '' ?>" placeholder="<?= e(t('Nr.')) ?>">
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </fieldset>
<?php elseif ($field->type === 'custom') : ?>
    <div class="form-grid__wide">
        <?= $view->partial('module/fields/' . $field->partial, ['field' => $field, 'value' => $value] + $data) ?>
    </div>
<?php else : ?>
    <label><?= e($field->label) ?>
        <?php if ($field->type === 'secret') : ?>
            <input type="password" name="<?= e($name) ?>" autocomplete="new-password"
                   <?= $field->required && $row === null ? 'required' : '' ?>
                   placeholder="<?= e($row !== null ? t('unverändert lassen') : $field->placeholder) ?>">
        <?php else : ?>
            <input type="<?= $field->type === 'number' ? 'number' : ($field->type === 'email' ? 'email' : 'text') ?>"
                   name="<?= e($name) ?>" value="<?= e($value) ?>" <?= $required ?>
                   <?= $field->type === 'number' ? 'min="' . e($field->min) . '"' . ($field->max > 0 ? ' max="' . e($field->max) . '"' : '') : '' ?>
                   <?= $field->type !== 'number' && $field->max > 0 ? 'maxlength="' . e($field->max) . '"' : '' ?>
                   placeholder="<?= e($field->placeholder) ?>">
        <?php endif; ?>
        <?= $hint ?>
    </label>
<?php endif; ?>
