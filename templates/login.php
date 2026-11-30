<?php
/**
 * @var string|null $error
 * @var string $login
 * @var string $appName
 * @var callable(): string $csrfToken
 */
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmelden · <?= e($appName) ?></title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="login">
<main class="login__card">
    <div class="login__brand">
        <span class="brand-mark" aria-hidden="true">cx</span>
        <h1><?= e($appName) ?></h1>
    </div>
    <p class="login__subtitle">Admin-Webinterface</p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span>Benutzername oder E-Mail</span>
            <input type="text" name="login" value="<?= e($login) ?>" autocomplete="username" required autofocus>
        </label>
        <label>
            <span>Passwort</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="button button--primary">Anmelden</button>
    </form>
</main>
</body>
</html>
