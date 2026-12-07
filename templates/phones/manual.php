<?php
/**
 * Einrichtung eines generischen Telefons (andere Marke): alles, was von Hand
 * ins Telefon gehört. TX9 erzeugt für diese Telefone keine Konfiguration.
 *
 * @var array<string, mixed> $phone
 * @var array<string, mixed>|null $extension
 * @var string $host
 * @var int $port
 * @var bool $srtp
 * @var bool $tlsAvailable
 * @var list<string> $codecs
 * @var string $voicemailCode
 * @var string|null $notice
 * @var string|null $error
 */
$transport = (string) $phone['transport'];
$name = (string) $phone['label'] !== '' ? (string) $phone['label'] : \Tx9\Admin\Modules\PhonesModule::formatMac((string) $phone['mac']);
$usable = $extension !== null && (int) ($extension['enabled'] ?? 1) === 1;
?>
<h1 class="page-title"><?= e(t('Einrichtung')) ?>: <?= e($name) ?></h1>
<p><a href="/phones">← <?= e(t('Telefone')) ?></a> · <a href="/phones/edit?id=<?= e((int) $phone['id']) ?>"><?= e(t('Bearbeiten')) ?></a></p>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('SIP-Konto im Telefon eintragen')) ?></h2>
        <span class="pill pill--unknown"><?= e(t('Generisch / andere Marke')) ?></span>
    </div>
    <p class="muted"><?= e(t('Für dieses Telefon erzeugt TX9 keine Konfiguration. Die Daten in der Weboberfläche oder im Menü des Telefons als SIP-Konto eintragen. Enthält das SIP-Passwort, nicht weitergeben.')) ?></p>
    <?php if (!$usable) : ?>
        <p class="alert alert--error" role="alert"><?= e($extension === null
            ? t('Das Telefon ist keiner Nebenstelle zugeordnet. Zuerst unter „Bearbeiten“ eine Nebenstelle wählen.')
            : t('Die Nebenstelle ist deaktiviert. Das Telefon kann sich erst anmelden, wenn sie wieder aktiv ist.')) ?></p>
    <?php endif; ?>
    <?php if ($extension !== null) : ?>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Nebenstelle')) ?></dt><dd><?= e($extension['number'] . ' ' . $extension['display_name']) ?></dd>
            <dt><?= e(t('SIP-Server / Registrar')) ?></dt><dd><code><?= e($host) ?></code></dd>
            <dt><?= e(t('Port')) ?></dt><dd><code><?= e($port) ?></code></dd>
            <dt><?= e(t('Verbindung')) ?></dt><dd><code><?= e(strtoupper($transport)) ?></code></dd>
            <dt><?= e(t('Benutzername / Auth-ID')) ?></dt><dd><code><?= e((string) $extension['sip_username']) ?></code></dd>
            <dt><?= e(t('Passwort')) ?></dt><dd><code><?= e((string) $extension['sip_secret']) ?></code></dd>
            <dt><?= e(t('Anzeigename')) ?></dt><dd><?= e((string) $extension['display_name']) ?></dd>
            <dt><?= e(t('Gesprächsverschlüsselung (SRTP)')) ?></dt>
            <dd><?= e($srtp ? t('Pflicht (SDES), sonst kommen keine Gespräche zustande') : t('aus')) ?></dd>
            <dt><?= e(t('Codecs in dieser Reihenfolge')) ?></dt><dd><code><?= e(implode(', ', $codecs)) ?></code></dd>
            <dt><?= e(t('Mailbox')) ?></dt><dd><code><?= e($voicemailCode) ?></code></dd>
        </dl>
    <?php endif; ?>
</section>

<section class="card">
    <h2><?= e(t('Hinweise')) ?></h2>
    <ul>
        <?php if ($transport === 'tls') : ?>
            <li><?= e(t('TLS: Das Telefon muss dem Zertifikat von TX9 vertrauen (Let’s Encrypt oder eigene Zertifizierungsstelle) und als Servername genau {host} verwenden.', ['host' => $host])) ?></li>
            <li><?= e(t('SRTP am Telefon auf „Pflicht“ (mandatory) stellen, sobald alle Telefone dieser Nebenstelle über TLS laufen.')) ?></li>
            <?php if (!$tlsAvailable) : ?>
                <li><strong><?= e(t('Derzeit ist kein Zertifikat eingesetzt: TLS-Anmeldungen schlagen fehl.')) ?></strong></li>
            <?php endif; ?>
        <?php else : ?>
            <li><?= e(t('Unverschlüsselt: Für verschlüsselte Gespräche unter „Bearbeiten“ die Verbindung auf TLS stellen und das Telefon danach hier ablesen.')) ?></li>
        <?php endif; ?>
        <li><?= e(t('Registrierung alle 60 bis 300 Sekunden erneuern; NAT-Keepalive einschalten, wenn das Telefon hinter einem Router steht.')) ?></li>
        <li><?= e(t('Neu laden, Neustart und Funktionstasten per Knopfdruck gibt es nur für Yealink, Snom und Grandstream.')) ?></li>
    </ul>
</section>
