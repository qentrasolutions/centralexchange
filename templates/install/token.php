<?php
/**
 * @var \Cenx\View\View $view
 * @var \Cenx\I18n\Translator $translator
 * @var string $token
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
?>
<section class="card">
    <h1 class="page-title"><?= e(t('Willkommen bei CENX')) ?></h1>
    <div class="form form--narrow">
        <label>
            <span><?= e(t('Sprache der Einrichtung und Standardsprache der Anlage')) ?></span>
        </label>
        <p class="lang-choice">
            <?php foreach ($translator->available() as $code => $name) : ?>
                <a class="button <?= $code === $translator->locale() ? 'button--primary' : '' ?>" lang="<?= e($code) ?>"
                   href="/install?<?= e(http_build_query(array_filter(['token' => $token, 'lang' => $code]))) ?>"
                   <?= $code === $translator->locale() ? 'aria-current="true"' : '' ?>><?= e($name) ?></a>
            <?php endforeach; ?>
        </p>
    </div>
    <p>
        <?= t(
            'Dieser Assistent richtet die Telefonanlage ein. Zur Sicherheit braucht er das Einrichtungs-Token, '
            . 'das {script} am Ende ausgegeben hat. Wer den Link mit Token geöffnet hat, ist schon fertig '
            . 'und muss nur bestätigen.',
            ['script' => '<code>install.sh</code>'],
        ) ?>
    </p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/install/token" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span><?= e(t('Einrichtungs-Token')) ?></span>
            <input type="text" name="token" value="<?= e($token) ?>" autocomplete="off" required autofocus>
        </label>
        <button type="submit" class="button button--primary"><?= e(t('Einrichtung starten')) ?></button>
    </form>
</section>
