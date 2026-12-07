<?php
/**
 * Zeitraum und Suche.
 *
 * @var array{from: string, to: string, q: string, direction: string, disposition: string} $filter
 * @var string $action
 * @var bool $full
 */
$date = static fn (string $d): string => ($ts = strtotime($d)) !== false ? date('d.m.Y', $ts) : $d;
$directionLabels = ['' => t('alle'), 'in' => t('eingehend'), 'out' => t('ausgehend'), 'internal' => t('intern')];
$summary = [t('Zeitraum: {from} bis {to}', ['from' => $date($filter['from']), 'to' => $date($filter['to'])])];
if ($full) {
    $summary[] = t('Richtung: {value}', ['value' => $directionLabels[$filter['direction']] ?? $filter['direction']]);
    $summary[] = t('Ergebnis: {value}', ['value' => $filter['disposition'] === '' ? t('alle') : tx9_disposition($filter['disposition'])]);
    if ($filter['q'] !== '') {
        $summary[] = t('Suche: {value}', ['value' => $filter['q']]);
    }
}
?>
<p class="filter-summary print-only"><?= e(implode(' · ', $summary)) ?></p>
<form method="get" action="<?= e($action) ?>" class="form form--inline filter">
    <label><?= e(t('Von')) ?> <input type="date" name="from" value="<?= e($filter['from']) ?>"></label>
    <label><?= e(t('Bis')) ?> <input type="date" name="to" value="<?= e($filter['to']) ?>"></label>
    <?php if ($full) : ?>
        <label><?= e(t('Nummer oder Name')) ?> <input type="search" name="q" value="<?= e($filter['q']) ?>"></label>
        <label><?= e(t('Richtung')) ?>
            <select name="direction">
                <?php foreach ($directionLabels as $k => $label) : ?>
                    <option value="<?= e($k) ?>" <?= $filter['direction'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><?= e(t('Ergebnis')) ?>
            <select name="disposition">
                <option value=""><?= e(t('alle')) ?></option>
                <?php foreach (\Tx9\Reports\CallRecords::DISPOSITIONS as $d) : ?>
                    <option value="<?= e($d) ?>" <?= $filter['disposition'] === $d ? 'selected' : '' ?>><?= e(tx9_disposition($d)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <button type="submit" class="button"><?= e(t('Anzeigen')) ?></button>
</form>
