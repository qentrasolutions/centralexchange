<?php
/**
 * @var \Cenx\View\View $view
 * @var \Cenx\I18n\Translator $translator
 * @var string $content
 * @var string $appName
 * @var array<string, string> $steps
 * @var string $currentStep
 * @var array<string, string> $keepQuery
 */
$keys = array_keys($steps);
$currentIndex = $currentStep === 'done' ? count($keys) : (int) array_search($currentStep, $keys, true);
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Einrichtung')) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon', ['logoVersion' => $logoVersion ?? null]) ?>
    <link rel="stylesheet" href="/assets/css/admin.css">
    <script src="/assets/js/admin.js" defer></script>
</head>
<body class="installer">
<header class="topbar">
    <span class="topbar__brand">
        <?= $view->partial('partials/brand', ['logoVersion' => $logoVersion ?? null]) ?>
        <span><?= e($appName) ?> · <?= e(t('Einrichtung')) ?></span>
    </span>
    <div class="topbar__spacer"></div>
    <?= $view->partial('partials/language-switch', ['class' => 'topbar__item', 'keep' => $keepQuery ?? []]) ?>
</header>
<main class="installer__main">
    <ol class="wizard" aria-label="<?= e(t('Schritte')) ?>">
        <?php foreach ($keys as $i => $key) : ?>
            <li class="<?= $i < $currentIndex ? 'is-done' : ($i === $currentIndex ? 'is-current' : '') ?>"
                <?= $i === $currentIndex ? 'aria-current="step"' : '' ?>>
                <span class="wizard__nr"><?= $i < $currentIndex ? '✓' : $i + 1 ?></span>
                <span><?= e(t($steps[$key])) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?= $content ?>
</main>
<?= $view->partial('partials/footer') ?>
</body>
</html>
