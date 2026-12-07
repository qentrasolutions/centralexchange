<?php
/**
 * Provisionierung und angemeldete Geräte (F-END-02, F-END-03).
 *
 * @var array{url: string, username: string, password: string, host: string, open_until: string}|null $provisioning
 * @var list<array<string, mixed>> $discoveries
 * @var callable(): string $csrfToken
 * @var list<array{endpoint: string, uri: string, address: string, user_agent: string, status: string, rtt_ms: int|null}> $contacts
 * @var array<string, string> $extensionNames
 * @var bool $connected
 * @var list<array<string, mixed>> $mobileDevices
 * @var array{tls_available: bool, desk: int, desk_tls: int, generic: int, generic_tls: int, mobile: int}|null $encryption
 */
$revokedCount = count(array_filter($mobileDevices, static fn (array $d): bool => $d['state'] === 'revoked'));
?>
<?php if ($provisioning !== null) : ?>
    <section class="card">
        <div class="card__head">
            <h2><?= e(t('Provisionierung')) ?></h2>
            <?php if ($provisioning['open_until'] !== '') : ?>
                <span class="pill pill--warning"><?= e(t('Erstzugang offen bis {time} UTC', ['time' => $provisioning['open_until']])) ?></span>
            <?php else : ?>
                <span class="pill pill--ok"><?= e(t('Erstzugang geschlossen')) ?></span>
            <?php endif; ?>
        </div>
        <p class="muted"><?= e(t('Jedes Telefon holt seine Konfiguration mit eigenem Zugang. Erstzugang, Passwort der Telefone und Hersteller-Dienste stehen unter Provisionierung.')) ?></p>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Adresse')) ?></dt><dd><code><?= e($provisioning['url']) ?></code></dd>
        </dl>
        <form method="post" action="/phones/resync" class="form form--inline">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
            <input type="hidden" name="all" value="1">
            <a class="button" href="/phones/provisioning"><?= e(t('Provisionierung')) ?></a>
            <button type="submit" class="button"><?= e(t('Alle Telefone neu laden')) ?></button>
        </form>
    </section>
<?php endif; ?>

