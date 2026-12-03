<?php
/**
 * Einstellungen > Firewall-Prüfung.
 *
 * @var \Cenx\View\View $view
 * @var array<string, string> $input
 * @var bool $hasToken
 * @var bool $probeConfigured
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $notice
 * @var string|null $newToken
 * @var \Cenx\Network\Firewall\Report|null $report
 * @var callable(): string $csrfToken
 */

use Cenx\Network\Firewall\CheckStatus;

$bannerClass = match ($report?->overall) {
    CheckStatus::Ok => 'ok',
    CheckStatus::Error => 'error',
    default => 'warning',
};
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/firewall-check']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($newToken !== null) : ?>
    <div class="alert alert--ok" role="status">
        <p><?= e(t('Gespeichert. Für die Gegenstelle wurde ein Schlüssel erzeugt. Er wird nur jetzt angezeigt:')) ?></p>
        <pre class="output">CENX_PROBE_TOKEN='<?= e($newToken) ?>' php cenx-firewall-probe</pre>
    </div>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Firewall-Prüfung')) ?></h2>
        <span class="pill pill--<?= e($probeConfigured ? 'ok' : 'unknown') ?>">
            <?= e($probeConfigured ? t('mit Gegenstelle') : t('ohne Gegenstelle')) ?>
        </span>
    </div>
    <p class="muted">
        <?= e(t('Prüft, ob die Telefonanlage aus dem Internet richtig erreichbar ist: öffentliche Adresse und NAT, Portweiterleitungen für SIP, RTP, HTTP und HTTPS sowie SIP-ALG im Router. Asterisk läuft dabei weiter, Gespräche werden nicht unterbrochen.')) ?>
    </p>
    <?php if (!$probeConfigured) : ?>
        <p class="muted">
            <?= e(t('Ohne Gegenstelle prüft CENX nur, was vom Server aus geht (öffentliche Adresse, NAT, DNS, lokale Dienste). Ob Ports von außen offen sind, kann man nur von außen feststellen; diese Punkte erscheinen dann als „nicht geprüft“.')) ?>
        </p>
    <?php endif; ?>
    <form method="post" action="/settings/firewall-check/run" class="form" data-busy="<?= e(t('Prüfung läuft, bis zu einer Minute …')) ?>">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Prüfung starten')) ?></button>
        </div>
    </form>
</section>

<?php if ($report !== null) : ?>
    <p class="alert alert--<?= e($bannerClass) ?>" role="status"><?= e($report->summary()) ?></p>
    <section class="card">
        <h2><?= e(t('Ergebnis')) ?></h2>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th><?= e(t('Prüfung')) ?></th>
                        <th><?= e(t('Ergebnis')) ?></th>
                        <th><?= e(t('Details und Hinweise')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report->results as $result) : ?>
                        <tr>
                            <td><?= e($result->label) ?></td>
                            <td><span class="pill pill--<?= e($result->status->pill()) ?>"><?= e($result->status->label()) ?></span></td>
                            <td>
                                <?= e($result->detail) ?>
                                <?php if ($result->hint !== '') : ?>
                                    <br><span class="muted"><?= e($result->hint) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <details>
            <summary><?= e(t('Ablaufprotokoll')) ?></summary>
            <pre class="output"><?= e(implode("\n", $report->log)) ?></pre>
        </details>
    </section>
<?php endif; ?>

<form method="post" action="/settings/firewall-check" class="form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Gegenstelle für die Prüfung von außen')) ?></h2>
            <p class="muted">
                <?= e(t('Die Gegenstelle ist ein kleines Prüfskript, das auf einem Rechner außerhalb des eigenen Netzes läuft, z. B. auf einem günstigen Cloud-Server, einem Webhosting mit SSH oder einem Laptop am Handy-Hotspot. CENX schickt ihr eine signierte Anfrage, sie versucht von dort, die Ports der Anlage zu erreichen, und meldet das Ergebnis zurück. Sie prüft nur die Adresse, von der die Anfrage kommt, und kann deshalb nicht als Portscanner missbraucht werden.')) ?>
            </p>
            <ol class="muted">
                <li><a href="/settings/firewall-check/probe"><?= e(t('Prüfskript herunterladen')) ?></a> <?= e(t('und auf den fremden Rechner kopieren (braucht PHP 7.4 oder neuer).')) ?></li>
                <li><?= e(t('Dort starten, mit dem Schlüssel von unten:')) ?> <code>CENX_PROBE_TOKEN='…' php cenx-firewall-probe</code></li>
                <li><?= e(t('In der Firewall des fremden Rechners 8099/TCP und 5060/UDP öffnen.')) ?></li>
                <li><?= e(t('Adresse hier eintragen, speichern und die Prüfung starten.')) ?></li>
            </ol>
            <div class="form__row">
                <label><?= e(t('Adresse der Gegenstelle')) ?>
                    <input type="text" name="probe_url" value="<?= e($input['probe_url']) ?>" placeholder="http://203.0.113.50:8099">
                    <span class="hint"><?= e(t('Leer lassen, um ohne Gegenstelle zu prüfen.')) ?></span>
                </label>
                <label><?= e(t('Schlüssel')) ?>
                    <input type="password" name="probe_token" value="" autocomplete="new-password"
                           placeholder="<?= e($hasToken ? t('gesetzt, leer lassen = unverändert') : t('leer lassen = neu erzeugen')) ?>">
                    <span class="hint"><?= e(t('Derselbe Schlüssel wie beim Start des Prüfskripts, mindestens 16 Zeichen.')) ?></span>
                </label>
            </div>
            <div class="form__row">
                <label><?= e(t('SIP-Port der Gegenstelle für den SIP-ALG-Test')) ?>
                    <input type="number" name="probe_sip_port" min="1" max="65535" value="<?= e($input['probe_sip_port']) ?>" required>
                    <span class="hint"><?= e(t('5060 ist am aussagekräftigsten, weil Router-ALGs meist nur diesen Port umschreiben.')) ?></span>
                </label>
                <label><?= e(t('STUN-Server')) ?>
                    <textarea name="stun_servers" rows="3"><?= e($input['stun_servers']) ?></textarea>
                    <span class="hint"><?= e(t('Öffentliche STUN-Server zur Ermittlung der öffentlichen Adresse, einer pro Zeile (host:port). Mindestens zwei, damit sich das NAT-Verhalten erkennen lässt.')) ?></span>
                </label>
            </div>
            <p class="muted"><?= e(t('Tipp: Ist fail2ban aktiv, die Adresse der Gegenstelle unter Einstellungen > Netzwerk bei „Nie sperren“ eintragen. Die Test-Anfragen an Asterisk zählen sonst als Fehlversuche.')) ?></p>
        </section>
    </fieldset>
    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
        </div>
    <?php else : ?>
        <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
    <?php endif; ?>
</form>
