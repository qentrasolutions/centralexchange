<?php
/**
 * Grundlayout Admin-Webinterface (Abschnitt 5.11): Navigation links (F-UI-01),
 * Kopfleiste oben (F-UI-02), Inhalt rechts.
 *
 * @var \Cenx\View\View $view
 * @var string $content
 * @var string $title
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var list<array{path: string, label: string, icon: string, also?: list<string>}> $navigation
 * @var \Cenx\Auth\User $currentUser
 * @var string $currentPath
 * @var \Cenx\I18n\Translator $translator
 * @var string|null $logoVersion
 * @var string $uiDesign classic oder modern
 */
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>"<?= $view->partial('partials/html-attrs', ['context' => 'admin']) ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($csrfToken()) ?>">
    <title><?= e($title) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon', ['logoVersion' => $logoVersion ?? null]) ?>
    <link rel="stylesheet" href="/assets/css/admin.css">
    <link rel="stylesheet" href="/assets/css/modern-admin.css">
    <?= $view->partial('partials/theme-css') ?>
    <script src="/assets/js/admin.js" defer></script>
    <?php if ($translator->messages() !== []) : ?>
        <script type="application/json" id="cenx-i18n"><?= json_encode(
            $translator->messages(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) ?></script>
    <?php endif; ?>
</head>
<body class="admin">
<header class="topbar">
    <button type="button" class="topbar__toggle" data-nav-toggle aria-controls="sidebar" aria-expanded="true"
            title="<?= e(t('Menü ein- oder ausblenden')) ?>">
        <?= $view->partial('partials/icon', ['name' => 'menu']) ?>
    </button>
    <a class="topbar__brand" href="/">
        <?= $view->partial('partials/brand', ['logoVersion' => $logoVersion ?? null]) ?>
        <span><?= e($appName) ?></span>
    </a>
    <div class="topbar__spacer"></div>
    <?php $modern = ($uiDesign ?? 'classic') === 'modern'; ?>
    <form method="post" action="/account/design" class="topbar__design">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="design" value="<?= $modern ? 'classic' : 'modern' ?>">
        <input type="hidden" name="return" value="<?= e($currentPath ?? '/') ?>">
        <button type="submit" class="topbar__item" data-design-toggle
                title="<?= e($modern ? t('Zum klassischen Design wechseln') : t('Zum modernen Design wechseln')) ?>">
            <?= $view->partial('partials/icon', ['name' => 'design']) ?>
            <span class="visually-hidden"><?= e($modern ? t('Zum klassischen Design wechseln') : t('Zum modernen Design wechseln')) ?></span>
        </button>
    </form>
    <?php $night = ($uiTheme ?? 'light') === 'dark'; ?>
    <form method="post" action="/account/theme" class="topbar__theme">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <input type="hidden" name="theme" value="<?= $night ? 'light' : 'dark' ?>">
        <input type="hidden" name="return" value="<?= e($currentPath ?? '/') ?>">
        <button type="submit" class="topbar__item" data-theme-toggle
                title="<?= e($night ? t('Nachtmodus ausschalten') : t('Nachtmodus einschalten')) ?>">
            <?= $view->partial('partials/icon', ['name' => $night ? 'sun' : 'moon']) ?>
            <span class="visually-hidden"><?= e($night ? t('Nachtmodus ausschalten') : t('Nachtmodus einschalten')) ?></span>
        </button>
    </form>
    <?= $view->partial('partials/language-switch', ['class' => 'topbar__item']) ?>
    <a class="topbar__item" href="https://github.com/qentrasolutions/centralexchange#readme" title="<?= e(t('Hilfe')) ?>"
       rel="noopener" target="_blank">
        <?= $view->partial('partials/icon', ['name' => 'help']) ?>
    </a>
    <a class="topbar__user" href="/account" title="<?= e(t('Mein Konto')) ?> · <?= e($currentUser->role->label()) ?>"><?= e($currentUser->name()) ?></a>
    <form method="post" action="/logout" class="topbar__logout">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <button type="submit" class="topbar__item" title="<?= e(t('Abmelden')) ?>">
            <?= $view->partial('partials/icon', ['name' => 'logout']) ?>
            <span class="visually-hidden"><?= e(t('Abmelden')) ?></span>
        </button>
    </form>
</header>
<div class="shell">
    <nav class="sidebar" id="sidebar" aria-label="<?= e(t('Hauptnavigation')) ?>">
        <div class="quicksearch" data-quicksearch role="search">
            <button type="button" class="quicksearch__open" data-quicksearch-open
                    title="<?= e(t('Schnellsuche')) ?> (Strg+K)">
                <?= $view->partial('partials/icon', ['name' => 'search']) ?>
                <span class="visually-hidden"><?= e(t('Schnellsuche')) ?></span>
            </button>
            <label class="visually-hidden" for="quicksearch"><?= e(t('Schnellsuche')) ?></label>
            <input type="search" id="quicksearch" class="quicksearch__input" data-quicksearch-input
                   placeholder="<?= e(t('Suchen …')) ?>" autocomplete="off" spellcheck="false" maxlength="100"
                   role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="quicksearch-results"
                   title="<?= e(t('Seiten und Einträge suchen, z. B. Nebenstellen oder Benutzer')) ?> (Strg+K)">
        </div>
        <div class="quicksearch__results" id="quicksearch-results" role="listbox" data-quicksearch-results
             aria-label="<?= e(t('Suchergebnisse')) ?>" hidden></div>
        <ul data-quicksearch-menu>
            <?php foreach ($navigation as $item) : ?>
                <?php $active = false;
                foreach (array_merge([$item['path']], $item['also'] ?? []) as $prefix) {
                    $active = $active || $prefix === $currentPath
                        || ($prefix !== '/' && str_starts_with($currentPath, $prefix . '/'));
                } ?>
                <li>
                    <a href="<?= e($item['path']) ?>" class="<?= $active ? 'is-active' : '' ?>"
                        <?= $active ? 'aria-current="page"' : '' ?>>
                        <?= $view->partial('partials/icon', ['name' => $item['icon']]) ?>
                        <span><?= e(t($item['label'])) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <div class="content-wrap">
        <main class="content">
            <?= $content ?>
        </main>
        <?= $view->partial('partials/footer') ?>
    </div>
</div>
</body>
</html>
