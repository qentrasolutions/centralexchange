<?php
/**
 * Einstellungen > E-Mail: SMTP-Server, Absender, Testmail, Benachrichtigungen.
 *
 * @var array<string, string> $input
 * @var bool $hasPassword
 * @var \Cenx\Mail\MailSettings $current
 * @var array{queued: int, failed: int, last_error: string} $queue
 * @var string $testTo
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $output
 * @var string|null $notice
 * @var \Cenx\View\View $view
 * @var callable(): string $csrfToken
 */
$encryptions = [
    'starttls' => t('STARTTLS (meist Port 587)'),
    'ssl' => t('SSL/TLS (meist Port 465)'),
    'none' => t('keine (nur im internen Netz)'),
];
$levels = [
    'warning' => t('Warnungen und Fehler'),
    'error' => t('nur Fehler'),
    '' => t('keine'),
];
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/mail']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($output !== null && $output !== '') : ?>
    <pre class="output"><?= e($output) ?></pre>
<?php endif; ?>
<?php if ($current->isUsable() && ($queue['queued'] > 0 || $queue['failed'] > 0)) : ?>
    <p class="alert <?= $queue['last_error'] !== '' || $queue['failed'] > 0 ? 'alert--error' : 'alert--ok' ?>" role="status">
        <?= e(t('Warteschlange: {queued} wartend, {failed} nicht zustellbar (14 Tage aufbewahrt).', [
            'queued' => $queue['queued'],
            'failed' => $queue['failed'],
        ])) ?>
        <?php if ($queue['last_error'] !== '') : ?>
            <br><?= e(t('Letzter Fehler: {error}', ['error' => $queue['last_error']])) ?>
        <?php endif; ?>
    </p>
<?php endif; ?>

<form method="post" action="/settings/mail" class="form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <div class="card__head">
                <h2><?= e(t('Postausgangsserver (SMTP)')) ?></h2>
                <span class="pill pill--<?= e($current->isUsable() ? 'ok' : 'unknown') ?>">
                    <?= e($current->isUsable() ? t('aktiv') : t('aus')) ?>
                </span>
            </div>
            <p class="muted">
                <?= e(t('Die Telefonanlage verschickt E-Mails über den Mailserver Ihrer Firma oder Ihres Providers, z. B. Microsoft 365, Google Workspace oder den Server Ihres Webhosters.')) ?>
            </p>
            <label class="check">
                <input type="checkbox" name="enabled" value="1" <?= $input['enabled'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('E-Mail-Versand einschalten')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('SMTP-Server')) ?>
                    <input type="text" name="host" value="<?= e($input['host']) ?>" placeholder="smtp.firma.at" maxlength="253">
                </label>
                <label><?= e(t('Port')) ?>
                    <input type="number" name="port" min="1" max="65535" value="<?= e($input['port']) ?>" required>
                </label>
                <label><?= e(t('Verschlüsselung')) ?>
                    <select name="encryption">
                        <?php foreach ($encryptions as $value => $label) : ?>
                            <option value="<?= e($value) ?>" <?= $input['encryption'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="check">
                <input type="checkbox" name="verify_tls" value="1" <?= $input['verify_tls'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Zertifikat des Servers prüfen (nur für interne Server mit eigenem Zertifikat abschalten)')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Benutzername')) ?>
                    <input type="text" name="username" value="<?= e($input['username']) ?>" maxlength="255" autocomplete="off">
                    <span class="hint"><?= e(t('Leer lassen, wenn der Server ohne Anmeldung annimmt.')) ?></span>
                </label>
                <label><?= e(t('Passwort')) ?>
                    <input type="password" name="password" value="" autocomplete="new-password"
                           placeholder="<?= e($hasPassword ? t('gesetzt, leer lassen = unverändert') : '') ?>">
                </label>
            </div>
            <?php if ($hasPassword) : ?>
                <label class="check">
                    <input type="checkbox" name="clear_password" value="1" <?= $input['clear_password'] === '1' ? 'checked' : '' ?>>
                    <span><?= e(t('Gespeichertes Passwort löschen')) ?></span>
                </label>
            <?php endif; ?>
            <div class="form__row">
                <label><?= e(t('Absenderadresse')) ?>
                    <input type="email" name="from_address" value="<?= e($input['from_address']) ?>" placeholder="telefonanlage@firma.at" maxlength="254">
                    <span class="hint"><?= e(t('Viele Server verlangen, dass sie zum Benutzernamen passt.')) ?></span>
                </label>
                <label><?= e(t('Absendername')) ?>
                    <input type="text" name="from_name" value="<?= e($input['from_name']) ?>" maxlength="80">
                </label>
            </div>
        </section>

        <section class="card">
            <h2><?= e(t('Was per E-Mail verschickt wird')) ?></h2>
            <label class="check">
                <input type="checkbox" name="voicemail" value="1" <?= $input['voicemail'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Neue Sprachnachrichten mit Aufnahme im Anhang an die E-Mail-Adresse der Nebenstelle')) ?></span>
            </label>
            <label class="check">
                <input type="checkbox" name="missed_calls" value="1" <?= $input['missed_calls'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Verpasste Anrufe an Nebenstellen, die das eingeschaltet haben (Nebenstellen > Bearbeiten)')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Systembenachrichtigungen an')) ?>
                    <textarea name="admin_recipients" rows="3" placeholder="it@firma.at"><?= e($input['admin_recipients']) ?></textarea>
                    <span class="hint"><?= e(t('Eine Adresse je Zeile. Zum Beispiel fehlgeschlagene Sicherungen, ablaufendes Zertifikat, Ausfälle der Anlage.')) ?></span>
                </label>
                <label><?= e(t('Melden ab')) ?>
                    <select name="event_level">
                        <?php foreach ($levels as $value => $label) : ?>
                            <option value="<?= e($value) ?>" <?= $input['event_level'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint"><?= e(t('Meldungen aus dem Ereignisprotokoll, höchstens eine E-Mail pro Minute.')) ?></span>
                </label>
            </div>
        </section>

        <section class="card">
            <h2><?= e(t('Testnachricht')) ?></h2>
            <p class="muted"><?= e(t('Speichert die Einstellungen und schickt sofort eine Testnachricht. Bei einem Fehler erscheint die Antwort des Servers.')) ?></p>
            <div class="form__row">
                <label><?= e(t('Empfänger')) ?>
                    <input type="email" name="test_to" value="<?= e($testTo) ?>" maxlength="254">
                </label>
            </div>
        </section>
    </fieldset>

    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" name="action" value="save" class="button button--primary"><?= e(t('Speichern')) ?></button>
            <button type="submit" name="action" value="test" class="button"><?= e(t('Speichern und Testnachricht senden')) ?></button>
        </div>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
    <?php endif; ?>
</form>
