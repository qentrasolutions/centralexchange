<?php
/**
 * Profilbild eines Benutzerkontos: Vorschau, Hochladen, Entfernen.
 *
 * @var array<string, mixed>|null $row
 */
$hash = $row['avatar_hash'] ?? null;
?>
<div class="avatar-field">
    <?php if ($row !== null && $hash !== null && $hash !== '') : ?>
        <img class="avatar" src="/users/avatar?id=<?= e($row['avatar_user_id'] ?? $row['id']) ?>&amp;v=<?= e(substr((string) $hash, 0, 12)) ?>"
             alt="<?= e(t('Profilbild')) ?>" width="96" height="96" data-avatar-preview>
    <?php else : ?>
        <img class="avatar" alt="" width="96" height="96" data-avatar-preview hidden>
    <?php endif; ?>
    <div>
        <label><?= e(t('Profilbild')) ?>
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" data-avatar-input>
            <span class="hint"><?= e(t('JPEG, PNG, GIF oder WebP, höchstens 5 MB. Wird quadratisch auf 256 × 256 Pixel zugeschnitten.')) ?></span>
        </label>
        <?php if ($row !== null && $hash !== null && $hash !== '') : ?>
            <label class="check">
                <input type="checkbox" name="avatar_remove" value="1">
                <span><?= e(t('Bild entfernen')) ?></span>
            </label>
        <?php endif; ?>
    </div>
</div>
