<?php
/**
 * Vorlagen unter der Liste der Notrufnummern: fehlende Nummern eines Landes ergänzen.
 *
 * @var array<string, array{label: string, numbers: list<array{number: string, name: string, exists: bool}>}> $templates
 * @var string $action
 * @var callable(): string $csrfToken
 */
?>
<section class="card">
    <h2><?= e(t('Vorlagen')) ?></h2>
    <p class="muted"><?= e(t('Fehlende Nummern eines Landes ergänzen. Trunks, übertragene Rufnummer und Benachrichtigung kommen vom ersten Eintrag der Liste und lassen sich danach je Nummer ändern.')) ?></p>
    <?php foreach ($templates as $key => $template) : ?>
        <?php $missing = array_filter($template['numbers'], static fn (array $n): bool => !$n['exists']); ?>
        <details class="emergency-template"<?= $key === 'at' && $missing !== [] ? ' open' : '' ?>>
            <summary><strong><?= e($template['label']) ?></strong>
                <span class="muted"><?= e($missing === [] ? t('alle angelegt') : t('{count} fehlen', ['count' => count($missing)])) ?></span>
            </summary>
            <form method="post" action="<?= e($action) ?>" class="form">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <input type="hidden" name="country" value="<?= e($key) ?>">
                <?php foreach ($template['numbers'] as $n) : ?>
                    <label class="check">
                        <input type="checkbox" name="numbers[]" value="<?= e($n['number']) ?>" <?= $n['exists'] ? 'checked disabled' : 'checked' ?>>
                        <span><strong><?= e($n['number']) ?></strong> <?= e($n['name']) ?>
                            <?php if ($n['exists']) : ?><span class="badge"><?= e(t('angelegt')) ?></span><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
                <?php if ($missing !== []) : ?>
                    <div class="form__actions">
                        <button type="submit" class="button"><?= e(t('Ausgewählte anlegen')) ?></button>
                    </div>
                <?php endif; ?>
            </form>
        </details>
    <?php endforeach; ?>
</section>
