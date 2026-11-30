<?php
/**
 * Rundanzeige für Festplatte, Arbeitsspeicher, CPU (F-UI-03).
 * Kreisumfang bei r = 42: 2π·42 ≈ 263,9.
 *
 * @var string $key
 * @var string $label
 * @var float|null $percent
 * @var string $detail
 */
$circumference = 263.9;
$filled = $percent === null ? 0 : round($circumference * $percent / 100, 1);
$level = $percent === null ? 'unknown' : ($percent >= 90 ? 'error' : ($percent >= 75 ? 'warning' : 'ok'));
?>
<figure class="gauge gauge--<?= e($level) ?>" data-gauge="<?= e($key) ?>">
    <svg viewBox="0 0 100 100" role="img" aria-label="<?= e($label) ?>">
        <circle class="gauge__track" cx="50" cy="50" r="42"/>
        <circle class="gauge__value" cx="50" cy="50" r="42" transform="rotate(-90 50 50)"
                stroke-dasharray="<?= e($filled) ?> <?= e($circumference) ?>"/>
        <text x="50" y="55" text-anchor="middle" data-gauge-text>
            <?= $percent === null ? '–' : e(number_format($percent, 0)) . ' %' ?>
        </text>
    </svg>
    <figcaption>
        <strong><?= e($label) ?></strong>
        <span data-gauge-detail><?= e($detail) ?></span>
    </figcaption>
</figure>
