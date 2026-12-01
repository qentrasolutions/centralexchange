<?php
/**
 * @var string|null $error
 * @var array<string, string> $input
 * @var callable(): string $csrfToken
 */
$length = $input['extension_length'] ?? '3';
?>
<section class="card">
    <h1 class="page-title"><?= e(t('Telefonanlage')) ?></h1>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/install/telephony" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label><span><?= e(t('Hostname der Anlage (optional)')) ?></span>
            <input type="text" name="fqdn" value="<?= e($input['fqdn'] ?? (gethostname() ?: '')) ?>" placeholder="pbx.firma.at"></label>
        <label><span><?= e(t('Öffentliche IP-Adresse (optional, für Telefone im Homeoffice)')) ?></span>
            <input type="text" name="public_ip" value="<?= e($input['public_ip'] ?? '') ?>" placeholder="203.0.113.10"></label>
        <label><span><?= e(t('Länge der Kurzwahl')) ?></span>
            <select name="extension_length">
                <option value="3" <?= $length === '3' ? 'selected' : '' ?>><?= e(t('3-stellig (100–999)')) ?></option>
                <option value="4" <?= $length === '4' ? 'selected' : '' ?>><?= e(t('4-stellig (1000–9999)')) ?></option>
            </select></label>
        <label><span><?= e(t('Erste Nebenstelle')) ?></span>
            <input type="text" name="first_extension" inputmode="numeric" value="<?= e($input['first_extension'] ?? '100') ?>" required></label>
        <label><span><?= e(t('Wie viele Nebenstellen jetzt anlegen?')) ?></span>
            <input type="number" name="extension_count" min="1" max="50" value="<?= e($input['extension_count'] ?? '5') ?>" required></label>
        <label><span><?= e(t('Höchstens gleichzeitige externe Gespräche')) ?></span>
            <input type="number" name="max_concurrent_calls" min="1" max="500" value="<?= e($input['max_concurrent_calls'] ?? '15') ?>" required></label>
        <p class="muted">
            <?= e(t(
                'Externe Nummern wählt man mit vorangestellter 0. Neue Nebenstellen dürfen Inland und Mobilnetz '
                . 'anrufen; Ausland und Mehrwertnummern bleiben gesperrt, bis sie je Nebenstelle freigegeben werden. '
                . 'Notrufe gehen immer.',
            )) ?>
        </p>
        <button type="submit" class="button button--primary"><?= e(t('Weiter')) ?></button>
    </form>
</section>
