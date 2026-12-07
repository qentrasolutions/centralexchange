<?php
/**
 * @var string $name
 * @var bool $encrypted
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/backup.css')) ?>">
<h1 class="page-title"><?= e(t('Sicherung einspielen')) ?></h1>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card card--highlight">
    <h2><code><?= e($name) ?></code></h2>
    <p>
        <?= e(t('Datenbank (Benutzer, Nebenstellen, Trunks, Einstellungen, Anrufliste), Voicemails und Aufzeichnungen werden durch den Stand dieser Sicherung ersetzt. Die Asterisk-Konfiguration wird danach neu erzeugt. Alle Anmeldungen werden beendet; danach mit einem Konto aus der Sicherung anmelden.')) ?>
    </p>
    <p class="muted">
        <?= e(t('Vorher erstellt der Backup-Dienst automatisch eine Sicherheitskopie des aktuellen Stands, die sich genauso wieder einspielen lässt. Laufende Gespräche bleiben bestehen; während der Wiederherstellung kann sich die Anlage kurz neu laden.')) ?>
    </p>
    <form method="post" action="/backup/restore" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="name" value="<?= e($name) ?>">
        <?php if ($encrypted) : ?>
            <label>
                <span><?= e(t('Passphrase der Sicherung')) ?></span>
                <input type="password" name="passphrase" autocomplete="off" required>
            </label>
        <?php endif; ?>
        <label class="check">
            <input type="checkbox" name="confirm" value="1" required>
            <span><?= e(t('Ich habe verstanden, dass der aktuelle Stand der Anlage ersetzt wird.')) ?></span>
        </label>
        <div class="row-actions">
            <button type="submit" class="button button--danger"><?= e(t('Jetzt einspielen')) ?></button>
            <a class="button" href="/backup"><?= e(t('Abbrechen')) ?></a>
        </div>
    </form>
</section>
