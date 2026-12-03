<?php

declare(strict_types=1);

namespace Cenx\Mail;

use Closure;

/**
 * Schlanker SMTP-Client (RFC 5321) ohne Fremdbibliothek: STARTTLS oder
 * TLS ab Verbindungsbeginn (SMTPS), Anmeldung mit AUTH PLAIN oder LOGIN.
 *
 * Das Protokoll (ohne Anmeldedaten) wird mitgeschrieben, damit die Testmail
 * im Webinterface zeigen kann, woran es scheitert.
 */
final class SmtpTransport implements MailTransport
{
    private const TIMEOUT = 20;

    /** @var resource|null */
    private $stream = null;

    /** @var list<string> */
    private array $transcript = [];

    /**
     * @param (Closure(string, int, string, bool): resource)|null $connect für Tests: liefert einen Stream
     */
    public function __construct(
        private readonly MailSettings $settings,
        private readonly ?Closure $connect = null,
        private readonly string $heloName = '',
    ) {
    }

    /**
     * @return list<string>
     */
    public function transcript(): array
    {
        return $this->transcript;
    }

    public function send(string $from, array $recipients, string $message): void
    {
        if ($recipients === []) {
            throw new MailException(t('Die E-Mail hat keinen Empfänger.'), true);
        }
        $this->transcript = [];
        try {
            $this->open();
            $this->command('MAIL FROM:<' . self::clean($from) . '>', [250]);
            $accepted = 0;
            $rejected = [];
            foreach ($recipients as $rcpt) {
                [$code, $reply] = $this->exchange('RCPT TO:<' . self::clean($rcpt) . '>');
                if ($code === 250 || $code === 251) {
                    $accepted++;
                } elseif ($code >= 500) {
                    $rejected[] = $rcpt . ': ' . $reply;
                } else {
                    throw new MailException(self::fail($reply));
                }
            }
            if ($accepted === 0) {
                throw new MailException(self::fail(implode('; ', $rejected)), true);
            }
            $this->command('DATA', [354]);
            $this->write(self::dotStuff($message) . ".\r\n", false);
            [$code, $reply] = $this->read();
            if ($code !== 250) {
                throw new MailException(self::fail($reply), $code >= 500);
            }
            $this->exchange('QUIT');
        } finally {
            $this->close();
        }
    }

    private function open(): void
    {
        $s = $this->settings;
        $ssl = $s->encryption === 'ssl';
        if ($this->connect !== null) {
            $this->stream = ($this->connect)($s->host, $s->port, $s->encryption, $s->verifyTls);
        } else {
            $context = stream_context_create(['ssl' => self::sslOptions($s)]);
            $errno = 0;
            $errstr = '';
            $stream = @stream_socket_client(
                ($ssl ? 'ssl://' : 'tcp://') . $s->host . ':' . $s->port,
                $errno,
                $errstr,
                self::TIMEOUT,
                STREAM_CLIENT_CONNECT,
                $context,
            );
            if ($stream === false) {
                throw new MailException(t('Keine Verbindung zu {host}:{port}: {error}', [
                    'host' => $s->host,
                    'port' => $s->port,
                    'error' => $errstr !== '' ? $errstr : t('Zeitüberschreitung oder TLS-Fehler'),
                ]));
            }
            $this->stream = $stream;
        }
        stream_set_timeout($this->stream, self::TIMEOUT);

        [$code, $reply] = $this->read();
        if ($code !== 220) {
            throw new MailException(self::fail($reply));
        }
        $features = $this->ehlo();
        if ($s->encryption === 'starttls') {
            if (!isset($features['STARTTLS'])) {
                throw new MailException(
                    t('Der Server bietet kein STARTTLS an. Verschlüsselung „SSL/TLS“ oder „keine“ wählen.'),
                );
            }
            $this->command('STARTTLS', [220]);
            if ($this->connect === null) {
                foreach (self::sslOptions($s) as $key => $value) {
                    stream_context_set_option($this->stream, 'ssl', $key, $value);
                }
                $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                if (@stream_socket_enable_crypto($this->stream, true, $method) !== true) {
                    throw new MailException(
                        t('TLS-Aushandlung fehlgeschlagen. Ist das Zertifikat des Servers gültig?'),
                    );
                }
            }
            $features = $this->ehlo();
        }
        if ($s->username !== '') {
            $this->authenticate($features);
        }
    }

    /**
     * @return array{verify_peer: bool, verify_peer_name: bool, allow_self_signed: bool, peer_name: string}
     */
    private static function sslOptions(MailSettings $s): array
    {
        return [
            'verify_peer' => $s->verifyTls,
            'verify_peer_name' => $s->verifyTls,
            'allow_self_signed' => !$s->verifyTls,
            'peer_name' => $s->host,
        ];
    }

