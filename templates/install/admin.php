<?php
/**
 * @var string|null $error
 * @var array<string, string> $input
 * @var callable(): string $csrfToken
 */
$mode = $input['two_factor_mode'] ?? 'required_admins';
?>
<section class="card">
    <h1 class="page-title"><?= e(t('Admin-Konto')) ?></h1>
    <p><?= e(t('Mit diesem Konto meldest du dich danach im Webinterface an. Es bekommt die Rolle Systemadministrator.')) ?></p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/install/admin" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label><span><?= e(t('Benutzername')) ?></span>
            <input type="text" name="username" value="<?= e($input['username'] ?? 'admin') ?>" required autocomplete="username"></label>
        <label><span><?= e(t('Name')) ?></span>
            <input type="text" name="display_name" value="<?= e($input['display_name'] ?? '') ?>" autocomplete="name"></label>
        <label><span><?= e(t('E-Mail')) ?></span>
            <input type="email" name="email" value="<?= e($input['email'] ?? '') ?>" required autocomplete="email"></label>
        <label><span><?= e(t('Passwort (mindestens 12 Zeichen)')) ?></span>
            <input type="password" name="password" minlength="12" required autocomplete="new-password"></label>
        <label><span><?= e(t('Passwort wiederholen')) ?></span>
            <input type="password" name="password_confirm" minlength="12" required autocomplete="new-password"></label>
        <fieldset class="radios">
            <legend><?= e(t('Zwei-Faktor-Anmeldung')) ?></legend>
            <?php foreach (\Cenx\Auth\TwoFactorMode::cases() as $option) : ?>
                <label class="radio">
                    <input type="radio" name="two_factor_mode" value="<?= e($option->value) ?>"
                        <?= $option->value === $mode ? 'checked' : '' ?>>
                    <span><?= e($option->label()) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <p class="muted"><?= e(t('Lässt sich später unter Einstellungen → Sicherheit ändern.')) ?></p>
        <button type="submit" class="button button--primary"><?= e(t('Weiter')) ?></button>
    </form>
</section>
