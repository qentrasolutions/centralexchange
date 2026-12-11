<?php

/**
 * Backup und Wiederherstellung (F-ADM-05).
 *
 * @var \Tx9\View\View $view
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var list<array{name: string, size: int, modified: int, encrypted: bool, uploaded: bool}> $archives
 * @var list<array<string, mixed>> $jobs
 * @var bool $pending
 * @var bool $workerOk
 * @var \DateTimeImmutable|null $workerSeen
 * @var \Tx9\Backup\Schedule $schedule
 * @var \DateTimeImmutable|null $nextRun
 * @var string $timezone
 * @var int $keepLocal
 * @var \Tx9\Backup\Retention $retention
 * @var callable(array<string, mixed>): \Tx9\Backup\Retention $targetRetention
 * @var bool $includeFax
 * @var bool $verifyAfter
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

use Tx9\Backup\Schedule;

$tz = new DateTimeZone($timezone);
$local = static fn (?string $utc): string => $utc === null || $utc === ''
    ? '–'
    : (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz)->format(t('d.m.Y H:i'));
$jobStates = [
    'queued' => ['info', t('wartet')],
    'running' => ['warning', t('läuft')],
    'done' => ['ok', t('erledigt')],
    'failed' => ['error', t('fehlgeschlagen')],
];
$triggers = [
    'manual' => t('manuell'),
    'schedule' => t('Zeitplan'),
    'pre_restore' => t('vor Wiederherstellung'),
    'cli' => t('Kommandozeile'),
];
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/backup.css')) ?>">
<script src="<?= e(asset('/assets/js/backup.js')) ?>" defer></script>
<h1 class="page-title"><?= e(t('Backup und Wiederherstellung')) ?></h1>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if (!$workerOk) : ?>
    <p class="alert alert--warning">
        <?= e($workerSeen !== null
            ? t('Der Backup-Dienst meldet sich nicht (zuletzt {when}).', ['when' => $local($workerSeen->format('Y-m-d H:i:s'))])
            : t('Der Backup-Dienst meldet sich nicht.')) ?>
        <?= t(
            'Ohne ihn werden keine Sicherungen erstellt oder eingespielt. Er wird von {installer} als Cron-Eintrag '
            . '{cron} eingerichtet; zum Prüfen auf dem Server {command} ausführen.',
            [
                'installer' => '<code>install.sh</code>',
                'cron' => '<code>/etc/cron.d/tx9-backup</code>',
                'command' => '<code>sudo bin/tx9 backup:worker</code>',
            ],
        ) ?>
    </p>
<?php endif; ?>
<?php if (!$canEdit) : ?>
    <p class="alert alert--warning"><?= e(t('Sicherungen enthalten alle Zugangsdaten der Anlage. Verwalten dürfen sie nur Systemadministratoren.')) ?></p>
<?php endif; ?>

<section class="card" data-backup-status data-pending="<?= $pending ? '1' : '0' ?>">
    <div class="card__head">
        <h2><?= e(t('Übersicht')) ?></h2>
        <?php if ($canEdit) : ?>
            <form method="post" action="/backup/run" class="card__actions">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <label class="check">
                    <input type="checkbox" name="upload" value="1" <?= $targets !== [] ? 'checked' : 'disabled' ?>>
                    <span><?= e(t('an Speicherziele übertragen')) ?></span>
                </label>
                <button type="submit" class="button button--primary" <?= $pending ? 'disabled' : '' ?>><?= e(t('Jetzt sichern')) ?></button>
            </form>
        <?php endif; ?>
    </div>
    <dl class="infolist infolist--left">
        <dt><?= e(t('Automatische Sicherung')) ?></dt>
        <dd>
            <?php if ($schedule->frequency === Schedule::OFF) : ?>
                <?= e(t('aus')) ?>
            <?php else : ?>
                <?= e(t(Schedule::LABELS[$schedule->frequency])) ?>
                <?= $schedule->frequency === Schedule::WEEKLY
                    ? e(t('am {weekday}', ['weekday' => t(Schedule::WEEKDAYS[$schedule->weekday])]))
                    : '' ?>
                <?= e(t('um {time} Uhr, nächste am {next}', [
                    'time' => $schedule->time,
                    'next' => $nextRun?->setTimezone($tz)->format(t('d.m.Y H:i')) ?? '–',
                ])) ?>
            <?php endif; ?>
        </dd>
        <dt><?= e(t('Verschlüsselung')) ?></dt>
        <dd><?= e($encrypted ? t('aktiv (Passphrase festgelegt)') : t('aus')) ?></dd>
        <dt><?= e(t('Speicherziele')) ?></dt>
        <dd><?= e(t('{count} aktiv', ['count' => count(array_filter($targets, static fn (array $t): bool => $t['enabled']))])) ?></dd>
        <dt><?= e(t('Ablage auf dem Server')) ?></dt>
        <dd><?= t('{dir}, behalten: {rules}', ['dir' => '<code>' . e($archiveDir) . '</code>', 'rules' => e($retention->describe())]) ?></dd>
        <dt><?= e(t('Prüfung')) ?></dt>
        <dd><?= e($verifyAfter ? t('jede Sicherung wird nach dem Erstellen entschlüsselt und vollständig gelesen') : t('aus')) ?></dd>
    </dl>
    <p class="muted">
        <?= t(
            'Eine Sicherung enthält die ganze Anlage: Datenbank (Benutzer, Nebenstellen, Trunks, Durchwahlen, '
            . 'Einstellungen, Anrufliste), Voicemails, Gesprächsaufzeichnungen, Faxe und die Asterisk-Konfiguration. '
            . 'Sie eignet sich auch zum Umzug auf einen neuen Server: dort {installer} ausführen und die Sicherung einspielen.',
            ['installer' => '<code>install.sh</code>'],
        ) ?>
    </p>
</section>

<section class="card">
    <h2><?= e(t('Aufträge')) ?></h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th><?= e(t('Status')) ?></th><th><?= e(t('Art')) ?></th><th><?= e(t('Auslöser')) ?></th><th><?= e(t('Beauftragt')) ?></th><th><?= e(t('Fertig')) ?></th><th><?= e(t('Ergebnis')) ?></th></tr>
            </thead>
            <tbody>
            <?php if ($jobs === []) : ?>
                <tr class="table__empty"><td colspan="6"><?= e(t('Noch keine Sicherung erstellt.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($jobs as $job) : ?>
                <?php [$state, $label] = $jobStates[$job['status']] ?? ['unknown', $job['status']]; ?>
                <tr>
                    <td><span class="pill pill--<?= e($state) ?>"><?= e($label) ?></span></td>
                    <td><?= e(match ($job['type']) {
                        'restore' => t('Wiederherstellung'),
                        'verify' => t('Prüfung'),
                        default => t('Sicherung'),
                        }) ?></td>
                    <td><?php $by = in_array($job['requested_by'], ['', 'Zeitplan', 'Kommandozeile'], true) ? '' : ', ' . $job['requested_by']; ?>
                        <?= e(($triggers[$job['trigger_source']] ?? $job['trigger_source']) . $by) ?></td>
                    <td><?= e($local((string) $job['created_at'])) ?></td>
                    <td><?= e($local($job['finished_at'] === null ? null : (string) $job['finished_at'])) ?></td>
                    <td class="prewrap"><?= e($job['message'] ?? ($job['archive'] ?? '')) ?><?php if (!empty($job['has_report']) && $canEdit) : ?>
                        <div><a href="/backup/report?id=<?= e($job['id']) ?>"><?= e($job['type'] === 'restore' ? t('Wiederherstellungsbericht') : t('Prüfbericht')) ?></a></div>
                                        <?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2><?= e(t('Sicherungen auf diesem Server')) ?></h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th><?= e(t('Datei')) ?></th><th><?= e(t('Erstellt')) ?></th><th><?= e(t('Größe')) ?></th><th><?= e(t('Verschlüsselt')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if ($archives === []) : ?>
                <tr class="table__empty"><td colspan="5"><?= e(t('Keine Sicherungen vorhanden.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($archives as $archive) : ?>
                <tr>
                    <td><code><?= e($archive['name']) ?></code><?= $archive['uploaded'] ? ' <span class="pill pill--info">' . e(t('hochgeladen')) . '</span>' : '' ?></td>
                    <td><?= e((new DateTimeImmutable('@' . $archive['modified']))->setTimezone($tz)->format(t('d.m.Y H:i'))) ?></td>
                    <td><?= e(format_bytes($archive['size'])) ?></td>
                    <td><?= e($archive['encrypted'] ? t('ja') : t('nein')) ?></td>
                    <td>
                        <?php if ($canEdit) : ?>
                            <div class="row-actions">
                                <a class="button" href="/backup/download?name=<?= e(rawurlencode($archive['name'])) ?>"><?= e(t('Herunterladen')) ?></a>
                                <form method="post" action="/backup/verify">
                                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                    <input type="hidden" name="name" value="<?= e($archive['name']) ?>">
                                    <button type="submit" class="button" <?= $pending ? 'disabled' : '' ?>><?= e(t('Prüfen')) ?></button>
                                </form>
                                <a class="button" href="/backup/restore?name=<?= e(rawurlencode($archive['name'])) ?>"><?= e(t('Einspielen …')) ?></a>
                                <form method="post" action="/backup/delete">
                                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                    <input type="hidden" name="name" value="<?= e($archive['name']) ?>">
                                    <button type="submit" class="button button--danger"><?= e(t('Löschen')) ?></button>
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
    <h2><?= e(t('Zeitplan und Inhalt')) ?></h2>
    <form method="post" action="/backup/schedule" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <div class="form-grid">
            <label>
                <span><?= e(t('Automatische Sicherung')) ?></span>
                <select name="schedule">
                    <?php foreach (Schedule::LABELS as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $schedule->frequency === $value ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?= e(t('Uhrzeit ({timezone})', ['timezone' => $timezone])) ?></span>
                <input type="time" name="time" value="<?= e($schedule->time) ?>" required>
            </label>
            <label>
                <span><?= e(t('Wochentag (bei wöchentlich)')) ?></span>
                <select name="weekday">
                    <?php foreach (Schedule::WEEKDAYS as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $schedule->weekday === $value ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <fieldset class="retention">
            <legend><?= e(t('Aufbewahrung auf dem Server')) ?></legend>
            <div class="retention__grid">
                <label>
                    <span><?= e(t('Neueste Sicherungen')) ?></span>
                    <input type="number" name="keep_local" min="1" max="365" value="<?= e($retention->last) ?>" required>
                </label>
                <label>
                    <span><?= e(t('Tage (je Tag die jüngste)')) ?></span>
                    <input type="number" name="keep_daily" min="0" max="365" value="<?= e($retention->daily) ?>">
                </label>
                <label>
                    <span><?= e(t('Wochen (je Woche die jüngste)')) ?></span>
                    <input type="number" name="keep_weekly" min="0" max="520" value="<?= e($retention->weekly) ?>">
                </label>
                <label>
                    <span><?= e(t('Monate (je Monat die jüngste)')) ?></span>
                    <input type="number" name="keep_monthly" min="0" max="240" value="<?= e($retention->monthly) ?>">
                </label>
            </div>
            <p class="muted"><?= e(t('Gelöscht wird nur, was keine dieser Regeln behält. 0 schaltet eine Regel aus. Beispiel 7/14/8/12: die letzten 7 Sicherungen, dazu je eine pro Tag für 14 Tage, pro Woche für 8 Wochen und pro Monat für ein Jahr.')) ?></p>
        </fieldset>
        <fieldset class="checks">
            <legend><?= e(t('Inhalt')) ?></legend>
            <label class="check"><input type="checkbox" checked disabled> <span><?= e(t('Datenbank und Einstellungen (immer)')) ?></span></label>
            <label class="check"><input type="checkbox" name="include_cdr" value="1" <?= $includeCdr ? 'checked' : '' ?>> <span><?= e(t('Anrufliste (CDR)')) ?></span></label>
            <label class="check"><input type="checkbox" name="include_voicemail" value="1" <?= $includeVoicemail ? 'checked' : '' ?>> <span><?= e(t('Voicemails und Mailbox-Ansagen')) ?></span></label>
            <label class="check"><input type="checkbox" name="include_recordings" value="1" <?= $includeRecordings ? 'checked' : '' ?>> <span><?= e(t('Gesprächsaufzeichnungen')) ?></span></label>
            <label class="check"><input type="checkbox" name="include_fax" value="1" <?= $includeFax ? 'checked' : '' ?>> <span><?= e(t('Faxe (empfangene und gesendete)')) ?></span></label>
        </fieldset>
        <fieldset class="checks">
            <legend><?= e(t('Prüfung')) ?></legend>
            <label class="check"><input type="checkbox" name="verify" value="1" <?= $verifyAfter ? 'checked' : '' ?>> <span><?= e(t('Jede Sicherung nach dem Erstellen entschlüsseln und vollständig lesen; erst dann an Speicherziele übertragen')) ?></span></label>
        </fieldset>
        <div><button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button></div>
    </form>
</section>

<section class="card" id="encryption">
    <div class="card__head">
        <h2><?= e(t('Verschlüsselung')) ?></h2>
        <span class="pill pill--<?= $encrypted ? 'ok' : 'warning' ?>"><?= e($encrypted ? t('aktiv') : t('aus')) ?></span>
    </div>
    <p class="muted">
        <?= e(t('Sicherungen enthalten SIP-Passwörter, Voicemails und den Schlüssel der Anlage. Mit einer Passphrase werden sie verschlüsselt (Argon2id, XChaCha20-Poly1305), bevor sie den Server verlassen. Für Speicherziele ist das Pflicht. Die Passphrase getrennt aufbewahren, z. B. im Passwortmanager: ohne sie lässt sich keine Sicherung einspielen. Eine geänderte Passphrase gilt für neue Sicherungen; ältere brauchen weiter die alte.')) ?>
    </p>
    <form method="post" action="/backup/passphrase" class="form form--inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e($encrypted ? t('Neue Passphrase (mind. 12 Zeichen)') : t('Passphrase (mind. 12 Zeichen)')) ?></span>
            <input type="password" name="passphrase" minlength="12" autocomplete="new-password" required>
        </label>
        <label>
            <span><?= e(t('Wiederholen')) ?></span>
            <input type="password" name="passphrase_repeat" minlength="12" autocomplete="new-password" required>
        </label>
        <button type="submit" class="button button--primary"><?= e($encrypted ? t('Ändern') : t('Verschlüsselung einschalten')) ?></button>
    </form>
    <?php if ($encrypted && $targets === []) : ?>
        <form method="post" action="/backup/passphrase" class="form-spaced">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="disable" value="1">
            <button type="submit" class="button button--danger"><?= e(t('Verschlüsselung ausschalten')) ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="card" id="targets">
    <div class="card__head">
        <h2><?= e(t('Speicherziele')) ?></h2>
        <form method="get" action="/backup/targets/edit" class="card__actions">
            <select name="type" aria-label="<?= e(t('Zieltyp')) ?>">
                <?php foreach ($targetTypes as $value => $type) : ?>
                    <option value="<?= e($value) ?>"><?= e($type['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button"><?= e(t('Ziel hinzufügen')) ?></button>
        </form>
    </div>
    <p class="muted">
        <?= e(t('Jede Sicherung wird an alle aktiven Ziele übertragen: in die Cloud (S3-kompatibel, WebDAV/Nextcloud) oder ins interne Netz (SFTP, Windows-Freigabe/NAS per SMB, eingehängtes NFS-Laufwerk). Pro Ziel gelten eigene Aufbewahrungsregeln (neueste, je Tag, Woche und Monat); andere Dateien im Ziel bleiben unberührt.')) ?>
    </p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Typ')) ?></th><th><?= e(t('Ziel')) ?></th><th><?= e(t('Behalten')) ?></th><th><?= e(t('Letzte Übertragung')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if ($targets === []) : ?>
                <tr class="table__empty"><td colspan="6"><?= e(t('Noch kein Speicherziel. Sicherungen liegen nur auf diesem Server.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($targets as $target) : ?>
                <tr>
                    <td><?= e($target['name']) ?><?= $target['enabled'] ? '' : ' <span class="pill pill--unknown">' . e(t('inaktiv')) . '</span>' ?></td>
                    <td><?= e($targetTypes[$target['type']]['label'] ?? $target['type']) ?></td>
                    <td><code><?= e($describe($target)) ?></code></td>
                    <td><?= e($targetRetention($target)->describe()) ?></td>
                    <td>
                        <?php if ($target['last_status'] === null) : ?>
                            <span class="pill pill--unknown"><?= e(t('noch nie')) ?></span>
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
                                <button type="submit" class="button"><?= e(t('Testen')) ?></button>
                            </form>
                            <a class="button" href="/backup/targets/edit?id=<?= e($target['id']) ?>"><?= e(t('Bearbeiten')) ?></a>
                            <form method="post" action="/backup/targets/delete">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e($target['id']) ?>">
                                <button type="submit" class="button button--danger"><?= e(t('Entfernen')) ?></button>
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
    <h2><?= e(t('Sicherung hochladen und einspielen')) ?></h2>
    <p class="muted">
        <?= t(
            'Ersetzt Datenbank, Voicemails, Aufzeichnungen und Faxe durch den Stand der Sicherung. Vorher wird automatisch '
            . 'eine Sicherheitskopie des aktuellen Stands erstellt. Größte Datei: {limit}; größere Sicherungen auf '
            . 'den Server kopieren und mit {command} einspielen.',
            ['limit' => e($uploadLimit), 'command' => '<code>sudo bin/tx9 backup:restore &lt;' . e(t('datei')) . '&gt;</code>'],
        ) ?>
    </p>
    <form method="post" action="/backup/upload" enctype="multipart/form-data" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e(t('Sicherungsdatei (.tar.gz oder .tar.gz.enc)')) ?></span>
            <input type="file" name="archive" accept=".gz,.enc" required>
        </label>
        <label>
            <span><?= e(t('Passphrase (nur bei verschlüsselter Sicherung)')) ?></span>
            <input type="password" name="passphrase" autocomplete="off">
        </label>
        <label class="check">
            <input type="checkbox" name="confirm" value="1" required>
            <span><?= e(t('Ich habe verstanden, dass der aktuelle Stand der Anlage ersetzt wird.')) ?></span>
        </label>
        <div><button type="submit" class="button button--danger"><?= e(t('Hochladen und einspielen')) ?></button></div>
    </form>
</section>
<?php endif; ?>

<?php if ($canEdit) : ?>
<section class="card">
    <div class="card__head">
        <h2><?= e(t('Von 3CX umsteigen')) ?></h2>
        <div class="card__actions">
            <a class="button" href="/backup/import-3cx"><?= e(t('Aus 3CX übernehmen')) ?></a>
        </div>
    </div>
    <p class="muted">
        <?= e(t('Eine Sicherung von 3CX (Version 18) einlesen: Nebenstellen, Gruppen, Klingelgruppen, Sprachmenüs, Trunks, Regeln und Telefone mit Vorschau übernehmen.')) ?>
    </p>
</section>
<?php endif; ?>
