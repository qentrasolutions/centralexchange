<?php
/**
 * Eine Zeile der Kachel Anlagenstatus mit farbiger Statusmarke (F-UI-04).
 *
 * @var string $key
 * @var string $label
 * @var string $value
 * @var string $state ok|error|warning|unknown
 * @var string $href
 */
?>
<li>
    <a href="<?= e($href) ?>">
        <span><?= e($label) ?></span>
        <span class="pill pill--<?= e($state) ?>" data-status="<?= e($key) ?>"><?= e($value) ?></span>
    </a>
</li>
