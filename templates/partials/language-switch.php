<?php
/**
 * Sprachauswahl (F-ADM-08). Ohne JavaScript per Knopf, mit JavaScript sofort.
 *
 * @var \Cenx\I18n\Translator $translator
 * @var string $class
 * @var array<string, string> $keep Query-Parameter, die erhalten bleiben (z. B. Token)
 */
?>
<form method="get" class="<?= e($class ?? 'lang-switch') ?>" data-lang-switch>
    <?php foreach ($keep ?? [] as $name => $value) : ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
    <?php endforeach; ?>
    <label>
        <span class="visually-hidden"><?= e(t('Sprache')) ?></span>
        <select name="lang" class="topbar__lang" title="<?= e(t('Sprache')) ?>">
            <?php foreach ($translator->available() as $code => $name) : ?>
                <option value="<?= e($code) ?>" <?= $code === $translator->locale() ? 'selected' : '' ?>
                        lang="<?= e($code) ?>"><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <noscript><button type="submit" class="button"><?= e(t('Wechseln')) ?></button></noscript>
</form>
