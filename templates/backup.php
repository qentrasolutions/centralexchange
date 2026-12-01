<?php
/**
 * Backup und Wiederherstellung (F-ADM-05).
 *
 * @var \Cenx\View\View $view
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var list<array{name: string, size: int, modified: int, encrypted: bool, uploaded: bool}> $archives
 * @var list<array<string, mixed>> $jobs
 * @var bool $pending
 * @var bool $workerOk
 * @var \DateTimeImmutable|null $workerSeen
 * @var \Cenx\Backup\Schedule $schedule
 * @var \DateTimeImmutable|null $nextRun
 * @var string $timezone
 * @var int $keepLocal
 * @var bool $includeVoicemail
 * @var bool $includeRecordings
 * @var bool $includeCdr
 * @var bool $encrypted
 * @var list<array<string, mixed>> $targets
 * @var array<string, array{label: string, hint: string}> $targetTypes
 * @var callable(array<string, mixed>): string $describe
 * @var string $uploadLimit
 * @var string $archiveDir
 * @var callable(): string $csrfToken
 */

use Cenx\Backup\Schedule;

$tz = new DateTimeZone($timezone);
$local = static fn (?string $utc): string => $utc === null || $utc === ''
    ? '–'
    : (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz)->format('d.m.Y H:i');
$jobStates = ['queued' => ['info', 'wartet'], 'running' => ['warning', 'läuft'], 'done' => ['ok', 'erledigt'], 'failed' => ['error', 'fehlgeschlagen']];
$triggers = ['manual' => 'manuell', 'schedule' => 'Zeitplan', 'pre_restore' => 'vor Wiederherstellung', 'cli' => 'Kommandozeile'];
?>
<link rel="stylesheet" href="/assets/css/backup.css">
<script src="/assets/js/backup.js" defer></script>
<h1 class="page-title">Backup und Wiederherstellung</h1>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if (!$workerOk) : ?>
    <p class="alert alert--warning">
        Der Backup-Dienst meldet sich nicht<?= $workerSeen !== null ? ' (zuletzt ' . e($local($workerSeen->format('Y-m-d H:i:s'))) . ')' : '' ?>.
        Ohne ihn werden keine Sicherungen erstellt oder eingespielt. Er wird von <code>install.sh</code> als Cron-Eintrag
        <code>/etc/cron.d/cenx-backup</code> eingerichtet; zum Prüfen auf dem Server <code>sudo bin/cenx backup:worker</code> ausführen.
    </p>
<?php endif; ?>
<?php if (!$canEdit) : ?>
    <p class="alert alert--warning">Sicherungen enthalten alle Zugangsdaten der Anlage. Verwalten dürfen sie nur Systemadministratoren.</p>
<?php endif; ?>

<section class="card" data-backup-status data-pending="<?= $pending ? '1' : '0' ?>">
    <div class="card__head">
        <h2>Übersicht</h2>
        <?php if ($canEdit) : ?>
            <form method="post" action="/backup/run" class="card__actions">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <label class="check">
                    <input type="checkbox" name="upload" value="1" <?= $targets !== [] ? 'checked' : 'disabled' ?>>
                    <span>an Speicherziele übertragen</span>
                </label>
                <button type="submit" class="button button--primary" <?= $pending ? 'disabled' : '' ?>>Jetzt sichern</button>
            </form>
        <?php endif; ?>
    </div>
    <dl class="infolist infolist--left">
        <dt>Automatische Sicherung</dt>
        <dd>
            <?php if ($schedule->frequency === Schedule::OFF) : ?>
                aus
            <?php else : ?>
                <?= e(Schedule::LABELS[$schedule->frequency]) ?>
                <?= $schedule->frequency === Schedule::WEEKLY ? 'am ' . e(Schedule::WEEKDAYS[$schedule->weekday]) : '' ?>
                um <?= e($schedule->time) ?> Uhr, nächste am <?= e($nextRun?->setTimezone($tz)->format('d.m.Y H:i') ?? '–') ?>
            <?php endif; ?>
        </dd>
        <dt>Verschlüsselung</dt>
        <dd><?= $encrypted ? 'aktiv (Passphrase festgelegt)' : 'aus' ?></dd>
        <dt>Speicherziele</dt>
        <dd><?= e(count(array_filter($targets, static fn (array $t): bool => $t['enabled']))) ?> aktiv</dd>
        <dt>Ablage auf dem Server</dt>
        <dd><code><?= e($archiveDir) ?></code>, die neuesten <?= e($keepLocal) ?> Sicherungen</dd>
    </dl>
    <p class="muted">
        Eine Sicherung enthält die ganze Anlage: Datenbank (Benutzer, Nebenstellen, Trunks, Durchwahlen, Einstellungen,
        Anrufliste), Voicemails, Gesprächsaufzeichnungen und die Asterisk-Konfiguration. Sie eignet sich auch zum Umzug auf
        einen neuen Server: dort <code>install.sh</code> ausführen und die Sicherung einspielen.
    </p>
