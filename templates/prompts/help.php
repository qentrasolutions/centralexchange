<?php
/**
 * Anleitung unter der Ansagen-Liste: die drei Wege zu einer Ansage und
 * noch nicht übernommene Telefonaufnahmen.
 *
 * @var string $code
 * @var int $pending
 * @var list<array{number: string, display_name: string}> $recorders
 * @var bool $canEdit
 * @var callable(): string $csrfToken
 */
?>
<?php if ($pending > 0) : ?>
    <section class="card">
        <h2><?= e(t('Neue Telefonaufnahmen')) ?></h2>
        <p><?= e(t('{count} Aufnahme(n) vom Telefon warten auf die Übernahme. Das passiert jede Minute automatisch.', ['count' => $pending])) ?></p>
        <?php if ($canEdit) : ?>
            <form method="post" action="/prompts/import" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="button button--primary"><?= e(t('Jetzt übernehmen')) ?></button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<section class="card">
    <h2><?= e(t('So kommen Ansagen in die Anlage')) ?></h2>
    <ol class="steps">
        <li>
            <strong><?= e(t('Datei hochladen:')) ?></strong>
            <?= e(t('„Neu anlegen“, Namen vergeben und eine WAV-, MP3-, OGG- oder FLAC-Datei auswählen. CENX wandelt sie automatisch in das Telefonformat um.')) ?>
        </li>
        <li>
            <strong><?= e(t('Im Browser aufnehmen:')) ?></strong>
            <?= e(t('„Neu anlegen“, dann „Aufnahme starten“, sprechen, „Aufnahme beenden“, anhören und speichern.')) ?>
        </li>
        <li>
            <strong><?= e(t('Per Telefon aufnehmen:')) ?></strong>
            <?= e(t('{code} wählen, nach dem Piepton sprechen und mit # beenden. Die Aufnahme wird vorgespielt: 1 oder Auflegen speichert, 2 nimmt neu auf. {code} gefolgt von der Nr. einer Ansage (z. B. {example}) ersetzt diese Ansage.', ['code' => $code, 'example' => $code . '5'])) ?>
            <?php if ($recorders === []) : ?>
                <br><span class="muted"><?= e(t('Noch darf keine Nebenstelle Ansagen aufnehmen. Freischalten unter Nebenstellen > bearbeiten > „Ansagen per Telefon aufnehmen“.')) ?></span>
            <?php else : ?>
                <br><span class="muted"><?= e(t('Freigeschaltet für:')) ?>
                    <?= e(implode(', ', array_map(static fn (array $r): string => $r['number'] . ' ' . $r['display_name'], $recorders))) ?></span>
            <?php endif; ?>
        </li>
    </ol>
    <p class="muted"><?= e(t('Verwenden lassen sich Ansagen in Sprachmenüs, bei eingehenden Regeln (Begrüßung und Ansage außerhalb der Bürozeiten), in Klingelgruppen, in Warteschlangen (Begrüßung und wiederkehrende Ansage) und als Ziel „Ansage, dann auflegen“.')) ?></p>
</section>
