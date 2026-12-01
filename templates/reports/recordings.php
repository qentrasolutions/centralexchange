<?php
/**
 * Gesprächsaufzeichnungen (F-CC-01, NF-DS-04).
 *
 * @var \Cenx\View\View $view
 * @var array{from: string, to: string, q: string, direction: string, disposition: string} $filter
 * @var list<array<string, mixed>> $rows
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var bool $mask
 * @var bool $canSettings
 * @var string $announcement
 * @var string $retention
 * @var array<string, string> $prompts
 * @var int|string $recording
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
use Cenx\Reports\CallRecords;

?>
<h1 class="page-title"><?= e(t('Aufzeichnungen')) ?></h1>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if ((int) $recording === 0) : ?>
    <p class="alert alert--warning"><?= e(t('Zurzeit wird nichts aufgezeichnet. Aufzeichnung lässt sich je Nebenstelle, Warteschlange oder Trunk einschalten.')) ?></p>
<?php endif; ?>
<section class="card">
    <div class="card__head">
        <?= $view->partial('reports/filter', ['filter' => $filter, 'action' => '/recordings', 'full' => true]) ?>
    </div>
    <p class="muted"><?= e(t('Jedes Anhören, Herunterladen und Löschen wird im Revisionsprotokoll festgehalten.')) ?></p>
    <div class="table-scroll">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Zeit')) ?></th>
                <th scope="col"><?= e(t('Von')) ?></th>
                <th scope="col"><?= e(t('An')) ?></th>
                <th scope="col"><?= e(t('Dauer')) ?></th>
                <th scope="col"><?= e(t('Aufzeichnung')) ?></th>
                <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
            </tr></thead>
            <tbody>
            <?php if ($rows === []) : ?>
                <tr><td colspan="6" class="table__empty"><?= e(t('Keine Aufzeichnungen im gewählten Zeitraum.')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?= e(date('d.m.Y H:i:s', strtotime((string) $row['calldate']) ?: 0)) ?></td>
                    <td><?= e(CallRecords::mask((string) $row['src'], $mask)) ?></td>
                    <td><?= e(CallRecords::mask((string) $row['dst'], $mask)) ?></td>
                    <td><?= e(cenx_duration((int) $row['billsec'])) ?></td>
                    <td><audio controls preload="none" src="/recordings/file?id=<?= e($row['id']) ?>"></audio></td>
                    <td class="table__actions">
                        <a href="/recordings/file?id=<?= e($row['id']) ?>&amp;download=1"><?= e(t('Herunterladen')) ?></a>
                        <form method="post" action="/recordings/delete" class="inline-form" data-confirm="<?= e(t('Wirklich löschen?')) ?>">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="id" value="<?= e($row['id']) ?>">
                            <button type="submit" class="link-button link-button--danger"><?= e(t('Löschen')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $view->partial('reports/pager', ['page' => $page, 'total' => $total, 'perPage' => $perPage, 'filter' => $filter, 'action' => '/recordings']) ?>
</section>
<?php if ($canSettings) : ?>
    <section class="card">
        <h2><?= e(t('Einstellungen')) ?></h2>
        <form method="post" action="/recordings/settings" class="form form--narrow">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <label><?= e(t('Hinweis an Anrufer vor der Aufzeichnung')) ?>
                <select name="announcement">
                    <?php foreach ($prompts as $id => $name) : ?>
                        <option value="<?= e($id) ?>" <?= (string) $id === $announcement ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint"><?= e(t('Ansagen werden unter Sprachmenü (IVR) → Ansagen hochgeladen.')) ?></span>
            </label>
            <label><?= e(t('Aufzeichnungen automatisch löschen nach (Tagen)')) ?>
                <input type="number" name="retention" min="0" max="3650" value="<?= e($retention) ?>">
                <span class="hint"><?= e(t('0 = nie löschen')) ?></span>
            </label>
            <div class="form__actions">
                <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>
