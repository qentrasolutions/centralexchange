<?php
/**
 * Fußzeile aller Seiten.
 *
 * @var string|null $class zusätzliche CSS-Klasse
 */
?>
<footer class="site-footer<?= isset($class) && $class !== '' ? ' ' . e($class) : '' ?>">
    <?= e(t('Entwickelt von {company}', ['company' => 'Qentra Solutions'])) ?>
</footer>
