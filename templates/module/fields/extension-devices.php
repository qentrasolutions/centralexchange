<?php
/**
 * Tischtelefone und Smartphones eines Benutzers (nur Anzeige, bearbeitet wird unter Telefone).
 *
 * @var \Tx9\Admin\Field $field
 * @var array{phones: list<array<string, mixed>>, mobiles: list<array<string, mixed>>}|null $value
 * @var array<string, mixed>|null $row
 */
use Tx9\Admin\Modules\PhonesModule;

$phones = $value['phones'] ?? [];
$mobiles = $value['mobiles'] ?? [];
$vendors = PhonesModule::vendors();
$transports = PhonesModule::transports();
?>
<?php if ($row === null) : ?>
    <p class="muted"><?= e(t('Nach dem Speichern lassen sich hier Telefone zuordnen.')) ?></p>
<?php else : ?>
    <h3><?= e(t('Tischtelefone')) ?></h3>
    <?php if ($phones === []) : ?>
        <p class="muted"><?= e(t('Diesem Benutzer ist noch kein Tischtelefon zugeordnet.')) ?></p>
    <?php else : ?>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Bezeichnung')) ?></th>
                    <th scope="col"><?= e(t('Telefon')) ?></th>
                    <th scope="col"><?= e(t('MAC-Adresse')) ?></th>
                    <th scope="col"><?= e(t('Verbindung')) ?></th>
                    <th scope="col"><?= e(t('Konfiguration zuletzt abgerufen')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($phones as $phone) : ?>
                    <tr>
                        <td><?= e((string) $phone['label'] !== '' ? $phone['label'] : '–') ?></td>
                        <td><?= e(trim(($vendors[$phone['vendor']] ?? $phone['vendor']) . ' ' . $phone['model'])) ?></td>
                        <td><code><?= e(PhonesModule::formatMac((string) $phone['mac'])) ?></code></td>
                        <td><?= e($transports[$phone['transport']] ?? $phone['transport']) ?></td>
                        <td>
                            <?php if ($phone['last_provisioned_at'] === null) : ?>
                                <?php if (PhonesModule::provisioned((string) $phone['vendor'])) : ?>
                                    <span class="pill pill--warning"><?= e(t('noch nie')) ?></span>
                                <?php else : ?>
                                    <span class="muted"><?= e(t('von Hand eingerichtet')) ?></span>
                                <?php endif; ?>
                            <?php else : ?>
                                <?= e((string) $phone['last_provisioned_at']) ?> UTC
                                <?php if ((string) $phone['last_provisioned_ip'] !== '') : ?>
                                    <?php $phoneIp = PhonesModule::hostOf((string) $phone['last_provisioned_ip']); ?>
                                    <span class="muted">(<?php if ($phoneIp !== '') : ?><a href="<?= e(PhonesModule::webUrl($phoneIp)) ?>" target="_blank" rel="noopener noreferrer"
                                        title="<?= e(t('Weboberfläche des Telefons in neuem Tab öffnen')) ?>"><?= e($phoneIp) ?></a><?php else : ?><?= e($phone['last_provisioned_ip']) ?><?php endif; ?>)</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="table__actions"><a href="/phones/edit?id=<?= e($phone['id']) ?>"><?= e(t('Bearbeiten')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="form--inline">
        <a class="button" href="/phones/edit?extension_id=<?= e($row['id']) ?>"><?= e(t('Tischtelefon hinzufügen')) ?></a>
        <a class="button" href="/extensions/credentials?id=<?= e($row['id']) ?>"><?= e(t('SIP-Zugangsdaten')) ?></a>
    </p>

    <h3><?= e(t('Smartphones')) ?></h3>
    <?php if ($mobiles === []) : ?>
        <p class="muted"><?= e(t('Noch kein Smartphone verbunden. Den QR-Code dafür gibt es unter Allgemein oder im Webclient unter Einstellungen.')) ?></p>
    <?php else : ?>
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    <th scope="col"><?= e(t('Name')) ?></th>
                    <th scope="col"><?= e(t('Konto')) ?></th>
                    <th scope="col"><?= e(t('App')) ?></th>
                    <th scope="col"><?= e(t('Verbunden am')) ?></th>
                    <th scope="col"><?= e(t('Status')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($mobiles as $mobile) : ?>
                    <tr>
                        <td><?= e((string) $mobile['label']) ?></td>
                        <td><?= e((string) $mobile['username'] !== '' ? $mobile['username'] : '–') ?></td>
                        <td title="<?= e((string) $mobile['user_agent']) ?>"><?= e((string) $mobile['user_agent'] !== '' ? mb_strimwidth((string) $mobile['user_agent'], 0, 40, '…') : '–') ?></td>
                        <td><?= $mobile['enrolled_at'] !== null ? e((string) $mobile['enrolled_at']) . ' UTC' : '–' ?></td>
                        <td>
                            <?php if ($mobile['status'] === 'active') : ?>
                                <span class="pill pill--ok"><?= e(t('verbunden')) ?></span>
                            <?php elseif ($mobile['status'] === 'pending') : ?>
                                <span class="pill pill--warning"><?= e(t('wartet auf Scan')) ?></span>
                            <?php else : ?>
                                <span class="pill pill--unknown"><?= e(t('QR-Code abgelaufen')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint"><?= e(t('Sperren und Löschen unter Telefone > Smartphones.')) ?> <a href="/phones"><?= e(t('Zu den Telefonen')) ?></a></p>
    <?php endif; ?>
<?php endif; ?>