</section>

<section class="card">
    <h2>Aufträge</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Status</th><th>Art</th><th>Auslöser</th><th>Beauftragt</th><th>Fertig</th><th>Ergebnis</th></tr>
            </thead>
            <tbody>
            <?php if ($jobs === []) : ?>
                <tr class="table__empty"><td colspan="6">Noch keine Sicherung erstellt.</td></tr>
            <?php endif; ?>
            <?php foreach ($jobs as $job) : ?>
                <?php [$state, $label] = $jobStates[$job['status']] ?? ['unknown', $job['status']]; ?>
                <tr>
                    <td><span class="pill pill--<?= e($state) ?>"><?= e($label) ?></span></td>
                    <td><?= $job['type'] === 'restore' ? 'Wiederherstellung' : 'Sicherung' ?></td>
                    <td><?php $by = in_array($job['requested_by'], ['', 'Zeitplan', 'Kommandozeile'], true) ? '' : ', ' . $job['requested_by']; ?>
                        <?= e(($triggers[$job['trigger_source']] ?? $job['trigger_source']) . $by) ?></td>
                    <td><?= e($local((string) $job['created_at'])) ?></td>
                    <td><?= e($local($job['finished_at'] === null ? null : (string) $job['finished_at'])) ?></td>
                    <td class="prewrap"><?= e($job['message'] ?? ($job['archive'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Sicherungen auf diesem Server</h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Datei</th><th>Erstellt</th><th>Größe</th><th>Verschlüsselt</th><th></th></tr></thead>
            <tbody>
            <?php if ($archives === []) : ?>
                <tr class="table__empty"><td colspan="5">Keine Sicherungen vorhanden.</td></tr>
            <?php endif; ?>
            <?php foreach ($archives as $archive) : ?>
                <tr>
                    <td><code><?= e($archive['name']) ?></code><?= $archive['uploaded'] ? ' <span class="pill pill--info">hochgeladen</span>' : '' ?></td>
                    <td><?= e((new DateTimeImmutable('@' . $archive['modified']))->setTimezone($tz)->format('d.m.Y H:i')) ?></td>
                    <td><?= e(format_bytes($archive['size'])) ?></td>
                    <td><?= $archive['encrypted'] ? 'ja' : 'nein' ?></td>
                    <td>
                        <?php if ($canEdit) : ?>
                            <div class="row-actions">
                                <a class="button" href="/backup/download?name=<?= e(rawurlencode($archive['name'])) ?>">Herunterladen</a>
                                <a class="button" href="/backup/restore?name=<?= e(rawurlencode($archive['name'])) ?>">Einspielen …</a>
                                <form method="post" action="/backup/delete">
                                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                    <input type="hidden" name="name" value="<?= e($archive['name']) ?>">
                                    <button type="submit" class="button button--danger">Löschen</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($canEdit) : ?>
<section class="card" id="schedule">
    <h2>Zeitplan und Inhalt</h2>
    <form method="post" action="/backup/schedule" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <div class="form-grid">
            <label>
                <span>Automatische Sicherung</span>
                <select name="schedule">
                    <?php foreach (Schedule::LABELS as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $schedule->frequency === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span>Uhrzeit (<?= e($timezone) ?>)</span>
                <input type="time" name="time" value="<?= e($schedule->time) ?>" required>
            </label>
            <label>
                <span>Wochentag (bei wöchentlich)</span>
                <select name="weekday">
                    <?php foreach (Schedule::WEEKDAYS as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $schedule->weekday === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span>Auf dem Server behalten (Anzahl)</span>
                <input type="number" name="keep_local" min="1" max="365" value="<?= e($keepLocal) ?>" required>
            </label>
        </div>
        <fieldset class="checks">
            <legend>Inhalt</legend>
            <label class="check"><input type="checkbox" checked disabled> <span>Datenbank und Einstellungen (immer)</span></label>
            <label class="check"><input type="checkbox" name="include_cdr" value="1" <?= $includeCdr ? 'checked' : '' ?>> <span>Anrufliste (CDR)</span></label>
            <label class="check"><input type="checkbox" name="include_voicemail" value="1" <?= $includeVoicemail ? 'checked' : '' ?>> <span>Voicemails und Mailbox-Ansagen</span></label>
            <label class="check"><input type="checkbox" name="include_recordings" value="1" <?= $includeRecordings ? 'checked' : '' ?>> <span>Gesprächsaufzeichnungen</span></label>
        </fieldset>
        <div><button type="submit" class="button button--primary">Speichern</button></div>
    </form>
</section>

<section class="card" id="encryption">
    <div class="card__head">
        <h2>Verschlüsselung</h2>
        <span class="pill pill--<?= $encrypted ? 'ok' : 'warning' ?>"><?= $encrypted ? 'aktiv' : 'aus' ?></span>
    </div>
    <p class="muted">
        Sicherungen enthalten SIP-Passwörter, Voicemails und den Schlüssel der Anlage. Mit einer Passphrase werden sie
        verschlüsselt (Argon2id, XChaCha20-Poly1305), bevor sie den Server verlassen. Für Speicherziele ist das Pflicht.
        Die Passphrase getrennt aufbewahren, z. B. im Passwortmanager: ohne sie lässt sich keine Sicherung einspielen.
        Eine geänderte Passphrase gilt für neue Sicherungen; ältere brauchen weiter die alte.
    </p>
    <form method="post" action="/backup/passphrase" class="form form--inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= $encrypted ? 'Neue Passphrase' : 'Passphrase' ?> (mind. 12 Zeichen)</span>
            <input type="password" name="passphrase" minlength="12" autocomplete="new-password" required>
        </label>
        <label>
            <span>Wiederholen</span>
            <input type="password" name="passphrase_repeat" minlength="12" autocomplete="new-password" required>
        </label>
        <button type="submit" class="button button--primary"><?= $encrypted ? 'Ändern' : 'Verschlüsselung einschalten' ?></button>
    </form>
    <?php if ($encrypted && $targets === []) : ?>
        <form method="post" action="/backup/passphrase" class="form-spaced">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="disable" value="1">
            <button type="submit" class="button button--danger">Verschlüsselung ausschalten</button>
        </form>
    <?php endif; ?>
</section>

<section class="card" id="targets">
    <div class="card__head">
        <h2>Speicherziele</h2>
        <form method="get" action="/backup/targets/edit" class="card__actions">
            <select name="type" aria-label="Zieltyp">
                <?php foreach ($targetTypes as $value => $type) : ?>
                    <option value="<?= e($value) ?>"><?= e($type['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button">Ziel hinzufügen</button>
        </form>
    </div>
    <p class="muted">
        Jede Sicherung wird an alle aktiven Ziele übertragen: in die Cloud (S3-kompatibel, WebDAV/Nextcloud) oder ins interne
        Netz (SFTP, Windows-Freigabe/NAS per SMB, eingehängtes NFS-Laufwerk). Pro Ziel werden nur die neuesten Sicherungen
        behalten; andere Dateien im Ziel bleiben unberührt.
    </p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Name</th><th>Typ</th><th>Ziel</th><th>Behalten</th><th>Letzte Übertragung</th><th></th></tr></thead>
            <tbody>
            <?php if ($targets === []) : ?>
                <tr class="table__empty"><td colspan="6">Noch kein Speicherziel. Sicherungen liegen nur auf diesem Server.</td></tr>
            <?php endif; ?>
            <?php foreach ($targets as $target) : ?>
                <tr>
                    <td><?= e($target['name']) ?><?= $target['enabled'] ? '' : ' <span class="pill pill--unknown">inaktiv</span>' ?></td>
                    <td><?= e($targetTypes[$target['type']]['label'] ?? $target['type']) ?></td>
                    <td><code><?= e($describe($target)) ?></code></td>
                    <td><?= e($target['keep_count']) ?></td>
                    <td>
                        <?php if ($target['last_status'] === null) : ?>
                            <span class="pill pill--unknown">noch nie</span>
                        <?php else : ?>
                            <span class="pill pill--<?= $target['last_status'] === 'ok' ? 'ok' : 'error' ?>"><?= e($local((string) $target['last_run_at'])) ?></span>
                            <div class="muted"><?= e($target['last_message']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="row-actions">
                            <form method="post" action="/backup/targets/test">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e($target['id']) ?>">
                                <button type="submit" class="button">Testen</button>
                            </form>
                            <a class="button" href="/backup/targets/edit?id=<?= e($target['id']) ?>">Bearbeiten</a>
                            <form method="post" action="/backup/targets/delete">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e($target['id']) ?>">
                                <button type="submit" class="button button--danger">Entfernen</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" id="upload">
    <h2>Sicherung hochladen und einspielen</h2>
    <p class="muted">
        Ersetzt Datenbank, Voicemails und Aufzeichnungen durch den Stand der Sicherung. Vorher wird automatisch eine
        Sicherheitskopie des aktuellen Stands erstellt. Größte Datei: <?= e($uploadLimit) ?>; größere Sicherungen auf den
        Server kopieren und mit <code>sudo bin/cenx backup:restore &lt;datei&gt;</code> einspielen.
    </p>
    <form method="post" action="/backup/upload" enctype="multipart/form-data" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span>Sicherungsdatei (.tar.gz oder .tar.gz.enc)</span>
            <input type="file" name="archive" accept=".gz,.enc" required>
        </label>
        <label>
            <span>Passphrase (nur bei verschlüsselter Sicherung)</span>
            <input type="password" name="passphrase" autocomplete="off">
        </label>
        <label class="check">
            <input type="checkbox" name="confirm" value="1" required>
            <span>Ich habe verstanden, dass der aktuelle Stand der Anlage ersetzt wird.</span>
        </label>
        <div><button type="submit" class="button button--danger">Hochladen und einspielen</button></div>
    </form>
</section>
<?php endif; ?>
