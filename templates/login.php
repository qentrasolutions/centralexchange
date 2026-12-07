<?php
/**
 * @var string|null $error
 * @var string $login
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var \Tx9\View\View $view
 * @var \Tx9\I18n\Translator $translator
 * Optional für den Webclient:
 * @var string|null $action
 * @var string|null $subtitle
 * @var string|null $loginLabel
 * @var array{href: string, label: string}|null $switchLink
 */
$action ??= '/login';
$subtitle ??= t('Admin-Webinterface');
$loginLabel ??= t('Benutzername oder E-Mail');
$switchLink ??= ['href' => '/app/login', 'label' => t('Zum Webclient für Benutzer')];
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>"<?= $view->partial('partials/html-attrs', ['context' => 'admin']) ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Anmelden')) ?> · <?= e($appName) ?></title>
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
    <p class="login__subtitle"><?= e($subtitle) ?></p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= e($action) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e($loginLabel) ?></span>
            <input type="text" name="login" value="<?= e($login) ?>" autocomplete="username" required autofocus>
        </label>
        <label>
            <span><?= e(t('Passwort')) ?></span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="button button--primary"><?= e(t('Anmelden')) ?></button>
    </form>
    <p class="login__hint"><a href="<?= e($switchLink['href']) ?>"><?= e($switchLink['label']) ?></a></p>
    <?= $view->partial('partials/language-switch', ['class' => 'login__lang']) ?>
</main>
<?= $view->partial('partials/footer') ?>
</body>
</html>
