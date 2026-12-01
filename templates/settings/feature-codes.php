<?php
/**
 * Einstellungen > Funktionscodes.
 *
 * @var \Cenx\View\View $view
 * @var array<string, string> $codes
 * @var array<string, string> $defaults
 * @var array<string, string> $labels
 * @var array<string, string> $usage
 * @var bool $canEdit
 * @var string|null $error
 * @var string|null $notice
 * @var callable(): string $csrfToken
 */
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/feature-codes']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Funktionscodes')) ?></h2>
    <p class="muted">
        <?= e(t('Diese Kennziffern wählt man am Telefon oder im Webclient, um Funktionen der Anlage zu nutzen. Sie gelten für alle Nebenstellen. Ein Code beginnt mit * oder # und darf nicht der Anfang eines anderen Codes sein.')) ?>
    </p>
    <form method="post" action="/settings/feature-codes" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <fieldset <?= $canEdit ? '' : 'disabled' ?>>
            <div class="table-wrap">
                <table class="table feature-codes">
                    <thead>
                    <tr>
                        <th scope="col"><?= e(t('Funktion')) ?></th>
                        <th scope="col"><?= e(t('Code')) ?></th>
                        <th scope="col"><?= e(t('Standard')) ?></th>
                        <th scope="col"><?= e(t('So geht es')) ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($labels as $key => $label) : ?>
                        <tr>
                            <th scope="row"><label for="code_<?= e($key) ?>"><?= e($label) ?></label></th>
                            <td>
                                <input type="text" id="code_<?= e($key) ?>"
                                       name="code_<?= e($key) ?>" value="<?= e($codes[$key] ?? '') ?>"
                                       placeholder="<?= e($defaults[$key]) ?>"
                                       pattern="[*#][0-9*#]{1,5}" maxlength="6" inputmode="tel" autocomplete="off"
                                       class="feature-codes__input" required>
                            </td>
                            <td><code><?= e($defaults[$key]) ?></code></td>
                            <td class="muted"><?= e(strtr($usage[$key], ['{code}' => $codes[$key] ?? $defaults[$key]])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted">
                <?= e(t('„Nicht stören“ und „Rufumleitung“ per Code gelten zusätzlich zu den Einstellungen der Nebenstelle im Webinterface und bleiben auch nach einem Neustart erhalten.')) ?>
            </p>
            <?php if ($canEdit) : ?>
                <div class="form__actions">
                    <button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button>
                </div>
            <?php else : ?>
                <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
            <?php endif; ?>
        </fieldset>
    </form>
    <?php if ($canEdit) : ?>
        <form method="post" action="/settings/feature-codes" class="inline-form"
              data-confirm="<?= e(t('Alle Funktionscodes auf die Standardwerte zurücksetzen?')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="reset" value="1">
            <button type="submit" class="link-button"><?= e(t('Standardwerte wiederherstellen')) ?></button>
        </form>
    <?php endif; ?>
</section>
