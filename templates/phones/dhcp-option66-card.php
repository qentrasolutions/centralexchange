<?php

/**
 * Telefon anlegen: Wert für DHCP-Option 66 unter dem Formular.
 *
 * @var \Tx9\View\View $view
 * @var string $option66
 * @var bool $enrollmentOpen
 */
?>
<section class="card" id="dhcp-option-66">
    <h2><?= e(t('DHCP-Option 66')) ?></h2>
    <p class="muted"><?= e(t(
        'Damit das Telefon seine Konfiguration von selbst holt: diesen Wert als Option 66 im DHCP-Server eintragen '
            . '(einmal für alle Telefone) oder am Telefon unter Auto Provision als Server-Adresse. Mit Hersteller-Dienst '
            . '(Telefone > Provisionierung) ist beides nicht nötig.',
    )) ?></p>
    <?= $view->partial('phones/dhcp-option66', [
        'option66' => $option66,
        'enrollmentOpen' => $enrollmentOpen,
        'compact' => true,
    ]) ?>
</section>
