<?php
/**
 * @var string|null $error
 * @var string $login
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var \Cenx\View\View $view
 * @var \Cenx\I18n\Translator $translator
 */
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Anmelden')) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon', ['logoVersion' => $logoVersion ?? null]) ?>
    <link rel="stylesheet" href="/assets/css/admin.css">
    <script src="/assets/js/admin.js" defer></script>
</head>
<body class="login">
<main class="login__card">
    <div class="login__brand">
        <?= $view->partial('partials/brand', ['logoVersion' => $logoVersion ?? null]) ?>
        <h1><?= e($appName) ?></h1>
    </div>
    <p class="login__subtitle"><?= e(t('Admin-Webinterface')) ?></p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e(t('Benutzername oder E-Mail')) ?></span>
            <input type="text" name="login" value="<?= e($login) ?>" autocomplete="username" required autofocus>
        </label>
        <label>
            <span><?= e(t('Passwort')) ?></span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="button button--primary"><?= e(t('Anmelden')) ?></button>
    </form>
    <?= $view->partial('partials/language-switch', ['class' => 'login__lang']) ?>
</main>
<?= $view->partial('partials/footer') ?>
</body>
</html>
