<?php
/**
 * Vorschau der erzeugten Konfiguration eines Telefons.
 *
 * @var array<string, mixed> $phone
 * @var string $content
 * @var array{url: string, username: string, password: string, host: string} $access
 */
?>
<h1 class="page-title"><?= e(t('Konfiguration')) ?>: <?= e(\Cenx\Admin\Modules\PhonesModule::formatMac((string) $phone['mac'])) ?></h1>
<p><a href="/phones">← <?= e(t('Telefone')) ?></a></p>
<section class="card">
    <p class="muted"><?= e(t('So holt sich das Telefon seine Einstellungen. Enthält das SIP-Passwort, nicht weitergeben.')) ?></p>
    <pre class="output"><?= e($content) ?></pre>
</section>
