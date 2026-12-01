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
 * @var list<array{path: string, label: string, icon: string, ready: bool}> $navigation
 * @var \Cenx\Auth\User $currentUser
 * @var string $currentPath
 */
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($csrfToken()) ?>">
    <title><?= e($title) ?> · <?= e($appName) ?></title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/css/admin.css">
    <script src="/assets/js/admin.js" defer></script>
</head>
<body class="admin">
<header class="topbar">
    <button type="button" class="topbar__toggle" data-nav-toggle aria-controls="sidebar" aria-expanded="true"
            title="Menü ein- oder ausblenden">
        <?= $view->partial('partials/icon', ['name' => 'menu']) ?>
    </button>
    <a class="topbar__brand" href="/">
        <span class="brand-mark" aria-hidden="true">cx</span>
        <span><?= e($appName) ?></span>
    </a>
    <div class="topbar__spacer"></div>
    <a class="topbar__item" href="/settings" title="Verfügbare Updates">
        <?= $view->partial('partials/icon', ['name' => 'update']) ?>
        <span class="badge" data-updates-count>0</span>
    </a>
    <label class="topbar__item">
        <span class="visually-hidden">Sprache</span>
        <select class="topbar__lang" disabled title="Englisch folgt (F-ADM-08)">
            <option value="de" selected>DE</option>
            <option value="en">EN</option>
        </select>
    </label>
    <a class="topbar__item" href="https://github.com/qentrasolutions/centralexchange#readme" title="Hilfe"
       rel="noopener" target="_blank">
        <?= $view->partial('partials/icon', ['name' => 'help']) ?>
    </a>
    <a class="topbar__user" href="/account" title="Mein Konto · <?= e($currentUser->role->label()) ?>"><?= e($currentUser->name()) ?></a>
    <form method="post" action="/logout" class="topbar__logout">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
        <button type="submit" class="topbar__item" title="Abmelden">
            <?= $view->partial('partials/icon', ['name' => 'logout']) ?>
            <span class="visually-hidden">Abmelden</span>
        </button>
    </form>
</header>
<div class="shell">
    <nav class="sidebar" id="sidebar" aria-label="Hauptnavigation">
        <ul>
            <?php foreach ($navigation as $item) : ?>
                <?php $active = $item['path'] === $currentPath
                    || ($item['path'] !== '/' && str_starts_with($currentPath, $item['path'] . '/')); ?>
                <li>
                    <a href="<?= e($item['path']) ?>" class="<?= $active ? 'is-active' : '' ?>"
                        <?= $active ? 'aria-current="page"' : '' ?>>
                        <?= $view->partial('partials/icon', ['name' => $item['icon']]) ?>
                        <span><?= e($item['label']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <main class="content">
        <?= $content ?>
    </main>
</div>
</body>
</html>
