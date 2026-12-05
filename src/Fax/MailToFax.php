<?php

declare(strict_types=1);

namespace Cenx\Fax;

use Cenx\Mail\MailSettings;
use PDO;

/**
 * Mail-to-Fax: Der Mailserver übergibt eine E-Mail an „bin/cenx fax:mail“
 * (z. B. Postfix-Transport für <faxnummer>@fax.example.at). Die PDF-Anhänge
 * gehen als ein Fax an die Nummer vor dem @.
 *
 * Absender muss ein Benutzerkonto sein, dessen Nebenstelle Mitglied einer Faxbox
 * mit Senderecht ist (die erste nach Name, oder die im Betreff genannte, z. B.
 * „[Buchhaltung]“). Absenderadressen lassen sich fälschen: Deshalb ist ein
 * Kennwort im Betreff möglich (Fax > Einstellungen), und der Mailserver sollte
 * die Faxdomain nur aus dem eigenen Netz annehmen.
 */
final class MailToFax
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly FaxService $fax,
    ) {
    }

    /**
     * @param string $recipient Empfängeradresse laut Mailserver; leer = aus To:
     * @return int ID des Sendeauftrags
     * @throws FaxException|\InvalidArgumentException
     */
    public function handle(string $raw, string $recipient = '', ?string $tempDir = null): int
    {
        $config = $this->fax->config();
        if (!$config->mailToFax) {
            throw new FaxException(t('Mail-to-Fax ist ausgeschaltet (Fax > Einstellungen).'));
        }
        $mail = MimeMessage::parse($raw);
        $from = self::firstAddress($mail->header('from'));
        $recipient = $recipient !== '' ? $recipient : self::firstAddress($mail->header('to'));
        $number = strstr($recipient, '@', true);
        if ($number === false || $number === '') {
            throw new FaxException(t('Die Empfängeradresse enthält keine Faxnummer.'));
        }
        $subject = $mail->header('subject');
        if ($config->mailToFaxSecret !== '' && !str_contains($subject, $config->mailToFaxSecret)) {
            throw new FaxException(t('Das Kennwort für Mail-to-Fax fehlt im Betreff.'));
        }

        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND is_active = 1');
        $stmt->execute([$from]);
        $userId = $stmt->fetchColumn();
        if ($userId === false) {
            throw new FaxException(t('Der Absender {from} ist kein Benutzerkonto der Anlage.', ['from' => $from]));
        }
        $boxes = array_values(array_filter(
            $this->fax->jobs()->boxesFor((int) $userId),
            static fn (array $box): bool => (int) $box['may_send'] === 1,
        ));
        if ($boxes === []) {
            throw new FaxException(t('Der Absender {from} darf aus keiner Faxbox senden.', ['from' => $from]));
        }
        $box = $boxes[0];
        foreach ($boxes as $candidate) {
            if (str_contains(mb_strtolower($subject), '[' . mb_strtolower((string) $candidate['name']) . ']')) {
                $box = $candidate;
            }
        }

        $pdfs = $mail->attachments('application/pdf', '.pdf');
        if ($pdfs === []) {
            throw new FaxException(t('Die E-Mail hat keinen PDF-Anhang.'));
        }
        $dir = $tempDir ?? sys_get_temp_dir();
        $paths = [];
        try {
            foreach ($pdfs as $i => $pdf) {
                $path = $dir . '/cenx-mail2fax-' . bin2hex(random_bytes(6)) . '-' . $i . '.pdf';
                file_put_contents($path, $pdf['data']);
                $paths[] = $path;
            }

            return $this->fax->queue(
                (int) $box['id'],
                (int) $userId,
                $number,
                $paths,
                'mail',
                implode(', ', array_map(static fn (array $p): string => $p['name'], $pdfs)),
            );
        } finally {
            foreach ($paths as $path) {
                @unlink($path);
            }
        }
    }

    public static function firstAddress(string $header): string
    {
        if (preg_match('/<([^<>@\s]+@[^<>\s]+)>/', $header, $m) === 1) {
            return strtolower($m[1]);
        }
        foreach (preg_split('/[\s,;]+/', $header) ?: [] as $part) {
            $part = trim($part, '"\'');
            if (MailSettings::isAddress($part)) {
                return strtolower($part);
            }
        }

        return '';
    }
}
