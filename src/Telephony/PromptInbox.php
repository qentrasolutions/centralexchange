<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use InvalidArgumentException;
use PDO;

/**
 * Per Telefon aufgenommene Ansagen (Kennziffer *77). Asterisk legt sie als
 * <Ansage-Nr. oder 0>-<Nebenstelle>-<Unix-Zeit>.wav ab; CENX übernimmt sie
 * in die Ansagen-Bibliothek und löscht die Datei. Nr. 0 legt eine neue
 * Ansage an, sonst wird die Audiodatei der bestehenden Ansage ersetzt.
 */
final class PromptInbox
{
    private const PATTERN = '/^(\d{1,9})-(\d{1,10})-(\d{1,12})\.wav$/';
    /** Liegengebliebene, nie abgeschlossene Aufnahmen werden nach einem Tag entfernt */
    private const STALE_SECONDS = 86400;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
        private readonly AudioFile $audio = new AudioFile(),
    ) {
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Fertige Aufnahmen, die noch übernommen werden müssen.
     *
     * @return list<array{file: string, target: int, extension: string, time: int}>
     */
    public function pending(): array
    {
        if (!is_dir($this->directory) || !is_readable($this->directory)) {
            return [];
        }
        $pending = [];
        foreach (scandir($this->directory) ?: [] as $entry) {
            if (preg_match(self::PATTERN, $entry, $m)) {
                $pending[] = [
                    'file' => $this->directory . '/' . $entry,
                    'target' => (int) $m[1],
                    'extension' => $m[2],
                    'time' => (int) $m[3],
                ];
            }
        }
        usort($pending, static fn (array $a, array $b): int => $a['time'] <=> $b['time']);

        return $pending;
    }

    /**
     * Übernimmt alle fertigen Aufnahmen.
     *
     * @return array{imported: list<string>, errors: list<string>} Namen der Ansagen bzw. Fehler
     */
    public function import(): array
    {
        $imported = [];
        $errors = [];
        foreach ($this->pending() as $item) {
            try {
                $imported[] = $this->importOne($item);
            } catch (InvalidArgumentException $e) {
                $errors[] = basename($item['file']) . ': ' . $e->getMessage();
            }
            @unlink($item['file']);
        }
        $this->removeStale();

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * @param array{file: string, target: int, extension: string, time: int} $item
     */
    private function importOne(array $item): string
    {
        $audio = $this->audio->load($item['file'], basename($item['file']));
        if ($audio['duration_ms'] < 300) {
            throw new InvalidArgumentException(t('Die Aufnahme ist leer.'));
        }
        $hash = hash('sha256', $audio['audio']);

        if ($item['target'] > 0) {
            $stmt = $this->pdo->prepare("SELECT name FROM prompts WHERE id = ? AND kind = 'prompt'");
            $stmt->execute([$item['target']]);
            $name = $stmt->fetchColumn();
            if ($name === false) {
                throw new InvalidArgumentException(
                    t('Ansage Nr. {id} gibt es nicht.', ['id' => $item['target']]),
                );
            }
            $this->pdo->prepare(
                "UPDATE prompts SET audio = ?, sample_rate = ?, duration_ms = ?, audio_hash = ?, source = 'phone'"
                . ' WHERE id = ?',
            )->execute([$audio['audio'], $audio['rate'], $audio['duration_ms'], $hash, $item['target']]);

            return (string) $name;
        }

        $base = t('Telefonaufnahme {extension} {date}', [
            'extension' => $item['extension'],
            'date' => date('d.m.Y H:i', $item['time']),
        ]);
        $name = $base;
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM prompts WHERE name = ?');
        $i = 1;
        while (true) {
            $check->execute([$name]);
            if ((int) $check->fetchColumn() === 0) {
                break;
            }
            $name = $base . ' (' . ++$i . ')';
        }
        $this->pdo->prepare(
            "INSERT INTO prompts (name, kind, description, source, sample_rate, duration_ms, audio, audio_hash)"
            . " VALUES (?, 'prompt', ?, 'phone', ?, ?, ?, ?)",
        )->execute([
            mb_substr($name, 0, 64),
            t('Aufgenommen an Nebenstelle {extension}', ['extension' => $item['extension']]),
            $audio['rate'],
            $audio['duration_ms'],
            $audio['audio'],
            $hash,
        ]);

        return $name;
    }

    private function removeStale(): void
    {
        foreach (glob($this->directory . '/*.part.wav') ?: [] as $file) {
            $mtime = filemtime($file);
            if ($mtime !== false && $mtime < time() - self::STALE_SECONDS) {
                @unlink($file);
            }
        }
    }
}
