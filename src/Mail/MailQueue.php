<?php

declare(strict_types=1);

namespace Cenx\Mail;

use Throwable;

/**
 * Warteschlange für ausgehende E-Mails als Verzeichnis (Spool).
 *
 * Hinein schreiben zwei Seiten: Asterisk legt Sprachnachrichten über
 * bin/cenx-sendmail ab (fertige Nachricht samt Anhang), CENX selbst
 * Systembenachrichtigungen. bin/cenx mail:run verschickt minütlich alles
 * über SMTP. Empfänger stehen wie bei „sendmail -t“ in To/Cc/Bcc.
 *
 * Schlägt der Versand fehl, wird es mit wachsendem Abstand erneut versucht
 * (1, 2, 4 … Minuten, höchstens 6 Stunden). Nach MAX_ATTEMPTS Versuchen
 * oder einer endgültigen Ablehnung landet die Nachricht in failed/.
 */
final class MailQueue
{
    public const MAX_ATTEMPTS = 10;
    public const MAX_SIZE = 25 * 1024 * 1024;
    private const STATE = '.state.json';
    private const FAILED = 'failed';
    /** Ausgefallene Nachrichten so lange aufheben */
    private const KEEP_FAILED_DAYS = 14;

    public function __construct(private readonly string $directory)
    {
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Legt eine fertige Nachricht ab. Gibt den Dateinamen zurück.
     */
    public function enqueue(string $message): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 02770, true) && !is_dir($this->directory)) {
            throw new MailException(t('Warteschlange {dir} fehlt.', ['dir' => $this->directory]));
        }
        $name = self::newName();
        $tmp = $this->directory . '/.' . $name . '.tmp';
        $old = umask(0007);
        try {
            if (@file_put_contents($tmp, $message) === false || !@rename($tmp, $this->directory . '/' . $name)) {
                @unlink($tmp);
                throw new MailException(t('Warteschlange {dir} ist nicht beschreibbar.', ['dir' => $this->directory]));
            }
        } finally {
            umask($old);
        }

        return $name;
    }

    public static function newName(): string
    {
        return sprintf('%d-%s.eml', time(), bin2hex(random_bytes(6)));
    }

    /**
     * @return array{queued: int, failed: int, last_error: string}
     */
    public function status(): array
    {
        $state = $this->readState();
        $lastError = '';
        $lastTime = 0;
        foreach ($state as $entry) {
            if (($entry['error'] ?? '') !== '' && (int) ($entry['at'] ?? 0) >= $lastTime) {
                $lastError = (string) $entry['error'];
                $lastTime = (int) ($entry['at'] ?? 0);
            }
        }

        return [
            'queued' => count($this->pending()),
            'failed' => count(glob($this->directory . '/' . self::FAILED . '/*.eml') ?: []),
            'last_error' => $lastError,
        ];
    }

    /**
     * Verschickt alle fälligen Nachrichten. Läuft nie doppelt (Sperrdatei).
     *
     * @param callable(string, string): void|null $onFailed Empfänger, Fehler: endgültig nicht zustellbar
     * @return array{sent: int, deferred: int, failed: int}
     */
    public function flush(
        MailTransport $transport,
        string $from,
        string $fromName,
        ?callable $onFailed = null,
        ?int $now = null,
    ): array {
        $result = ['sent' => 0, 'deferred' => 0, 'failed' => 0];
        if (!is_dir($this->directory)) {
            return $result;
        }
        $lock = @fopen($this->directory . '/.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return $result;
        }
        try {
            $now ??= time();
            $state = $this->readState();
            foreach ($this->pending() as $name) {
                $entry = $state[$name] ?? ['attempts' => 0, 'next' => 0];
                if ((int) $entry['next'] > $now) {
                    continue;
                }
                $path = $this->directory . '/' . $name;
                $raw = (string) @file_get_contents($path);
                $permanent = false;
                try {
                    $envelope = self::prepare($raw, $from, $fromName);
                    $transport->send($from, $envelope['recipients'], $envelope['message']);
                    @unlink($path);
                    unset($state[$name]);
                    $result['sent']++;
                    continue;
                } catch (MailException $e) {
                    $error = $e->getMessage();
                    $permanent = $e->permanent;
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
                $attempts = (int) $entry['attempts'] + 1;
                if ($permanent || $attempts >= self::MAX_ATTEMPTS) {
                    $this->moveToFailed($name);
                    unset($state[$name]);
                    $result['failed']++;
                    if ($onFailed !== null) {
                        $onFailed(implode(', ', self::recipientsOf($raw)), $error);
                    }
                    continue;
                }
                $state[$name] = [
                    'attempts' => $attempts,
                    'next' => $now + min(6 * 3600, 60 * (2 ** ($attempts - 1))),
                    'error' => $error,
                    'at' => $now,
                ];
                $result['deferred']++;
            }
            // Einträge zu Dateien, die es nicht mehr gibt, verwerfen
            $state = array_intersect_key($state, array_flip($this->pending()));
            $this->writeState($state);
            $this->cleanupFailed($now);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $result;
    }

    /**
     * Verwirft alles in der Warteschlange, was älter als $days Tage ist
     * (wenn der Versand abgeschaltet ist, sollen alte Nachrichten nicht
     * Tage später plötzlich verschickt werden).
     */
    public function discardOlderThan(int $days, ?int $now = null): int
    {
        $limit = ($now ?? time()) - $days * 86400;
        $removed = 0;
        foreach ($this->pending() as $name) {
            $path = $this->directory . '/' . $name;
            if ((int) @filemtime($path) < $limit && @unlink($path)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Empfänger aus To/Cc/Bcc, Bcc-Zeilen entfernt, eigener Absender, CRLF.
     *
     * @return array{recipients: list<string>, message: string}
     */
    public static function prepare(string $raw, string $from, string $fromName): array
    {
        if (strlen($raw) > self::MAX_SIZE) {
            throw new MailException(t('Die Nachricht ist zu groß.'), true);
        }
        $raw = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $raw);
        $split = strpos($raw, "\r\n\r\n");
        if ($split === false) {
            throw new MailException(t('Die Nachricht hat kein gültiges Format.'), true);
        }
        $head = substr($raw, 0, $split);
        $body = substr($raw, $split + 4);

        $headers = [];
        foreach (explode("\r\n", $head) as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $headers !== []) {
                $headers[array_key_last($headers)] .= "\r\n" . $line;
            } else {
                $headers[] = $line;
            }
        }

        $recipients = [];
        $out = [];
        $hasDate = false;
        $hasId = false;
        foreach ($headers as $header) {
            $name = strtolower(trim(strstr($header, ':', true) ?: ''));
            if (in_array($name, ['to', 'cc', 'bcc'], true)) {
                array_push($recipients, ...self::addresses(substr($header, strlen($name) + 1)));
            }
            if (in_array($name, ['bcc', 'from', 'sender', 'return-path'], true)) {
                continue;
            }
            $hasDate = $hasDate || $name === 'date';
            $hasId = $hasId || $name === 'message-id';
            $out[] = $header;
        }
        $recipients = array_values(array_unique($recipients));
        if ($recipients === []) {
            throw new MailException(t('Die E-Mail hat keinen Empfänger.'), true);
        }
        array_unshift($out, 'From: ' . Message::address($from, $fromName));
        if (!$hasDate) {
            $out[] = 'Date: ' . date(DATE_RFC2822);
        }
        if (!$hasId) {
            $out[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . (string) strrchr($from, '@') . '>';
        }

        return ['recipients' => $recipients, 'message' => implode("\r\n", $out) . "\r\n\r\n" . $body];
    }

    /**
     * @return list<string>
     */
    private static function recipientsOf(string $raw): array
    {
        try {
            return self::prepare($raw, 'cenx@localhost.localdomain', '')['recipients'];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Adressen aus einer Kopfzeile wie: "Name" <a@b.at>, c@d.at
     *
     * @return list<string>
     */
    private static function addresses(string $value): array
    {
        $value = (string) preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '', $value);
        $found = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if (preg_match('/<([^>]+)>/', $part, $m) === 1) {
                $part = trim($m[1]);
            }
            if (MailSettings::isAddress($part)) {
                $found[] = $part;
            }
        }

        return $found;
    }

    /**
     * @return list<string> Dateinamen, älteste zuerst
     */
    private function pending(): array
    {
        $names = array_map('basename', glob($this->directory . '/*.eml') ?: []);
        sort($names, SORT_NATURAL);

        return $names;
    }

    private function moveToFailed(string $name): void
    {
        $dir = $this->directory . '/' . self::FAILED;
        if (!is_dir($dir)) {
            @mkdir($dir, 02770);
        }
        if (!@rename($this->directory . '/' . $name, $dir . '/' . $name)) {
            @unlink($this->directory . '/' . $name);
        }
    }

    private function cleanupFailed(int $now): void
    {
        foreach (glob($this->directory . '/' . self::FAILED . '/*.eml') ?: [] as $file) {
            if ((int) @filemtime($file) < $now - self::KEEP_FAILED_DAYS * 86400) {
                @unlink($file);
            }
        }
    }

    /**
     * @return array<string, array{attempts: int, next: int, error?: string, at?: int}>
     */
    private function readState(): array
    {
        $data = json_decode((string) @file_get_contents($this->directory . '/' . self::STATE), true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function writeState(array $state): void
    {
        $path = $this->directory . '/' . self::STATE;
        if ($state === []) {
            @unlink($path);

            return;
        }
        @file_put_contents($path . '.tmp', (string) json_encode($state));
        @rename($path . '.tmp', $path);
    }
}
