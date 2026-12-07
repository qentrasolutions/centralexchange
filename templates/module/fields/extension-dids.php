<?php
/**
 * Rufnummern von außen, die bei diesem Benutzer klingeln (nur Anzeige).
 *
 * @var \Tx9\Admin\Field $field
 * @var list<array{number: string, description: string, rule_id: int, block: bool}>|null $value
 * @var array<string, mixed>|null $row
 */
$numbers = is_array($value) ? $value : [];
?>
<p class="hint"><?= e(t('Diese Rufnummern klingeln direkt bei diesem Benutzer. Angelegt werden sie unter Eingehende Regeln, als einzelne Rufnummer mit diesem Benutzer als Ziel oder als Durchwahlblock (Stammnummer + Nummer der Nebenstelle).')) ?></p>
<?php if ($row === null) : ?>
    <p class="muted"><?= e(t('Nach dem Speichern sichtbar.')) ?></p>
<?php elseif ($numbers === []) : ?>
    <p class="muted"><?= e(t('Noch keine Durchwahl.')) ?></p>
<?php else : ?>
    <ul class="plain-list did-list">
        <?php foreach ($numbers as $did) : ?>
            <li>
                <a href="/inbound-rules/edit?id=<?= e($did['rule_id']) ?>"><code><?= e($did['number']) ?></code></a>
                <?php if ($did['block']) : ?>
                    <span class="pill pill--unknown"><?= e(t('Durchwahlblock')) ?></span>
                <?php endif; ?>
                <?php if ($did['description'] !== '') : ?>
                    <span class="muted"><?= e($did['description']) ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<p><a class="button" href="/inbound-rules/edit"><?= e(t('Eingehende Regel anlegen')) ?></a></p>
