<?php
/**
 * Inhalt der Live-Ansicht: je Warteschlange Kennzahlen, Wartende und Agenten,
 * darunter die Rückrufe.
 *
 * @var list<array<string, mixed>> $cards
 * @var list<array<string, mixed>> $callbacks wie QueueCallbacks::overview()
 * @var bool $connected
 * @var int $filter
 * @var int $updated
 * @var callable(): string $csrfToken
 */
$pills = [
    'waiting' => 'warning', 'queued' => 'warning', 'calling' => 'info', 'retry' => 'warning',
    'done' => 'ok', 'failed' => 'error', 'cancelled' => 'unknown',
];
$csrf = $csrfToken();
?>
<?php if (!$connected) : ?>
    <p class="alert alert--error" role="alert"><?= e(t('Asterisk ist nicht verbunden. Die Live-Werte fehlen, Rückrufe werden erst danach eingereiht.')) ?></p>
<?php endif; ?>
<?php if ($cards === []) : ?>
    <section class="card"><p class="muted"><?= e(t('Es gibt noch keine Warteschlangen.')) ?></p></section>
<?php endif; ?>

<?php foreach ($cards as $card) : ?>
    <section class="card queue-live" aria-labelledby="queue-live-<?= e((string) $card['id']) ?>">
        <div class="card__head">
            <h2 id="queue-live-<?= e((string) $card['id']) ?>"><?= e($card['name']) ?> <span class="muted">· <?= e($card['number']) ?></span></h2>
            <div class="card__actions">
                <?php if ($card['callback']) : ?>
                    <span class="pill pill--ok"><?= e(t('Rückruf mit Taste {key}', ['key' => $card['callback_key']])) ?></span>
                <?php else : ?>
                    <span class="pill pill--unknown"><?= e(t('ohne Rückruf')) ?></span>
                <?php endif; ?>
                <a class="link-button" href="/queues/edit?id=<?= e((string) $card['id']) ?>"><?= e(t('Bearbeiten')) ?></a>
            </div>
        </div>
        <div class="queue-live__stats">
            <div class="queue-live__stat<?= $card['waiting'] > 0 ? ' queue-live__stat--busy' : '' ?>">
                <span class="queue-live__value"><?= e((string) $card['waiting']) ?></span>
                <span class="queue-live__label"><?= e(t('wartend')) ?></span>
            </div>
            <div class="queue-live__stat">
                <span class="queue-live__value"><?= e(tx9_duration($card['longest_wait'])) ?></span>
                <span class="queue-live__label"><?= e(t('längste Wartezeit')) ?></span>
            </div>
            <div class="queue-live__stat">
                <span class="queue-live__value"><?= e((string) $card['open_callbacks']) ?></span>
                <span class="queue-live__label"><?= e(t('Rückrufe offen')) ?></span>
            </div>
            <div class="queue-live__stat<?= $card['agents'] !== [] && $card['free'] === 0 ? ' queue-live__stat--busy' : '' ?>">
                <span class="queue-live__value"><?= e($card['free'] . ' / ' . count($card['agents'])) ?></span>
                <span class="queue-live__label"><?= e(t('Agenten frei')) ?></span>
            </div>
            <div class="queue-live__stat">
                <span class="queue-live__value"><?= e(tx9_duration($card['holdtime'])) ?></span>
                <span class="queue-live__label"><?= e(t('Ø Wartezeit')) ?></span>
            </div>
            <div class="queue-live__stat">
                <span class="queue-live__value"><?= e($card['completed'] . ' / ' . $card['abandoned']) ?></span>
                <span class="queue-live__label"><?= e(t('angenommen / aufgelegt')) ?></span>
            </div>
        </div>

        <div class="queue-live__columns">
            <div>
                <h3><?= e(t('Wartende')) ?></h3>
                <?php if ($card['callers'] === []) : ?>
                    <p class="muted"><?= e(t('Niemand wartet.')) ?></p>
                <?php else : ?>
                    <div class="table-scroll">
                        <table class="table table--compact">
                            <thead><tr>
                                <th scope="col">#</th>
                                <th scope="col"><?= e(t('Anrufer')) ?></th>
                                <th scope="col"><?= e(t('Wartet seit')) ?></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($card['callers'] as $caller) : ?>
                                <tr>
                                    <td><?= e((string) $caller['position']) ?></td>
                                    <td>
                                        <?= e($caller['display']) ?>
                                        <?php if ($caller['callback']) : ?>
                                            <span class="pill pill--info"><?= e(t('Rückruf')) ?></span>
                                        <?php elseif ($caller['label'] !== '') : ?>
                                            <span class="muted"><?= e($caller['label']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e(tx9_duration($caller['wait'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <h3><?= e(t('Agenten')) ?></h3>
                <?php if ($card['agents'] === []) : ?>
                    <p class="muted"><?= e(t('Kein Agent angemeldet.')) ?></p>
                <?php else : ?>
                    <div class="table-scroll">
                        <table class="table table--compact">
                            <thead><tr>
                                <th scope="col"><?= e(t('Agent')) ?></th>
                                <th scope="col"><?= e(t('Status')) ?></th>
                                <th scope="col"><?= e(t('Anrufe')) ?></th>
                                <th scope="col"><?= e(t('Letztes Gespräch')) ?></th>
                                <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($card['agents'] as $agent) : ?>
                                <tr>
                                    <td>
                                        <?= e($agent['name']) ?>
                                        <?php if ($agent['display_name'] !== '') : ?><span class="muted"><?= e($agent['display_name']) ?></span><?php endif; ?>
                                        <?php if (!$agent['dynamic']) : ?><span class="muted">· <?= e(t('fest')) ?></span><?php endif; ?>
                                    </td>
                                    <td><span class="pill pill--<?= e($agent['tone']) ?>"><?= e($agent['state']) ?></span></td>
                                    <td><?= e((string) $agent['calls']) ?></td>
                                    <td><?= $agent['last_call'] > 0 ? e(date('H:i', $agent['last_call'])) : '<span class="muted">–</span>' ?></td>
                                    <td class="table__actions">
                                        <form method="post" action="/queues/live/action" class="inline-form">
                                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="queue" value="<?= e((string) $filter) ?>">
                                            <input type="hidden" name="queue_id" value="<?= e((string) $card['id']) ?>">
                                            <input type="hidden" name="agent" value="<?= e($agent['name']) ?>">
                                            <?php if ($agent['paused']) : ?>
                                                <button type="submit" name="action" value="unpause" class="link-button"><?= e(t('Weiter')) ?></button>
                                            <?php else : ?>
                                                <button type="submit" name="action" value="pause" class="link-button"><?= e(t('Pausieren')) ?></button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php endforeach; ?>

<section class="card">
    <h2><?= e(t('Rückrufe')) ?> <span class="muted"><?= e(t('offen und der letzten 24 Stunden')) ?></span></h2>
    <?php if ($callbacks === []) : ?>
        <p class="muted"><?= e(t('Noch keine Rückrufe. Anrufer fordern sie in der Schlange per Taste an, sobald „Rückruf statt Warten '
            . 'anbieten“ eingeschaltet ist.')) ?></p>
    <?php else : ?>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Nummer')) ?></th>
                    <th scope="col"><?= e(t('Warteschlange')) ?></th>
                    <th scope="col"><?= e(t('Status')) ?></th>
                    <th scope="col"><?= e(t('Versuche')) ?></th>
                    <th scope="col"><?= e(t('Angefordert')) ?></th>
                    <th scope="col"><?= e(t('Agent')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($callbacks as $row) : ?>
                    <tr>
                        <td><?= e($row['number']) ?></td>
                        <td><?= e($row['queue']) ?></td>
                        <td>
                            <span class="pill pill--<?= e($pills[$row['status']] ?? 'unknown') ?>"><?= e($row['status_label']) ?></span>
                            <?php if ($row['status'] === 'queued' && $row['position'] > 0 && $row['attempts'] <= 1) : ?>
                                <br><span class="muted"><?= e(t('an Platz {position} eingereiht', ['position' => $row['position']])) ?></span>
                            <?php endif; ?>
                            <?php if ($row['next_in'] !== null && $row['status'] === 'retry') : ?>
                                <br><span class="muted"><?= e(t('nächster Versuch in {time}', ['time' => tx9_duration($row['next_in'])])) ?></span>
                            <?php endif; ?>
                            <?php if ($row['error'] !== '') : ?>
                                <br><span class="muted"><?= e($row['error']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($row['attempts'] . ' / ' . $row['max_attempts']) ?></td>
                        <td>
                            <?= e(date('H:i', $row['created'])) ?>
                            <span class="muted"><?= e(t('nach {time} Wartezeit', ['time' => tx9_duration($row['waited'])])) ?></span>
                        </td>
                        <td><?= $row['agent'] !== '' ? e($row['agent']) : '<span class="muted">–</span>' ?></td>
                        <td class="table__actions">
                            <?php if (in_array($row['status'], ['waiting', 'queued', 'retry', 'failed'], true)) : ?>
                                <form method="post" action="/queues/live/action" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="queue" value="<?= e((string) $filter) ?>">
                                    <input type="hidden" name="id" value="<?= e((string) $row['id']) ?>">
                                    <?php if (in_array($row['status'], ['retry', 'failed'], true)) : ?>
                                        <button type="submit" name="action" value="retry" class="link-button"><?= e(t('Jetzt erneut')) ?></button>
                                    <?php endif; ?>
                                    <?php if ($row['status'] !== 'failed') : ?>
                                        <button type="submit" name="action" value="cancel" class="link-button"><?= e(t('Abbrechen')) ?></button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
