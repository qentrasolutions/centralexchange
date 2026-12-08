<?php
/**
 * Einstellungen > Logo und Kopfleiste.
 *
 * @var array{title: string, display: string, buttons: array<string, bool>, help_url: string,
 *     links: list<array{label: string, url: string, place: string}>} $values
 * @var array<string, mixed> $brandingView
 * @var bool $canEdit
 * @var string|null $notice
 * @var string|null $error
 * @var int $maxBytes
 * @var list<string> $withBackground
 * @var callable(): string $csrfToken
 * @var \Tx9\View\View $view
 */

use Tx9\Branding\Branding;
use Tx9\Branding\Logo;

$displays = [
    Branding::DISPLAY_BOTH => t('Logo und Name'),
    Branding::DISPLAY_LOGO => t('Nur Logo'),
    Branding::DISPLAY_TITLE => t('Nur Name'),
];
$places = [
    Branding::PLACE_BOTH => t('Admin und Webclient'),
    Branding::PLACE_ADMIN => t('Nur Admin-Webinterface'),
    Branding::PLACE_WEBCLIENT => t('Nur Webclient'),
];
$links = $values['links'];
while (count($links) < Branding::MAX_LINKS) {
    $links[] = ['label' => '', 'url' => '', 'place' => Branding::PLACE_BOTH];
}
$images = [
    Logo::LOGO => [
        t('Logo'),
        t('Erscheint in der Kopfleiste von Admin-Webinterface und Webclient, auf der Anmeldeseite und in Videokonferenzen. Für dunkle Kopfleisten am besten mit heller Schrift und transparentem Hintergrund (PNG oder SVG), etwa 3:1 im Querformat.'),
        '/branding/logo',
    ],
    Logo::LOGO_LIGHT => [
        t('Logo für helle Flächen (optional)'),
        t('Wird gezeigt, wo der Untergrund hell ist: Anmeldeseite im Tagmodus und Kopfleisten mit heller Farbe. Ohne diese Variante gilt überall das Logo oben.'),
        '/branding/logo-light',
    ],
    Logo::ICON => [
        t('Symbol für Browser-Tab und Startbildschirm (optional)'),
        t('Quadratisch, z. B. 512 × 512 Pixel. Ohne eigenes Symbol dient das eigene Logo als Symbol, sonst das TX9-Symbol.'),
        '/branding/icon',
    ],
];
?>
<h1 class="page-title"><?= e(t('Einstellungen')) ?></h1>
<?= $view->partial('partials/settings-tabs', ['active' => '/settings/branding']) ?>

<?php if ($notice !== null) : ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Vorschau')) ?></h2>
    <p class="muted"><?= e(t('So erscheint das Logo auf dunklem und hellem Untergrund. Welche Variante gilt, richtet sich nach dem Farbschema und dem Nachtmodus.')) ?></p>
    <div class="branding-preview">
        <div class="branding-preview__bar branding-preview__bar--dark">
            <?php if ($brandingView['showLogo']) : ?>
                <img src="<?= e($brandingView['logoUrl']) ?>" alt="<?= e(t('Logo auf dunklem Untergrund')) ?>">
            <?php endif; ?>
            <?php if ($brandingView['showTitle']) : ?>
                <strong><?= e($brandingView['title']) ?></strong>
            <?php endif; ?>
        </div>
        <div class="branding-preview__bar branding-preview__bar--light">
            <?php if ($brandingView['showLogo']) : ?>
                <img src="<?= e($brandingView['logoLightUrl'] ?? $brandingView['logoUrl']) ?>" alt="<?= e(t('Logo auf hellem Untergrund')) ?>">
            <?php endif; ?>
            <?php if ($brandingView['showTitle']) : ?>
                <strong><?= e($brandingView['title']) ?></strong>
            <?php endif; ?>
        </div>
    </div>
</section>

