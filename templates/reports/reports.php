<?php
/**
 * Berichte (F-REP-03) und Live-Ansicht der Warteschlangen (F-CC-03).
 *
 * @var \Cenx\View\View $view
 * @var array{from: string, to: string, q: string, direction: string, disposition: string} $filter
 * @var array<string, mixed> $report
 * @var array<string, array{waiting: int, longest_wait: int, completed: int, abandoned: int, agents: list<array{name: string, status: string, paused: bool, calls: int}>}> $live
 * @var array<string, string> $queueNames
 * @var bool $mask
 */
use Cenx\Reports\CallRecords;

$labels = ['in' => t('Eingehend'), 'out' => t('Ausgehend'), 'internal' => t('Intern')];
$maxDay = max(1, ...array_map(static fn (array $d): int => (int) $d['calls'], $report['daily'] ?: [['calls' => 1]]));
$maxHour = max(1, ...$report['hours']);
?>
<h1 class="page-title"><?= e(t('Berichte')) ?></h1>
<section class="card">
    <div class="card__head">
        <?= $view->partial('reports/filter', ['filter' => $filter, 'action' => '/reports', 'full' => false]) ?>
        <div class="card__actions no-print">
            <button type="button" class="button" data-print><?= e(t('Drucken / PDF')) ?></button>
        </div>
    </div>
    <div class="tiles">
        <?php foreach ($labels as $key => $label) : ?>
            <?php $d = $report['directions'][$key] ?? null; ?>
            <div class="card card--highlight stat">
                <h2><?= e($label) ?></h2>
                <p class="stat__value"><?= e($d['calls'] ?? 0) ?></p>
                <p class="muted">
                    <?= e(t('{answered} angenommen', ['answered' => $d['answered'] ?? 0])) ?> ·
                    <?= e(t('Gesprächszeit {time}', ['time' => cenx_duration((int) ($d['talk'] ?? 0))])) ?>
                </p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($live !== []) : ?>
    <section class="card">
        <h2><?= e(t('Warteschlangen jetzt')) ?></h2>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Warteschlange')) ?></th>
                    <th scope="col"><?= e(t('Wartende')) ?></th>
                    <th scope="col"><?= e(t('Längste Wartezeit')) ?></th>
                    <th scope="col"><?= e(t('Agenten frei / angemeldet')) ?></th>
                    <th scope="col"><?= e(t('Angenommen / aufgegeben heute')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($live as $queue => $state) : ?>
                    <?php $free = count(array_filter($state['agents'], static fn (array $a): bool => $a['status'] === '1' && !$a['paused'])); ?>
                    <tr>
                        <td><?= e($queueNames[$queue] ?? $queue) ?></td>
                        <td><?= e($state['waiting']) ?></td>
                        <td><?= e(cenx_duration($state['longest_wait'])) ?></td>
                        <td><?= e($free) ?> / <?= e(count($state['agents'])) ?></td>
                        <td><?= e($state['completed']) ?> / <?= e($state['abandoned']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Anrufvolumen je Tag')) ?></h2>
    <?php if ($report['daily'] === []) : ?>
        <p class="muted"><?= e(t('Keine Gespräche im gewählten Zeitraum.')) ?></p>
    <?php else : ?>
        <div class="barchart" role="img" aria-label="<?= e(t('Anrufvolumen je Tag')) ?>">
            <?php foreach ($report['daily'] as $day) : ?>
                <div class="barchart__col" title="<?= e(date('d.m.Y', strtotime((string) $day['day']) ?: 0)) ?>: <?= e($day['calls']) ?>">
                    <span class="barchart__bar h-<?= e((int) (round((int) $day['calls'] / $maxDay * 20) * 5)) ?>"></span>
                    <span class="barchart__bar barchart__bar--missed h-<?= e((int) (round((int) $day['missed'] / $maxDay * 20) * 5)) ?>"></span>
                    <span class="barchart__label"><?= e(date('d.m.', strtotime((string) $day['day']) ?: 0)) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted"><span class="legend legend--all"></span> <?= e(t('alle Gespräche')) ?> <span class="legend legend--missed"></span> <?= e(t('verpasst')) ?></p>
    <?php endif; ?>
</section>

<section class="card">
    <h2><?= e(t('Anrufe nach Uhrzeit')) ?></h2>
    <div class="barchart barchart--hours" role="img" aria-label="<?= e(t('Anrufe nach Uhrzeit')) ?>">
        <?php foreach ($report['hours'] as $hour => $calls) : ?>
            <div class="barchart__col" title="<?= e(sprintf('%02d:00', $hour)) ?>: <?= e($calls) ?>">
                <span class="barchart__bar h-<?= e((int) (round($calls / $maxHour * 20) * 5)) ?>"></span>
                <span class="barchart__label"><?= e($hour) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <h2><?= e(t('Nebenstellen')) ?></h2>
    <div class="table-scroll">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Nebenstelle')) ?></th>
                <th scope="col"><?= e(t('Ausgehend')) ?></th>
                <th scope="col"><?= e(t('Eingehend')) ?></th>
                <th scope="col"><?= e(t('Verpasst')) ?></th>
                <th scope="col"><?= e(t('Gesprächszeit')) ?></th>
            </tr></thead>
            <tbody>
            <?php if ($report['extensions'] === []) : ?>
                <tr><td colspan="5" class="table__empty"><?= e(t('Keine Gespräche im gewählten Zeitraum.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($report['extensions'] as $row) : ?>
                <tr>
                    <td><?= e($row['number']) ?> <?= e($row['display_name']) ?></td>
                    <td><?= e($row['outgoing']) ?></td>
                    <td><?= e($row['incoming']) ?></td>
                    <td><?= e($row['missed']) ?></td>
                    <td><?= e(cenx_duration((int) $row['talk'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($report['queues'] !== []) : ?>
    <section class="card">
        <h2><?= e(t('Warteschlangen')) ?></h2>
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Warteschlange')) ?></th>
                <th scope="col"><?= e(t('Anrufe')) ?></th>
                <th scope="col"><?= e(t('Angenommen')) ?></th>
                <th scope="col"><?= e(t('Mittlere Wartezeit')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($report['queues'] as $row) : ?>
                <tr>
                    <td><?= e($row['number']) ?> <?= e($row['name']) ?></td>
                    <td><?= e($row['calls']) ?></td>
                    <td><?= e($row['answered']) ?></td>
                    <td><?= e(cenx_duration((int) round((float) $row['avg_wait']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Zuletzt verpasste Anrufe')) ?></h2>
    <?php if ($report['missed'] === []) : ?>
        <p class="muted"><?= e(t('Keine verpassten Anrufe im gewählten Zeitraum.')) ?></p>
    <?php else : ?>
        <table class="table">
            <tbody>
            <?php foreach ($report['missed'] as $row) : ?>
                <tr>
                    <td><?= e(date('d.m.Y H:i', strtotime((string) $row['calldate']) ?: 0)) ?></td>
                    <td><?= e(CallRecords::mask((string) $row['src'], $mask)) ?></td>
                    <td><?= e(t('an {number}', ['number' => $row['dst']])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
