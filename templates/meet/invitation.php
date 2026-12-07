<?php
/**
 * Einladung zu einer Videokonferenz für Gäste (und Kolleginnen und Kollegen
 * mit Link). Name eingeben, dann öffnet sich das Meeting im Browser.
 *
 * @var array{title: string}|null $meeting
 * @var string $code
 * @var string $name
 * @var string|null $error
 * @var string|null $logoVersion
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var \Tx9\View\View $view
 * @var \Tx9\I18n\Translator $translator
 */
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meeting['title'] ?? t('Videokonferenz')) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon') ?>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/admin.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/meet.css')) ?>">
</head>
<body class="login">
<main class="login__card">
    <div class="login__brand">
        <?= $view->partial('partials/brand', ['on' => 'surface']) ?>
        <h1 class="<?= ($branding['showTitle'] ?? true) ? '' : 'visually-hidden' ?>"><?= e($appName) ?></h1>
    </div>
    <?php if ($meeting !== null) : ?>
        <p class="login__subtitle"><?= e(t('Einladung zur Videokonferenz')) ?></p>
        <h2 class="meet-invite__title"><?= e($meeting['title']) ?></h2>
    <?php endif; ?>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($meeting !== null) : ?>
        <form method="post" action="/meet/join" class="form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="code" value="<?= e($code) ?>">
            <label>
                <span><?= e(t('Ihr Name')) ?></span>
                <input type="text" name="name" value="<?= e($name) ?>" maxlength="60" autocomplete="name" required autofocus>
            </label>
            <button type="submit" class="button button--primary"><?= e(t('Meeting beitreten')) ?></button>
        </form>
        <p class="login__hint"><?= e(t('Im nächsten Schritt fragt der Browser nach Kamera und Mikrofon.')) ?></p>
    <?php endif; ?>
    <?= $view->partial('partials/language-switch', ['class' => 'login__lang']) ?>
</main>
<?= $view->partial('partials/footer') ?>
</body>
</html>
