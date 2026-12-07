<?php
/**
 * Kachel „Knotenverbund“: Zustand aller bekannten Knoten mit Verlauf über
 * 24 Stunden. Wird von /api/dashboard als HTML nachgeliefert.
 *
 * @var \Tx9\View\View $view
 * @var array<string, mixed> $nodes
 */

use Tx9\Dashboard\HealthMonitor;

$stateLabels = [
    'online' => t('online'),
    'degraded' => t('eingeschränkt'),
    'offline' => t('offline'),
    'unknown' => t('unbekannt'),
];
$pill = ['online' => 'ok', 'degraded' => 'warning', 'offline' => 'error', 'unknown' => 'unknown'];
$buckets = $nodes['buckets'] ?? [];
$bucketMinutes = HealthMonitor::BUCKET_MINUTES;
$segment = 10;
?>
<div class="card__head">
    <h2 id="tile-health-nodes"><?= e(t('Knotenverbund')) ?></h2>
    <a class="health__more" href="/mesh"><?= e(t('Knoten')) ?></a>
</div>

<?php if (!$nodes['enabled']) : ?>
    <p class="health__empty">
        <span class="pill pill--unknown"><?= e(t('ausgeschaltet')) ?></span>
        <?= e(t('Diese Anlage ist nicht Teil eines Knotenverbunds.')) ?>
        <a href="/mesh"><?= e(t('Einrichten')) ?></a>
    </p>
<?php else : ?>
    <div class="health__stats">
        <?php foreach (['online' => 'ok', 'degraded' => 'warning', 'offline' => 'error'] as $state => $tone) : ?>
            <div class="health__stat health__stat--<?= (int) $nodes['counts'][$state] > 0 ? $tone : 'none' ?>">
                <span class="health__value"><?= e($nodes['counts'][$state]) ?></span>
                <span class="health__label"><?= e($stateLabels[$state]) ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <ul class="health__list health__list--nodes">
        <li class="health__node">
            <div class="health__node-head">
                <span class="health__main">
                    <strong><?= e($nodes['self']['name'] !== '' ? $nodes['self']['name'] : $nodes['self']['id']) ?></strong>
                    <small><?= e($nodes['self']['id']) ?> · <?= e(t('dieser Knoten')) ?></small>
                </span>
                <span class="pill pill--<?= $nodes['self']['running'] ? 'ok' : 'error' ?>">
                    <?= e($nodes['self']['running'] ? t('Dienst läuft') : t('Dienst läuft nicht')) ?>
                </span>
            </div>
        </li>
        <?php foreach ($nodes['list'] as $node) : ?>
            <li class="health__node">
                <div class="health__node-head">
                    <span class="health__main">
                        <strong><?= e($node['name'] !== '' ? $node['name'] : $node['id']) ?></strong>
                        <small>
                            <?= e($node['id']) ?> ·
                            <?= e($node['state'] === 'offline'
                                ? t('zuletzt gesehen {when}', ['when' => HealthMonitor::ago($node['last_seen'])])
                                : ($node['direct'] ? t('direkt') : t('über {node}', ['node' => (string) $node['via']]))) ?>
                        </small>
                    </span>
                    <span class="pill pill--<?= e($pill[$node['state']]) ?>"><?= e($stateLabels[$node['state']]) ?></span>
                </div>
                <dl class="health__metrics">
                    <div><dt><?= e(t('Laufzeit')) ?></dt><dd><?= e($node['rtt_ms'] !== null ? $node['rtt_ms'] . ' ms' : '–') ?></dd></div>
                    <div><dt><?= e(t('Verlust')) ?></dt><dd><?= e($node['loss_pct'] !== null ? $node['loss_pct'] . ' %' : '–') ?></dd></div>
                    <div><dt><?= e(t('Zuletzt gesehen')) ?></dt><dd><?= e(HealthMonitor::ago($node['last_seen'])) ?></dd></div>
                </dl>
                <svg class="healthstrip" viewBox="0 0 <?= count($buckets) * $segment ?> 12" preserveAspectRatio="none" role="img"
                     aria-label="<?= e(t('Verlauf von {node}, letzte 24 Stunden', ['node' => $node['id']])) ?>">
                    <?php foreach ($node['history'] as $i => $state) :
                        $start = (int) ($buckets[$i] ?? 0);
                        $tip = HealthMonitor::localTime($start, t('d.m. H:i')) . '–'
                            . HealthMonitor::localTime($start + $bucketMinutes * 60) . ': '
                            . ($state === null ? t('keine Messung') : $stateLabels[$state]);
                        ?>
                        <rect class="healthstrip__seg healthstrip__seg--<?= e($state ?? 'none') ?>" data-tip="<?= e($tip) ?>"
                              x="<?= $i * $segment + 0.5 ?>" y="0" width="<?= $segment - 1 ?>" height="12"/>
                    <?php endforeach; ?>
                </svg>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($nodes['list'] === []) : ?>
        <p class="health__empty"><?= e(t('Noch keine anderen Knoten bekannt.')) ?></p>
    <?php else : ?>
        <div class="healthchart__axis">
            <span><?= e(HealthMonitor::localTime((int) ($buckets[0] ?? 0))) ?></span>
            <span><?= e(HealthMonitor::localTime((int) ($buckets[intdiv(count($buckets), 2)] ?? 0))) ?></span>
            <span><?= e(t('jetzt')) ?></span>
        </div>
        <ul class="healthstrip__legend">
            <li><span class="healthstrip__key healthstrip__key--online"></span><?= e(t('online')) ?></li>
            <li><span class="healthstrip__key healthstrip__key--degraded"></span><?= e(t('eingeschränkt')) ?></li>
            <li><span class="healthstrip__key healthstrip__key--offline"></span><?= e(t('offline')) ?></li>
            <li><span class="healthstrip__key healthstrip__key--none"></span><?= e(t('keine Messung')) ?></li>
        </ul>
    <?php endif; ?>
<?php endif; ?>
