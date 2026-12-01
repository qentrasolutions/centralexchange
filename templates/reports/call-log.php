<?php
/**
 * Anrufliste (F-REP-02).
 *
 * @var \Cenx\View\View $view
 * @var array{from: string, to: string, q: string, direction: string, disposition: string} $filter
 * @var list<array<string, mixed>> $rows
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var bool $mask
 * @var bool $canSettings
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
use Cenx\Reports\CallRecords;

$directions = ['in' => t('eingehend'), 'out' => t('ausgehend'), 'internal' => t('intern')];
?>
<h1 class="page-title"><?= e(t('Anrufliste')) ?></h1>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<section class="card">
    <div class="card__head">
        <?= $view->partial('reports/filter', ['filter' => $filter, 'action' => '/call-log', 'full' => true]) ?>
        <div class="card__actions no-print">
            <a class="button" href="/call-log/export?<?= e(http_build_query($filter)) ?>"><?= e(t('CSV-Export')) ?></a>
            <button type="button" class="button" data-print><?= e(t('Drucken / PDF')) ?></button>
        </div>
    </div>
    <p class="muted"><?= e(t('{count} Gespräche im Zeitraum', ['count' => $total])) ?></p>
    <div class="table-scroll">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Zeit')) ?></th>
                <th scope="col"><?= e(t('Richtung')) ?></th>
                <th scope="col"><?= e(t('Von')) ?></th>
                <th scope="col"><?= e(t('An')) ?></th>
                <th scope="col"><?= e(t('Dauer')) ?></th>
                <th scope="col"><?= e(t('Ergebnis')) ?></th>
            </tr></thead>
            <tbody>
            <?php if ($rows === []) : ?>
                <tr><td colspan="6" class="table__empty"><?= e(t('Keine Gespräche im gewählten Zeitraum.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?= e(date('d.m.Y H:i:s', strtotime((string) $row['calldate']) ?: 0)) ?></td>
                    <td><?= e($directions[$row['direction']] ?? '') ?></td>
                    <td><?= e(CallRecords::mask((string) $row['src'], $mask)) ?>
                        <?php $name = trim((string) preg_replace('/\s*<[^>]*>$/', '', (string) $row['clid']), '" '); ?>
                        <?php if ($name !== '' && $name !== $row['src']) : ?><span class="muted"><?= e($name) ?></span><?php endif; ?>
                    </td>
                    <td><?= e(CallRecords::mask((string) $row['dst'], $mask)) ?></td>
                    <td><?= e(cenx_duration((int) $row['billsec'])) ?></td>
                    <td><span class="pill pill--<?= $row['disposition'] === 'ANSWERED' ? 'ok' : 'warning' ?>"><?= e(cenx_disposition((string) $row['disposition'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $view->partial('reports/pager', ['page' => $page, 'total' => $total, 'perPage' => $perPage, 'filter' => $filter, 'action' => '/call-log']) ?>
</section>
<?php if ($canSettings) : ?>
    <section class="card no-print">
        <h2><?= e(t('Datenschutz')) ?></h2>
        <form method="post" action="/call-log/settings" class="form form--inline">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <label class="check">
                <input type="checkbox" name="mask" value="1" <?= $mask ? 'checked' : '' ?>>
                <span><?= e(t('Letzte drei Ziffern externer Nummern in Anrufliste und Berichten ausblenden')) ?></span>
            </label>
            <button type="submit" class="button"><?= e(t('Speichern')) ?></button>
        </form>
    </section>
<?php endif; ?>
