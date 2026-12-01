<?php

declare(strict_types=1);

namespace Cenx\Webclient;

use Cenx\Pbx\PbxEngine;

/**
 * Sprachnachrichten einer Mailbox für den Webclient (F-WC-17).
 *
 * Asterisk legt jede Nachricht als msgNNNN.txt (Metadaten) und in jedem
 * Format aus voicemail.conf ab; msgNNNN.wav (PCM) spielt jeder Browser ab.
 * Der Webserver liest die Dateien über die Gruppe asterisk (install.sh);
 * Löschen und Verschieben erledigt Asterisk selbst über AMI, damit Zähler
 * und Lämpchen am Telefon (MWI) stimmen.
 */
final class Voicemail
{
    public const FOLDERS = ['INBOX', 'Old'];

    public function __construct(
        private readonly string $spoolDirectory,
        private readonly PbxEngine $engine,
    ) {
    }

    /**
     * @return list<array{id: string, folder: string, file: string, caller: string, number: string,
     *     time: int, duration: int}>
     */
    public function messages(string $mailbox): array
    {
        $messages = [];
        foreach (self::FOLDERS as $folder) {
            $dir = $this->folderPath($mailbox, $folder);
            foreach (glob($dir . '/msg[0-9][0-9][0-9][0-9].txt') ?: [] as $file) {
                $info = self::parse((string) @file_get_contents($file));
                $base = basename($file, '.txt');
                if (!isset($info['msg_id']) || !is_file($dir . '/' . $base . '.wav')) {
                    continue;
                }
                [$name, $number] = self::caller($info['callerid'] ?? '');
                $messages[] = [
                    'id' => $info['msg_id'],
                    'folder' => $folder,
                    'file' => $base,
                    'caller' => $name,
                    'number' => $number,
                    'time' => (int) ($info['origtime'] ?? 0),
                    'duration' => (int) ($info['duration'] ?? 0),
                ];
            }
        }
        usort($messages, static fn (array $a, array $b): int => $b['time'] <=> $a['time']);

        return $messages;
    }

    /**
     * Pfad der abspielbaren Datei; null, wenn es die Nachricht nicht gibt.
     */
    public function audioPath(string $mailbox, string $folder, string $file): ?string
    {
        if (!in_array($folder, self::FOLDERS, true) || preg_match('/^msg[0-9]{4}$/', $file) !== 1) {
            return null;
        }
        $path = $this->folderPath($mailbox, $folder) . '/' . $file . '.wav';

        return is_file($path) ? $path : null;
    }

    public function find(string $mailbox, string $id): ?array
    {
        foreach ($this->messages($mailbox) as $message) {
            if ($message['id'] === $id) {
                return $message;
            }
        }

        return null;
    }

    public function delete(string $mailbox, string $id): bool
    {
        $message = $this->find($mailbox, $id);
        if ($message === null) {
            return false;
        }
        $this->engine->voicemailRemove($mailbox, $message['folder'], $id);

        return true;
    }

    /** Neue Nachricht nach dem Anhören als gehört markieren (INBOX → Old). */
    public function markHeard(string $mailbox, string $id): bool
    {
        $message = $this->find($mailbox, $id);
        if ($message === null || $message['folder'] !== 'INBOX') {
            return false;
        }
        $this->engine->voicemailMove($mailbox, 'INBOX', $id, 'Old');

        return true;
    }

    public function unheardCount(string $mailbox): int
    {
        return count(glob($this->folderPath($mailbox, 'INBOX') . '/msg[0-9][0-9][0-9][0-9].txt') ?: []);
    }

    private function folderPath(string $mailbox, string $folder): string
    {
        if (preg_match('/^[0-9]{1,10}$/', $mailbox) !== 1) {
            throw new \InvalidArgumentException('Ungültige Mailbox');
        }

        return rtrim($this->spoolDirectory, '/') . '/default/' . $mailbox . '/' . $folder;
    }

    /**
     * @return array<string, string>
     */
    public static function parse(string $content): array
    {
        $values = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if ($line === '' || $line[0] === ';' || $line[0] === '[') {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos !== false) {
                $values[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
            }
        }

        return $values;
    }

    /**
     * @return array{0: string, 1: string} Name, Nummer
     */
    public static function caller(string $callerId): array
    {
        if (preg_match('/^"?(.*?)"?\s*<([^>]*)>$/', $callerId, $m) === 1) {
            return [trim($m[1]), trim($m[2])];
        }

        return ['', trim($callerId)];
    }
}
