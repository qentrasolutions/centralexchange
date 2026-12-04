<?php
/**
 * SIP-Zugangsdaten einer Nebenstelle.
 *
 * @var array<string, mixed> $extension
 * @var string $host
 * @var string $voicemailCode
 * @var array{0: int, 1: int} $sipPorts
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e(t('Zugangsdaten')) ?>: <?= e($extension['number']) ?> <?= e($extension['display_name']) ?></h1>
<p><a href="/extensions">← <?= e(t('Nebenstellen')) ?></a></p>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<section class="card">
    <p class="muted"><?= e(t('Diese Daten in Tischtelefon, Softphone oder App eintragen. Bis zu drei Geräte können sich gleichzeitig anmelden.')) ?></p>
    <dl class="infolist infolist--left">
        <dt><?= e(t('SIP-Server')) ?></dt><dd><code><?= e($host) ?></code></dd>
        <dt><?= e(t('Ports')) ?></dt><dd><?= e(t('{sip} (UDP/TCP), {tls} (TLS)', ['sip' => $sipPorts[0], 'tls' => $sipPorts[1]])) ?></dd>
        <dt><?= e(t('Benutzername')) ?></dt><dd><code><?= e($extension['sip_username']) ?></code></dd>
        <dt><?= e(t('Passwort')) ?></dt><dd><code><?= e($extension['sip_secret']) ?></code></dd>
        <dt><?= e(t('Mailbox-PIN')) ?></dt><dd><code><?= e($extension['voicemail_pin'] ?? '–') ?></code> <span class="muted">(<?= e($voicemailCode) ?>)</span></dd>
    </dl>
    <form method="post" action="/extensions/regenerate" class="form form--inline"
          data-confirm="<?= e(t('Neues Passwort erzeugen? Angemeldete Geräte verlieren die Verbindung, bis sie das neue Passwort haben.')) ?>">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= e($extension['id']) ?>">
        <button type="submit" class="button button--danger"><?= e(t('Neues Passwort erzeugen')) ?></button>
    </form>
</section>
