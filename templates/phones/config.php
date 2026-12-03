<?php
/**
 * Konfiguration eines Telefons: eigener Zugang, Hersteller-Dienst,
 * Neu laden / Neustart und Vorschau der erzeugten Datei.
 *
 * @var array<string, mixed> $phone
 * @var string $content
 * @var array{username: string, password: string, url: string, url_with_auth: string, host: string}|null $access
 * @var array{url: string, username: string, password: string, host: string, open_until: string} $enrollment
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
$id = (int) $phone['id'];
?>
<h1 class="page-title"><?= e(t('Konfiguration')) ?>: <?= e(\Cenx\Admin\Modules\PhonesModule::formatMac((string) $phone['mac'])) ?></h1>
<p><a href="/phones">← <?= e(t('Telefone')) ?></a></p>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Aktionen')) ?></h2>
    </div>
    <p class="muted"><?= e(t('Neu laden schickt dem angemeldeten Telefon die Aufforderung, seine Konfiguration sofort neu zu holen (SIP NOTIFY). Das Telefon muss dafür an seiner Nebenstelle angemeldet sein.')) ?></p>
    <form method="post" action="/phones/resync" class="form form--inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= e($id) ?>">
        <button type="submit" class="button button--primary"><?= e(t('Konfiguration neu laden')) ?></button>
        <button type="submit" name="reboot" value="1" class="button"><?= e(t('Telefon neu starten')) ?></button>
    </form>
</section>

<?php if ($access !== null) : ?>
    <section class="card">
        <div class="card__head">
            <h2><?= e(t('Eigener Zugang des Telefons')) ?></h2>
            <span class="pill pill--<?= $phone['enrolled_at'] !== null ? 'ok' : 'warning' ?>">
                <?= e($phone['enrolled_at'] !== null ? t('in Verwendung seit {time} UTC', ['time' => (string) $phone['enrolled_at']]) : t('wartet auf ersten Abruf')) ?>
            </span>
        </div>
        <p class="muted"><?= e(t('Mit diesem Zugang bekommt nur dieses Telefon seine Konfiguration. Für eine Einrichtung von Hand die Adresse mit Zugang im Telefon eintragen.')) ?></p>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Adresse')) ?></dt><dd><code><?= e($access['url']) ?></code></dd>
            <dt><?= e(t('Benutzername')) ?></dt><dd><code><?= e($access['username']) ?></code></dd>
            <dt><?= e(t('Passwort')) ?></dt><dd><code><?= e($access['password']) ?></code></dd>
            <dt><?= e(t('Adresse mit Zugang')) ?></dt><dd><code><?= e($access['url_with_auth']) ?></code></dd>
        </dl>
        <?php if ($phone['enrolled_at'] === null && $enrollment['open_until'] === '') : ?>
            <p class="hint"><?= e(t('Der Erstzugang ist geschlossen. Ohne Hersteller-Dienst oder eingetragene Adresse mit Zugang findet das Telefon seine Konfiguration nicht.')) ?>
                <a href="/phones/provisioning"><?= e(t('Provisionierung')) ?></a></p>
        <?php endif; ?>
        <form method="post" action="/phones/secret" class="form form--inline">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <button type="submit" class="button button--danger"><?= e(t('Neuen Zugang erzeugen')) ?></button>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Hersteller-Dienst')) ?></h2>
        <?php if ($phone['redirect_status'] === 'ok') : ?>
            <span class="pill pill--ok"><?= e(t('eingetragen')) ?></span>
        <?php elseif ($phone['redirect_status'] === 'error') : ?>
            <span class="pill pill--warning"><?= e(t('Fehler')) ?></span>
        <?php else : ?>
            <span class="pill pill--unknown"><?= e(t('nicht eingetragen')) ?></span>
        <?php endif; ?>
    </div>
    <?php if ((string) $phone['redirect_message'] !== '') : ?>
        <p><?= e((string) $phone['redirect_message']) ?> <span class="muted">(<?= e((string) $phone['redirect_at']) ?> UTC)</span></p>
    <?php endif; ?>
    <form method="post" action="/phones/redirect" class="form form--inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= e($id) ?>">
        <button type="submit" class="button"><?= e(t('Beim Hersteller-Dienst eintragen')) ?></button>
        <a href="/phones/provisioning"><?= e(t('Dienste einrichten')) ?></a>
    </form>
</section>

<section class="card">
    <h2><?= e(t('Erzeugte Konfiguration')) ?></h2>
    <p class="muted"><?= e(t('So holt sich das Telefon seine Einstellungen. Enthält das SIP-Passwort, nicht weitergeben.')) ?></p>
    <pre class="output"><?= e($content) ?></pre>
</section>
