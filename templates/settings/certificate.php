<?php
/**
 * @var \Cenx\View\View $view
 * @var string $domain
 * @var string $email
 * @var \Cenx\Certificate\CertificateInfo|null $certificate
 * @var \Cenx\Network\DnsLookupResult $dns
 * @var string $publicIp
 * @var list<string> $expectedIps
 * @var bool|null $renewalTimer
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $output
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
$days = $certificate?->daysLeft();
$pill = match (true) {
    $certificate === null => ['error', t('kein Zertifikat')],
    $days < 0 => ['error', t('abgelaufen')],
    $certificate->selfSigned => ['warning', t('selbst signiert')],
    $days < 14 => ['warning', t('läuft in {days} Tagen ab', ['days' => $days])],
    default => ['ok', t('gültig')],
};
$resolved = $dns->addresses;
$dnsMatches = $expectedIps === [] || array_intersect($expectedIps, $resolved) !== [];
$dnsSource = match ($dns->source) {
    \Cenx\Network\DnsLookupResult::SOURCE_AUTHORITATIVE => t('abgefragt beim zuständigen Nameserver {server}', ['server' => $dns->server]),
    \Cenx\Network\DnsLookupResult::SOURCE_PUBLIC => t('abgefragt beim öffentlichen DNS-Server {server}', ['server' => $dns->server]),
    \Cenx\Network\DnsLookupResult::SOURCE_LOCAL => t('Öffentliche DNS-Server nicht erreichbar (ausgehend UDP 53 gesperrt?), Ergebnis des DNS dieses Servers'),
    default => null,
};
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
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
        <h2><?= e(t('Aktuelles Zertifikat')) ?></h2>
        <span class="pill pill--<?= e($pill[0]) ?>"><?= e($pill[1]) ?></span>
    </div>
    <?php if ($certificate !== null) : ?>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Gilt für')) ?></dt><dd><?= e(implode(', ', $certificate->names) ?: $certificate->subject) ?></dd>
            <dt><?= e(t('Aussteller')) ?></dt><dd><?= e($certificate->issuer ?: '–') ?></dd>
            <dt><?= e(t('Gültig bis')) ?></dt><dd><?= e($certificate->validTo->format(t('d.m.Y H:i'))) ?> UTC</dd>
            <dt><?= e(t('Automatische Erneuerung')) ?></dt>
            <dd>
                <?php if (!$certificate->isLetsEncrypt()) : ?>
                    –
                <?php elseif ($renewalTimer === true) : ?>
                    <?= e(t('aktiv (certbot prüft zweimal täglich, erneuert 30 Tage vor Ablauf)')) ?>
                <?php elseif ($renewalTimer === false) : ?>
                    <span class="pill pill--warning"><?= e(t('Timer läuft nicht')) ?></span>
                <?php else : ?>
                    <?= e(t('unbekannt')) ?>
                <?php endif; ?>
            </dd>
        </dl>
    <?php endif; ?>
    <p class="muted">
        <?= e(t('Das Zertifikat gilt für das Webinterface, SIP über TLS (Port 5061) und WebRTC.')) ?>
        <?php if ($certificate !== null && $certificate->selfSigned) : ?>
            <?= e(t('Ein selbst signiertes Zertifikat lösen Browser und Telefone nur mit Warnung bzw. gar nicht.')) ?>
        <?php endif; ?>
    </p>
</section>

<section class="card">
    <h2>Let's Encrypt</h2>
    <p class="muted">
        <?= t(
            'Voraussetzungen: ein DNS-Eintrag (A bzw. AAAA) für die Domain zeigt auf die öffentliche Adresse dieses Servers, '
            . 'und Port 80 ist aus dem Internet erreichbar (im Router auf diesen Server weiterleiten). '
            . 'Eine Subdomain wie {example} genügt.',
            ['example' => '<code>tel.firma.at</code>'],
        ) ?>
    </p>
    <?php if ($domain !== '') : ?>
        <p>
            <?= t('DNS für {domain}:', ['domain' => '<strong>' . e($domain) . '</strong>']) ?>
            <?php if ($resolved === []) : ?>
                <span class="pill pill--warning"><?= e(t('kein Eintrag gefunden')) ?></span>
            <?php else : ?>
                <?= e(implode(', ', $resolved)) ?>
                <?php if (!$dnsMatches) : ?>
                    <span class="pill pill--warning"><?= e(t('weicht von der öffentlichen Adresse {ip} ab', ['ip' => $publicIp])) ?></span>
                <?php else : ?>
                    <span class="pill pill--ok"><?= e(t('in Ordnung')) ?></span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($dnsSource !== null) : ?>
                <br><small class="muted"><?= e($dnsSource) ?></small>
            <?php endif; ?>
        </p>
        <?php if ($dns->localDiffers()) : ?>
            <p class="muted">
                <?= e(t(
                    'Dieser Server selbst löst die Domain zu {local} auf (interner DNS oder Cache). '
                    . 'Das ist bei Split-DNS normal, für Let\'s Encrypt zählt nur die öffentliche Auflösung.',
                    ['local' => implode(', ', $dns->local)],
                )) ?>
            </p>
        <?php endif; ?>
    <?php endif; ?>
    <form method="post" action="/settings/certificate" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <fieldset <?= $canEdit ? '' : 'disabled' ?>>
            <label><?= e(t('Domain des Servers')) ?>
                <input type="text" name="domain" value="<?= e($domain) ?>" placeholder="tel.firma.at" required>
            </label>
            <label><?= e(t('E-Mail für Ablaufwarnungen')) ?>
                <input type="email" name="email" value="<?= e($email) ?>" placeholder="it@firma.at">
                <span class="hint"><?= e(t('Optional. Let\'s Encrypt schreibt nur, wenn die Erneuerung scheitert.')) ?></span>
            </label>
        </fieldset>
        <?php if ($canEdit) : ?>
            <div class="form__actions">
                <button type="submit" name="action" value="issue" class="button button--primary"><?= e(t('Zertifikat anfordern')) ?></button>
                <button type="submit" name="action" value="save" class="button"><?= e(t('Nur speichern')) ?></button>
            </div>
            <p class="muted">
                <?= e(t('Das Anfordern dauert bis zu einer Minute. Danach wird Asterisk neu gestartet, sobald kein Gespräch läuft.')) ?>
            </p>
        <?php else : ?>
            <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
        <?php endif; ?>
    </form>
</section>
