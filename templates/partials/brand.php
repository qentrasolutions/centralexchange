<?php
/**
 * Logo in Kopfleiste und Anmeldung.
 *
 * @var string|null $logoVersion
 */
$logoVersion ??= null;
?>
<?php if ($logoVersion !== null) : ?>
    <img class="brand-logo" src="/branding/logo?v=<?= e($logoVersion) ?>" alt="">
<?php else : ?>
    <span class="brand-mark" aria-hidden="true">CENX</span>
<?php endif; ?>
