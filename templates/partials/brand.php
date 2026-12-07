<?php
/**
 * Logo in Kopfleiste, Anmeldung und Videokonferenz (Einstellungen > Logo und Kopfleiste).
 *
 * Gibt es eine Variante für helle Flächen, liegen beide Bilder im Dokument und
 * das Farbschema blendet per CSS-Variable das passende ein (--tx9-logo-*).
 *
 * @var array{showLogo: bool, logoUrl: string, logoLightUrl: string|null}|null $branding
 * @var string|null $on Untergrund: chrome (Kopfleiste), surface (Fläche) oder dark (immer dunkel)
 * @var bool|null $force Logo auch zeigen, wenn die Kopfleiste nur den Namen zeigen soll
 */
$branding ??= null;
$on ??= 'chrome';
if ($branding === null) {
    $branding = ['showLogo' => true, 'logoUrl' => '/branding/logo', 'logoLightUrl' => '/branding/logo-light'];
}
if (!$branding['showLogo'] && !($force ?? false)) {
    return;
}
?>
<span class="brand" data-on="<?= e($on) ?>">
    <?php if ($branding['logoLightUrl'] !== null) : ?>
        <img class="brand-logo brand-logo--main" src="<?= e($branding['logoUrl']) ?>" alt="">
        <img class="brand-logo brand-logo--alt" src="<?= e($branding['logoLightUrl']) ?>" alt="">
    <?php else : ?>
        <img class="brand-logo" src="<?= e($branding['logoUrl']) ?>" alt="">
    <?php endif; ?>
</span>
