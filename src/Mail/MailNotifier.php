<?php

declare(strict_types=1);

namespace Cenx\Mail;

use Cenx\Asterisk\ConfigGenerator;
use Cenx\Certificate\CertificateInfo;
use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Cenx\Settings\SettingsRepository;
use Cenx\Webclient\CallHistory;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Systembenachrichtigungen per E-Mail, minütlich aus bin/cenx mail:run:
 *
 * - Ereignisse ab dem eingestellten Schweregrad (Backup fehlgeschlagen,
 *   Zertifikat läuft ab, Trunk-Ausfall …) gesammelt an die Administratoren
 * - verpasste Anrufe an Nebenstellen, die das eingeschaltet haben
 * - Ablauf des Zertifikats prüfen (einmal täglich ins Ereignisprotokoll)
 *
 * Fortschritt steht in settings, damit nach einem Ausfall nichts doppelt
 * und beim ersten Lauf keine alte Historie verschickt wird.
 */
final class MailNotifier
{
    /** Verpasste Anrufe erst melden, wenn das Gespräch so lange beendet ist (CDR-Zeilen kommen zeitversetzt). */
    public const SETTLE_SECONDS = 120;
    public const CERT_WARN_DAYS = 21;
    public const CERT_ERROR_DAYS = 7;
    private const MAX_EVENTS = 100;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SettingsRepository $store,
        private readonly Mailer $mailer,
        private readonly EventLog $events,
        private readonly string $certificateFile,
        private readonly string $appName = 'CENX',
    ) {
    }

    /**
     * @return array{events: int, missed: int}
     */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $this->checkCertificate($now);

        return [
            'events' => $this->mailEvents(),
            'missed' => $this->mailMissedCalls(),
        ];
    }

    /**
     * Läuft das Zertifikat bald ab (Let's Encrypt erneuert 30 Tage vorher, also
     * ist die Erneuerung dann gescheitert), einmal täglich ein Ereignis.
     */
    public function checkCertificate(DateTimeImmutable $now): void
    {
        $cert = CertificateInfo::fromFile($this->certificateFile);
        if ($cert === null || $cert->selfSigned) {
            return;
        }
        $days = (int) floor(($cert->validTo->getTimestamp() - $now->getTimestamp()) / 86400);
        if ($days >= self::CERT_WARN_DAYS) {
            return;
        }
        $today = $now->format('Y-m-d');
        if ($this->store->get('mail_cert_checked') === $today) {
            return;
        }
        $this->store->set('mail_cert_checked', $today);
        $name = $cert->names[0] ?? $cert->subject;
        $this->events->record(
            $days < self::CERT_ERROR_DAYS ? Severity::Error : Severity::Warning,
            'Zertifikat',
            'CENX-5010',
            $days < 0
                ? "Das Zertifikat für {$name} ist abgelaufen."
                : "Das Zertifikat für {$name} läuft in {$days} Tag(en) ab ("
                    . $cert->validTo->format('d.m.Y') . '). Automatische Erneuerung prüfen.',
        );
    }

    /**
     * Neue Ereignisse gesammelt an die Administratoren. Gibt die Anzahl gemeldeter Ereignisse zurück.
     */
    public function mailEvents(): int
    {
        $settings = $this->mailer->settings();
        $last = $this->store->get('mail_event_last_id');
        $max = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM event_log')->fetchColumn();
        if ($last === '' || (int) $last > $max) {
            // Erster Lauf oder Protokoll geleert: ab jetzt melden
            $this->store->set('mail_event_last_id', (string) $max);

            return 0;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, severity, source, event_code, message, created_at FROM event_log'
            . ' WHERE id > ? ORDER BY id LIMIT ' . self::MAX_EVENTS,
        );
        $stmt->execute([(int) $last]);
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return 0;
        }
        $report = [];
        foreach ($rows as $row) {
            $severity = Severity::tryFrom((string) $row['severity']) ?? Severity::Info;
            if ($row['source'] !== Mailer::EVENT_SOURCE && $settings->reportsEvent($severity)) {
                $report[] = $row + ['level' => $severity];
            }
        }
        if ($report !== []) {
            $worst = in_array(Severity::Error, array_column($report, 'level'), true)
                ? Severity::Error
                : Severity::Warning;
            $subject = count($report) === 1
                ? t('{app}: {level} – {message}', [
                    'app' => $this->appName,
                    'level' => t($worst->label()),
                    'message' => mb_strimwidth((string) $report[0]['message'], 0, 80, '…'),
                ])
                : t('{app}: {count} neue Meldungen', ['app' => $this->appName, 'count' => count($report)]);
            $text = t('Die Telefonanlage {app} meldet:', ['app' => $this->appName]) . "\n\n";
            foreach ($report as $row) {
                $text .= sprintf(
                    "%s  %s  %s (%s)\n%s\n\n",
                    self::localTime((string) $row['created_at'], true),
                    t($row['level']->label()),
                    $row['source'],
                    $row['event_code'],
                    $row['message'],
                );
            }
            $text .= t('Alle Meldungen stehen im Ereignisprotokoll auf dem Dashboard.') . "\n\n"
                . t('Diese Nachricht wurde automatisch erstellt. Empfänger und Schweregrad: Einstellungen > E-Mail.')
                . "\n";
            $message = new Message($subject, $text);
            foreach ($settings->adminRecipients as $address) {
                $message->to($address);
            }
            $this->mailer->enqueue($message);
        }
        $this->store->set('mail_event_last_id', (string) end($rows)['id']);

        return count($report);
    }

    /**
     * Verpasste Anrufe je Nebenstelle (Spalte missed_call_email). Gibt die Anzahl gemeldeter Anrufe zurück.
     */
    public function mailMissedCalls(): int
    {
        $settings = $this->mailer->settings();
        $until = (string) $this->pdo->query(
            'SELECT NOW() - INTERVAL ' . self::SETTLE_SECONDS . ' SECOND',
        )->fetchColumn();
        $since = $this->store->get('mail_missed_until');
        $this->store->set('mail_missed_until', $until);
        if ($since === '' || $since >= $until || !$settings->sendsMissedCalls()) {
            return 0;
        }

        // Gespräche, deren letzte CDR-Zeile im Zeitfenster endet
        $stmt = $this->pdo->prepare(
            "SELECT IF(linkedid = '', uniqueid, linkedid) AS call_id FROM cdr"
            . ' WHERE calldate >= ? - INTERVAL 1 DAY'
            . " GROUP BY IF(linkedid = '', uniqueid, linkedid)"
            . ' HAVING MAX(calldate + INTERVAL duration SECOND) > ? AND MAX(calldate + INTERVAL duration SECOND) <= ?',
        );
        $stmt->execute([$since, $since, $until]);
        $finished = array_flip(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        if ($finished === []) {
            return 0;
        }

        $history = new CallHistory($this->pdo);
        $count = 0;
        $extensions = $this->pdo->query(
            'SELECT * FROM extensions WHERE enabled = 1 AND missed_call_email = 1'
            . " AND email IS NOT NULL AND email <> ''",
        )->fetchAll();
        foreach ($extensions as $ext) {
            if (!MailSettings::isAddress((string) $ext['email'])) {
                continue;
            }
            try {
                $endpoint = ConfigGenerator::endpointName($ext);
                $calls = $history->forExtension((string) $ext['number'], $endpoint, 'missed', 50);
            } catch (Throwable) {
                continue;
            }
            $calls = array_values(array_filter($calls, static fn (array $c): bool => isset($finished[$c['id']])));
            if ($calls === []) {
                continue;
            }
            $count += count($calls);
            $this->mailer->enqueue($this->missedCallMessage($ext, array_reverse($calls)));
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $ext
     * @param list<array{time: string, number: string, name: string}> $calls älteste zuerst
     */
    private function missedCallMessage(array $ext, array $calls): Message
    {
        $caller = static function (array $call): string {
            $number = $call['number'] !== '' ? $call['number'] : t('unbekannt');

            return $call['name'] !== '' ? $call['name'] . ' (' . $number . ')' : $number;
        };
        $subject = count($calls) === 1
            ? t('Verpasster Anruf von {caller}', ['caller' => $caller($calls[0])])
            : t('{count} verpasste Anrufe', ['count' => count($calls)]);
        $text = t('Hallo {name},', ['name' => (string) $ext['display_name']]) . "\n\n"
            . (count($calls) === 1
                ? t('auf Ihrer Nebenstelle {number} wurde ein Anruf nicht angenommen:', ['number' => $ext['number']])
                : t('auf Ihrer Nebenstelle {number} wurden {count} Anrufe nicht angenommen:', [
                    'number' => $ext['number'],
                    'count' => count($calls),
                ]))
            . "\n\n";
        foreach ($calls as $call) {
            $text .= '  ' . self::localTime($call['time']) . '  ' . $caller($call) . "\n";
        }
        $text .= "\n" . t('Die Anrufliste steht im Webclient unter „Anrufe“.') . "\n\n" . $this->appName . "\n";

        return (new Message($subject, $text))->to((string) $ext['email']);
    }

    /**
     * Zeitpunkt aus der Datenbank als TT.MM.JJJJ HH:MM in Serverzeit. Das
     * Ereignisprotokoll speichert UTC, cdr die Serverzeit.
     */
    private static function localTime(string $value, bool $utc = false): string
    {
        try {
            $time = new DateTimeImmutable($value, new \DateTimeZone($utc ? 'UTC' : date_default_timezone_get()));
        } catch (Throwable) {
            return $value;
        }

        return $time->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d.m.Y H:i');
    }
}
