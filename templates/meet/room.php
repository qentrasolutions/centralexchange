<?php
/**
 * Laufende Videokonferenz im Browser (Jitsi Meet eingebettet, Firmenlogo oben).
 *
 * @var array{title: string} $meeting
 * @var array<string, mixed> $join
 * @var string|null $logoVersion
 * @var string $jitsiBase
 * @var string $code
 * @var string $appName
 * @var \Tx9\View\View $view
 * @var \Tx9\I18n\Translator $translator
 */
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meeting['title']) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon') ?>
    <link rel="preconnect" href="<?= e($jitsiBase) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/admin.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/meet.css')) ?>">
    <script type="application/json" id="tx9-meet"><?= json_encode(
        $join,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
    ) ?></script>
    <script src="<?= e(asset('/assets/js/meet.js')) ?>" defer></script>
</head>
<body class="meet">
<header class="meet__bar">
    <?= $view->partial('partials/brand', ['on' => 'dark', 'force' => true]) ?>
    <span class="meet__title"><?= e($meeting['title']) ?></span>
</header>
<main class="meet__stage">
    <div class="meet__frame" data-meet-frame></div>
    <div class="meet__message" data-meet-left hidden>
        <h1><?= e(t('Sie haben das Meeting verlassen.')) ?></h1>
        <p><a class="button button--primary" href="/meet/<?= e($code) ?>"><?= e(t('Erneut beitreten')) ?></a></p>
    </div>
    <div class="meet__message" data-meet-failed hidden>
        <h1><?= e(t('Der Videokonferenz-Server ist nicht erreichbar.')) ?></h1>
        <p><?= e(t('Bitte später erneut versuchen oder die einladende Person verständigen.')) ?></p>
    </div>
</main>
</body>
</html>
