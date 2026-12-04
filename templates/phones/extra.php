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
 */
$registered = array_column($contacts, 'endpoint', 'endpoint');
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
                    <?php $vendorName = \Cenx\Admin\Modules\PhonesModule::vendors()[$d['vendor']] ?? ''; ?>
                    <tr>
                        <td><code><?= e(\Cenx\Admin\Modules\PhonesModule::formatMac((string) $d['mac'])) ?></code></td>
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
        <h2><?= e(t('Smartphones')) ?></h2>
        <p class="muted"><?= e(t('Diese Smartphones wurden im Webclient per QR-Code verbunden. Jedes hat einen eigenen Zugang; „Sperren“ meldet nur dieses Gerät ab.')) ?></p>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Nebenstelle')) ?></th>
                    <th scope="col"><?= e(t('Name')) ?></th>
                    <th scope="col"><?= e(t('App')) ?></th>
                    <th scope="col"><?= e(t('Verbunden am')) ?></th>
                    <th scope="col"><?= e(t('Status')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($mobileDevices as $device) : ?>
                    <tr>
                        <td><?= e($device['extension_number'] . ' ' . $device['extension_name']) ?></td>
                        <td><?= e((string) $device['label']) ?></td>
                        <td title="<?= e((string) $device['user_agent']) ?>"><?= e(mb_strimwidth((string) $device['user_agent'], 0, 40, '…')) ?></td>
                        <td><?= e((string) $device['enrolled_at']) ?> UTC</td>
                        <td>
                            <?php if ($device['status'] === 'revoked') : ?>
                                <span class="pill pill--unknown"><?= e(t('gesperrt')) ?></span>
                            <?php elseif (isset($registered[$device['endpoint']])) : ?>
                                <span class="pill pill--ok"><?= e(t('angemeldet')) ?></span>
                            <?php else : ?>
                                <span class="pill pill--warning"><?= e(t('nicht angemeldet')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="table__actions">
                            <?php if ($device['status'] !== 'revoked') : ?>
                                <form method="post" action="/phones/mobile/revoke" class="form form--inline">
                                    <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= e((string) $device['id']) ?>">
                                    <button type="submit" class="button button--danger"><?= e(t('Sperren')) ?></button>
                                </form>
                            <?php endif; ?>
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
