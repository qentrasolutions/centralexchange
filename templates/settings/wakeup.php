<?php
/**
 * Einstellungen > Weckrufe.
 *
 * @var \Tx9\View\View $view
 * @var array<string, string> $input
 * @var array<string, string> $labels
 * @var array<string, array{0: int, 1: int}> $limits
 * @var array<int, string> $prompts
 * @var bool $canEdit
 * @var int $pending
 * @var array{state: string, last_run: ?string} $runner
 * @var string $cronLine
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/wakeup']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <div class="card__head">
        <h2><?= e(t('Dienst für Weckrufe')) ?></h2>
        <span class="pill pill--<?= $runner['state'] === 'ok' ? 'ok' : 'error' ?>">
            <?= e(match ($runner['state']) {
                'ok' => t('läuft'),
                'stale' => t('steht'),
                default => t('noch nie gelaufen'),
            }) ?>
        </span>
    </div>
    <?php if ($runner['last_run'] !== null) : ?>
        <p><?= e(t('Zuletzt gelaufen: {time}', [
            'time' => (new DateTimeImmutable($runner['last_run']))
                ->setTimezone(\Tx9\Backup\Schedule::serverTimezone())->format('d.m.Y H:i:s'),
        ])) ?></p>
    <?php endif; ?>
    <p class="muted">
        <?= e(t('Weckrufe ruft der Befehl bin/tx9 wakeup:run an, den der Cron-Dienst jede Minute startet. install.sh richtet ihn in /etc/cron.d/tx9-telephony ein, auch beim Update. Läuft er nicht, klingelt kein Weckruf, und der Empfang sieht einen roten Hinweis.')) ?>
    </p>
    <?php if ($runner['state'] !== 'ok') : ?>
        <div class="alert alert--error" role="alert">
            <p><?= e(t('Der Dienst läuft nicht. Auf dem Server als root einmal install.sh aus dem aktuellen Stand ausführen oder diese Zeile in /etc/cron.d/tx9-telephony ergänzen (Benutzer und Pfad anpassen):')) ?></p>
            <pre><code><?= e($cronLine) ?></code></pre>
            <p><?= e(t('Zum Prüfen: sudo -u www-data php /opt/tx9/bin/tx9 wakeup:run, danach diese Seite neu laden. Protokoll: /var/log/tx9-telephony.log')) ?></p>
        </div>
    <?php endif; ?>
</section>

<form method="post" action="/settings/wakeup" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <div class="card__head">
                <h2><?= e(t('Weckrufe')) ?></h2>
                <span class="pill pill--<?= $pending > 0 ? 'ok' : 'unknown' ?>">
                    <?= e(t('{count} offen', ['count' => $pending])) ?>
                </span>
            </div>
            <p class="muted">
                <?= e(t('Weckrufe stellt der Empfang im Webclient (Ansicht „Empfang“, Rolle Empfang / Vermittlung). Zur eingestellten Zeit klingelt die Nebenstelle auf allen Geräten, auch bei „Nicht stören“. Taste 1 bestätigt, Taste 2 schlummert. Ohne Bestätigung ruft die Anlage noch einmal an; nach dem letzten Versuch sieht der Empfang den Weckruf rot markiert und das Ereignisprotokoll meldet ihn.')) ?>
            </p>
            <div class="form__row">
                <?php foreach (['attempts', 'retry_minutes'] as $key) : ?>
                    <label><?= e($labels[$key]) ?>
                        <input type="number" name="<?= e($key) ?>" min="<?= e($limits[$key][0]) ?>" max="<?= e($limits[$key][1]) ?>"
                               value="<?= e($input[$key] ?? '') ?>" required>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="form__row">
                <?php foreach (['snooze_minutes', 'ring_seconds'] as $key) : ?>
                    <label><?= e($labels[$key]) ?>
                        <input type="number" name="<?= e($key) ?>" min="<?= e($limits[$key][0]) ?>" max="<?= e($limits[$key][1]) ?>"
                               value="<?= e($input[$key] ?? '') ?>" required>
                    </label>
                <?php endforeach; ?>
            </div>
            <label><?= e(t('Ansage')) ?>
                <select name="prompt_id">
                    <option value="0"><?= e(t('Mitgelieferte Ansage von Asterisk')) ?></option>
                    <?php foreach ($prompts as $id => $name) : ?>
                        <option value="<?= e($id) ?>" <?= (string) $id === ($input['prompt_id'] ?? '') ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint">
                    <?= e(t('Eigene Ansage aus der Ansagen-Bibliothek, z. B. „Guten Morgen, das ist Ihr Weckruf. Zum Bestätigen drücken Sie die 1, zum Schlummern die 2.“ Sie wird bis zu dreimal wiederholt, solange keine Taste kommt. Die mitgelieferte Ansage ist englisch.')) ?>
                </span>
            </label>
        </section>
    </fieldset>
    <?php if ($canEdit) : ?>
        <div class="form__actions">
            <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
        </div>
    <?php endif; ?>
</form>
