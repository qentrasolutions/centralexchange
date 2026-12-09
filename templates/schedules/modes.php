<?php
/**
 * Tag/Nacht-Umschaltung (F-ACD-04).
 *
 * @var list<array{id: int, name: string, mode: string|null}> $schedules
 * @var array<string, string> $modeLabels
 * @var string $code Funktionscode Tag/Nacht
 * @var bool $canEdit
 * @var callable(): string $csrfToken
 */
?>
<section class="card">
    <h2><?= e(t('Tag/Nacht-Umschaltung')) ?></h2>
    <p class="muted"><?= e(t('Gilt sofort, ohne die Geschäftszeiten zu ändern. Am Telefon: {code} und die Nummer der Geschäftszeiten schaltet Nachtbetrieb ein oder aus.', ['code' => $code])) ?></p>
    <table class="table">
        <tbody>
        <?php foreach ($schedules as $schedule) : ?>
            <tr>
                <th scope="row"><?= e($schedule['name']) ?> <span class="muted"><?= e($code . $schedule['id']) ?></span></th>
                <td>
                    <?php if ($schedule['mode'] === null) : ?>
                        <span class="pill pill--unknown"><?= e(t('Asterisk nicht verbunden')) ?></span>
                    <?php else : ?>
                        <form method="post" action="/schedules/mode" class="form form--inline">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="id" value="<?= e($schedule['id']) ?>">
                            <?php foreach ($modeLabels as $mode => $label) : ?>
                                <button type="submit" name="mode" value="<?= e($mode) ?>"
                                        class="button <?= $schedule['mode'] === $mode ? 'button--primary' : '' ?>"
                                    <?= $canEdit ? '' : 'disabled' ?>
                                    <?= $schedule['mode'] === $mode ? 'aria-pressed="true"' : '' ?>><?= e($label) ?></button>
                            <?php endforeach; ?>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
