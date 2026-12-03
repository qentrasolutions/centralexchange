<?php

declare(strict_types=1);

namespace Cenx\Mail;

use InvalidArgumentException;

/**
 * Eine E-Mail mit Textteil und optionalen Anhängen, als MIME (RFC 5322/2045).
 *
 * Kopfzeilen mit Umlauten werden nach RFC 2047 kodiert, der Text als
 * quoted-printable, Anhänge als Base64. Adressen und Kopfzeilen werden vor
 * der Ausgabe geprüft, damit kein Wert zusätzliche Kopfzeilen einschleust.
 */
final class Message
{
    /** @var list<string> */
    private array $to = [];

    /** @var list<array{name: string, type: string, data: string}> */
    private array $attachments = [];

    public function __construct(
        public readonly string $subject,
        public readonly string $text,
    ) {
    }

    public function to(string $address): self
    {
        if (!MailSettings::isAddress($address)) {
            throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {value}', ['value' => $address]));
        }
        $this->to[] = $address;

        return $this;
    }

    public function attach(string $name, string $data, string $type = 'application/octet-stream'): self
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]/', '_', $name);
        if (!preg_match('#^[a-z]+/[a-z0-9.+-]+$#', $type)) {
            $type = 'application/octet-stream';
        }
        $this->attachments[] = ['name' => $name, 'type' => $type, 'data' => $data];

        return $this;
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->to;
    }

    /**
     * Fertige Nachricht mit CRLF-Zeilenenden.
     */
    public function render(string $fromAddress, string $fromName, ?int $time = null): string
    {
        if ($this->to === []) {
            throw new InvalidArgumentException(t('Die E-Mail hat keinen Empfänger.'));
        }
        if (!MailSettings::isAddress($fromAddress)) {
            throw new InvalidArgumentException(t('Ungültige Absenderadresse: {value}', ['value' => $fromAddress]));
        }
        $domain = substr((string) strrchr($fromAddress, '@'), 1);
        $headers = [
            'Date' => date(DATE_RFC2822, $time ?? time()),
            'From' => self::address($fromAddress, $fromName),
            'To' => implode(', ', $this->to),
            'Subject' => self::encodeHeader($this->subject),
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version' => '1.0',
            'Auto-Submitted' => 'auto-generated',
            'X-Mailer' => 'CENX',
        ];
        $text = self::quotedPrintable($this->text);

        if ($this->attachments === []) {
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
            $headers['Content-Transfer-Encoding'] = 'quoted-printable';
            $body = $text;
        } else {
            $boundary = '=_cenx_' . bin2hex(random_bytes(12));
            $headers['Content-Type'] = 'multipart/mixed; boundary="' . $boundary . '"';
            $body = "This is a multi-part message in MIME format.\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
                . $text . "\r\n";
            foreach ($this->attachments as $file) {
                $name = self::encodeHeader($file['name']);
                $body .= "--{$boundary}\r\n"
                    . "Content-Type: {$file['type']}; name=\"{$name}\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . "Content-Disposition: attachment; filename=\"{$name}\"\r\n\r\n"
                    . rtrim(chunk_split(base64_encode($file['data']), 76, "\r\n")) . "\r\n";
            }
            $body .= "--{$boundary}--\r\n";
        }

        $head = '';
        foreach ($headers as $name => $value) {
            $head .= $name . ': ' . $value . "\r\n";
        }

        return $head . "\r\n" . $body;
    }

    public static function address(string $address, string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\]/', '', $name));
        if ($name === '') {
            return $address;
        }
        $encoded = preg_match('/^[\x20-\x7E]*$/', $name) === 1 ? '"' . $name . '"' : self::encodeHeader($name);

        return $encoded . ' <' . $address . '>';
    }

    /**
     * RFC 2047 (UTF-8, Base64), nur wenn nötig. Zeilenumbrüche werden zu Leerzeichen.
     */
    public static function encodeHeader(string $value): string
    {
        $value = (string) preg_replace('/[\r\n\t]+/', ' ', $value);
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1 && strlen($value) <= 900) {
            return $value;
        }
        $words = [];
        // Höchstens 45 Byte je Wort, ohne ein UTF-8-Zeichen zu zerteilen
        foreach (mb_str_split($value, 1, 'UTF-8') as $char) {
            $last = array_key_last($words);
            if ($last === null || strlen($words[$last] . $char) > 45) {
                $words[] = $char;
            } else {
                $words[$last] .= $char;
            }
        }

        return implode("\r\n ", array_map(
            static fn (string $w): string => '=?UTF-8?B?' . base64_encode($w) . '?=',
            $words,
        ));
    }

    private static function quotedPrintable(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return quoted_printable_encode(str_replace("\n", "\r\n", $text));
    }
}
