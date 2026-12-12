<?php
/**
 * Benutzer-Webclient (Lastenheft 5.12): Navigation links (F-WC-03), Suche und
 * Wählfeld oben, Statusmenü rechts oben. Inhalte baut webclient.js aus der
 * JSON-Schnittstelle unter /app/api.
 *
 * @var \Tx9\View\View $view
 * @var \Tx9\Auth\User $user
 * @var \Tx9\Auth\UserProfile|null $profile
 * @var array<string, mixed>|null $extension
 * @var list<array{id: string, label: string}> $statuses
 * @var string $appName
 * @var callable(): string $csrfToken
 * @var \Tx9\I18n\Translator $translator
 * @var array<string, mixed> $branding Einstellungen > Logo und Kopfleiste
 * @var string $uiDesign classic oder modern
 */
$name = $profile?->name() ?? $user->name();
$nav = [
    ['team', t('Team'), 'groups'],
    ['calls', t('Anrufe'), 'calllog'],
    ['contacts', t('Kontakte'), 'contacts'],
    ['voicemail', t('Voicemail'), 'voicemail'],
    ['queues', t('Warteschlangen'), 'queue'],
    ['conferences', t('Konferenzen'), 'conference'],
    ['fax', t('Fax'), 'fax'],
    ['chat', t('Chat'), 'chat'],
    ['meet', t('Meet'), 'video'],
    ['settings', t('Einstellungen'), 'settings'],
];
// Empfang: eigene Ansicht als erster Punkt, für die Rolle Empfang auch die Startansicht
$reception = $user->role->canUseReception();
if ($reception) {
    array_unshift($nav, ['reception', t('Empfang'), 'reception']);
}
$startView = $user->role === \Tx9\Auth\Role::Reception ? 'reception' : 'team';
?><!DOCTYPE html>
<html lang="<?= e($translator->locale()) ?>"<?= $view->partial('partials/html-attrs', ['context' => 'webclient']) ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="<?= e($csrfToken()) ?>">
    <meta name="theme-color" content="<?= ($uiDesign ?? 'classic') === 'modern' ? '#0a0a0a' : '#1d2733' ?>">
    <title><?= e(t('Webclient')) ?> · <?= e($appName) ?></title>
    <?= $view->partial('partials/favicon') ?>
    <link rel="manifest" href="/app/manifest.webmanifest">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="apple-mobile-web-app-title" content="<?= e($appName) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/webclient.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/modern-webclient.css')) ?>">
    <?= $view->partial('partials/theme-css') ?>
    <script src="<?= e(asset('/assets/vendor/sipjs/sip-0.21.2.min.js')) ?>" defer></script>
    <script src="<?= e(asset('/assets/js/meet.js')) ?>" defer></script>
    <script src="<?= e(asset('/assets/js/webclient.js')) ?>" defer></script>
    <?php if ($translator->messages() !== []) : ?>
        <script type="application/json" id="tx9-i18n"><?= json_encode(
            $translator->messages(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) ?></script>
    <?php endif; ?>
</head>
<body class="wc" data-view="<?= e($startView) ?>" data-start-view="<?= e($startView) ?>" data-voicemail-code="<?= e($voicemailCode ?? '*97') ?>">
<header class="wc-top">
    <a class="wc-top__brand" href="/app" title="<?= e($appName) ?>">
        <?= $view->partial('partials/brand') ?>
        <span class="wc-top__title<?= ($branding['showTitle'] ?? true) ? '' : ' visually-hidden' ?>"><?= e($appName) ?></span>
        <span class="wc-top__view" data-view-title><?= e($startView === 'reception' ? t('Empfang') : t('Team')) ?></span>
    </a>
    <?php $topLinks = \Tx9\Branding\Branding::linksFor($branding ?? ['links' => []], 'webclient'); ?>
    <?php $buttons = $branding['buttons'] ?? []; ?>
    <?php if ($topLinks !== []) : ?>
        <nav class="wc-top__links" aria-label="<?= e(t('Links')) ?>">
            <?php foreach ($topLinks as $link) : ?>
                <a class="wc-top__link" href="<?= e($link['url']) ?>"<?= $link['external'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($link['label']) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <div class="wc-top__spacer"></div>
    <span class="wc-reg" data-registration title="<?= e(t('Browser-Telefon')) ?>">
        <span class="wc-reg__dot"></span><span data-registration-text><?= e(t('Verbinde …')) ?></span>
    </span>
    <button type="button" class="wc-top__item" data-phone-toggle title="<?= e(t('Telefon')) ?>">
        <?= $view->partial('partials/icon', ['name' => 'phone']) ?>
    </button>
    <button type="button" class="wc-me" data-me-toggle aria-haspopup="menu" aria-expanded="false"
            title="<?= e($name) ?>">
        <span class="wc-avatar wc-avatar--small" data-me-avatar><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
        <span class="wc-presence wc-presence--available" data-me-presence></span>
    </button>
    <div class="wc-menu" data-me-menu role="menu" hidden>
        <div class="wc-menu__head">
            <strong><?= e($name) ?></strong>
            <?php if ($extension !== null) : ?>
                <span><?= e($extension['number']) ?></span>
            <?php endif; ?>
            <span class="wc-menu__message" data-me-message></span>
        </div>
        <?php foreach ($statuses as $status) : ?>
            <button type="button" role="menuitemradio" class="wc-menu__item" data-status="<?= e($status['id']) ?>">
                <span class="wc-presence wc-presence--<?= e($status['id']) ?>"></span><?= e($status['label']) ?>
            </button>
        <?php endforeach; ?>
        <hr>
        <button type="button" role="menuitem" class="wc-menu__item" data-status-dialog>
            <?= $view->partial('partials/icon', ['name' => 'clock']) ?><?= e(t('Status vorübergehend setzen …')) ?>
        </button>
        <button type="button" role="menuitem" class="wc-menu__item" data-ringer-toggle>
            <?= $view->partial('partials/icon', ['name' => 'ring']) ?><span data-ringer-label><?= e(t('Klingelton aus')) ?></span>
        </button>
        <?php $modern = ($uiDesign ?? 'classic') === 'modern'; ?>
        <?php if ($buttons['design'] ?? true) : ?>
        <button type="button" role="menuitem" class="wc-menu__item" data-design-toggle
                data-label-modern="<?= e(t('Modernes Design')) ?>" data-label-classic="<?= e(t('Klassisches Design')) ?>">
            <?= $view->partial('partials/icon', ['name' => 'design']) ?><span data-design-label><?= e($modern ? t('Klassisches Design') : t('Modernes Design')) ?></span>
        </button>
        <?php endif; ?>
        <?php if ($buttons['theme'] ?? true) : ?>
        <button type="button" role="menuitem" class="wc-menu__item" data-theme-toggle>
            <?= $view->partial('partials/icon', ['name' => 'moon']) ?><span data-theme-label><?= e(($uiTheme ?? null) === 'dark' ? t('Nachtmodus ausschalten') : t('Nachtmodus einschalten')) ?></span>
        </button>
        <?php endif; ?>
        <button type="button" role="menuitem" class="wc-menu__item" data-go="settings">
            <?= $view->partial('partials/icon', ['name' => 'settings']) ?><?= e(t('Einstellungen')) ?>
        </button>
        <?php foreach ($topLinks as $link) : ?>
            <a role="menuitem" class="wc-menu__item wc-menu__link" href="<?= e($link['url']) ?>"
                <?= $link['external'] ? 'target="_blank" rel="noopener"' : '' ?>>
                <?= $view->partial('partials/icon', ['name' => 'link']) ?><?= e($link['label']) ?>
            </a>
        <?php endforeach; ?>
        <?php if ($user->role->canAccessAdmin()) : ?>
            <a role="menuitem" class="wc-menu__item" href="/">
                <?= $view->partial('partials/icon', ['name' => 'dashboard']) ?><?= e(t('Admin-Webinterface')) ?>
            </a>
        <?php endif; ?>
        <hr>
        <form method="post" action="/app/logout">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <button type="submit" role="menuitem" class="wc-menu__item">
                <?= $view->partial('partials/icon', ['name' => 'logout']) ?><?= e(t('Abmelden')) ?>
            </button>
        </form>
    </div>
</header>

<nav class="wc-nav" aria-label="<?= e(t('Hauptnavigation')) ?>">
    <?php foreach ($nav as [$id, $label, $icon]) : ?>
        <a href="#<?= e($id) ?>" class="wc-nav__item" data-nav="<?= e($id) ?>">
            <?= $view->partial('partials/icon', ['name' => $icon]) ?>
            <span><?= e($label) ?></span>
            <?php if (in_array($id, ['calls', 'voicemail', 'chat', 'fax'], true)) : ?>
                <span class="wc-nav__badge" data-badge="<?= e($id) ?>" hidden></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<main class="wc-main">
    <div class="wc-toolbar">
        <form class="wc-search" data-search-form role="search">
            <?= $view->partial('partials/icon', ['name' => 'search']) ?>
            <input type="search" data-search autocomplete="off" spellcheck="false"
                   placeholder="<?= e(t('Personen suchen oder Nummer eingeben …')) ?>"
                   aria-label="<?= e(t('Personen suchen oder Nummer eingeben …')) ?>">
            <button type="submit" class="wc-button wc-button--call" title="<?= e(t('Anrufen')) ?>">
                <?= $view->partial('partials/icon', ['name' => 'phone']) ?>
            </button>
            <ul class="wc-suggest" data-suggest role="listbox" hidden></ul>
        </form>
        <div class="wc-toolbar__extra" data-toolbar-extra></div>
    </div>
    <div class="wc-banner" data-banner hidden></div>
    <div class="wc-emergency" data-emergency hidden aria-label="<?= e(t('Notrufe')) ?>"></div>
    <div class="wc-parked" data-parked hidden aria-label="<?= e(t('Geparkte Anrufe')) ?>"></div>
    <section class="wc-view" data-view-root aria-live="polite"></section>
    <?= $view->partial('partials/footer', ['class' => 'wc-footer']) ?>
</main>

<aside class="wc-phone" data-phone hidden aria-label="<?= e(t('Telefon')) ?>">
    <div class="wc-phone__head">
        <strong><?= e(t('Telefon')) ?></strong>
        <label class="wc-phone__device">
            <span><?= e(t('Anrufen über')) ?></span>
            <select data-device>
                <option value="browser"><?= e(t('Browser')) ?></option>
                <option value="phone"><?= e(t('Tischtelefon')) ?></option>
            </select>
        </label>
        <button type="button" class="wc-icon-button" data-phone-close title="<?= e(t('Schließen')) ?>">×</button>
    </div>
    <div class="wc-phone__calls" data-calls></div>
    <div class="wc-dialpad" data-dialpad>
        <input type="tel" class="wc-dialpad__display" data-dial-input autocomplete="off" inputmode="tel"
               aria-label="<?= e(t('Nummer')) ?>">
        <div class="wc-dialpad__keys">
            <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'] as $key) : ?>
                <button type="button" class="wc-key" data-key="<?= e($key) ?>"><?= e($key) ?><?php
                if ($key === '0') :
                    ?><small>+</small><?php
                endif; ?></button>
            <?php endforeach; ?>
        </div>
        <div class="wc-dialpad__actions">
            <button type="button" class="wc-button wc-button--call wc-button--wide" data-dial>
                <?= $view->partial('partials/icon', ['name' => 'phone']) ?><?= e(t('Anrufen')) ?>
            </button>
            <button type="button" class="wc-icon-button" data-backspace title="<?= e(t('Löschen')) ?>">⌫</button>
        </div>
    </div>
</aside>

<dialog class="wc-dialog" data-dialog>
    <form method="dialog" class="wc-dialog__form" data-dialog-form></form>
</dialog>
<audio data-remote-audio autoplay playsinline></audio>
<div class="wc-toast" data-toast role="status" hidden></div>
</body>
</html>
