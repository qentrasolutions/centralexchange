<?php
/**
 * DHCP-Option 66: Adresse mit Erstzugang, die TX9 für den DHCP-Server erzeugt.
 * Yealink, Snom und Grandstream lesen daraus beim Start, wo sie ihre
 * Konfiguration holen. Eingeblendet unter Provisionierung, bei neuen Telefonen
 * ohne Erstzugang und beim Anlegen eines Telefons.
 *
 * @var string $option66   Wert für Option 66 (Adresse mit Erstzugang)
 * @var bool $enrollmentOpen
 * @var bool $compact      nur Wert und Kopieren, Anleitung eingeklappt
 */
$compact ??= false;
$value = $option66;
?>
<div class="dhcp-option66" data-dhcp-option66>
    <?php if (!$compact) : ?>
        <p class="muted"><?= e(t(
            'Diesen Wert im DHCP-Server als Option 66 eintragen. Neue Telefone von Yealink, Snom und Grandstream '
                . 'finden TX9 damit beim Start von selbst und erscheinen unter Telefone > Neue Telefone.',
        )) ?></p>
    <?php endif; ?>
    <label class="dhcp-option66__label" for="dhcp-option66-<?= e(md5($value)) ?>"><?= e(t('DHCP-Option 66 (Text)')) ?></label>
    <div class="dhcp-option66__value">
        <input type="text" id="dhcp-option66-<?= e(md5($value)) ?>" value="<?= e($value) ?>" readonly spellcheck="false" data-copy-source>
        <button type="button" class="button" data-copy-text="<?= e($value) ?>"><?= e(t('Kopieren')) ?></button>
    </div>
    <?php if (!$enrollmentOpen) : ?>
        <p class="hint"><?= e(t(
            'Der Erstzugang ist gerade geschlossen. Telefone, denen du unter „Neue Telefone“ eine Nebenstelle '
                . 'zuweist, bekommen ihre Konfiguration trotzdem (24 Stunden lang). Für von Hand angelegte '
                . 'Telefone den Erstzugang unter Telefone > Provisionierung öffnen.',
        )) ?></p>
    <?php endif; ?>
    <details<?= $compact ? '' : ' open' ?>>
        <summary><?= e(t('So trägst du Option 66 ein')) ?></summary>
        <dl class="infolist infolist--left">
            <dt><?= e(t('OPNsense, ISC DHCP')) ?></dt>
            <dd><?= e(t('Services > ISC DHCPv4 > LAN > Additional BOOTP/DHCP Options: Nummer 66, Typ Text, Wert wie oben.')) ?></dd>
            <dt><?= e(t('OPNsense, Dnsmasq')) ?></dt>
            <dd><?= e(t('Services > Dnsmasq DNS & DHCP > DHCP options: Option 66 (tftp-server), Wert wie oben.')) ?></dd>
            <dt><?= e(t('OPNsense, Kea')) ?></dt>
            <dd><?= e(t('Services > Kea DHCP > Kea DHCPv4 > Subnetz bearbeiten: TFTP-Server bzw. Option tftp-server-name, Wert wie oben.')) ?></dd>
            <dt>ISC dhcpd (dhcpd.conf)</dt>
            <dd><code class="dhcp-option66__code">option tftp-server-name "<?= e($value) ?>";</code></dd>
            <dt>dnsmasq (dnsmasq.conf)</dt>
            <dd><code class="dhcp-option66__code">dhcp-option=66,"<?= e($value) ?>"</code></dd>
            <dt>Kea (kea-dhcp4.conf)</dt>
            <dd><code class="dhcp-option66__code">{ "name": "tftp-server-name", "data": "<?= e($value) ?>" }</code></dd>
            <dt><?= e(t('Windows-Server, FRITZ!Box u. a.')) ?></dt>
            <dd><?= e(t('Bereichsoption 066 „Hostname des Startservers“ mit dem Wert wie oben. Die FRITZ!Box kann Option 66 nicht setzen; dort den Wert am Telefon unter Auto Provision eintragen.')) ?></dd>
        </dl>
        <p class="hint"><?= e(t(
            'Jedes Gerät im Netz kann Option 66 mitlesen. Das ist so gewollt: Ein Telefon bekommt nur etwas, wenn es '
                . 'hier angelegt oder zugewiesen ist. Am besten nur im Telefon-Netz (VLAN) setzen. Läuft im selben Netz '
                . 'noch eine andere Anlage (z. B. 3CX), holen sich nach dem nächsten Start alle Telefone die TX9-Adresse.',
        )) ?></p>
    </details>
</div>
