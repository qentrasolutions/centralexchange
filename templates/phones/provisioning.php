<?php
/**
 * Telefone > Provisionierung: Erstzugang, Passwort der Telefone,
 * Redirection-Dienste der Hersteller (Zero-Touch).
 *
 * @var array{url: string, username: string, password: string, host: string, open_until: string, url_with_auth: string} $access
 * @var \Tx9\View\View $view
 * @var string $adminPassword
 * @var array<string, string> $redirect
 * @var array<string, bool> $configured
 * @var array<string, string> $yealinkRegions
 * @var array<string, string> $gdmsRegions
 * @var bool $canEncrypt
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
$pill = static fn (bool $on): string => '<span class="pill pill--' . ($on ? 'ok' : 'unknown') . '">'
    . e($on ? t('eingerichtet') : t('aus')) . '</span>';
?>
<h1 class="page-title"><?= e(t('Provisionierung')) ?></h1>
<p><a href="/phones">← <?= e(t('Telefone')) ?></a></p>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('So kommen Telefone zu ihrer Konfiguration')) ?></h2>
    </div>
    <ol>
        <li><?= e(t('Telefon unter „Telefone“ mit MAC-Adresse anlegen und einer Nebenstelle zuordnen.')) ?></li>
        <li><?= e(t('Mit Hersteller-Dienst (unten): Das Telefon wird automatisch eingetragen und holt sich beim ersten Einschalten seine Konfiguration, auch außerhalb des Büros.')) ?></li>
        <li><?= e(t('Ohne Hersteller-Dienst: Erstzugang öffnen und die Adresse mit Erstzugang im Telefon oder per DHCP-Option 66 eintragen.')) ?></li>
        <li><?= e(t('Beim ersten Abruf bekommt jedes Telefon einen eigenen Zugang. Danach braucht es den Erstzugang nicht mehr und sieht nur seine eigene Konfiguration.')) ?></li>
    </ol>
</section>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Erstzugang neues Telefon')) ?></h2>
        <?php if ($access['open_until'] !== '') : ?>
            <span class="pill pill--warning"><?= e(t('offen bis {time} UTC', ['time' => $access['open_until']])) ?></span>
        <?php else : ?>
            <span class="pill pill--ok"><?= e(t('geschlossen')) ?></span>
        <?php endif; ?>
    </div>
    <p class="muted"><?= e(t('Der Erstzugang liefert nur Telefonen eine Konfiguration, die hier angelegt sind und sich noch nie mit eigenem Zugang gemeldet haben. Er schließt sich nach 24 Stunden von selbst.')) ?></p>
    <dl class="infolist infolist--left">
        <dt><?= e(t('Adresse')) ?></dt><dd><code><?= e($access['url']) ?></code></dd>
        <dt><?= e(t('Benutzername')) ?></dt><dd><code><?= e($access['username']) ?></code></dd>
        <dt><?= e(t('Passwort')) ?></dt><dd><code><?= e($access['password']) ?></code></dd>
        <dt><?= e(t('Adresse mit Erstzugang')) ?></dt>
        <dd><code><?= e($access['url_with_auth']) ?></code></dd>
    </dl>
    <form method="post" action="/phones/enrollment" class="form form--inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <?php if ($access['open_until'] !== '') : ?>
            <button type="submit" name="action" value="close" class="button"><?= e(t('Erstzugang schließen')) ?></button>
        <?php endif; ?>
        <button type="submit" name="action" value="open" class="button button--primary">
            <?= e($access['open_until'] !== '' ? t('Um 24 Stunden verlängern') : t('Für 24 Stunden öffnen')) ?>
        </button>
        <button type="submit" name="action" value="regenerate" class="button button--danger"><?= e(t('Neuen Erstzugang erzeugen')) ?></button>
    </form>
</section>

<section class="card" id="dhcp-option-66">
    <h2><?= e(t('DHCP-Option 66')) ?></h2>
    <?= $view->partial('phones/dhcp-option66', [
        'option66' => $access['url_with_auth'],
        'enrollmentOpen' => $access['open_until'] !== '',
    ]) ?>
    <p class="hint"><?= e(t('Nach „Neuen Erstzugang erzeugen“ ändert sich der Wert; dann auch im DHCP-Server ändern.')) ?></p>
</section>

<form method="post" action="/phones/provisioning" class="form" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">

    <section class="card">
        <h2><?= e(t('Passwort der Telefon-Weboberfläche')) ?></h2>
        <p class="muted"><?= e(t('TX9 setzt dieses Passwort für den Benutzer „admin“ auf allen Telefonen. Leer lassen, um das Passwort der Telefone nicht zu ändern.')) ?></p>
        <div class="form__row">
            <label><?= e(t('Passwort')) ?>
                <input type="text" name="admin_password" value="<?= e($adminPassword) ?>" maxlength="32" spellcheck="false">
            </label>
        </div>
        <label class="check">
            <input type="checkbox" name="admin_password_generate" value="1">
            <span><?= e(t('Neues zufälliges Passwort erzeugen')) ?></span>
        </label>
    </section>

    <section class="card">
        <h2><?= e(t('Hersteller-Dienste (Zero-Touch)')) ?></h2>
        <p class="muted"><?= e(t('Fabrikneue Telefone fragen beim ersten Start den Dienst ihres Herstellers, wo sie ihre Konfiguration bekommen. Ist ein Dienst eingerichtet, trägt TX9 jedes neue Telefon dort mit seinem eigenen Zugang ein.')) ?></p>
        <?php if (!$canEncrypt) : ?>
            <p class="alert alert--error"><?= e(t('Ohne app_key in der Konfiguration kann TX9 keine Zugänge verschlüsselt speichern.')) ?></p>
        <?php endif; ?>

        <h3>Yealink YMCS/RPS <?= $pill($configured['yealink']) ?></h3>
        <p class="hint"><?= e(t('Im Yealink-Management-Portal (YMCS) unter API eine Client-ID und ein Secret anlegen.')) ?></p>
        <div class="form__row">
            <label><?= e(t('Region')) ?>
                <select name="yealink_region">
                    <?php foreach ($yealinkRegions as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $redirect['yealink_region'] === $value ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?= e(t('Client-ID')) ?>
                <input type="text" name="yealink_client_id" value="<?= e($redirect['yealink_client_id']) ?>" maxlength="200">
            </label>
            <label><?= e(t('Secret')) ?>
                <input type="password" name="yealink_secret" value="" placeholder="<?= e($configured['yealink'] ? t('gespeichert, leer lassen zum Behalten') : '') ?>" maxlength="200">
            </label>
        </div>

        <h3>Snom SRAPS <?= $pill($configured['snom']) ?></h3>
        <p class="hint"><?= e(t('Im SRAPS-Portal unter „API Tokens“ einen Zugang anlegen.')) ?></p>
        <div class="form__row">
            <label><?= e(t('Access Key ID')) ?>
                <input type="text" name="snom_key_id" value="<?= e($redirect['snom_key_id']) ?>" maxlength="200">
            </label>
            <label><?= e(t('Secret')) ?>
                <input type="password" name="snom_secret" value="" placeholder="<?= e($configured['snom'] ? t('gespeichert, leer lassen zum Behalten') : '') ?>" maxlength="200">
            </label>
        </div>

        <h3>Grandstream GDMS <?= $pill($configured['grandstream']) ?></h3>
        <p class="hint"><?= e(t('In GDMS unter Systemeinstellungen > API Developer eine Client-ID und einen Secret Key beantragen. Im Standort in GDMS einmal den Konfigurationsserver auf die Adresse mit Erstzugang setzen; GDMS verlangt zu jedem Telefon die Seriennummer.')) ?></p>
        <div class="form__row">
            <label><?= e(t('Region')) ?>
                <select name="gdms_region">
                    <?php foreach ($gdmsRegions as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $redirect['gdms_region'] === $value ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?= e(t('Benutzername')) ?>
                <input type="text" name="gdms_username" value="<?= e($redirect['gdms_username']) ?>" maxlength="200">
            </label>
            <label><?= e(t('Passwort')) ?>
                <input type="password" name="gdms_password" value="" placeholder="<?= e($configured['grandstream'] ? t('gespeichert, leer lassen zum Behalten') : '') ?>" maxlength="200">
            </label>
        </div>
        <div class="form__row">
            <label><?= e(t('Client-ID')) ?>
                <input type="text" name="gdms_client_id" value="<?= e($redirect['gdms_client_id']) ?>" maxlength="200">
            </label>
            <label><?= e(t('Secret')) ?>
                <input type="password" name="gdms_secret" value="" placeholder="<?= e($configured['grandstream'] ? t('gespeichert, leer lassen zum Behalten') : '') ?>" maxlength="200">
            </label>
            <label><?= e(t('Standort-ID (optional)')) ?>
                <input type="text" name="gdms_site_id" value="<?= e($redirect['gdms_site_id']) ?>" inputmode="numeric" maxlength="20">
            </label>
        </div>
        <p class="hint"><?= e(t('Zum Abschalten eines Dienstes die Client-ID bzw. Access Key ID leeren.')) ?></p>
    </section>

    <div class="form__actions">
        <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
    </div>
</form>
