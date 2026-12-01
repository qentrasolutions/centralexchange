<?php
/**
 * Provisionierung und angemeldete Geräte (F-END-02, F-END-03).
 *
 * @var array{url: string, username: string, password: string, host: string}|null $provisioning
 * @var list<array{endpoint: string, uri: string, address: string, user_agent: string, status: string, rtt_ms: int|null}> $contacts
 * @var array<string, string> $extensionNames
 * @var bool $connected
 */
?>
<?php if ($provisioning !== null) : ?>
    <section class="card">
        <h2><?= e(t('Provisionierung')) ?></h2>
        <p class="muted"><?= e(t('Im Telefon als Provisionierungs-Server bzw. per DHCP-Option 66 eintragen. Das Telefon fragt dann nach Benutzername und Passwort oder bekommt sie in der Adresse mitgegeben.')) ?></p>
        <dl class="infolist infolist--left">
            <dt><?= e(t('Adresse')) ?></dt><dd><code><?= e($provisioning['url']) ?></code></dd>
            <dt><?= e(t('Benutzername')) ?></dt><dd><code><?= e($provisioning['username']) ?></code></dd>
            <dt><?= e(t('Passwort')) ?></dt><dd><code><?= e($provisioning['password']) ?></code></dd>
            <dt><?= e(t('Adresse mit Zugang')) ?></dt>
            <dd><code><?= e('https://' . rawurlencode($provisioning['username']) . ':' . rawurlencode($provisioning['password']) . '@' . $provisioning['host'] . '/provision/') ?></code></dd>
        </dl>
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
