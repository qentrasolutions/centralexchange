<?php
/**
 * @var \CentralExchange\View\View $view
 * @var \CentralExchange\Auth\User $user
 * @var bool $enabled
 * @var \CentralExchange\Auth\TwoFactorMode $mode
 * @var bool $mustEnroll
 * @var bool $canDisable
 * @var string|null $error
 * @var list<string> $recoveryCodes
 * @var int $remainingCodes
 * @var string|null $secret
 * @var string|null $qrSvg
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title">Mein Konto</h1>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<?php if ($mustEnroll) : ?>
    <p class="alert alert--warning">
        Für Admin-Konten ist der zweite Faktor vorgeschrieben. Bitte jetzt einrichten, danach geht es weiter.
    </p>
<?php endif; ?>

<section class="card">
    <h2>Konto</h2>
    <dl class="infolist infolist--left">
        <dt>Name</dt><dd><?= e($user->name()) ?></dd>
        <dt>Benutzername</dt><dd><?= e($user->username) ?></dd>
        <dt>E-Mail</dt><dd><?= e($user->email) ?></dd>
        <dt>Rolle</dt><dd><?= e($user->role->label()) ?></dd>
    </dl>
</section>

<?php if ($recoveryCodes !== []) : ?>
    <section class="card card--highlight">
        <h2>Wiederherstellungscodes</h2>
        <p>
            Diese Codes jetzt ausdrucken oder im Passwortmanager speichern. Jeder Code funktioniert genau einmal,
            falls das Handy verloren geht. Sie werden <strong>nicht noch einmal angezeigt</strong>.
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
        <h2>Zweiter Faktor</h2>
        <span class="pill pill--<?= $enabled ? 'ok' : 'unknown' ?>"><?= $enabled ? 'aktiv' : 'nicht eingerichtet' ?></span>
    </div>

    <?php if ($mode === \CentralExchange\Auth\TwoFactorMode::Disabled) : ?>
        <p class="muted">
            Der zweite Faktor ist anlagenweit ausgeschaltet. Ein eingerichteter Faktor bleibt gespeichert und
            wird wieder abgefragt, sobald er unter Einstellungen eingeschaltet wird.
        </p>
    <?php endif; ?>

    <?php if ($enabled) : ?>
        <p>
            Bei jeder Anmeldung wird zusätzlich ein Code aus der Authenticator-App abgefragt.
            Unbenutzte Wiederherstellungscodes: <strong><?= e($remainingCodes) ?></strong>.
        </p>
        <div class="split">
            <form method="post" action="/account/two-factor/recovery-codes" class="form form--inline">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <label>
                    <span>Passwort</span>
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <button type="submit" class="button">Neue Wiederherstellungscodes</button>
            </form>
            <?php if ($canDisable) : ?>
                <form method="post" action="/account/two-factor/disable" class="form form--inline"
                      data-confirm="Zweiten Faktor wirklich ausschalten?">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <label>
                        <span>Passwort</span>
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" class="button button--danger">Zweiten Faktor ausschalten</button>
                </form>
            <?php else : ?>
                <p class="muted">Für Admin-Konten vorgeschrieben, daher hier nicht abschaltbar.</p>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <ol class="steps">
            <li>Eine Authenticator-App öffnen, z. B. Aegis, FreeOTP, Google oder Microsoft Authenticator.</li>
            <li>Diesen QR-Code scannen oder den Schlüssel von Hand eingeben.</li>
            <li>Den 6-stelligen Code aus der App eingeben.</li>
        </ol>
        <div class="enroll">
            <div class="enroll__qr"><?= $qrSvg ?></div>
            <div>
                <p class="muted">Schlüssel zum Abtippen</p>
                <p><code class="secret"><?= e(trim(chunk_split((string) $secret, 4, ' '))) ?></code></p>
                <form method="post" action="/account/two-factor/enable" class="form form--narrow">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <label>
                        <span>Code aus der App</span>
                        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                               pattern="[0-9 ]{6,7}" maxlength="7" required>
                    </label>
                    <button type="submit" class="button button--primary">Einrichten</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>
