<?php
/**
 * @var \Cenx\Auth\TwoFactorMode $mode
 * @var list<\Cenx\Auth\TwoFactorMode> $modes
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var int $logoMaxBytes
 * @var string|null $logoVersion
 * @var callable(): string $csrfToken
 * @var \Cenx\View\View $view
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

<section class="card" id="logo">
    <h2><?= e(t('Logo')) ?></h2>
    <div class="logo-preview">
        <img src="/branding/logo<?= $logoVersion !== null ? '?v=' . e($logoVersion) : '' ?>" alt="<?= e(t('Aktuelles Logo')) ?>">
        <p class="muted">
            <?= e($logoVersion !== null
                ? t('Eigenes Logo aktiv. Es wird in der Kopfleiste, auf der Anmeldeseite und als Symbol im Browser-Tab angezeigt.')
                : t('Derzeit wird das Standard-Logo verwendet.')) ?>
        </p>
    </div>
    <?php if ($canEdit) : ?>
        <form method="post" action="/settings/logo" enctype="multipart/form-data" class="form form--narrow">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= e($logoMaxBytes) ?>">
            <label><?= e(t('Neues Logo')) ?>
                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,image/x-icon,.ico,.svg" required>
                <span class="hint"><?= e(t('PNG, JPEG, WebP, GIF, SVG oder ICO, höchstens 1 MB. Am besten quadratisch (z. B. 256 × 256 Pixel), damit es auch als Browser-Icon gut aussieht.')) ?></span>
            </label>
            <button type="submit" class="button button--primary"><?= e(t('Logo hochladen')) ?></button>
        </form>
        <?php if ($logoVersion !== null) : ?>
            <form method="post" action="/settings/logo/delete" class="inline-form"
                  data-confirm="<?= e(t('Eigenes Logo entfernen und wieder das Standard-Logo verwenden?')) ?>">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="link-button link-button--danger"><?= e(t('Standard-Logo wiederherstellen')) ?></button>
            </form>
        <?php endif; ?>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
    <?php endif; ?>
</section>
