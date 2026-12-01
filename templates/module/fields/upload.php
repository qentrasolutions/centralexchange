<?php
/**
 * Audiodatei einer Ansage: hochladen oder direkt im Browser aufnehmen.
 * Die Aufnahme wandelt admin.js in WAV (8 kHz, 16 bit, mono) und legt sie
 * in das Dateifeld, gespeichert wird wie beim Hochladen.
 *
 * @var array<string, mixed>|null $row
 */
?>
<label><?= e(t('Audiodatei')) ?>
    <input type="file" name="audio" accept=".wav,.mp3,.ogg,.flac,audio/*" data-recorder-file <?= $row === null ? 'required' : '' ?>>
    <span class="hint">
        <?= e($row === null ? t('WAV, MP3, OGG oder FLAC, höchstens 15 MB') : t('Leer lassen, um die bisherige Datei zu behalten.')) ?>
    </span>
</label>
<input type="hidden" name="recorded" value="" data-recorder-source>
<div class="recorder" data-recorder hidden>
    <p class="recorder__title"><strong><?= e(t('Oder direkt im Browser aufnehmen')) ?></strong></p>
    <div class="recorder__controls">
        <button type="button" class="button" data-recorder-start><?= e(t('Aufnahme starten')) ?></button>
        <button type="button" class="button" data-recorder-stop disabled><?= e(t('Aufnahme beenden')) ?></button>
        <span class="recorder__status muted" data-recorder-status aria-live="polite"></span>
    </div>
    <audio controls preload="none" data-recorder-preview hidden></audio>
    <span class="hint"><?= e(t('Braucht ein Mikrofon und HTTPS. Die Aufnahme ersetzt eine ausgewählte Datei; gespeichert wird sie mit „Speichern“.')) ?></span>
</div>
<?php if ($row !== null) : ?>
    <p class="muted"><?= e(t('Aktuelle Ansage:')) ?></p>
    <audio controls preload="none" src="/prompts/play?id=<?= e($row['id']) ?>"></audio>
<?php endif; ?>
