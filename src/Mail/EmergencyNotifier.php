<?php

declare(strict_types=1);

namespace Tx9\Mail;

use Tx9\Event\EventLog;
use Tx9\Event\Severity;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Meldet gewählte Notrufe (F-TEL-07). Der Wählplan legt beim Notruf eine
 * kleine Datei in die Mail-Warteschlange (emergency-<uniqueid>.call, nur
 * Ziffern); bin/tx9 mail:run übernimmt sie hier: Eintrag im
 * Ereignisprotokoll und E-Mail an die Adressen der Notrufnummer.
 */
final class EmergencyNotifier
{
    public const EVENT_SOURCE = 'emergency';
    private const MAX_FILES = 100;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly EventLog $events,
        private readonly string $spool,
        private readonly string $appName = 'TX9',
    ) {
    }

    /**
     * Zeile, die der Wählplan schreibt: 1|<epoch>|<id>|<nebenstelle>|<rufnummer>|<uniqueid>
     *
     * @return array{time: int, id: int, extension: string, caller: string, uniqueid: string}|null
     */
    public static function parse(string $line): ?array
    {
        $parts = explode('|', trim($line));
        if (count($parts) !== 6 || $parts[0] !== '1' || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            return null;
        }

        return [
            'time' => (int) $parts[1],
            'id' => (int) $parts[2],
            'extension' => (string) preg_replace('/[^0-9]/', '', $parts[3]),
            'caller' => (string) preg_replace('/[^0-9+]/', '', $parts[4]),
            'uniqueid' => (string) preg_replace('/[^0-9.]/', '', $parts[5]),
        ];
    }

    /**
     * @return int Anzahl gemeldeter Notrufe
     */
    public function run(): int
    {
        $files = glob(rtrim($this->spool, '/') . '/emergency-*.call') ?: [];
        sort($files);
        $count = 0;
        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            $call = self::parse((string) @file_get_contents($file, false, null, 0, 512));
            if ($call !== null) {
                try {
                    $this->report($call);
                    $count++;
                } catch (Throwable $e) {
                    // Nicht verlieren: beim nächsten Lauf erneut versuchen
                    $this->events->record(
                        Severity::Warning,
                        self::EVENT_SOURCE,
                        'notify_failed',
                        'Notruf-Benachrichtigung fehlgeschlagen: ' . $e->getMessage(),
                    );
                    continue;
                }
            }
            @unlink($file);
        }

        return $count;
    }

    /**
     * @param array{time: int, id: int, extension: string, caller: string, uniqueid: string} $call
     */
    public function report(array $call): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM emergency_numbers WHERE id = ?');
        $stmt->execute([$call['id']]);
        $emergency = $stmt->fetch() ?: null;
        $label = $emergency === null
            ? t('Notruf')
            : (string) $emergency['number'] . ' ' . (string) $emergency['name'];
        $who = $this->caller($call);
        $time = (new DateTimeImmutable('@' . $call['time']))
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))
            ->format('d.m.Y H:i:s');

        $this->events->record(
            Severity::Error,
            self::EVENT_SOURCE,
            'dialed',
            t('Notruf {label} gewählt von {who}', ['label' => $label, 'who' => $who]),
        );

        if ($emergency === null || (int) $emergency['notify'] !== 1) {
            return;
        }
        $addresses = array_filter(
            array_map('trim', explode(',', (string) $emergency['notify_emails'])),
            static fn (string $a): bool => MailSettings::isAddress($a),
        );
        if ($addresses === []) {
            return;
        }
        $text = t('{who} hat den Notruf {label} gewählt.', ['who' => $who, 'label' => $label]) . "\n\n"
            . t('Zeit: {time}', ['time' => $time]) . "\n";
        $location = $this->location($call['extension']);
        if ($location !== '') {
            $text .= t('Standort: {location}', ['location' => $location]) . "\n";
        }
        $text .= "\n" . t('Bitte Einsatzkräfte empfangen und bei Bedarf Erste Hilfe leisten.') . "\n\n"
            . t('Diese Nachricht wurde automatisch erstellt. Empfänger: Ausgehende Regeln > Notrufnummern.') . "\n\n"
            . $this->appName . "\n";
        $message = new Message(
            t('NOTRUF {label}: {who}', ['label' => $label, 'who' => $who]),
            $text,
        );
        foreach ($addresses as $address) {
            $message->to($address);
        }
        $this->mailer->enqueue($message);
    }

    /**
     * „Name (Nebenstelle 201)“ oder die Rufnummer.
     *
     * @param array{extension: string, caller: string} $call
     */
    private function caller(array $call): string
    {
        if ($call['extension'] !== '') {
            $stmt = $this->pdo->prepare('SELECT display_name FROM extensions WHERE number = ?');
            $stmt->execute([$call['extension']]);
            $name = $stmt->fetchColumn();

            return $name === false || $name === ''
                ? t('Nebenstelle {number}', ['number' => $call['extension']])
                : t('{name} (Nebenstelle {number})', ['name' => (string) $name, 'number' => $call['extension']]);
        }

        return $call['caller'] !== '' ? $call['caller'] : t('unbekannt');
    }

    /** Standort und Abteilung aus dem Benutzerkonto der Nebenstelle */
    private function location(string $extension): string
    {
        if ($extension === '') {
            return '';
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT u.location, u.department FROM extensions x JOIN users u ON u.id = x.user_id WHERE x.number = ?',
            );
            $stmt->execute([$extension]);
            $row = $stmt->fetch();
        } catch (Throwable) {
            return '';
        }
        if ($row === false) {
            return '';
        }

        return implode(', ', array_filter([trim((string) $row['location']), trim((string) $row['department'])]));
    }
}
