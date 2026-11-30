<?php
/**
 * @var string $token
 * @var string|null $error
 * @var callable(): string $csrfToken
 */
?>
<section class="card">
    <h1 class="page-title">Willkommen bei CentralExchange</h1>
    <p>
        Dieser Assistent richtet die Telefonanlage ein. Zur Sicherheit braucht er das Einrichtungs-Token,
        das <code>install.sh</code> am Ende ausgegeben hat. Wer den Link mit Token geöffnet hat, ist schon fertig
        und muss nur bestätigen.
    </p>
    <?php if ($error !== null) : ?>
        <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/install/token" class="form form--narrow">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <label>
            <span>Einrichtungs-Token</span>
            <input type="text" name="token" value="<?= e($token) ?>" autocomplete="off" required autofocus>
        </label>
        <button type="submit" class="button button--primary">Einrichtung starten</button>
    </form>
</section>
