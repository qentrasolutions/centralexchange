<?php
/**
 * @var list<array{label: string, ok: bool, detail: string, required: bool}> $checks
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
$allOk = \Cenx\Installer\SystemCheck::allRequiredOk($checks);
?>
<section class="card">
    <h1 class="page-title"><?= e(t('Systemprüfung')) ?></h1>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <ul class="statuslist statuslist--plain">
        <?php foreach ($checks as $check) : ?>
            <li>
                <span><?= e($check['label']) ?><?php if ($check['detail'] !== '') : ?>
                    <small class="muted"> · <?= e($check['detail']) ?></small><?php endif; ?></span>
                <span class="pill pill--<?= $check['ok'] ? 'ok' : 'error' ?>"><?= e($check['ok'] ? t('in Ordnung') : t('Fehler')) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <p class="muted"><?= e(t('Im nächsten Schritt wird das Datenbankschema eingespielt.')) ?></p>
    <form method="post" action="/install/check">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <button type="submit" class="button button--primary" <?= $allOk ? '' : 'disabled' ?>><?= e(t('Datenbank einrichten und weiter')) ?></button>
        <?php if (!$allOk) : ?>
            <a class="button" href="/install"><?= e(t('Erneut prüfen')) ?></a>
        <?php endif; ?>
    </form>
</section>
