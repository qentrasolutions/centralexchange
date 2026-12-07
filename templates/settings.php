<?php
/**
 * @var \Tx9\Auth\TwoFactorMode $mode
 * @var list<\Tx9\Auth\TwoFactorMode> $modes
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 * @var \Tx9\View\View $view
 */
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Sicherheit')) ?></h2>
    <form method="post" action="/settings/security" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <fieldset class="radios" <?= $canEdit ? '' : 'disabled' ?>>
            <legend><?= e(t('Zwei-Faktor-Anmeldung')) ?></legend>
            <?php foreach ($modes as $option) : ?>
                <label class="radio">
                    <input type="radio" name="two_factor_mode" value="<?= e($option->value) ?>"
                        <?= $option === $mode ? 'checked' : '' ?>>
                    <span><?= e($option->label()) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <p class="muted">
            <?= e(t('Das Lastenheft (NF-SEC-04) sieht den zweiten Faktor für Administratoren als Pflicht vor. Ausschalten nur, wenn das Webinterface ausschließlich im internen Netz erreichbar ist.')) ?>
        </p>
        <?php if ($canEdit) : ?>
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
        <?php else : ?>
            <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
        <?php endif; ?>
    </form>
</section>

<p class="muted"><?= e(t('Logo, Name und Inhalt der Kopfleiste stehen jetzt unter')) ?> <a href="/settings/branding"><?= e(t('Logo und Kopfleiste')) ?></a>.</p>
