<?php
/**
 * @var \Cenx\View\View $view
 * @var array<string, string> $input
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $output
 * @var string|null $notice
 * @var array{ufw: string, fail2ban: bool, banned: int|null}|null $status
 * @var string $clientIp
 * @var callable(): string $csrfToken
 */
$ufwLabel = match ($status['ufw'] ?? null) {
    'active' => ['ok', t('aktiv')],
    'inactive' => ['warning', t('aus')],
    'missing' => ['error', t('nicht installiert')],
    default => ['unknown', t('unbekannt')],
};
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/network']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($output !== null && $output !== '') : ?>
    <pre class="output"><?= e($output) ?></pre>
<?php endif; ?>

<form method="post" action="/settings/network" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Telefone von außen (NAT)')) ?></h2>
            <p class="muted">
                <?= e(t('Steht der Server hinter einem Router, muss Asterisk die öffentliche Adresse kennen, sonst hören externe Telefone und Provider einander nicht (einseitige Sprache). Im Router die Ports aus der Tabelle unten auf diesen Server weiterleiten.')) ?>
            </p>
            <div class="form__row">
                <label><?= e(t('Öffentliche IP-Adresse oder Hostname')) ?>
                    <input type="text" name="external_address" value="<?= e($input['external_address']) ?>"
                           placeholder="<?= e(t('203.0.113.10 oder tel.firma.at')) ?>">
                    <span class="hint"><?= e(t('Leer lassen, wenn der Server selbst eine öffentliche Adresse hat.')) ?></span>
                </label>
                <label><?= e(t('Lokale Netze')) ?>
                    <textarea name="local_nets" rows="3" placeholder="192.168.0.0/16"><?= e($input['local_nets']) ?></textarea>
                    <span class="hint"><?= e(t('Eines pro Zeile. Telefone aus diesen Netzen gelten als intern.')) ?></span>
                </label>
            </div>
            <div class="form__row">
                <label><?= e(t('RTP-Ports von')) ?>
                    <input type="number" name="rtp_start" min="1024" max="65535" value="<?= e($input['rtp_start']) ?>" required>
                </label>
                <label><?= e(t('bis')) ?>
                    <input type="number" name="rtp_end" min="1024" max="65535" value="<?= e($input['rtp_end']) ?>" required>
                    <span class="hint"><?= e(t('Pro Gespräch werden zwei Ports gebraucht.')) ?></span>
                </label>
            </div>
        </section>

        <section class="card">
            <h2><?= e(t('SIP-Ports')) ?></h2>
            <p class="muted">
                <?= e(t('Ports, auf denen Telefone, Smartphones und Standorte die Anlage erreichen. Ein anderer Port als 5060 hält viele automatische Angriffe aus dem Internet fern und umgeht SIP-ALGs mancher Router. SIP-Trunks zum Provider sind davon nicht betroffen.')) ?>
            </p>
            <div class="form__row">
                <label><?= e(t('SIP (UDP und TCP)')) ?>
                    <input type="number" name="sip_port" min="1" max="65535" value="<?= e($input['sip_port']) ?>" required>
                    <span class="hint"><?= e(t('Standard: 5060')) ?></span>
                </label>
                <label><?= e(t('SIP über TLS')) ?>
                    <input type="number" name="sip_tls_port" min="1" max="65535" value="<?= e($input['sip_tls_port']) ?>" required>
                    <span class="hint"><?= e(t('Standard: 5061')) ?></span>
                </label>
            </div>
            <p class="hint">
                <?= e(t('Nach einer Änderung: Tischtelefone mit „Alle Telefone neu laden“ (Telefone) aktualisieren, Smartphones mit einem neuen QR-Code verbinden, Portweiterleitung im Router anpassen. Laufende Gespräche über TCP und TLS können beim Speichern abbrechen.')) ?>
            </p>
        </section>

        <section class="card">
            <div class="card__head">
                <h2><?= e(t('Firewall dieses Linux-Servers (ufw)')) ?></h2>
                <span class="pill pill--<?= e($ufwLabel[0]) ?>">ufw <?= e($ufwLabel[1]) ?></span>
            </div>
            <p class="muted">
                <?= e(t('Gemeint ist ausschließlich die Firewall direkt auf dem Server, auf dem CENX läuft (ufw unter Linux). Router, Hardware-Firewalls oder Firewalls beim Provider werden hier nicht verwaltet; dort müssen die Ports bei Bedarf selbst freigegeben werden.')) ?>
            </p>
            <label class="check">
                <input type="checkbox" name="firewall_enabled" value="1" <?= $input['firewall_enabled'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Server-Firewall (ufw) von CENX verwalten lassen')) ?></span>
            </label>
            <p class="muted">
                <?= e(t('CENX setzt die Firewall dann bei jedem Speichern komplett neu auf und lässt nur die Ports der Telefonanlage zu. Eigene ufw-Regeln gehen dabei verloren. SSH und Port 80 (für Let\'s Encrypt) bleiben immer offen.')) ?>
            </p>
            <div class="form__row">
                <label><?= e(t('SSH-Port')) ?>
                    <input type="number" name="ssh_port" min="1" max="65535" value="<?= e($input['ssh_port']) ?>" required>
                </label>
                <span></span>
            </div>
            <div class="form__row">
                <label><?= e(t('Webinterface erreichbar aus')) ?>
                    <textarea name="admin_nets" rows="3" placeholder="<?= e(t('leer = von überall')) ?>"><?= e($input['admin_nets']) ?></textarea>
                    <span class="hint"><?= e(t('Netze, eines pro Zeile. Deine aktuelle Adresse: {ip}', ['ip' => $clientIp])) ?></span>
                </label>
                <label><?= e(t('SIP erreichbar aus')) ?>
                    <textarea name="sip_nets" rows="3" placeholder="<?= e(t('leer = von überall')) ?>"><?= e($input['sip_nets']) ?></textarea>
                    <span class="hint"><?= e(t('Für Telefone unterwegs leer lassen; sonst Firmennetz und Provider eintragen.')) ?></span>
                </label>
            </div>
            <table class="ports">
                <tr><td>22/tcp</td><td><?= e(t('SSH (bzw. eingestellter Port)')) ?></td></tr>
                <tr><td>80/tcp</td><td><?= e(t('Let\'s Encrypt, Umleitung auf HTTPS')) ?></td></tr>
                <tr><td>443/tcp</td><td><?= e(t('Webinterface, WebRTC (WebSocket unter /ws)')) ?></td></tr>
                <tr><td><?= e($input['sip_port']) ?>/udp+tcp</td><td>SIP</td></tr>
                <tr><td><?= e($input['sip_tls_port']) ?>/tcp</td><td><?= e(t('SIP über TLS')) ?></td></tr>
                <tr><td><?= e($input['rtp_start']) ?>–<?= e($input['rtp_end']) ?>/udp</td><td><?= e(t('Sprache (RTP)')) ?></td></tr>
            </table>
        </section>

        <section class="card">
            <div class="card__head">
                <h2><?= e(t('Sperre nach Fehlversuchen (fail2ban)')) ?></h2>
                <?php if ($status !== null && $status['fail2ban']) : ?>
                    <span class="pill pill--ok"><?= e($status['banned'] !== null
                        ? t('aktiv, {count} gesperrt', ['count' => $status['banned']])
                        : t('aktiv')) ?></span>
                <?php else : ?>
                    <span class="pill pill--unknown"><?= e(t('aus')) ?></span>
                <?php endif; ?>
            </div>
            <label class="check">
                <input type="checkbox" name="fail2ban_enabled" value="1" <?= $input['fail2ban_enabled'] === '1' ? 'checked' : '' ?>>
                <span><?= e(t('Adressen nach fehlgeschlagenen SIP-Anmeldungen sperren')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Fehlversuche bis zur Sperre')) ?>
                    <input type="number" name="max_retry" min="1" max="100" value="<?= e($input['max_retry']) ?>" required>
                    <span class="hint"><?= e(t('innerhalb von 10 Minuten')) ?></span>
                </label>
                <label><?= e(t('Sperrdauer in Minuten')) ?>
                    <input type="number" name="ban_minutes" min="1" value="<?= e($input['ban_minutes']) ?>" required>
                </label>
            </div>
            <label><?= e(t('Nie sperren')) ?>
                <textarea name="ignore_nets" rows="2" placeholder="<?= e(t('z. B. Firmennetz und Provider')) ?>"><?= e($input['ignore_nets']) ?></textarea>
                <span class="hint"><?= e(t('Eine IP-Adresse oder ein Netz in CIDR-Schreibweise pro Zeile, z. B. 192.0.2.10 oder 10.0.0.0/24 (IPv6 ebenso, z. B. 2001:db8::/48). Diese Adressen werden von fail2ban nie gesperrt.')) ?></span>
            </label>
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
