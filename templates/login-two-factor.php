<?php
/**
 * @var string|null $error
 * @var string $appName
 * @var callable(): string $csrfToken
 */
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bestätigung · <?= e($appName) ?></title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="login">
<main class="login__card">
    <div class="login__brand">
        <span class="brand-mark" aria-hidden="true">cx</span>
        <h1><?= e($appName) ?></h1>
    </div>
    <p class="login__subtitle">Bitte den 6-stelligen Code aus der Authenticator-App eingeben.</p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login/two-factor" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span>Code</span>
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="12" required autofocus>
        </label>
        <button type="submit" class="button button--primary">Bestätigen</button>
    </form>
    <p class="login__hint">Kein Zugriff auf das Handy? Einen der Wiederherstellungscodes eingeben (Format abcd-efgh).</p>
    <p class="login__hint"><a href="/login">Zurück zur Anmeldung</a></p>
</main>
</body>
</html>