<?php if ($encryption !== null) : ?>
    <section class="card" id="encryption">
        <div class="card__head">
            <h2><?= e(t('Verschlüsselung (TLS)')) ?></h2>
            <?php if ($encryption['tls_available']) : ?>
                <span class="pill pill--ok"><?= e(t('Zertifikat vorhanden')) ?></span>
            <?php else : ?>
                <span class="pill pill--warning"><?= e(t('kein Zertifikat')) ?></span>
            <?php endif; ?>
        </div>
        <p class="muted"><?= e(t('Über TLS sind Anmeldung und Gespräche verschlüsselt (SRTP, Pflicht). Die Telefone müssen dem Zertifikat von TX9 vertrauen; nach dem Umstellen holen angemeldete Telefone ihre Konfiguration neu und melden sich kurz ab. Für einzelne Telefone: in der Liste markieren und „Auf TLS umstellen“ wählen.')) ?></p>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Tischtelefone über TLS')) ?></dt>
            <dd><strong data-tls-desk><?= e($encryption['desk_tls']) ?></strong> <?= e(t('von {total}', ['total' => $encryption['desk']])) ?>
                <?php if ($encryption['generic'] > 0) : ?>
                    <span class="muted">(<?= e(t('davon generisch: {tls} von {total}, von Hand einzustellen', ['tls' => $encryption['generic_tls'], 'total' => $encryption['generic']])) ?>)</span>
                <?php endif; ?>
            </dd>
            <dt><?= e(t('Smartphones')) ?></dt>
            <dd><?= e($encryption['tls_available']
                ? t('{count} verbunden, alle über TLS (automatisch, solange ein Zertifikat da ist)', ['count' => $encryption['mobile']])
                : t('{count} verbunden, über TCP unverschlüsselt (kein Zertifikat)', ['count' => $encryption['mobile']])) ?></dd>
            <dt><?= e(t('Webclient')) ?></dt>
            <dd><?= e(t('immer verschlüsselt (WSS und DTLS-SRTP)')) ?></dd>
        </dl>
        <?php if (!$encryption['tls_available']) : ?>
            <p class="hint"><?= e(t('Ohne Zertifikat bietet TX9 kein SIP über TLS an.')) ?> <a href="/settings/certificate"><?= e(t('Zertifikat einrichten')) ?></a></p>
        <?php endif; ?>
        <?php if ($encryption['desk'] > 0) : ?>
            <div class="form form--inline">
                <?php if ($encryption['tls_available'] && $encryption['desk_tls'] < $encryption['desk']) : ?>
                    <form method="post" action="/phones/transport" class="form form--inline"
                          data-confirm="<?= e(t('Alle {count} Telefone auf TLS umstellen? Gespräche sind dann Pflicht-verschlüsselt (SRTP). Die Telefone müssen dem Zertifikat von TX9 vertrauen; angemeldete Telefone laden ihre Konfiguration gleich neu und melden sich kurz ab. Generische Telefone bitte von Hand umstellen.', ['count' => $encryption['desk']])) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                        <input type="hidden" name="transport" value="tls">
                        <button type="submit" class="button button--primary"><?= e(t('Alle Telefone auf TLS umstellen')) ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($encryption['desk_tls'] > 0) : ?>
                    <form method="post" action="/phones/transport" class="form form--inline"
                          data-confirm="<?= e(t('Alle Telefone zurück auf UDP (unverschlüsselt) stellen? Gespräche sind dann nicht mehr verschlüsselt.')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                        <input type="hidden" name="transport" value="udp">
                        <button type="submit" class="button"><?= e(t('Alle zurück auf UDP')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($discoveries !== []) : ?>
    <section class="card">
        <h2><?= e(t('Unbekannte Telefone')) ?></h2>
        <p class="muted"><?= e(t('Diese Telefone wollten ihre Konfiguration abrufen, sind aber nicht angelegt. Mit „Hinzufügen“ übernehmen und einer Nebenstelle zuordnen.')) ?></p>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('MAC-Adresse')) ?></th>
                    <th scope="col"><?= e(t('Gerät')) ?></th>
                    <th scope="col"><?= e(t('Adresse')) ?></th>
                    <th scope="col"><?= e(t('Zuletzt gesehen')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($discoveries as $d) : ?>
                    <?php $vendorName = \Tx9\Admin\Modules\PhonesModule::vendors()[$d['vendor']] ?? ''; ?>
                    <tr>
                        <td><code><?= e(\Tx9\Admin\Modules\PhonesModule::formatMac((string) $d['mac'])) ?></code></td>
                        <td title="<?= e((string) $d['user_agent']) ?>"><?= e(trim($vendorName . ' ' . $d['model'])) ?></td>
                        <td><?= e((string) $d['ip']) ?></td>
                        <td><?= e((string) $d['last_seen_at']) ?> UTC</td>
                        <td class="table__actions">
                            <a class="button button--primary" href="/phones/edit?<?= e(http_build_query(['mac' => $d['mac'], 'vendor' => $d['vendor'], 'model' => $d['model']])) ?>"><?= e(t('Hinzufügen')) ?></a>
                            <form method="post" action="/phones/discoveries/dismiss" class="form form--inline">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="mac" value="<?= e((string) $d['mac']) ?>">
                                <button type="submit" class="link-button"><?= e(t('Ignorieren')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($mobileDevices !== []) : ?>
    <section class="card">
        <div class="card__head">
            <h2><?= e(t('Smartphones')) ?></h2>
            <?php if ($revokedCount > 0) : ?>
                <form method="post" action="/phones/mobile/delete" class="form form--inline"
                      data-confirm="<?= e(t('Alle gesperrten Smartphones endgültig löschen?')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                    <input type="hidden" name="revoked" value="1">
                    <button type="submit" class="button"><?= e(t('Alle gesperrten löschen ({count})', ['count' => $revokedCount])) ?></button>
                </form>
            <?php endif; ?>
        </div>
        <p class="muted"><?= e(t('Diese Smartphones wurden im Webclient per QR-Code verbunden. Jedes hat einen eigenen Zugang; „Sperren“ meldet nur dieses Gerät ab, „Löschen“ entfernt den Eintrag ganz. Ein Klick auf eine Spaltenüberschrift sortiert.')) ?></p>
        <?= $view->partial('module/bulk', [
            'formId' => 'bulk-mobile',
            'action' => '/phones/mobile/bulk',
            'actions' => ['revoke' => t('Sperren'), 'delete' => t('Löschen')],
            'confirms' => [
                'revoke' => t('Die markierten Smartphones sperren?'),
                'delete' => t('Die markierten Smartphones endgültig löschen? Die App muss danach neu verbunden werden.'),
            ],
            'csrfToken' => $csrfToken,
        ]) ?>
        <div class="table-scroll">
            <table class="table" data-sortable data-bulk-table="bulk-mobile">
                <thead><tr>
                    <th scope="col" class="table__select">
                        <input type="checkbox" data-bulk-all aria-label="<?= e(t('Alle markieren')) ?>">
                    </th>
                    <th scope="col" data-sort-key="text"><?= e(t('Nebenstelle')) ?></th>
                    <th scope="col" data-sort-key="text"><?= e(t('Name')) ?></th>
                    <th scope="col" data-sort-key="text"><?= e(t('App')) ?></th>
                    <th scope="col" data-sort-key="text"><?= e(t('Verbunden am')) ?></th>
                    <th scope="col" data-sort-key="number" aria-sort="ascending"><?= e(t('Status')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($mobileDevices as $device) : ?>
                    <?php
                    $stateLabel = match ($device['state']) {
                        'revoked' => t('gesperrt'),
                        'registered' => t('angemeldet'),
                        default => t('nicht angemeldet'),
                    };
                    $app = (string) $device['user_agent'] !== ''
                        ? (string) strtok((string) $device['user_agent'], '/ ')
                        : t('unbekannt');
                    $categories = [
                        t('Status') => $stateLabel,
                        t('Nebenstelle') => $device['extension_number'] . ' ' . $device['extension_name'],
                        t('App') => $app,
                    ];
                    ?>
                    <tr data-bulk-cat="<?= e((string) json_encode($categories, JSON_UNESCAPED_UNICODE)) ?>">
                        <td class="table__select">
                            <input type="checkbox" name="ids[]" value="<?= e((string) $device['id']) ?>" form="bulk-mobile"
                                   aria-label="<?= e(t('Markieren: {name}', ['name' => (string) $device['label']])) ?>">
                        </td>
                        <td data-sort="<?= e(str_pad((string) $device['extension_number'], 12, '0', STR_PAD_LEFT)) ?>"><?= e($device['extension_number'] . ' ' . $device['extension_name']) ?></td>
                        <td><?= e((string) $device['label']) ?></td>
                        <td title="<?= e((string) $device['user_agent']) ?>"><?= e(mb_strimwidth((string) $device['user_agent'], 0, 40, '…')) ?></td>
                        <td data-sort="<?= e((string) $device['enrolled_at']) ?>"><?= e((string) $device['enrolled_at']) ?> UTC</td>
                        <td data-sort="<?= e((string) $device['state_rank']) ?>">
                            <?php if ($device['state'] === 'revoked') : ?>
                                <span class="pill pill--unknown"><?= e(t('gesperrt')) ?></span>
                            <?php elseif ($device['state'] === 'registered') : ?>
                                <span class="pill pill--ok"><?= e(t('angemeldet')) ?></span>
                            <?php else : ?>
                                <span class="pill pill--warning"><?= e(t('nicht angemeldet')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="table__actions">
                            <?php if ($device['state'] !== 'revoked') : ?>
                                <form method="post" action="/phones/mobile/revoke" class="form form--inline">
                                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= e((string) $device['id']) ?>">
                                    <button type="submit" class="button"><?= e(t('Sperren')) ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="/phones/mobile/delete" class="form form--inline"
                                  data-confirm="<?= e(t('Smartphone „{label}“ endgültig löschen? Die App muss danach neu verbunden werden.', ['label' => (string) $device['label']])) ?>">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e((string) $device['id']) ?>">
                                <button type="submit" class="button button--danger"><?= e(t('Löschen')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <h2><?= e(t('Angemeldete Geräte')) ?></h2>
    <?php if (!$connected) : ?>
        <p class="muted"><?= e(t('Asterisk ist nicht verbunden, der Status ist unbekannt.')) ?></p>
    <?php elseif ($contacts === []) : ?>
        <p class="muted"><?= e(t('Zurzeit ist kein Gerät angemeldet.')) ?></p>
    <?php else : ?>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Nebenstelle')) ?></th>
                    <th scope="col"><?= e(t('Adresse')) ?></th>
                    <th scope="col"><?= e(t('Gerät und Firmware')) ?></th>
                    <th scope="col"><?= e(t('Status')) ?></th>
                    <th scope="col"><?= e(t('Laufzeit')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($contacts as $contact) : ?>
                    <tr>
                        <td><?= e($extensionNames[$contact['endpoint']] ?? $contact['endpoint']) ?></td>
                        <td><?= e($contact['address']) ?></td>
                        <td><?= e($contact['user_agent']) ?></td>
                        <td><span class="pill pill--<?= in_array($contact['status'], ['Reachable', 'NonQualified', 'Created'], true) ? 'ok' : 'warning' ?>"><?= e($contact['status']) ?></span></td>
                        <td><?= $contact['rtt_ms'] !== null ? e($contact['rtt_ms']) . ' ms' : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
