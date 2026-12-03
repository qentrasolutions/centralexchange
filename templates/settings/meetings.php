<?php
/**
 * Einstellungen > Videokonferenzen (Jitsi Meet).
 *
 * @var \Cenx\View\View $view
 * @var array<string, string> $input
 * @var bool $hasSecret
 * @var \Cenx\Meet\JitsiSettings $current
 * @var bool|null $local
 * @var list<string>|null $tokenProblems
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $output
 * @var string|null $notice
 * @var string|null $logoVersion
 * @var callable(): string $csrfToken
 */
$localLabel = match ($local) {
    true => ['ok', t('auf diesem Server installiert')],
    false => ['unknown', t('nicht auf diesem Server')],
    default => ['unknown', t('unbekannt')],
};
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/meetings']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($output !== null && $output !== '') : ?>
    <pre class="output"><?= e($output) ?></pre>
<?php endif; ?>

<?php if ($current->isUsable() && $tokenProblems !== null && $tokenProblems !== []) : ?>
    <div class="alert alert--error" role="alert">
        <p><?= e(t('Jitsi auf diesem Server nimmt die Anmeldung von CENX nicht an. Im Meeting erscheint deshalb „Authentifizierung benötigt“ mit Benutzername und Passwort.')) ?></p>
        <ul>
            <?php foreach ($tokenProblems as $problem) : ?>
                <li><?= e(match ($problem) {
                    \Cenx\Meet\JitsiFiles::PROBLEM_PACKAGE => t('Das Paket jitsi-meet-tokens fehlt. Als root installieren: apt-get install jitsi-meet-tokens, danach hier speichern.'),
                    \Cenx\Meet\JitsiFiles::PROBLEM_AUTHENTICATION => t('Prosody verlangt kein Token von CENX (authentication ist nicht „token“).'),
                    \Cenx\Meet\JitsiFiles::PROBLEM_APP_ID => t('Die App-ID in Prosody weicht von der hier eingetragenen ab.'),
                    \Cenx\Meet\JitsiFiles::PROBLEM_SECRET => t('Das Token-Geheimnis in Prosody weicht vom hier eingetragenen ab.'),
                    \Cenx\Meet\JitsiFiles::PROBLEM_VERIFICATION => t('Im Konferenz-Modul von Prosody fehlt token_verification.'),
                    default => $problem,
                }) ?></li>
            <?php endforeach; ?>
        </ul>
        <p><?= e(t('„Speichern und anwenden“ trägt die Werte neu ein und startet Prosody und Jicofo neu.')) ?></p>
    </div>
<?php endif; ?>

<form method="post" action="/settings/meetings" class="form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <div class="card__head">
                <h2><?= e(t('Videokonferenzen mit Jitsi Meet')) ?></h2>
                <span class="pill pill--<?= e($current->isUsable() ? 'ok' : 'unknown') ?>">
                    <?= e($current->isUsable() ? t('aktiv') : t('aus')) ?>
                </span>
            </div>
            <p class="muted">
                <?= e(t('Im Webclient legen Benutzer unter „Meet“ Video-Meetings an, betreten sie direkt im Browser und laden Gäste per Link ein. Einwahl per Telefon und reine Telefonkonferenzen laufen weiter über die Telefonanlage.')) ?>
            </p>
            <label class="check">
                <input type="checkbox" name="enabled" value="1" <?= $input['enabled'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Videokonferenzen im Webclient anbieten')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Adresse des Jitsi-Servers')) ?>
                    <input type="text" name="domain" value="<?= e($input['domain']) ?>" placeholder="meet.firma.at">
                    <span class="hint">
                        <?= e(t('Eigener Name für Jitsi, der im DNS auf diesen Server zeigt. Jitsi Meet:')) ?>
                        <span class="pill pill--<?= e($localLabel[0]) ?>"><?= e($localLabel[1]) ?></span>
                    </span>
                </label>
                <label><?= e(t('Teilnehmer je Meeting')) ?>
                    <input type="number" name="max_participants" min="<?= e(\Cenx\Meet\JitsiSettings::MIN_PARTICIPANTS) ?>"
                           max="<?= e(\Cenx\Meet\JitsiSettings::MAX_PARTICIPANTS) ?>" value="<?= e($input['max_participants']) ?>" required>
                    <span class="hint"><?= e(t('Empfohlen: 12. Mehr Personen brauchen deutlich mehr Bandbreite und Rechenleistung.')) ?></span>
                </label>
            </div>
            <label class="check">
                <input type="checkbox" name="guests" value="1" <?= $input['guests'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Gäste ohne Konto per Einladungslink zulassen')) ?></span>
            </label>
        </section>

        <section class="card">
            <h2><?= e(t('Firmenlogo im Meeting')) ?></h2>
            <div class="logo-preview">
                <img src="/branding/logo<?= ($logoVersion ?? null) !== null ? '?v=' . e($logoVersion) : '' ?>" alt="<?= e(t('Aktuelles Logo')) ?>">
                <p class="muted">
                    <?= e(t('Jitsi zeigt dasselbe Logo wie das Webinterface und der Webclient. Austauschen unter Einstellungen > Allgemein.')) ?>
                </p>
            </div>
            <label class="check">
                <input type="checkbox" name="branding" value="1" <?= $input['branding'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Firmenlogo in Meetings anzeigen')) ?></span>
            </label>
        </section>

        <section class="card">
            <h2><?= e(t('Zugang und Netzwerk')) ?></h2>
            <p class="muted">
                <?= e(t('Jitsi lässt nur hinein, wer ein von CENX signiertes Token für genau diesen Raum hat. Läuft Jitsi auf einem anderen Server, dort dieselbe App-ID und dasselbe Geheimnis eintragen (Paket jitsi-meet-tokens).')) ?>
            </p>
            <div class="form__row">
                <label><?= e(t('App-ID')) ?>
                    <input type="text" name="app_id" value="<?= e($input['app_id']) ?>" maxlength="64">
                </label>
                <label><?= e(t('Token-Geheimnis')) ?>
                    <input type="password" name="app_secret" value="" autocomplete="new-password"
                           placeholder="<?= e($hasSecret ? t('gesetzt, leer lassen = unverändert') : t('mindestens 32 Zeichen')) ?>">
                </label>
            </div>
            <label class="check">
                <input type="checkbox" name="new_secret" value="1">
                <span><?= e(t('Neues Geheimnis erzeugen (laufende Meetings bleiben bestehen)')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Medien-Port der Videobridge (UDP)')) ?>
                    <input type="number" name="jvb_port" min="1024" max="65535" value="<?= e($input['jvb_port']) ?>" required>
                    <span class="hint"><?= e(t('Im Router auf diesen Server weiterleiten. Liegt außerhalb der RTP-Ports der Telefonanlage.')) ?></span>
                </label>
            </div>
        </section>

    </fieldset>

    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern und anwenden')) ?></button>
        </div>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
    <?php endif; ?>
</form>