<form method="post" action="/settings/branding" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
        <section class="card">
            <h2><?= e(t('Kopfleiste')) ?></h2>
            <div class="form__row">
                <label><?= e(t('Name der Anlage')) ?>
                    <input type="text" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(Branding::MAX_TITLE) ?>"
                           placeholder="TX9">
                    <span class="hint"><?= e(t('Steht neben dem Logo, auf der Anmeldeseite, im Browser-Tab und als Name der Webclient-App. Leer lassen für „TX9“.')) ?></span>
                </label>
                <fieldset class="radios">
                    <legend><?= e(t('Anzeige oben links')) ?></legend>
                    <?php foreach ($displays as $key => $label) : ?>
                        <label class="radio">
                            <input type="radio" name="display" value="<?= e($key) ?>" <?= $values['display'] === $key ? 'checked' : '' ?>>
                            <span><?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            </div>
            <fieldset class="radios">
                <legend><?= e(t('Schaltflächen')) ?></legend>
                <?php foreach (Branding::BUTTONS as $key => $label) : ?>
                    <label class="check">
                        <input type="checkbox" name="buttons[]" value="<?= e($key) ?>" <?= ($values['buttons'][$key] ?? true) ? 'checked' : '' ?>>
                        <?= e(t($label)) ?>
                    </label>
                <?php endforeach; ?>
                <span class="hint"><?= e(t('Design und Nachtmodus stehen im Webclient im Menü unter dem eigenen Namen. Ausgeblendete Umschalter bleiben unter „Mein Konto“ bzw. in den Webclient-Einstellungen erreichbar.')) ?></span>
            </fieldset>
            <label><?= e(t('Ziel des Hilfe-Knopfs')) ?>
                <input type="text" name="help_url" value="<?= e($values['help_url']) ?>" placeholder="https://…">
                <span class="hint"><?= e(t('Zum Beispiel Ihr Intranet oder Ihr IT-Support. Leer lassen, um den Knopf auszublenden.')) ?></span>
            </label>
        </section>

        <section class="card">
            <h2><?= e(t('Eigene Links in der Kopfleiste')) ?></h2>
            <p class="muted"><?= e(t('Bis zu {n} Links, etwa zum Intranet, zur Zeiterfassung oder zum Ticketsystem. Auf dem Smartphone stehen sie im Webclient im Menü unter dem eigenen Namen.', ['n' => Branding::MAX_LINKS])) ?></p>
            <table class="table branding-links">
                <thead>
                <tr>
                    <th><?= e(t('Beschriftung')) ?></th>
                    <th><?= e(t('Adresse')) ?></th>
                    <th><?= e(t('Anzeigen in')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($links as $i => $link) : ?>
                    <tr>
                        <td><input type="text" name="links[<?= e($i) ?>][label]" value="<?= e($link['label']) ?>"
                                   maxlength="<?= e(Branding::MAX_LABEL) ?>" aria-label="<?= e(t('Beschriftung')) ?>"></td>
                        <td><input type="text" name="links[<?= e($i) ?>][url]" value="<?= e($link['url']) ?>"
                                   placeholder="https://…" aria-label="<?= e(t('Adresse')) ?>"></td>
                        <td>
                            <select name="links[<?= e($i) ?>][place]" aria-label="<?= e(t('Anzeigen in')) ?>">
                                <?php foreach ($places as $key => $label) : ?>
                                    <option value="<?= e($key) ?>" <?= $link['place'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php if ($canEdit) : ?>
            <div><button type="submit" class="button button--primary"><?= e(t('Speichern')) ?></button></div>
        <?php else : ?>
            <p class="muted"><?= e(t('Nur Systemadministratoren können das ändern.')) ?></p>
        <?php endif; ?>
    </fieldset>
</form>

<section class="card" id="logo">
    <h2><?= e(t('Logo und Symbol')) ?></h2>
    <div class="branding-images">
        <?php foreach ($images as $slot => [$label, $hint, $url]) : ?>
            <?php $custom = $brandingView['custom'][$slot]; ?>
            <div class="branding-image">
                <h3><?= e($label) ?></h3>
                <div class="branding-image__preview branding-image__preview--<?= e($slot === Logo::LOGO_LIGHT ? 'light' : 'dark') ?>">
                    <img src="<?= e($slot === Logo::LOGO ? $brandingView['logoUrl'] : ($slot === Logo::ICON ? $brandingView['iconUrl'] : ($brandingView['logoLightUrl'] ?? $brandingView['logoUrl']))) ?>" alt="">
                </div>
                <p class="muted">
                    <span class="pill pill--<?= $custom ? 'ok' : 'unknown' ?>"><?= e($custom ? t('eigenes Bild') : t('Standard')) ?></span>
                    <?= e($hint) ?>
                </p>
                <?php if (in_array($slot, $withBackground ?? [], true)) : ?>
                    <p class="alert alert--warning" role="status">
                        <?= e(t('Dieses Logo hat noch einen einfarbigen Hintergrund und erscheint in der Kopfleiste als Kasten. „Hintergrund entfernen“ macht ihn transparent.')) ?>
                    </p>
                <?php endif; ?>
                <?php if ($canEdit) : ?>
                    <form method="post" action="/settings/logo" enctype="multipart/form-data" class="form">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                        <input type="hidden" name="slot" value="<?= e($slot) ?>">
                        <input type="hidden" name="MAX_FILE_SIZE" value="<?= e($maxBytes) ?>">
                        <label><span class="visually-hidden"><?= e($label) ?></span>
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,image/x-icon,.ico,.svg" required>
                            <span class="hint"><?= e(t('PNG, JPEG, WebP, GIF, SVG oder ICO, höchstens 1 MB.')) ?></span>
                        </label>
                        <?php if ($slot !== Logo::ICON) : ?>
                            <label class="check">
                                <input type="checkbox" name="transparent" value="1" checked>
                                <?= e(t('Hintergrund transparent machen (Weiß, Schwarz, Grau oder Karomuster)')) ?>
                            </label>
                        <?php endif; ?>
                        <div><button type="submit" class="button"><?= e(t('Hochladen')) ?></button></div>
                    </form>
                    <?php if ($custom && $slot !== Logo::ICON) : ?>
                        <form method="post" action="/settings/logo/transparent" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="slot" value="<?= e($slot) ?>">
                            <button type="submit" class="<?= in_array($slot, $withBackground ?? [], true) ? 'button button--primary' : 'link-button' ?>"><?= e(t('Hintergrund entfernen')) ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($custom) : ?>
                        <form method="post" action="/settings/logo/delete" class="inline-form"
                              data-confirm="<?= e(t('Eigenes Bild entfernen und wieder das Standardbild verwenden?')) ?>">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="slot" value="<?= e($slot) ?>">
                            <button type="submit" class="link-button link-button--danger"><?= e(t('Standard wiederherstellen')) ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
