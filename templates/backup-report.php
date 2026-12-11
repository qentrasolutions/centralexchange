<?php

/**
 * Wiederherstellungs- bzw. Prüfbericht eines Backup-Auftrags.
 *
 * @var array<string, mixed> $job
 * @var \Tx9\Backup\BackupReport $report
 * @var string $timezone
 */

use Tx9\Backup\BackupReport;

$tz = new DateTimeZone($timezone);
$local = static function (?string $value) use ($tz): string {
    if ($value === null || $value === '') {
        return '–';
    }
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone($tz)->format(t('d.m.Y H:i'));
    } catch (Exception) {
        return $value;
    }
};
$isVerify = $report->kind === BackupReport::VERIFY;
$areaLabels = [
    'database' => t('Datenbank und Einstellungen'),
    'cdr' => t('Anrufliste (CDR)'),
    'voicemail' => t('Voicemails und Mailbox-Ansagen'),
    'recordings' => t('Gesprächsaufzeichnungen'),
    'fax' => t('Faxe'),
    'config' => t('Asterisk-Konfiguration'),
];
$checkLabels = [
    'decrypt' => t('Entschlüsseln mit der Passphrase'),
    'structure' => t('Aufbau des Archivs'),
    'format' => t('TX9-Sicherung, unterstütztes Format'),
    'checksum' => t('Prüfsumme der Datenbank'),
    'complete' => t('Datenbankdatei vollständig'),
];
$statuses = [
    BackupReport::RESTORED => ['ok', t('eingespielt')],
    BackupReport::CONTAINED => ['ok', t('enthalten')],
    BackupReport::SKIPPED => ['info', t('nicht gewählt')],
    BackupReport::MISSING => ['warning', t('nicht in der Sicherung')],
    BackupReport::KEPT => ['unknown', t('beibehalten')],
    BackupReport::FAILED => ['error', t('Fehler')],
];
$backup = $report->backup();
$mismatches = $report->tableMismatches();
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/backup.css')) ?>">
<div class="report-head">
    <h1 class="page-title"><?= e($isVerify ? t('Prüfbericht') : t('Wiederherstellungsbericht')) ?></h1>
    <div class="row-actions no-print">
        <button type="button" class="button" onclick="window.print()"><?= e(t('Drucken')) ?></button>
        <a class="button" href="/backup"><?= e(t('Zurück')) ?></a>
    </div>
</div>

<section class="card card--highlight">
    <div class="report-verdict">
        <?php if ($report->ok()) : ?>
            <span class="pill pill--ok"><?= e($isVerify ? t('bestanden') : t('erfolgreich')) ?></span>
            <span><?= e($isVerify
                ? t('Die Sicherung lässt sich entschlüsseln, vollständig lesen und einspielen.')
                : t('Die Sicherung wurde eingespielt.')) ?></span>
        <?php else : ?>
            <span class="pill pill--error"><?= e(t('fehlgeschlagen')) ?></span>
            <span><?= e($report->error() ?? t('Mindestens eine Prüfung ist fehlgeschlagen.')) ?></span>
        <?php endif; ?>
    </div>
    <dl class="infolist infolist--left">
        <dt><?= e(t('Sicherung')) ?></dt>
        <dd><code><?= e($report->archive) ?></code><?= $report->encrypted ? ' <span class="pill pill--info">' . e(t('verschlüsselt')) . '</span>' : '' ?></dd>
        <?php if (($backup['created_at'] ?? '') !== '') : ?>
            <dt><?= e(t('Erstellt')) ?></dt>
            <dd><?= e($local((string) $backup['created_at'])) ?><?= ($backup['hostname'] ?? '') !== '' ? ' ' . e(t('auf {host}', ['host' => $backup['hostname']])) : '' ?></dd>
        <?php endif; ?>
        <?php if (($backup['software_version'] ?? '') !== '') : ?>
            <dt><?= e(t('TX9-Version')) ?></dt>
            <dd><?= e($backup['software_version']) ?><?= ($backup['schema'] ?? '') !== '' ? ' · ' . e(t('Schema {schema}', ['schema' => $backup['schema']])) : '' ?></dd>
        <?php endif; ?>
        <dt><?= e($isVerify ? t('Geprüft') : t('Eingespielt')) ?></dt>
        <dd><?= e($local($job['finished_at'] === null ? null : (string) $job['finished_at'])) ?>
            <?= e(t('von {who}', ['who' => (string) $job['requested_by']])) ?>
            <?= $report->duration() !== null ? e(t('in {seconds} s', ['seconds' => number_format($report->duration(), 1, ',', '.')])) : '' ?></dd>
        <?php if ($report->safetyArchive() !== null) : ?>
            <dt><?= e(t('Sicherheitskopie vorher')) ?></dt>
            <dd><code><?= e($report->safetyArchive()) ?></code> <span class="muted"><?= e(t('lässt sich einspielen, um den vorherigen Stand zurückzuholen')) ?></span></dd>
        <?php endif; ?>
    </dl>
