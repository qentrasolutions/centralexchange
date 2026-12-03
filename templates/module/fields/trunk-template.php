<?php
/**
 * Vorlage für einen SIP-Trunk: füllt Server, Transport, Codecs usw. für den
 * gewählten Anbieter vor (Cenx\Telephony\TrunkTemplates).
 *
 * @var array<string, mixed>|null $row
 */
$trunkTemplates = \Cenx\Telephony\TrunkTemplates::all();
$choices = \Cenx\Telephony\TrunkTemplates::choices();
?>
<div class="trunk-template" data-trunk-template
     data-templates="<?= e((string) json_encode($trunkTemplates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
    <label><?= e(t('Vorlage für Anbieter')) ?>
        <select data-trunk-template-select>
            <option value=""><?= e($row === null ? t('– eigene Einstellungen –') : t('– unverändert –')) ?></option>
            <?php foreach ($choices as $country => $options) : ?>
                <optgroup label="<?= e($country) ?>">
                    <?php foreach ($options as $key => $name) : ?>
                        <option value="<?= e($key) ?>"><?= e($name) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
        <span class="hint"><?= e(t('Füllt Server, Transport, Codecs und Rufnummernformat aus. Zugangsdaten bleiben leer.')) ?></span>
    </label>
    <p class="alert alert--info" data-trunk-template-notes hidden></p>
</div>
