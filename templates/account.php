<?php
/**
 * @var \Cenx\View\View $view
 * @var \Cenx\Auth\User $user
 * @var bool $enabled
 * @var \Cenx\Auth\TwoFactorMode $mode
 * @var bool $mustEnroll
 * @var bool $canDisable
 * @var string|null $error
 * @var list<string> $recoveryCodes
 * @var int $remainingCodes
 * @var string|null $secret
 * @var string|null $qrSvg
 * @var callable(): string $csrfToken
 * @var string $uiDesign
 */
?>
<h1 class="page-title"><?= e(t('Mein Konto')) ?></h1>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<?php if ($mustEnroll) : ?>
    <p class="alert alert--warning">
        <?= e(t('Für Admin-Konten ist der zweite Faktor vorgeschrieben. Bitte jetzt einrichten, danach geht es weiter.')) ?>
    </p>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Konto')) ?></h2>
    <dl class="infolist infolist--left">
        <dt><?= e(t('Name')) ?></dt><dd><?= e($user->name()) ?></dd>
        <dt><?= e(t('Benutzername')) ?></dt><dd><?= e($user->username) ?></dd>
        <dt><?= e(t('E-Mail')) ?></dt><dd><?= e($user->email) ?></dd>
        <dt><?= e(t('Rolle')) ?></dt><dd><?= e($user->role->label()) ?></dd>
    </dl>
</section>

<section class="card" id="design">
    <h2><?= e(t('Darstellung')) ?></h2>
    <p class="muted"><?= e(t('Gilt für das Admin-Webinterface und den Webclient und wird an Ihrem Konto gespeichert.')) ?></p>
    <form method="post" action="/account/design" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="return" value="/account">
        <fieldset class="radios">
            <legend class="visually-hidden"><?= e(t('Design')) ?></legend>
            <?php foreach (\Cenx\View\UiDesign::options() as $value => $label) : ?>
                <label class="radio">
                    <input type="radio" name="design" value="<?= e($value) ?>"
                        <?= ($uiDesign ?? 'classic') === $value ? 'checked' : '' ?>>
                    <span>
                        <strong><?= e(t($label)) ?></strong> ·
                        <span class="muted"><?= e($value === 'modern'
                            ? t('Klare Flächen, kräftige Schrift, schwarze Kopfleiste')
                            : t('Das bisherige Erscheinungsbild')) ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
        </div>
    </form>
</section>

<section class="card" id="night-mode">
    <h2><?= e(t('Nachtmodus')) ?></h2>
    <p class="muted"><?= e(t('Gilt für diesen Browser, im Admin-Webinterface und im Webclient. Die Farben legt ein Systemadministrator unter Einstellungen > Farben fest.')) ?></p>
    <form method="post" action="/account/theme" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="return" value="/account">
        <fieldset class="radios">
            <legend class="visually-hidden"><?= e(t('Nachtmodus')) ?></legend>
            <div class="theme-choice">
                <?php foreach (\Cenx\View\UiTheme::options() as $value => $label) : ?>
                    <label class="radio">
                        <input type="radio" name="theme" value="<?= e($value) ?>"
                            <?= ($uiTheme ?? 'light') === $value ? 'checked' : '' ?>>
                        <span><?= e(t($label)) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
        </div>
    </form>
</section>

<?php if ($recoveryCodes !== []) : ?>
    <section class="card card--highlight">
        <h2><?= e(t('Wiederherstellungscodes')) ?></h2>
        <p>
            <?= e(t('Diese Codes jetzt ausdrucken oder im Passwortmanager speichern. Jeder Code funktioniert genau einmal, falls das Handy verloren geht.')) ?>
            <strong><?= e(t('Sie werden nicht noch einmal angezeigt.')) ?></strong>
        </p>
        <ul class="codes">
            <?php foreach ($recoveryCodes as $code) : ?>
                <li><code><?= e($code) ?></code></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Zweiter Faktor')) ?></h2>
        <span class="pill pill--<?= $enabled ? 'ok' : 'unknown' ?>"><?= e($enabled ? t('aktiv') : t('nicht eingerichtet')) ?></span>
    </div>

    <?php if ($mode === \Cenx\Auth\TwoFactorMode::Disabled) : ?>
        <p class="muted">
            <?= e(t('Der zweite Faktor ist anlagenweit ausgeschaltet. Ein eingerichteter Faktor bleibt gespeichert und wird wieder abgefragt, sobald er unter Einstellungen eingeschaltet wird.')) ?>
        </p>
    <?php endif; ?>

    <?php if ($enabled) : ?>
        <p>
            <?= e(t('Bei jeder Anmeldung wird zusätzlich ein Code aus der Authenticator-App abgefragt. Unbenutzte Wiederherstellungscodes:')) ?> <strong><?= e($remainingCodes) ?></strong>.
        </p>
        <div class="split">
            <form method="post" action="/account/two-factor/recovery-codes" class="form form--inline">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <label>
                    <span><?= e(t('Passwort')) ?></span>
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <button type="submit" class="button"><?= e(t('Neue Wiederherstellungscodes')) ?></button>
            </form>
            <?php if ($canDisable) : ?>
                <form method="post" action="/account/two-factor/disable" class="form form--inline"
                      data-confirm="<?= e(t('Zweiten Faktor wirklich ausschalten?')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <label>
                        <span><?= e(t('Passwort')) ?></span>
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" class="button button--danger"><?= e(t('Zweiten Faktor ausschalten')) ?></button>
                </form>
            <?php else : ?>
                <p class="muted"><?= e(t('Für Admin-Konten vorgeschrieben, daher hier nicht abschaltbar.')) ?></p>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <ol class="steps">
            <li><?= e(t('Eine Authenticator-App öffnen, z. B. Aegis, FreeOTP, Google oder Microsoft Authenticator.')) ?></li>
            <li><?= e(t('Diesen QR-Code scannen oder den Schlüssel von Hand eingeben.')) ?></li>
            <li><?= e(t('Den 6-stelligen Code aus der App eingeben.')) ?></li>
        </ol>
        <div class="enroll">
            <div class="enroll__qr"><?= $qrSvg ?></div>
            <div>
                <p class="muted"><?= e(t('Schlüssel zum Abtippen')) ?></p>
                <p><code class="secret"><?= e(trim(chunk_split((string) $secret, 4, ' '))) ?></code></p>
                <form method="post" action="/account/two-factor/enable" class="form form--narrow">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <label>
                        <span><?= e(t('Code aus der App')) ?></span>
                        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                               pattern="[0-9 ]{6,7}" maxlength="7" required>
                    </label>
                    <button type="submit" class="button button--primary"><?= e(t('Einrichten')) ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>
