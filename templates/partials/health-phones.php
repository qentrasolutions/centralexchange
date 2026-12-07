<?php
/**
 * Kachel „Telefone: angemeldet, aber nicht erreichbar“. Wird beim ersten
 * Aufruf mit der Seite gerendert und von /api/dashboard als HTML nachgeliefert.
 *
 * @var \Tx9\View\View $view
 * @var array<string, mixed> $phones
 */

use Tx9\Dashboard\HealthMonitor;

$history = $phones['history'];
$peak = 0;
foreach ($history as $bucket) {
    $peak = max($peak, (int) ($bucket['unreachable'] ?? 0));
}
// Glatte Obergrenze, damit 1 Gerät nicht wie ein Totalausfall aussieht
$top = max(4, $peak);
$top = $top <= 5 ? $top : (int) (ceil($top / 5) * 5);
$plotH = 96;
$step = 10;
$kindLabels = [
    'phone' => t('Tischtelefon'),
    'web' => t('Webclient'),
    'mobile' => t('Smartphone'),
    'guest' => t('Gast'),
];
$bucketMinutes = HealthMonitor::BUCKET_MINUTES;
$connected = (bool) $phones['connected'];
$unreachable = (int) $phones['unreachable'];
?>
<div class="card__head">
    <h2 id="tile-health-phones"><?= e(t('Telefone: angemeldet, aber nicht erreichbar')) ?></h2>
    <a class="health__more" href="/phones"><?= e(t('Telefone')) ?></a>
</div>

<div class="health__stats">
    <div class="health__stat">
        <span class="health__value"><?= e($connected ? $phones['registered'] : '–') ?></span>
        <span class="health__label"><?= e(t('angemeldet')) ?></span>
    </div>
    <div class="health__stat">
        <span class="health__value"><?= e($connected ? $phones['reachable'] : '–') ?></span>
        <span class="health__label"><?= e(t('erreichbar')) ?></span>
    </div>
    <div class="health__stat health__stat--<?= $connected ? ($unreachable > 0 ? 'error' : 'ok') : 'unknown' ?>" data-health-unreachable="<?= e($unreachable) ?>">
        <span class="health__value"><?= e($connected ? $unreachable : '–') ?></span>
        <span class="health__label"><?= e(t('nicht erreichbar')) ?></span>
    </div>
</div>

<figure class="healthchart">
    <figcaption class="healthchart__head">
        <span><?= e(t('Nicht erreichbar, letzte 24 Stunden')) ?></span>
        <span><?= e(t('Höchstwert {n}', ['n' => $peak])) ?></span>
    </figcaption>
    <div class="healthchart__wrap">
        <svg class="healthchart__plot" viewBox="0 0 480 <?= $plotH + 4 ?>" preserveAspectRatio="none" role="img"
             aria-label="<?= e(t('Nicht erreichbare Telefone je halbe Stunde, letzte 24 Stunden')) ?>">
            <line class="healthchart__grid" x1="0" y1="2" x2="480" y2="2"/>
            <line class="healthchart__grid" x1="0" y1="<?= 2 + $plotH / 2 ?>" x2="480" y2="<?= 2 + $plotH / 2 ?>"/>
            <line class="healthchart__base" x1="0" y1="<?= $plotH + 2 ?>" x2="480" y2="<?= $plotH + 2 ?>"/>
            <?php foreach ($history as $i => $bucket) :
                $start = (int) strtotime($bucket['start']);
                $range = HealthMonitor::localTime($start, t('d.m. H:i')) . '–'
                    . HealthMonitor::localTime($start + $bucketMinutes * 60);
                $value = $bucket['unreachable'];
                $tip = $value === null
                    ? $range . ': ' . t('keine Messung')
                    : $range . ': ' . t('{n} nicht erreichbar von {total} angemeldet', [
                        'n' => $value, 'total' => (int) $bucket['registered'],
                    ]);
                $x = $i * $step;
                ?>
                <g class="healthchart__slot" data-tip="<?= e($tip) ?>" tabindex="-1">
                    <rect class="healthchart__hit" x="<?= $x ?>" y="0" width="<?= $step ?>" height="<?= $plotH + 4 ?>"/>
                    <?php if ($value !== null && $value > 0) :
                        $h = max(3, round($value / $top * $plotH, 1)); ?>
                        <rect class="healthchart__bar" x="<?= $x + 1 ?>" y="<?= $plotH + 2 - $h ?>" width="<?= $step - 2 ?>" height="<?= $h ?>"/>
                    <?php elseif ($value !== null) : ?>
                        <rect class="healthchart__zero" x="<?= $x + 1 ?>" y="<?= $plotH ?>" width="<?= $step - 2 ?>" height="2"/>
                    <?php endif; ?>
                </g>
            <?php endforeach; ?>
        </svg>
        <div class="healthchart__scale" aria-hidden="true"><span><?= e($top) ?></span><span><?= e($top / 2) ?></span></div>
    </div>
    <div class="healthchart__axis">
        <span><?= e(HealthMonitor::localTime((int) strtotime($history[0]['start']))) ?></span>
        <span><?= e(HealthMonitor::localTime((int) strtotime($history[intdiv(count($history), 2)]['start']))) ?></span>
        <span><?= e(t('jetzt')) ?></span>
    </div>
</figure>

<?php if (!$connected) : ?>
    <p class="health__empty"><?= e(t('Ohne Verbindung zu Asterisk ist der Zustand der Telefone unbekannt.')) ?></p>
<?php elseif ($phones['devices'] === []) : ?>
    <p class="health__empty health__empty--ok">
        <span class="pill pill--ok"><?= e(t('in Ordnung')) ?></span>
        <?= e($phones['registered'] > 0
            ? t('Alle angemeldeten Geräte antworten.')
            : t('Derzeit ist kein Gerät angemeldet.')) ?>
    </p>
<?php else : ?>
    <ul class="health__list">
        <?php foreach ($phones['devices'] as $device) : ?>
            <li class="health__item">
                <span class="health__dot health__dot--error" aria-hidden="true"></span>
                <span class="health__main">
                    <span><strong><?= e($device['number']) ?></strong> <?= e($device['name']) ?></span>
                    <small>
                        <?= e($kindLabels[$device['kind']] ?? $device['kind']) ?><?= $device['label'] !== '' ? ' · ' . e($device['label']) : '' ?><?= $device['address'] !== '' ? ' · ' . e($device['address']) : '' ?>
                    </small>
                </span>
                <span class="health__since" title="<?= e($device['user_agent']) ?>">
                    <?= e($device['since'] !== null
                        ? t('seit {when}', ['when' => HealthMonitor::localTime((int) strtotime($device['since']), t('d.m. H:i'))])
                        : '–') ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
