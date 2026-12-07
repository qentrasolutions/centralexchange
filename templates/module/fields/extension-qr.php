<?php
/**
 * QR-Code, mit dem sich ein Smartphone mit diesem Benutzer verbindet
 * (wie im Webclient unter Einstellungen, hier für die Verwaltung).
 *
 * @var \Tx9\Admin\Field $field
 * @var array<string, mixed>|null $row
 * @var callable(): string $csrfToken
 */
$ready = $row !== null && $row['user_id'] !== null && (int) $row['enabled'] === 1;
?>
<div class="mobile-qr" data-mobile-qr>
    <p class="hint"><?= e(t('Den QR-Code mit Linphone (oder der TX9-App) scannen. Das Smartphone bekommt einen eigenen Zugang, klingelt mit und hat das Telefonbuch. Der Code gilt {minutes} Minuten und nur einmal.', ['minutes' => \Tx9\Telephony\MobileDevices::TOKEN_MINUTES])) ?></p>
    <?php if (!$ready) : ?>
        <p class="muted"><?= e(t('Verfügbar, sobald der Benutzer gespeichert und aktiv ist und einen Web-Zugang hat.')) ?></p>
    <?php else : ?>
        <div class="mobile-qr__form">
            <label><?= e(t('Name des Smartphones')) ?>
                <input type="text" maxlength="64" data-mobile-qr-label placeholder="<?= e(t('z. B. iPhone Anna')) ?>">
            </label>
            <button type="button" class="button" data-mobile-qr-create="<?= e($row['id']) ?>"
                    data-csrf="<?= e($csrfToken()) ?>"><?= e(t('QR-Code erzeugen')) ?></button>
        </div>
        <div class="mobile-qr__result" data-mobile-qr-result hidden>
            <div class="mobile-qr__code" data-mobile-qr-code></div>
            <p class="hint" data-mobile-qr-hint></p>
        </div>
        <p class="alert alert--error" data-mobile-qr-error hidden></p>
    <?php endif; ?>
</div>
