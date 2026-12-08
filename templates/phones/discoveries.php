<?php
/**
 * Neue Telefone (wie bei 3CX): Telefone, die ihre Konfiguration abrufen
 * wollten, aber noch nicht angelegt sind. Nebenstelle direkt zuweisen oder mit
 * „Hinzufügen“ das ganze Formular öffnen. Ein unbekanntes Telefon bekommt nie
 * eine Konfiguration; erst nach der Zuweisung, und nur mit dem Erstzugang.
 *
 * @var list<array<string, mixed>> $discoveries
 * @var array<string, string> $extensions Nebenstellen-ID => Nummer und Name
 * @var bool $enrollmentOpen
 * @var int $enrollmentHours
 * @var string $option66 Wert für DHCP-Option 66
 * @var \Tx9\View\View $view
 * @var callable(): string $csrfToken
 */
$accessPill = static fn (string $access): string => match ($access) {
    'shared' => '<span class="pill pill--ok">' . e(t('bereit')) . '</span>',
    'wrong' => '<span class="pill pill--error">' . e(t('falscher Zugang')) . '</span>',
    default => '<span class="pill pill--warning">' . e(t('ohne Erstzugang')) . '</span>',
};
$accessHint = static fn (string $access): string => match ($access) {
    'shared' => t('Schickt den Erstzugang mit und bekommt seine Konfiguration nach der Zuweisung beim nächsten Abruf.'),
    'wrong' => t('Schickt falsche Zugangsdaten (z. B. noch von einer anderen Anlage). Telefon auf Werkseinstellungen zurücksetzen oder den Erstzugang eintragen.'),
    default => t('Ruft ohne Zugangsdaten ab. Am Telefon oder per DHCP-Option 66 die Adresse mit Erstzugang eintragen (Telefone > Provisionierung).'),
};
?>
<section class="card" id="neue-telefone">
    <h2><?= e(t('Neue Telefone ({count})', ['count' => count($discoveries)])) ?></h2>
    <p class="muted"><?= e(t(
        'Diese Telefone haben ihre Konfiguration abgerufen, sind aber noch nicht angelegt. Sie bekommen nichts, '
            . 'auch kein SIP-Passwort, bis du ihnen eine Nebenstelle zuweist. Danach darf genau dieses Telefon den '
            . 'Erstzugang {hours} Stunden lang nutzen, auch wenn er sonst geschlossen ist. Es holt seine '
            . 'Konfiguration beim nächsten Abruf, meist nach einem Neustart am Gerät.',
        ['hours' => $enrollmentHours],
    )) ?></p>
    <?php if (array_filter($discoveries, static fn (array $d): bool => ($d['access'] ?? 'none') !== 'shared') !== []) : ?>
        <p class="alert alert--warning"><?= e(t(
            'Telefone „ohne Erstzugang“ oder mit „falschem Zugang“ brauchen die Adresse mit Erstzugang, am einfachsten '
                . 'per DHCP-Option 66. Den Wert erzeugt TX9:',
        )) ?></p>
        <?= $view->partial('phones/dhcp-option66', [
            'option66' => $option66,
            'enrollmentOpen' => $enrollmentOpen,
            'compact' => true,
        ]) ?>
    <?php endif; ?>
    <?php if ($extensions === []) : ?>
        <p class="alert alert--error" role="alert"><?= e(t('Es gibt noch keine Nebenstelle. Zuerst unter Benutzer eine Nebenstelle anlegen.')) ?></p>
    <?php endif; ?>
    <div class="table-scroll">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('MAC-Adresse')) ?></th>
                <th scope="col"><?= e(t('Gerät')) ?></th>
                <th scope="col"><?= e(t('Adresse')) ?></th>
                <th scope="col"><?= e(t('Zuletzt gesehen')) ?></th>
                <th scope="col"><?= e(t('Erstzugang')) ?></th>
                <th scope="col"><?= e(t('Nebenstelle zuweisen')) ?></th>
                <th scope="col"><span class="visually-hidden"><?= e(t('Aktionen')) ?></span></th>
            </tr></thead>
            <tbody>
            <?php foreach ($discoveries as $d) : ?>
                <?php
                $mac = (string) $d['mac'];
                $vendorName = \Tx9\Admin\Modules\PhonesModule::vendors()[$d['vendor']] ?? '';
                $access = (string) ($d['access'] ?? 'none');
                ?>
                <tr>
                    <td><code><?= e(\Tx9\Admin\Modules\PhonesModule::formatMac($mac)) ?></code></td>
                    <td title="<?= e((string) $d['user_agent']) ?>"><?= e(trim($vendorName . ' ' . $d['model'])) ?></td>
                    <td>
                        <?php $discoveryIp = \Tx9\Admin\Modules\PhonesModule::hostOf((string) $d['ip']); ?>
                        <?php if ($discoveryIp !== '') : ?>
                            <a href="<?= e(\Tx9\Admin\Modules\PhonesModule::webUrl($discoveryIp)) ?>" target="_blank" rel="noopener noreferrer"
                               title="<?= e(t('Weboberfläche des Telefons in neuem Tab öffnen')) ?>"><?= e($discoveryIp) ?></a>
                        <?php else : ?>
                            <?= e((string) $d['ip']) ?>
                        <?php endif; ?>
                    </td>
                    <td title="<?= e(t('Zuerst gesehen: {time} UTC, {count} Abruf(e)', ['time' => (string) $d['first_seen_at'], 'count' => (int) $d['requests']])) ?>">
                        <?= e((string) $d['last_seen_at']) ?> UTC
                    </td>
                    <td title="<?= e($accessHint($access)) ?>"><?= $accessPill($access) ?></td>
                    <td>
                        <form method="post" action="/phones/save" class="form form--inline">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="_next" value="/phones">
                            <input type="hidden" name="mac" value="<?= e(\Tx9\Admin\Modules\PhonesModule::formatMac($mac)) ?>">
                            <input type="hidden" name="vendor" value="<?= e((string) $d['vendor']) ?>">
                            <input type="hidden" name="model" value="<?= e((string) $d['model']) ?>">
                            <input type="hidden" name="label" value="">
                            <input type="hidden" name="transport" value="udp">
                            <input type="hidden" name="blf_keys" value="">
                            <input type="hidden" name="serial_number" value="">
                            <label>
                                <span class="visually-hidden"><?= e(t('Nebenstelle für {mac}', ['mac' => \Tx9\Admin\Modules\PhonesModule::formatMac($mac)])) ?></span>
                                <select name="extension_id" required>
                                    <option value=""><?= e(t('– Nebenstelle wählen –')) ?></option>
                                    <?php foreach ($extensions as $id => $name) : ?>
                                        <option value="<?= e($id) ?>"><?= e($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="button button--primary"><?= e(t('Zuweisen')) ?></button>
                        </form>
                    </td>
                    <td class="table__actions">
                        <a class="button" href="/phones/edit?<?= e(http_build_query(['mac' => $mac, 'vendor' => $d['vendor'], 'model' => $d['model']])) ?>"><?= e(t('Hinzufügen')) ?></a>
                        <form method="post" action="/phones/discoveries/dismiss" class="form form--inline">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken()) ?>">
                            <input type="hidden" name="mac" value="<?= e($mac) ?>">
                            <button type="submit" class="link-button"><?= e(t('Ignorieren')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
