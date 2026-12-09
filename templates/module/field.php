<?php
/**
 * Ein Formularfeld (siehe Tx9\Admin\Field).
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Admin\Field $field
 * @var \Tx9\Admin\Module $module
 * @var array<string, mixed> $values
 * @var array<string, mixed>|null $row
 * @var array<string, array<string, string>> $destinations
 * @var list<array<string, mixed>> $extensionChoices Nebenstellen (Module::extensionChoices)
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
    <?php
    // Nebenstellen als Liste zum Ankreuzen: Suche, Abteilung/Gruppe, Alle/Keine.
    // ordered = false (z. B. Durchsagen): keine Reihenfolge, alle gleichzeitig.
    $ordered = ($field->options['ordered'] ?? true) !== false;
    $selected = is_array($value) ? array_values(array_map('intval', $value)) : [];
    $departments = [];
    $groupNames = [];
    foreach ($extensionChoices as $ext) {
        if (($ext['department'] ?? '') !== '') {
            $departments[$ext['department']] = true;
        }
        foreach ($ext['groups'] ?? [] as $g) {
            $groupNames[$g] = true;
        }
    }
    ksort($departments, SORT_NATURAL | SORT_FLAG_CASE);
    ksort($groupNames, SORT_NATURAL | SORT_FLAG_CASE);
    ?>
    <fieldset class="members members--picker form-grid__wide" data-members
              data-count-text="<?= e(t('{count} von {total} ausgewählt')) ?>">
        <legend><?= e($field->label) ?></legend>
        <?= $hint ?>
        <?php if ($extensionChoices === []) : ?>
            <p class="muted"><?= e(t('Es gibt noch keine Nebenstellen.')) ?></p>
        <?php else : ?>
            <div class="members__tools">
                <input type="search" data-members-search placeholder="<?= e(t('Nummer oder Name suchen')) ?>"
                       aria-label="<?= e(t('Nebenstellen durchsuchen')) ?>">
                <?php if ($departments !== [] || $groupNames !== []) : ?>
                    <select data-members-filter aria-label="<?= e(t('Nach Abteilung oder Gruppe filtern')) ?>">
                        <option value=""><?= e(t('Alle Abteilungen und Gruppen')) ?></option>
                        <?php if ($departments !== []) : ?>
                            <optgroup label="<?= e(t('Abteilungen')) ?>">
                                <?php foreach (array_keys($departments) as $d) : ?>
                                    <option value="d:<?= e(mb_strtolower((string) $d)) ?>"><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($groupNames !== []) : ?>
                            <optgroup label="<?= e(t('Gruppen')) ?>">
                                <?php foreach (array_keys($groupNames) as $g) : ?>
                                    <option value="g:<?= e(mb_strtolower((string) $g)) ?>"><?= e($g) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                <?php endif; ?>
                <label class="check members__only">
                    <input type="checkbox" data-members-only>
                    <span><?= e(t('Nur ausgewählte')) ?></span>
                </label>
                <span class="members__actions">
                    <button type="button" class="button" data-members-all
                            title="<?= e(t('Alle angezeigten Nebenstellen auswählen')) ?>"><?= e(t('Alle')) ?></button>
                    <button type="button" class="button" data-members-none
                            title="<?= e(t('Auswahl der angezeigten Nebenstellen aufheben')) ?>"><?= e(t('Keine')) ?></button>
                </span>
                <span class="members__count" data-members-count aria-live="polite"></span>
            </div>
            <div class="members__table" role="group" aria-label="<?= e($field->label) ?>">
                <?php foreach ($extensionChoices as $ext) : ?>
                    <?php
                    $pos = array_search($ext['id'], $selected, true);
                    $tags = [];
                    if (($ext['department'] ?? '') !== '') {
                        $tags[] = 'd:' . mb_strtolower($ext['department']);
                    }
                    foreach ($ext['groups'] ?? [] as $g) {
                        $tags[] = 'g:' . mb_strtolower($g);
                    }
                    $info = array_values(array_filter([$ext['department'] ?? '', implode(', ', $ext['groups'] ?? [])]));
                    $search = mb_strtolower($ext['number'] . ' ' . $ext['display_name'] . ' ' . implode(' ', $info));
                    ?>
                    <label class="members__item<?= $pos !== false ? ' is-selected' : '' ?>" data-members-item
                           data-search="<?= e($search) ?>" data-tags="<?= e(implode('|', $tags)) ?>">
                        <input type="checkbox" name="<?= e($name) ?>_on[]" value="<?= e($ext['id']) ?>" <?= $pos !== false ? 'checked' : '' ?>>
                        <span class="members__number"><?= e($ext['number']) ?></span>
                        <span class="members__name"><?= e($ext['display_name']) ?></span>
                        <span class="members__info"><?= e(implode(' · ', $info)) ?></span>
                        <?php if ($ordered) : ?>
                            <span class="members__pos"><span class="visually-hidden"><?= e(t('Reihenfolge')) ?></span>
                                <input type="number" min="1" max="999" name="<?= e($name) ?>_pos[<?= e($ext['id']) ?>]"
                                       value="<?= $pos !== false ? e($pos + 1) : '' ?>" placeholder="<?= e(t('Nr.')) ?>"
                                       title="<?= e(t('Reihenfolge')) ?>">
                            </span>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
                <p class="muted members__empty" data-members-empty hidden><?= e(t('Keine Nebenstelle passt zur Suche.')) ?></p>
            </div>
        <?php endif; ?>
    </fieldset>
<?php elseif ($field->type === 'custom') : ?>
    <div class="form-grid__wide">
        <?php // $data sind hier die Werte dieses Teil-Templates, die des Formulars (viewData) stehen in $data['data'] ?>
        <?= $view->partial('module/fields/' . $field->partial, ['field' => $field, 'value' => $value] + $data + (is_array($data['data'] ?? null) ? $data['data'] : [])) ?>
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
