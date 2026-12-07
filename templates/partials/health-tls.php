<?php
/**
 * Kachel „Verschlüsselung (TLS)“: Tischtelefone, Smartphones und Webclients,
 * die verschlüsselt mit der Anlage sprechen (eingerichtet und gerade
 * angemeldet). Wird von /api/dashboard als HTML nachgeliefert.
 *
 * @var \Tx9\View\View $view
 * @var array<string, mixed> $tls siehe Tx9\Dashboard\EncryptionStatus
 */
$labels = [
    'phone' => [t('Tischtelefone'), t('SIP über TLS, Gespräche mit SRTP')],
    'mobile' => [t('Smartphones'), t('SIP über TLS, Gespräche mit SRTP')],
    'web' => [t('Webclient'), t('WebSocket über HTTPS (WSS), DTLS-SRTP')],
];
$connected = (bool) $tls['connected'];
$percent = static fn (int $part, int $total): int => $total > 0 ? (int) round($part / $total * 100) : 0;
$tone = static fn (int $part, int $total): string => $total === 0 ? 'unknown'
    : ($part === $total ? 'ok' : ($part === 0 ? 'error' : 'warning'));
?>
<div class="card__head">
    <h2 id="tile-health-tls"><?= e(t('Verschlüsselung (TLS)')) ?></h2>
    <a class="health__more" href="/phones"><?= e(t('Telefone')) ?></a>
</div>

<div class="health__stats health__stats--two">
    <div class="health__stat health__stat--<?= $tone((int) $tls['encrypted'], (int) $tls['total']) ?>" data-tls-encrypted="<?= e($tls['encrypted']) ?>">
        <span class="health__value"><?= e($tls['encrypted']) ?><small> / <?= e($tls['total']) ?></small></span>
        <span class="health__label"><?= e(t('eingerichtet verschlüsselt')) ?></span>
    </div>
    <div class="health__stat health__stat--<?= $connected ? $tone((int) $tls['registered_encrypted'], (int) $tls['registered']) : 'unknown' ?>">
        <span class="health__value"><?= $connected ? e($tls['registered_encrypted']) . '<small> / ' . e($tls['registered']) . '</small>' : '–' ?></span>
        <span class="health__label"><?= e(t('angemeldet verschlüsselt')) ?></span>
    </div>
</div>

<table class="tlstable">
    <thead>
    <tr>
        <th scope="col"><?= e(t('Gerät')) ?></th>
        <th scope="col"><?= e(t('Eingerichtet')) ?></th>
        <th scope="col" class="tlstable__num"><?= e(t('Angemeldet')) ?></th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($tls['rows'] as $kind => $row) :
        [$label, $detail] = $labels[$kind] ?? [$kind, ''];
        $total = (int) $row['total'];
        $encrypted = (int) $row['encrypted'];
        ?>
        <tr data-tls-kind="<?= e($kind) ?>">
            <th scope="row"><?= e($label) ?><small><?= e($detail) ?></small></th>
            <td>
                <span class="tlsmeter tlsmeter--<?= $tone($encrypted, $total) ?>"
                      title="<?= e(t('{n} von {total} verschlüsselt', ['n' => $encrypted, 'total' => $total])) ?>">
                    <svg class="tlsmeter__bar" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <rect class="tlsmeter__track" width="100" height="8"/>
                        <rect class="tlsmeter__fill" width="<?= $percent($encrypted, $total) ?>" height="8"/>
                    </svg>
                    <span class="tlsmeter__text"><?= e($encrypted) ?> / <?= e($total) ?></span>
                </span>
            </td>
            <td class="tlstable__num">
                <?= $row['registered'] === null ? '–' : e($row['registered_encrypted']) . ' / ' . e($row['registered']) ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php if (!$tls['certificate']) : ?>
    <p class="health__empty">
        <span class="pill pill--warning"><?= e(t('kein Zertifikat')) ?></span>
        <?= e(t('Ohne Zertifikat gibt es kein SIP über TLS; nur der Webclient ist verschlüsselt.')) ?>
        <a href="/settings/certificate"><?= e(t('Zertifikat einrichten')) ?></a>
    </p>
<?php elseif ((int) $tls['rows']['phone']['encrypted'] < (int) $tls['rows']['phone']['total']) : ?>
    <p class="health__empty">
        <?php $plain = (int) $tls['rows']['phone']['total'] - (int) $tls['rows']['phone']['encrypted']; ?>
        <?= e($plain === 1
            ? t('1 Tischtelefon meldet sich noch ohne TLS an.')
            : t('{n} Tischtelefone melden sich noch ohne TLS an.', ['n' => $plain])) ?>
        <a href="/phones"><?= e(t('Transport ändern')) ?></a>
    </p>
<?php else : ?>
    <p class="health__empty health__empty--ok">
        <span class="pill pill--ok"><?= e(t('in Ordnung')) ?></span>
        <?= e(t('Alle eingerichteten Geräte nutzen TLS.')) ?>
    </p>
<?php endif; ?>
