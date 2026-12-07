<?php
/**
 * Backup und Wiederherstellung > Aus 3CX übernehmen.
 *
 * @var \Tx9\View\View $view
 * @var array<string, mixed>|null $snapshot
 * @var array<string, mixed>|null $plan
 * @var array<string, mixed>|null $result
 * @var array<string, string> $categories
 * @var string $uploadLimit
 * @var string|null $error
 * @var callable(): string $csrfToken
 */

use Tx9\Controller\ThreeCxImportController;
use Tx9\Import\ThreeCx\Importer;

$pills = [Importer::NEW => 'ok', Importer::EXISTS => 'info', Importer::UNSUPPORTED => 'unknown'];
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/import-3cx.css')) ?>">
<script src="<?= e(asset('/assets/js/import-3cx.js')) ?>" defer></script>
<h1 class="page-title"><?= e(t('Aus 3CX übernehmen')) ?></h1>
<p><a href="/backup">← <?= e(t('Backup und Wiederherstellung')) ?></a></p>

<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<?php if ($result !== null) : ?>
    <section class="card">
        <div class="card__head">
            <h2><?= e(t('Ergebnis der Übernahme')) ?></h2>
            <div class="card__actions">
                <a class="button" href="/backup/import-3cx/report"><?= e(t('Bericht herunterladen')) ?></a>
            </div>
        </div>
        <p class="alert alert--ok" role="status">
            <?= e(t('{created} Einträge übernommen, {failed} nicht übernommen.', [
                'created' => count($result['created']),
                'failed' => count($result['failed']),
            ])) ?>
        </p>
        <?php if (($result['asterisk'] ?? null) !== null) : ?>
            <p class="alert alert--error"><?= e(t('Gespeichert, aber: {problems}', ['problems' => $result['asterisk']])) ?></p>
        <?php endif; ?>
        <?php if ($result['failed'] !== []) : ?>
            <h3><?= e(t('Nicht übernommen')) ?></h3>
            <ul class="import-3cx__list">
                <?php foreach ($result['failed'] as $row) : ?>
                    <li><strong><?= e($row['label']) ?></strong>: <?= e($row['reason']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($result['notes'] !== []) : ?>
            <h3><?= e(t('Bitte prüfen')) ?></h3>
            <ul class="import-3cx__list">
                <?php foreach ($result['notes'] as $note) : ?>
                    <li><?= e($note) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <h3><?= e(t('Übernommen')) ?></h3>
        <ul class="import-3cx__list">
            <?php foreach ($result['created'] as $row) : ?>
                <li><?= e(($categories[$row['category']] ?? $row['category']) . ': ' . $row['label']) ?></li>
            <?php endforeach; ?>
        </ul>
        <h3><?= e(t('Nächste Schritte')) ?></h3>
        <ol class="import-3cx__list">
            <li><?= e(t('Telefone auf TX9 umstellen: unter Telefone die Provisionierungsadresse ablesen und am Telefon bzw. beim Hersteller-Dienst eintragen.')) ?></li>
            <li><?= e(t('SIP-Trunk erst umstellen, wenn 3CX abgeschaltet ist; beide Anlagen gleichzeitig an einem Anschluss stören sich.')) ?></li>
            <li><?= e(t('Zeitpläne, Durchwahlen und ausgehende Regeln mit einem Testanruf prüfen.')) ?></li>
        </ol>
    </section>
<?php endif; ?>

<?php if ($snapshot === null) : ?>
    <section class="card">
        <h2><?= e(t('3CX-Sicherung hochladen')) ?></h2>
        <p class="muted">
            <?= e(t('In 3CX (Version 18) unter Sicherung eine Sicherung erstellen und herunterladen. Die ZIP-Datei hier hochladen. Danach zeigt TX9, was übernommen werden kann; erst mit „Ausgewählte übernehmen“ wird etwas angelegt.')) ?>
        </p>
        <p class="muted">
            <?= e(t('Übernommen werden Nebenstellen, Gruppen, Klingelgruppen, Warteschlangen, Sprachmenüs mit Ansagen, SIP-Trunks, eingehende und ausgehende Regeln, Telefone und Kontakte. Vorhandenes in TX9 bleibt unverändert.')) ?>
        </p>
        <form method="post" action="/backup/import-3cx/upload" enctype="multipart/form-data" class="form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <div class="form__row">
                <label for="archive"><?= e(t('3CX-Sicherung (.zip)')) ?></label>
                <input type="file" id="archive" name="archive" accept=".zip,application/zip" required>
                <p class="field__hint">
                    <?= t('Höchstens {limit}. Größere Sicherungen auf dem Server mit {command} einlesen.', [
                        'limit' => e($uploadLimit),
                        'command' => '<code>bin/tx9 import:3cx &lt;datei&gt;</code>',
                    ]) ?>
                </p>
            </div>
            <div class="form__actions">
                <button type="submit" class="button button--primary"><?= e(t('Hochladen und prüfen')) ?></button>
            </div>
        </form>
    </section>
<?php else : ?>
    <section class="card">
        <div class="card__head">
            <h2><?= e(t('Vorschau')) ?></h2>
            <div class="card__actions">
                <a class="button" href="/backup/import-3cx/report"><?= e(t('Bericht herunterladen')) ?></a>
                <form method="post" action="/backup/import-3cx/discard" class="inline-form"
                      data-confirm="<?= e(t('Hochgeladene 3CX-Sicherung verwerfen?')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <button type="submit" class="button"><?= e(t('Verwerfen')) ?></button>
                </form>
            </div>
        </div>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Datei')) ?></dt>
            <dd><?= e((string) ($snapshot['meta']['file'] ?? '')) ?></dd>
            <dt><?= e(t('3CX-Version')) ?></dt>
            <dd><?= e((string) $snapshot['version']) ?></dd>
            <dt><?= e(t('Landesvorwahl')) ?></dt>
            <dd>+<?= e((string) $snapshot['country_code']) ?></dd>
        </dl>
        <?php foreach ($plan['settings'] as $name => $change) : ?>
            <?php if ($name === 'extension_length') : ?>
                <p class="alert alert--warning">
                    <?= e(t('Die Nebenstellen in 3CX haben {to} Ziffern. Mit der Übernahme wird die Länge der Kurzwahl in TX9 von {from} auf {to} gestellt.', $change)) ?>
                </p>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>

    <form method="post" action="/backup/import-3cx/apply" class="import-3cx" data-import-3cx>
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <?php foreach ($plan['categories'] as $category => $items) : ?>
            <?php if ($items === []) {
                continue;
            } ?>
            <?php $new = array_filter($items, static fn (array $i): bool => $i['status'] === Importer::NEW); ?>
            <section class="card">
                <div class="card__head">
                    <h2><?= e($categories[$category]) ?></h2>
                    <?php if ($new !== []) : ?>
                        <label class="check">
                            <input type="checkbox" data-import-all="<?= e($category) ?>" checked>
                            <span><?= e(t('alle {count} neuen auswählen', ['count' => count($new)])) ?></span>
                        </label>
                    <?php endif; ?>
                </div>
                <div class="table-wrap">
                    <table class="table import-3cx__table">
                        <thead>
                        <tr>
                            <th scope="col" class="import-3cx__check"><span class="visually-hidden"><?= e(t('Übernehmen')) ?></span></th>
                            <th scope="col"><?= e(t('Eintrag')) ?></th>
                            <th scope="col"><?= e(t('Status')) ?></th>
                            <th scope="col"><?= e(t('Details')) ?></th>
                            <th scope="col"><?= e(t('Hinweise')) ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $item) : ?>
                            <?php $id = 'item-' . substr(hash('sha256', $item['key']), 0, 12); ?>
                            <tr>
                                <td class="import-3cx__check">
                                    <?php if ($item['status'] === Importer::NEW) : ?>
                                        <input type="checkbox" id="<?= e($id) ?>" name="items[]" value="<?= e($item['key']) ?>"
                                               data-import-item="<?= e($category) ?>" checked>
                                    <?php endif; ?>
                                </td>
                                <td><label for="<?= e($id) ?>"><?= e($item['label']) ?></label></td>
                                <td>
                                    <span class="pill pill--<?= e($pills[$item['status']]) ?>">
                                        <?= e(ThreeCxImportController::statusLabel($item['status'])) ?>
                                    </span>
                                </td>
                                <td class="muted">
                                    <?php foreach ($item['facts'] as $fact => $value) : ?>
                                        <span class="import-3cx__fact"><?= e($fact) ?>: <?= e($value) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td>
                                    <?php if ($item['notes'] !== []) : ?>
                                        <ul class="import-3cx__notes">
                                            <?php foreach ($item['notes'] as $note) : ?>
                                                <li><?= e($note) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>

        <section class="card">
            <h2><?= e(t('Nicht übertragbar')) ?></h2>
            <p class="muted"><?= e(t('Diese Teile der 3CX-Sicherung übernimmt TX9 nicht. Sie stehen auch im Bericht.')) ?></p>
            <dl class="infolist infolist--left">
                <?php foreach ($plan['report'] as $row) : ?>
                    <dt><?= e($row['area']) ?></dt>
                    <dd><?= e($row['text']) ?></dd>
                <?php endforeach; ?>
            </dl>
        </section>

        <div class="form__actions import-3cx__actions">
            <button type="submit" class="button button--primary"><?= e(t('Ausgewählte übernehmen')) ?></button>
            <span class="muted"><?= e(t('Legt nur neue Einträge an. Die Asterisk-Konfiguration wird danach neu erzeugt.')) ?></span>
        </div>
    </form>
<?php endif; ?>
