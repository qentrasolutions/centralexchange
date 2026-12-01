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
    'active' => ['ok', 'aktiv'],
    'inactive' => ['warning', 'aus'],
    'missing' => ['error', 'nicht installiert'],
    default => ['unknown', 'unbekannt'],
};
?>
<h1 class="page-title">Einstellungen</h1>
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
            <h2>Telefone von außen (NAT)</h2>
            <p class="muted">
                Steht der Server hinter einem Router, muss Asterisk die öffentliche Adresse kennen, sonst hören
                externe Telefone und Provider einander nicht (einseitige Sprache). Im Router die Ports aus der
                Tabelle unten auf diesen Server weiterleiten.
            </p>
            <div class="form__row">
                <label>Öffentliche IP-Adresse oder Hostname
                    <input type="text" name="external_address" value="<?= e($input['external_address']) ?>"
                           placeholder="203.0.113.10 oder tel.firma.at">
                    <span class="hint">Leer lassen, wenn der Server selbst eine öffentliche Adresse hat.</span>
                </label>
                <label>Lokale Netze
                    <textarea name="local_nets" rows="3" placeholder="192.168.0.0/16"><?= e($input['local_nets']) ?></textarea>
                    <span class="hint">Eines pro Zeile. Telefone aus diesen Netzen gelten als intern.</span>
                </label>
            </div>
            <div class="form__row">
                <label>RTP-Ports von
                    <input type="number" name="rtp_start" min="1024" max="65535" value="<?= e($input['rtp_start']) ?>" required>
                </label>
                <label>bis
                    <input type="number" name="rtp_end" min="1024" max="65535" value="<?= e($input['rtp_end']) ?>" required>
                    <span class="hint">Pro Gespräch werden zwei Ports gebraucht.</span>
                </label>
            </div>
        </section>

        <section class="card">
            <div class="card__head">
                <h2>Firewall</h2>
                <span class="pill pill--<?= e($ufwLabel[0]) ?>">ufw <?= e($ufwLabel[1]) ?></span>
            </div>
            <label class="check">
                <input type="checkbox" name="firewall_enabled" value="1" <?= $input['firewall_enabled'] === '1' ? 'checked' : '' ?>>
                <span>Firewall von CENX verwalten lassen</span>
            </label>
            <p class="muted">
                CENX setzt die Firewall dann bei jedem Speichern komplett neu auf und lässt nur die Ports der
                Telefonanlage zu. Eigene ufw-Regeln gehen dabei verloren. SSH und Port 80 (für Let's Encrypt)
                bleiben immer offen.
            </p>
            <div class="form__row">
                <label>SSH-Port
                    <input type="number" name="ssh_port" min="1" max="65535" value="<?= e($input['ssh_port']) ?>" required>
                </label>
                <span></span>
            </div>
            <div class="form__row">
                <label>Webinterface erreichbar aus
                    <textarea name="admin_nets" rows="3" placeholder="leer = von überall"><?= e($input['admin_nets']) ?></textarea>
                    <span class="hint">Netze, eines pro Zeile. Deine aktuelle Adresse: <?= e($clientIp) ?></span>
                </label>
                <label>SIP erreichbar aus
                    <textarea name="sip_nets" rows="3" placeholder="leer = von überall"><?= e($input['sip_nets']) ?></textarea>
                    <span class="hint">Für Telefone unterwegs leer lassen; sonst Firmennetz und Provider eintragen.</span>
                </label>
            </div>
            <table class="ports">
                <tr><td>22/tcp</td><td>SSH (bzw. eingestellter Port)</td></tr>
                <tr><td>80/tcp</td><td>Let's Encrypt, Umleitung auf HTTPS</td></tr>
                <tr><td>443/tcp</td><td>Webinterface, WebRTC (WebSocket unter /ws)</td></tr>
                <tr><td>5060/udp+tcp</td><td>SIP</td></tr>
                <tr><td>5061/tcp</td><td>SIP über TLS</td></tr>
                <tr><td><?= e($input['rtp_start']) ?>–<?= e($input['rtp_end']) ?>/udp</td><td>Sprache (RTP)</td></tr>
            </table>
        </section>

        <section class="card">
            <div class="card__head">
                <h2>Sperre nach Fehlversuchen (fail2ban)</h2>
                <?php if ($status !== null && $status['fail2ban']) : ?>
                    <span class="pill pill--ok">aktiv<?= $status['banned'] !== null ? ', ' . e($status['banned']) . ' gesperrt' : '' ?></span>
                <?php else : ?>
                    <span class="pill pill--unknown">aus</span>
                <?php endif; ?>
            </div>
            <label class="check">
                <input type="checkbox" name="fail2ban_enabled" value="1" <?= $input['fail2ban_enabled'] === '1' ? 'checked' : '' ?>>
                <span>Adressen nach fehlgeschlagenen SIP-Anmeldungen sperren</span>
            </label>
            <div class="form__row">
                <label>Fehlversuche bis zur Sperre
                    <input type="number" name="max_retry" min="1" max="100" value="<?= e($input['max_retry']) ?>" required>
                    <span class="hint">innerhalb von 10 Minuten</span>
                </label>
                <label>Sperrdauer in Minuten
                    <input type="number" name="ban_minutes" min="1" value="<?= e($input['ban_minutes']) ?>" required>
                </label>
            </div>
            <label>Nie sperren
                <textarea name="ignore_nets" rows="2" placeholder="z. B. Firmennetz und Provider"><?= e($input['ignore_nets']) ?></textarea>
            </label>
        </section>
    </fieldset>

    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary">Speichern und anwenden</button>
        </div>
    <?php else : ?>
        <p class="muted">Nur Systemadministratoren können das ändern.</p>
    <?php endif; ?>
</form>
