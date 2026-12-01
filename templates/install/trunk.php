<?php
/**
 * @var string|null $error
 * @var array<string, string> $input
 * @var callable(): string $csrfToken
 */
$auth = $input['auth_mode'] ?? 'register';
$transport = $input['transport'] ?? 'udp';
?>
<section class="card">
    <h1 class="page-title"><?= e(t('SIP-Trunk')) ?></h1>
    <p>
        <?= e(t(
            'Die Zugangsdaten stehen in den Unterlagen deines SIP-Providers. Den Schritt kannst du überspringen '
            . 'und den Trunk später anlegen; bis dahin funktionieren nur interne Gespräche.',
        )) ?>
    </p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/install/trunk" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label><span><?= e(t('Bezeichnung')) ?></span>
            <input type="text" name="name" value="<?= e($input['name'] ?? '') ?>" placeholder="<?= e(t('z. B. Provider Hauptanschluss')) ?>"></label>
        <label><span><?= e(t('Provider (optional)')) ?></span>
            <input type="text" name="provider" value="<?= e($input['provider'] ?? '') ?>"></label>
        <label><span><?= e(t('SIP-Server (Registrar)')) ?></span>
            <input type="text" name="host" value="<?= e($input['host'] ?? '') ?>" placeholder="sip.provider.at"></label>
        <div class="form__row">
            <label><span><?= e(t('Port')) ?></span>
                <input type="number" name="port" value="<?= e($input['port'] ?? '5060') ?>" min="1" max="65535"></label>
            <label><span><?= e(t('Transport')) ?></span>
                <select name="transport">
                    <?php foreach (['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS'] as $value => $label) : ?>
                        <option value="<?= $value ?>" <?= $transport === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>
        <fieldset class="radios">
            <legend><?= e(t('Anmeldung beim Provider')) ?></legend>
            <label class="radio"><input type="radio" name="auth_mode" value="register" <?= $auth === 'register' ? 'checked' : '' ?>>
                <span><?= e(t('Mit Benutzername und Passwort (Registrierung)')) ?></span></label>
            <label class="radio"><input type="radio" name="auth_mode" value="ip" <?= $auth === 'ip' ? 'checked' : '' ?>>
                <span><?= e(t('Über die IP-Adresse (ohne Registrierung)')) ?></span></label>
        </fieldset>
        <label><span><?= e(t('Benutzername / Rufnummernblock-ID')) ?></span>
            <input type="text" name="username" value="<?= e($input['username'] ?? '') ?>" autocomplete="off"></label>
        <label><span><?= e(t('Passwort')) ?></span>
            <input type="password" name="secret" autocomplete="new-password"></label>
        <label><span><?= e(t('Rufnummern des Anschlusses (durch Komma getrennt)')) ?></span>
            <textarea name="numbers" rows="2" placeholder="+43 1 2345678, +43 1 2345679"><?= e($input['numbers'] ?? '') ?></textarea></label>
        <label><span><?= e(t('Anrufer-ID ausgehend (optional, sonst die erste Rufnummer)')) ?></span>
            <input type="text" name="caller_id_number" value="<?= e($input['caller_id_number'] ?? '') ?>" placeholder="+4312345678"></label>
        <p class="muted">
            <?= e(t(
                'Eingehende Anrufe auf diese Rufnummern klingeln zunächst an der ersten Nebenstelle. '
                . 'Dieser Trunk wird auch für Notrufe verwendet.',
            )) ?>
        </p>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Trunk anlegen und weiter')) ?></button>
            <button type="submit" name="skip" value="1" class="button" formnovalidate><?= e(t('Überspringen')) ?></button>
        </div>
    </form>
</section>
