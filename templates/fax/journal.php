<?php
/**
 * Faxjournal: empfangene und gesendete Faxe aller Boxen.
 *
 * @var \Cenx\View\View $view
 * @var \Cenx\Admin\Modules\FaxBoxesModule $module
 * @var list<array<string, mixed>> $rows wie FaxJobs::present()
 * @var array<int|string, string> $boxes ID => Name
 * @var array{direction: string, status: string, box: int} $filter
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
use Cenx\Fax\FaxJobs;

$pills = [
    'received' => 'ok', 'sent' => 'ok', 'failed' => 'error', 'cancelled' => 'unknown',
    'queued' => 'warning', 'sending' => 'warning', 'retry' => 'warning',
];
$local = static fn (?string $iso): string => $iso === null ? '' : date('d.m.Y H:i', strtotime($iso) ?: 0);
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => '/fax/journal']) ?>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <form method="get" action="/fax/journal" class="form form--inline filter">
            <label><?= e(t('Richtung')) ?>
                <select name="direction">
                    <option value=""><?= e(t('alle')) ?></option>
                    <option value="in" <?= $filter['direction'] === 'in' ? 'selected' : '' ?>><?= e(t('empfangen')) ?></option>
                    <option value="out" <?= $filter['direction'] === 'out' ? 'selected' : '' ?>><?= e(t('gesendet')) ?></option>
                </select>
            </label>
            <label><?= e(t('Status')) ?>
                <select name="status">
                    <option value=""><?= e(t('alle')) ?></option>
                    <?php foreach (FaxJobs::statusLabels() as $value => $label) : ?>
                        <option value="<?= e($value) ?>" <?= $filter['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?= e(t('Faxbox')) ?>
                <select name="box">
                    <option value="0"><?= e(t('alle')) ?></option>
                    <?php foreach ($boxes as $id => $name) : ?>
                        <option value="<?= e((string) $id) ?>" <?= $filter['box'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="button"><?= e(t('Filtern')) ?></button>
        </form>
    </div>
    <div class="table-scroll">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Zeit')) ?></th>
                <th scope="col"><?= e(t('Richtung')) ?></th>
                <th scope="col"><?= e(t('Faxbox')) ?></th>
                <th scope="col"><?= e(t('Gegenstelle')) ?></th>
                <th scope="col"><?= e(t('Seiten')) ?></th>
                <th scope="col"><?= e(t('Status')) ?></th>
                <th scope="col"><?= e(t('Versuche')) ?></th>
                <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
            </tr></thead>
            <tbody>
            <?php if ($rows === []) : ?>
                <tr><td colspan="8" class="table__empty"><?= e(t('Noch keine Faxe.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?= e($local($row['time'])) ?></td>
                    <td><?= e($row['direction'] === 'in' ? t('empfangen') : t('gesendet')) ?>
                        <?php if ($row['user'] !== '') : ?><br><span class="muted"><?= e($row['user']) ?><?= $row['source'] === 'mail' ? ' · ' . e(t('per E-Mail')) : '' ?></span><?php endif; ?>
                    </td>
                    <td><?= e($row['box'] !== '' ? $row['box'] : '–') ?></td>
                    <td><?= e($row['number'] !== '' ? $row['number'] : t('unbekannt')) ?>
                        <?php if ($row['station'] !== '' && $row['station'] !== $row['number']) : ?><br><span class="muted"><?= e($row['station']) ?></span><?php endif; ?>
                        <?php if ($row['name'] !== '') : ?><br><span class="muted"><?= e($row['name']) ?></span><?php endif; ?>
                    </td>
                    <td><?= e((string) $row['pages']) ?></td>
                    <td><span class="pill pill--<?= e($pills[$row['status']] ?? 'unknown') ?>"><?= e($row['status_label']) ?></span>
                        <?php if ($row['next_attempt'] !== null) : ?><br><span class="muted"><?= e(t('nächster Versuch {time}', ['time' => $local($row['next_attempt'])])) ?></span><?php endif; ?>
                        <?php if ($row['error'] !== '') : ?><br><span class="muted"><?= e($row['error']) ?></span><?php endif; ?>
                    </td>
                    <td><?= $row['direction'] === 'out' ? e($row['attempts'] . ' / ' . $row['max_attempts']) : '' ?></td>
                    <td class="table__actions">
                        <?php if ($row['has_file']) : ?>
                            <a class="link-button" href="/fax/file?id=<?= e((string) $row['id']) ?>" target="_blank" rel="noopener"><?= e(t('Ansehen')) ?></a>
                        <?php endif; ?>
                        <?php if ($canEdit && ($row['can_retry'] || $row['can_cancel'])) : ?>
                            <form method="post" action="/fax/action" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e((string) $row['id']) ?>">
                                <?php if ($row['can_retry']) : ?>
                                    <button type="submit" name="action" value="retry" class="link-button"><?= e(t('Erneut senden')) ?></button>
                                <?php else : ?>
                                    <button type="submit" name="action" value="cancel" class="link-button"><?= e(t('Abbrechen')) ?></button>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
