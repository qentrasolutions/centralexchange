<?php
/**
 * @var string|null $error
 * @var list<array<string, mixed>> $extensions
 * @var bool $done
 * @var callable(): string $csrfToken
 */
?>
<section class="card">
    <h1 class="page-title"><?= $done ? 'Fertig' : 'Abschluss' ?></h1>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <?php if ($done) : ?>
        <p class="alert alert--ok">
            CentralExchange ist eingerichtet und Asterisk hat die Konfiguration übernommen.
            Der Einrichtungsassistent ist ab jetzt gesperrt.
        </p>
    <?php else : ?>
        <p>Mit „Einrichtung abschließen“ schreibt der Assistent die Konfiguration für Asterisk und lädt sie.</p>
    <?php endif; ?>

    <?php if ($extensions !== []) : ?>
        <h2>Zugangsdaten der Nebenstellen</h2>
        <p class="muted">
            Diese Daten jetzt sichern oder ausdrucken. Sie lassen sich später in der Verwaltung neu erzeugen,
            werden hier aber nur einmal angezeigt.
        </p>
        <table class="table">
            <thead><tr><th>Nebenstelle</th><th>SIP-Benutzer</th><th>SIP-Passwort</th><th>Voicemail-PIN</th></tr></thead>
            <tbody>
            <?php foreach ($extensions as $ext) : ?>
                <tr>
                    <td><?= e($ext['number']) ?></td>
                    <td><code><?= e($ext['sip_username']) ?></code></td>
                    <td><code><?= e($ext['sip_secret']) ?></code></td>
                    <td><code><?= e($ext['voicemail_pin']) ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="muted">SIP-Server für die Telefone: diese Adresse, Port 5060 (UDP oder TCP).</p>
    <?php endif; ?>

    <?php if ($done) : ?>
        <a class="button button--primary" href="/login">Zur Anmeldung</a>
    <?php else : ?>
        <form method="post" action="/install/finish">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <button type="submit" class="button button--primary">Einrichtung abschließen</button>
        </form>
    <?php endif; ?>
</section>
