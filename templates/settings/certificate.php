<?php
/**
 * @var \Cenx\View\View $view
 * @var string $domain
 * @var string $email
 * @var \Cenx\Certificate\CertificateInfo|null $certificate
 * @var list<string> $resolved
 * @var string $publicIp
 * @var bool|null $renewalTimer
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $output
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
$days = $certificate?->daysLeft();
$pill = match (true) {
    $certificate === null => ['error', 'kein Zertifikat'],
    $days < 0 => ['error', 'abgelaufen'],
    $certificate->selfSigned => ['warning', 'selbst signiert'],
    $days < 14 => ['warning', "läuft in {$days} Tagen ab"],
    default => ['ok', 'gültig'],
};
$dnsMatches = $publicIp === '' || in_array($publicIp, $resolved, true);
?>
<h1 class="page-title">Einstellungen</h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/certificate']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($output !== null && $output !== '') : ?>
    <pre class="output"><?= e($output) ?></pre>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2>Aktuelles Zertifikat</h2>
        <span class="pill pill--<?= e($pill[0]) ?>"><?= e($pill[1]) ?></span>
    </div>
    <?php if ($certificate !== null) : ?>
        <dl class="infolist infolist--left">
            <dt>Gilt für</dt><dd><?= e(implode(', ', $certificate->names) ?: $certificate->subject) ?></dd>
            <dt>Aussteller</dt><dd><?= e($certificate->issuer ?: '–') ?></dd>
            <dt>Gültig bis</dt><dd><?= e($certificate->validTo->format('d.m.Y H:i')) ?> UTC</dd>
            <dt>Automatische Erneuerung</dt>
            <dd>
                <?php if (!$certificate->isLetsEncrypt()) : ?>
                    –
                <?php elseif ($renewalTimer === true) : ?>
                    aktiv (certbot prüft zweimal täglich, erneuert 30 Tage vor Ablauf)
                <?php elseif ($renewalTimer === false) : ?>
                    <span class="pill pill--warning">Timer läuft nicht</span>
                <?php else : ?>
                    unbekannt
                <?php endif; ?>
            </dd>
        </dl>
    <?php endif; ?>
    <p class="muted">
        Das Zertifikat gilt für das Webinterface, SIP über TLS (Port 5061) und WebRTC.
        <?php if ($certificate !== null && $certificate->selfSigned) : ?>
            Ein selbst signiertes Zertifikat lösen Browser und Telefone nur mit Warnung bzw. gar nicht.
        <?php endif; ?>
    </p>
</section>

<section class="card">
    <h2>Let's Encrypt</h2>
    <p class="muted">
        Voraussetzungen: ein DNS-Eintrag (A bzw. AAAA) für die Domain zeigt auf die öffentliche Adresse dieses
        Servers, und Port 80 ist aus dem Internet erreichbar (im Router auf diesen Server weiterleiten).
        Eine Subdomain wie <code>tel.firma.at</code> genügt.
    </p>
    <?php if ($domain !== '') : ?>
        <p>
            DNS für <strong><?= e($domain) ?></strong>:
            <?php if ($resolved === []) : ?>
                <span class="pill pill--warning">kein Eintrag gefunden</span>
            <?php else : ?>
                <?= e(implode(', ', $resolved)) ?>
                <?php if (!$dnsMatches) : ?>
                    <span class="pill pill--warning">weicht von der öffentlichen Adresse <?= e($publicIp) ?> ab</span>
                <?php else : ?>
                    <span class="pill pill--ok">ok</span>
                <?php endif; ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>
    <form method="post" action="/settings/certificate" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <fieldset <?= $canEdit ? '' : 'disabled' ?>>
            <label>Domain des Servers
                <input type="text" name="domain" value="<?= e($domain) ?>" placeholder="tel.firma.at" required>
            </label>
            <label>E-Mail für Ablaufwarnungen
                <input type="email" name="email" value="<?= e($email) ?>" placeholder="it@firma.at">
                <span class="hint">Optional. Let's Encrypt schreibt nur, wenn die Erneuerung scheitert.</span>
            </label>
        </fieldset>
        <?php if ($canEdit) : ?>
            <div class="form__actions">
                <button type="submit" name="action" value="issue" class="button button--primary">Zertifikat anfordern</button>
                <button type="submit" name="action" value="save" class="button">Nur speichern</button>
            </div>
            <p class="muted">
                Das Anfordern dauert bis zu einer Minute. Danach wird Asterisk neu gestartet, sobald kein Gespräch läuft.
            </p>
        <?php else : ?>
            <p class="muted">Nur Systemadministratoren können das ändern.</p>
        <?php endif; ?>
    </form>
</section>
