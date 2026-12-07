<?php
/**
 * @var string|null $error
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var \Tx9\View\View $view
 * @var \Tx9\I18n\Translator $translator
 * @var string|null $action Ziel des Formulars (Admin oder Webclient)
 */
$action ??= '/login/two-factor';
$back = str_starts_with($action, '/app/') ? '/app/login' : '/login';
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>"<?= $view->partial('partials/html-attrs', ['context' => 'admin']) ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Bestätigung')) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon') ?>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/admin.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/modern-admin.css')) ?>">
    <?= $view->partial('partials/theme-css') ?>
    <script src="<?= e(asset('/assets/js/admin.js')) ?>" defer></script>
</head>
<body class="login">
<main class="login__card">
    <div class="login__brand">
        <?= $view->partial('partials/brand', ['on' => 'surface']) ?>
        <h1 class="<?= ($branding['showTitle'] ?? true) ? '' : 'visually-hidden' ?>"><?= e($appName) ?></h1>
    </div>
    <p class="login__subtitle"><?= e(t('Bitte den 6-stelligen Code aus der Authenticator-App eingeben.')) ?></p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= e($action) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e(t('Code')) ?></span>
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="12" required autofocus>
        </label>
        <button type="submit" class="button button--primary"><?= e(t('Bestätigen')) ?></button>
    </form>
    <p class="login__hint"><?= e(t('Kein Zugriff auf das Handy? Einen der Wiederherstellungscodes eingeben (Format abcd-efgh).')) ?></p>
    <p class="login__hint"><a href="<?= e($back) ?>"><?= e(t('Zurück zur Anmeldung')) ?></a></p>
</main>
<?= $view->partial('partials/footer') ?>
</body>
</html>
