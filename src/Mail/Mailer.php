<?php

declare(strict_types=1);

namespace Cenx\Mail;

use Cenx\Event\EventLog;
use Cenx\Event\Severity;
use Closure;

/**
 * Versand für CENX: Nachrichten in die Warteschlange legen, sofort senden
 * (Testmail) und die Warteschlange abarbeiten.
 */
final class Mailer
{
    /** Quelle im Ereignisprotokoll; solche Ereignisse lösen selbst keine E-Mail aus. */
    public const EVENT_SOURCE = 'E-Mail';

    /** @var Closure(MailSettings): MailTransport */
    private readonly Closure $transports;

    /**
     * @param (Closure(MailSettings): MailTransport)|null $transports für Tests
     */
    public function __construct(
        private readonly MailSettings $settings,
        private readonly MailQueue $queue,
        ?Closure $transports = null,
    ) {
        $this->transports = $transports ?? static fn (MailSettings $s): MailTransport => new SmtpTransport($s);
    }

    public function settings(): MailSettings
    {
        return $this->settings;
    }

    public function queue(): MailQueue
    {
        return $this->queue;
    }

    /**
     * Legt die Nachricht zum Versand ab (verschickt beim nächsten mail:run).
     * Ohne eingerichteten Versand passiert nichts.
     */
    public function enqueue(Message $message): bool
    {
        if (!$this->settings->isUsable()) {
            return false;
        }
        $this->queue->enqueue($message->render($this->settings->fromAddress, $this->settings->fromName));

        return true;
    }

    /**
     * Verschickt sofort, ohne Warteschlange. Gibt das SMTP-Protokoll zurück.
     *
     * @return list<string>
     * @throws MailException
     */
    public function sendNow(Message $message): array
    {
        $s = $this->settings;
        if ($s->host === '' || $s->fromAddress === '') {
            throw new MailException(t('Zuerst SMTP-Server und Absenderadresse eintragen.'));
        }
        $transport = ($this->transports)($s);
        try {
            $transport->send($s->fromAddress, $message->recipients(), $message->render($s->fromAddress, $s->fromName));
        } catch (MailException $e) {
            $transcript = $transport instanceof SmtpTransport ? $transport->transcript() : [];
            throw new MailException($e->getMessage() . ($transcript === [] ? '' : "\n\n" . implode("\n", $transcript)));
        }

        return $transport instanceof SmtpTransport ? $transport->transcript() : [];
    }

    /**
     * Arbeitet die Warteschlange ab. Endgültig gescheiterte Nachrichten
     * landen im Ereignisprotokoll.
     *
     * @return array{sent: int, deferred: int, failed: int}
     */
    public function flush(EventLog $events): array
    {
        if (!$this->settings->isUsable()) {
            // Abgeschaltet: nichts verschicken, alte Nachrichten nicht ewig aufheben
            $this->queue->discardOlderThan(1);

            return ['sent' => 0, 'deferred' => 0, 'failed' => 0];
        }

        return $this->queue->flush(
            ($this->transports)($this->settings),
            $this->settings->fromAddress,
            $this->settings->fromName,
            static function (string $to, string $error) use ($events): void {
                $events->record(
                    Severity::Error,
                    self::EVENT_SOURCE,
                    'CENX-6002',
                    'E-Mail an ' . ($to !== '' ? $to : '(unbekannt)') . ' nicht zustellbar: ' . $error,
                );
            },
        );
    }
}