    /**
     * @return array<string, string> Erweiterung => Parameter
     */
    private function ehlo(): array
    {
        $name = $this->heloName !== '' ? $this->heloName : (gethostname() ?: 'localhost');
        if (!preg_match('/^[A-Za-z0-9.-]{1,253}$/', $name)) {
            $name = 'localhost';
        }
        [$code, $reply] = $this->exchange('EHLO ' . $name);
        if ($code !== 250) {
            [$code, $reply] = $this->exchange('HELO ' . $name);
            if ($code !== 250) {
                throw new MailException(self::fail($reply));
            }

            return [];
        }
        $features = [];
        foreach (array_slice(explode("\n", $reply), 1) as $line) {
            $parts = explode(' ', trim($line), 2);
            $features[strtoupper($parts[0])] = strtoupper($parts[1] ?? '');
        }

        return $features;
    }

    /**
     * @param array<string, string> $features
     */
    private function authenticate(array $features): void
    {
        $s = $this->settings;
        $methods = explode(' ', $features['AUTH'] ?? '');
        if (!isset($features['AUTH'])) {
            throw new MailException(
                t('Der Server bietet keine Anmeldung an. Benutzername leer lassen oder Verschlüsselung prüfen.'),
            );
        }
        if (in_array('PLAIN', $methods, true)) {
            $this->transcript[] = 'C: AUTH PLAIN ****';
            [$code, $reply] = $this->exchange(
                'AUTH PLAIN ' . base64_encode("\0" . $s->username . "\0" . $s->password),
                false,
            );
        } elseif (in_array('LOGIN', $methods, true)) {
            $this->command('AUTH LOGIN', [334]);
            $this->transcript[] = 'C: ****';
            $this->write(base64_encode($s->username) . "\r\n", false);
            [$code, $reply] = $this->read();
            if ($code === 334) {
                $this->transcript[] = 'C: ****';
                $this->write(base64_encode($s->password) . "\r\n", false);
                [$code, $reply] = $this->read();
            }
        } else {
            throw new MailException(t('Der Server bietet weder AUTH PLAIN noch AUTH LOGIN an.'));
        }
        if ($code !== 235) {
            throw new MailException(t('Anmeldung am SMTP-Server abgelehnt: {reply}', ['reply' => $reply]));
        }
    }

    /**
     * @param list<int> $expected
     */
    private function command(string $line, array $expected): string
    {
        [$code, $reply] = $this->exchange($line);
        if (!in_array($code, $expected, true)) {
            throw new MailException(self::fail($reply), $code >= 500 && str_starts_with($line, 'MAIL'));
        }

        return $reply;
    }

    /**
     * @return array{int, string}
     */
    private function exchange(string $line, bool $log = true): array
    {
        $this->write($line . "\r\n", $log);

        return $this->read();
    }

    private function write(string $data, bool $log = true): void
    {
        if ($log) {
            $this->transcript[] = 'C: ' . rtrim($data);
        }
        $length = strlen($data);
        for ($done = 0; $done < $length;) {
            $n = @fwrite($this->stream, substr($data, $done, 65536));
            if ($n === false || $n === 0) {
                throw new MailException(t('Verbindung zum SMTP-Server unterbrochen.'));
            }
            $done += $n;
        }
    }

    /**
     * Eine (ggf. mehrzeilige) Antwort: Code und Text ohne Codes, Zeilen mit \n.
     *
     * @return array{int, string}
     */
    private function read(): array
    {
        $lines = [];
        $code = 0;
        while (true) {
            $line = fgets($this->stream, 4096);
            if ($line === false) {
                $meta = stream_get_meta_data($this->stream);
                throw new MailException($meta['timed_out']
                    ? t('Zeitüberschreitung: Der SMTP-Server antwortet nicht.')
                    : t('Verbindung zum SMTP-Server unterbrochen.'));
            }
            $line = rtrim($line, "\r\n");
            $this->transcript[] = 'S: ' . $line;
            $code = (int) substr($line, 0, 3);
            $lines[] = substr($line, 4);
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        return [$code, $code . ' ' . implode("\n", $lines)];
    }

    private function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }

    private static function fail(string $reply): string
    {
        return t('Der SMTP-Server meldet: {reply}', ['reply' => str_replace("\n", ' ', $reply)]);
    }

    private static function clean(string $address): string
    {
        return (string) preg_replace('/[\x00-\x20<>]/', '', $address);
    }

    /**
     * CRLF-Zeilenenden und Punkte am Zeilenanfang verdoppeln (RFC 5321 4.5.2).
     */
    public static function dotStuff(string $message): string
    {
        $message = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $message);
        if (!str_ends_with($message, "\r\n")) {
            $message .= "\r\n";
        }
        $message = (string) preg_replace('/^\./m', '..', $message);

        return $message;
    }
}
