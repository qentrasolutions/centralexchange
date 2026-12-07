<?php
/**
 * Adresse des Webclients zum Weitergeben (Benutzer > Allgemein > Web-Zugang).
 *
 * @var \Tx9\Admin\Field $field
 */
?>
<div class="webclient-link">
    <span class="webclient-link__label"><?= e(t('Webclient und Desktop-App')) ?></span>
    <p class="hint"><?= e(t('Im Webclient sieht die Person die Anwesenheit der Kollegen, telefoniert im Browser, hört die Mailbox ab und stellt Umleitungen ein. Anmeldung mit Benutzername oder E-Mail-Adresse und Passwort.')) ?></p>
    <div class="webclient-link__row">
        <a href="/app" target="_blank" rel="noopener" data-absolute-url>/app</a>
        <button type="button" class="button" data-copy-url><?= e(t('Adresse kopieren')) ?></button>
    </div>
</div>