</section>

<section class="card">
    <h2><?= e(t('Prüfungen')) ?></h2>
    <ul class="report-list">
        <?php foreach ($report->checks() as $key => $check) : ?>
            <li>
                <span class="report-mark report-mark--<?= $check['ok'] ? 'ok' : 'error' ?>" aria-label="<?= e($check['ok'] ? t('bestanden') : t('fehlgeschlagen')) ?>"><?= $check['ok'] ? '✓' : '✗' ?></span>
                <span><strong><?= e($checkLabels[$key] ?? $key) ?></strong><?= $check['detail'] !== '' ? ': ' . e($check['detail']) : '' ?></span>
            </li>
        <?php endforeach; ?>
        <?php if ($report->checks() === []) : ?>
            <li><?= e(t('Keine Prüfung ausgeführt.')) ?></li>
        <?php endif; ?>
    </ul>
</section>

<?php if ($report->areas() !== []) : ?>
<section class="card">
    <h2><?= e(t('Bereiche')) ?></h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th><?= e(t('Bereich')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Inhalt')) ?></th><th class="num"><?= e(t('Gesichert')) ?></th><th class="num"><?= e($isVerify ? t('Im Archiv') : t('Eingespielt')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($report->areas() as $key => $area) : ?>
                <?php [$pill, $label] = $statuses[$area['status']] ?? ['unknown', $area['status']]; ?>
                <tr class="<?= $area['expected'] !== null && $area['actual'] !== null && $area['expected'] !== $area['actual'] && $key !== 'database' ? 'is-mismatch' : '' ?>">
                    <td><?= e($areaLabels[$key] ?? $key) ?></td>
                    <td><span class="pill pill--<?= e($pill) ?>"><?= e($label) ?></span></td>
                    <td><?= e($area['detail']) ?></td>
                    <td class="num"><?= $area['expected'] === null || $key === 'database' ? '–' : e($area['expected']) ?></td>
                    <td class="num"><?= $area['actual'] === null || $key === 'database' ? '–' : e($area['actual']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted"><?= e(t('Gesichert und eingespielt zählen Dateien (bei Voicemails gehören zu jeder Nachricht eine Text- und eine Audiodatei).')) ?></p>
</section>
<?php endif; ?>

<?php if ($report->warnings() !== [] || $report->notes() !== []) : ?>
<section class="card">
    <h2><?= e(t('Hinweise')) ?></h2>
    <ul class="report-list">
        <?php foreach ($report->warnings() as $warning) : ?>
            <li><span class="report-mark report-mark--error">!</span><span><?= e($warning) ?></span></li>
        <?php endforeach; ?>
        <?php foreach ($report->notes() as $note) : ?>
            <li><span><?= e($note) ?></span></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if ($report->tables() !== []) : ?>
<section class="card report-tables">
    <details <?= $mismatches !== [] ? 'open' : '' ?>>
        <summary><h2><?= e(t('Tabellen ({count})', ['count' => count($report->tables())])) ?></h2>
            <?php if ($mismatches !== []) : ?>
                <span class="pill pill--error"><?= e(t('{count} mit Abweichung', ['count' => count($mismatches)])) ?></span>
            <?php elseif (!$isVerify) : ?>
                <span class="pill pill--ok"><?= e(t('alle Zeilen vollständig')) ?></span>
            <?php endif; ?>
        </summary>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th><?= e(t('Tabelle')) ?></th><th class="num"><?= e(t('Zeilen gesichert')) ?></th><?php if (!$isVerify) :
                    ?><th class="num"><?= e(t('Zeilen jetzt')) ?></th><?php
                               endif; ?></tr></thead>
                <tbody>
                <?php foreach ($report->tables() as $table => $rows) : ?>
                    <tr class="<?= isset($mismatches[$table]) ? 'is-mismatch' : '' ?>">
                        <td><code><?= e($table) ?></code></td>
                        <td class="num"><?= e($rows['expected'] ?? '–') ?></td>
                        <?php if (!$isVerify) :
                            ?><td class="num"><?= e($rows['actual'] ?? '–') ?></td><?php
                        endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
</section>
<?php endif; ?>
