<?php
/**
 * Formular für ein Speicherziel.
 *
 * @var array<string, mixed>|null $target
 * @var string $type
 * @var array{label: string, hint: string, fields: array<string, array<string, mixed>>} $spec
 * @var array<string, string> $values
 * @var string|null $error
 * @var bool $encrypted
 * @var string $title
 * @var callable(): string $csrfToken
 */
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/backup.css')) ?>">
<h1 class="page-title"><?= e($title) ?>: <?= e($spec['label']) ?></h1>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if (!$encrypted) : ?>
    <p class="alert alert--warning">
        <?= t(
            'Zuerst unter {link} eine Passphrase festlegen. Sicherungen verlassen den Server nur verschlüsselt.',
            ['link' => '<a href="/backup#encryption">' . e(t('Verschlüsselung')) . '</a>'],
        ) ?>
    </p>
<?php endif; ?>

<section class="card">
    <p class="muted"><?= e($spec['hint']) ?></p>
    <form method="post" action="/backup/targets/save" class="form form--narrow" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <?php if ($target !== null) : ?>
            <input type="hidden" name="id" value="<?= e($target['id']) ?>">
        <?php endif; ?>
        <label>
            <span><?= e(t('Name')) ?></span>
            <input type="text" name="name" maxlength="64" required value="<?= e($values['name'] ?? '') ?>" placeholder="<?= e(t('z. B. NAS Büro')) ?>">
        </label>
        <?php foreach ($spec['fields'] as $field => $f) : ?>
            <?php $value = $values[$field] ?? ($f['default'] ?? ''); ?>
            <?php if ($f['kind'] === 'internal') : ?>
                <?php continue; ?>
            <?php elseif ($f['kind'] === 'checkbox') : ?>
                <label class="check">
                    <input type="checkbox" name="<?= e($field) ?>" value="1" <?= $value === '1' ? 'checked' : '' ?>>
                    <span><?= e($f['label']) ?></span>
                </label>
            <?php else : ?>
                <label>
                    <span><?= e($f['label']) ?><?= isset($f['help']) ? ' <small class="muted">(' . e($f['help']) . ')</small>' : '' ?></span>
                    <?php if ($f['kind'] === 'secret') : ?>
                        <input type="password" name="<?= e($field) ?>" autocomplete="new-password"
                            <?= ($f['required'] ?? false) && $target === null ? 'required' : '' ?>
                            placeholder="<?= $target !== null ? e(t('unverändert lassen')) : '' ?>">
                    <?php else : ?>
                        <input type="<?= $f['kind'] === 'number' ? 'number' : 'text' ?>" name="<?= e($field) ?>"
                               value="<?= e($value) ?>" placeholder="<?= e($f['placeholder'] ?? '') ?>"
                            <?= ($f['required'] ?? false) ? 'required' : '' ?>>
                    <?php endif; ?>
                </label>
            <?php endif; ?>
        <?php endforeach; ?>
        <label>
            <span><?= e(t('Aufbewahrung: so viele neueste Sicherungen behalten')) ?></span>
            <input type="number" name="keep_count" min="1" max="1000" required value="<?= e($values['keep_count'] ?? '14') ?>">
        </label>
        <label class="check">
            <input type="checkbox" name="enabled" value="1" <?= ($values['enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
            <span><?= e(t('Aktiv')) ?></span>
        </label>
        <div class="row-actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            <a class="button" href="/backup#targets"><?= e(t('Abbrechen')) ?></a>
        </div>
    </form>
</section>
