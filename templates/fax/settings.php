<?php
/**
 * Fax > Einstellungen: Wiederholungen, Übertragung, Aufbewahrung, Mail-to-Fax.
 *
 * @var \Cenx\View\View $view
 * @var \Cenx\Admin\Modules\FaxBoxesModule $module
 * @var \Cenx\Fax\FaxSettings $fax
 * @var array<string, string>|null $input nach einem Fehler
 * @var bool $canEdit
 * @var bool $mailReady
 * @var string|null $notice
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
$value = static fn (string $key, string $current): string => $input === null ? $current : (string) ($input[$key] ?? '');
$checked = static fn (string $key, bool $current): string
    => ($input === null ? $current : ($input[$key] ?? '') === '1') ? 'checked' : '';
?>
<h1 class="page-title"><?= e($module->title()) ?></h1>
<?= $view->partial('module/tabs', ['tabs' => $module->tabs(), 'active' => '/fax/settings']) ?>
<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<?php if (!$mailReady) : ?>
    <p class="alert alert--error" role="status"><?= e(t('Der E-Mail-Versand ist noch nicht eingerichtet (Einstellungen > E-Mail). Empfangene Faxe liegen bis dahin nur im Webclient und im Faxjournal.')) ?></p>
<?php endif; ?>

<form method="post" action="/fax/settings" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Senden')) ?></h2>
            <div class="form__row">
                <label><?= e(t('Versuche je Fax')) ?>
                    <input type="number" name="max_attempts" min="1" max="10" required value="<?= e($value('max_attempts', (string) $fax->maxAttempts)) ?>">
                </label>
                <label><?= e(t('Minuten bis zum nächsten Versuch')) ?>
                    <input type="number" name="retry_minutes" min="1" max="240" required value="<?= e($value('retry_minutes', (string) $fax->retryMinutes)) ?>">
                </label>
                <label><?= e(t('Gleichzeitige Sendungen')) ?>
                    <input type="number" name="parallel" min="1" max="20" required value="<?= e($value('parallel', (string) $fax->parallel)) ?>">
                </label>
            </div>
            <p class="muted"><?= e(t('Bei besetzt, keiner Annahme oder Abbruch wird es nach der eingestellten Zeit erneut versucht. Den Stand zeigt das Faxjournal und der Webclient.')) ?></p>
        </section>

        <section class="card">
            <h2><?= e(t('Übertragung')) ?></h2>
            <label class="check">
                <input type="checkbox" name="ecm" value="1" <?= $checked('ecm', $fax->ecm) ?>>
                <span><?= e(t('Fehlerkorrektur (ECM)')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Höchste Übertragungsrate')) ?>
                    <select name="max_rate">
                        <?php foreach (\Cenx\Fax\FaxSettings::RATES as $rate) : ?>
                            <option value="<?= e((string) $rate) ?>" <?= (int) $value('max_rate', (string) $fax->maxRate) === $rate ? 'selected' : '' ?>><?= e((string) $rate) ?> bit/s</option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <p class="muted"><?= e(t('T.38 wird je SIP-Trunk eingeschaltet. Ohne T.38 laufen Faxe als Audio über G.711; bei Abbrüchen hilft oft 9600 bit/s.')) ?></p>
        </section>

        <section class="card">
            <h2><?= e(t('Aufbewahrung')) ?></h2>
            <div class="form__row">
                <label><?= e(t('Aufbewahrung in Tagen')) ?>
                    <input type="number" name="keep_days" min="0" max="3650" required value="<?= e($value('keep_days', (string) $fax->keepDays)) ?>">
                </label>
            </div>
            <p class="muted"><?= e(t('Danach werden Faxe samt PDF gelöscht. 0 = nicht automatisch löschen.')) ?></p>
        </section>

        <section class="card">
            <h2><?= e(t('Mail-to-Fax')) ?></h2>
            <p class="muted"><?= e(t('Eine E-Mail mit PDF-Anhang an <faxnummer>@<faxdomain> geht als Fax hinaus. Der Mailserver übergibt solche E-Mails an „bin/cenx fax:mail“ (Anleitung im README). Absender muss ein Benutzerkonto sein, das Mitglied einer Faxbox mit Senderecht ist; mit [Name der Box] im Betreff wird eine bestimmte Box gewählt.')) ?></p>
            <label class="check">
                <input type="checkbox" name="mail_enabled" value="1" <?= $checked('mail_enabled', $fax->mailToFax) ?>>
                <span><?= e(t('Mail-to-Fax einschalten')) ?></span>
            </label>
            <div class="form__row">
                <label><?= e(t('Kennwort im Betreff (empfohlen)')) ?>
                    <input type="text" name="mail_secret" maxlength="40" autocomplete="off" value="<?= e($value('mail_secret', $fax->mailToFaxSecret)) ?>">
                </label>
            </div>
            <p class="muted"><?= e(t('Absenderadressen lassen sich fälschen. Mit Kennwort geht nur eine E-Mail hinaus, deren Betreff es enthält.')) ?></p>
        </section>

        <?php if ($canEdit) : ?>
            <div class="form__actions">
                <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
            </div>
        <?php endif; ?>
    </fieldset>
</form>
