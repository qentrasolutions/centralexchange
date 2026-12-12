<?php
/**
 * @var string $name
 * @var bool $encrypted
 * @var string|null $error
 * @var array<string, bool> $parts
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
        <?= e(t('Die gewählten Bereiche werden durch den Stand dieser Sicherung ersetzt, alle anderen bleiben, wie sie sind. Mit der Datenbank wird die Asterisk-Konfiguration neu erzeugt und alle Anmeldungen werden beendet; danach mit einem Konto aus der Sicherung anmelden.')) ?>
    </p>
    <p class="muted">
        <?= e(t('Vorher erstellt der Backup-Dienst automatisch eine Sicherheitskopie des aktuellen Stands, die sich genauso wieder einspielen lässt. Laufende Gespräche bleiben bestehen; während der Wiederherstellung kann sich die Anlage kurz neu laden. Danach steht unter „Aufträge“ ein Wiederherstellungsbericht: was eingespielt wurde, wie viele Zeilen und Dateien, und was auffällt.')) ?>
    </p>
    <form method="post" action="/backup/restore" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="name" value="<?= e($name) ?>">
        <input type="hidden" name="parts" value="1">
        <fieldset class="checks">
            <legend><?= e(t('Einspielen')) ?></legend>
            <?php foreach (
            [
                'database' => t('Datenbank: Benutzer, Nebenstellen, Trunks, Regeln, Einstellungen, Anrufliste'),
                'voicemail' => t('Voicemails und Mailbox-Ansagen'),
                'recordings' => t('Gesprächsaufzeichnungen'),
                'fax' => t('Faxe (empfangene und gesendete)'),
            ] as $part => $label
) : ?>
                <label class="check"><input type="checkbox" name="part_<?= e($part) ?>" value="1" <?= ($parts[$part] ?? true) ? 'checked' : '' ?>> <span><?= e($label) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <?php if ($encrypted) : ?>
            <label>
                <span><?= e(t('Passphrase der Sicherung')) ?></span>
                <input type="password" name="passphrase" autocomplete="off" required>
            </label>
        <?php endif; ?>
        <label class="check">
            <input type="checkbox" name="confirm" value="1" required>
            <span><?= e(t('Ich habe verstanden, dass der aktuelle Stand der gewählten Bereiche ersetzt wird.')) ?></span>
        </label>
        <div class="row-actions">
            <button type="submit" class="button button--danger"><?= e(t('Jetzt einspielen')) ?></button>
            <a class="button" href="/backup"><?= e(t('Abbrechen')) ?></a>
        </div>
    </form>
</section>
