<?php
/**
 * @var array<string, mixed>|null $row
 */
?>
<label><?= e(t('Audiodatei')) ?>
    <input type="file" name="audio" accept=".wav,.mp3,.ogg,.flac,audio/*" <?= $row === null ? 'required' : '' ?>>
    <span class="hint">
        <?= e($row === null ? t('WAV, MP3, OGG oder FLAC, höchstens 15 MB') : t('Leer lassen, um die bisherige Datei zu behalten.')) ?>
    </span>
</label>
<?php if ($row !== null) : ?>
    <audio controls preload="none" src="/prompts/play?id=<?= e($row['id']) ?>"></audio>
<?php endif; ?>
