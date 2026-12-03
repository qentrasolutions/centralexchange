<?php

declare(strict_types=1);

namespace Cenx\Mail;

use Cenx\Event\Severity;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use InvalidArgumentException;
use Throwable;

/**
 * Einstellungen > E-Mail: SMTP-Server, Absender und was per E-Mail verschickt wird.
 *
 * Das SMTP-Passwort liegt mit dem Anwendungsschlüssel verschlüsselt in der
 * Datenbank. Jeder Wert wird beim Lesen erneut geprüft, weil Absender und
 * Absendername auch in die Asterisk-Konfiguration (voicemail.conf) gelangen.
 */
final class MailSettings
{
    public const ENCRYPTIONS = ['starttls', 'ssl', 'none'];
    /** Ab welchem Schweregrad Ereignisse an die Administratoren gehen ('' = keine). */
    public const EVENT_LEVELS = ['', 'warning', 'error'];
    public const MAX_RECIPIENTS = 20;

    /**
     * @param list<string> $adminRecipients
     */
    public function __construct(
        public readonly bool $enabled = false,
        public readonly string $host = '',
        public readonly int $port = 587,
        public readonly string $encryption = 'starttls',
        public readonly bool $verifyTls = true,
        public readonly string $username = '',
        public readonly string $password = '',
        public readonly string $fromAddress = '',
        public readonly string $fromName = 'CENX',
        public readonly bool $voicemail = true,
        public readonly bool $missedCalls = true,
        public readonly array $adminRecipients = [],
        public readonly string $eventLevel = 'warning',
    ) {
        if ($host !== '' && !self::isHost($host)) {
            throw new InvalidArgumentException(t('Ungültiger SMTP-Server: {value}', ['value' => $host]));
        }
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException(t('Der Port muss zwischen 1 und 65535 liegen.'));
        }
        if (!in_array($encryption, self::ENCRYPTIONS, true)) {
            throw new InvalidArgumentException(t('Ungültige Auswahl.'));
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $username . $password) === 1 || strlen($username) > 255) {
            throw new InvalidArgumentException(t('Benutzername oder Passwort enthalten ungültige Zeichen.'));
        }
        if ($fromAddress !== '' && !self::isAddress($fromAddress)) {
            throw new InvalidArgumentException(t('Ungültige Absenderadresse: {value}', ['value' => $fromAddress]));
        }
        if (mb_strlen($fromName) > 80 || preg_match('/[\x00-\x1F\x7F;"<>\[\]\\\\]/u', $fromName) === 1) {
            throw new InvalidArgumentException(
                t('Der Absendername darf höchstens 80 Zeichen haben, ohne ; " < > [ ] und Backslash.'),
            );
        }
        if (count($adminRecipients) > self::MAX_RECIPIENTS) {
            throw new InvalidArgumentException(
                t('Höchstens {max} Empfänger für Systembenachrichtigungen.', ['max' => self::MAX_RECIPIENTS]),
            );
        }
        foreach ($adminRecipients as $address) {
            if (!self::isAddress($address)) {
                throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {value}', ['value' => $address]));
            }
        }
        if (!in_array($eventLevel, self::EVENT_LEVELS, true)) {
            throw new InvalidArgumentException(t('Ungültige Auswahl.'));
        }
        if ($enabled && ($host === '' || $fromAddress === '')) {
            throw new InvalidArgumentException(
                t('Zum Einschalten braucht es den SMTP-Server und die Absenderadresse.'),
            );
        }
    }

    /** Ist der Versand eingeschaltet und vollständig eingerichtet? */
    public function isUsable(): bool
    {
        return $this->enabled && $this->host !== '' && $this->fromAddress !== '';
    }

    /** Sollen Sprachnachrichten per E-Mail an die Nebenstellen gehen? */
    public function sendsVoicemail(): bool
    {
        return $this->isUsable() && $this->voicemail;
    }

    public function sendsMissedCalls(): bool
    {
        return $this->isUsable() && $this->missedCalls;
    }

    /** Wird ein Ereignis dieses Schweregrads an die Administratoren gemeldet? */
    public function reportsEvent(Severity $severity): bool
    {
        if (!$this->isUsable() || $this->adminRecipients === [] || $this->eventLevel === '') {
            return false;
        }

        return match ($this->eventLevel) {
            'warning' => $severity !== Severity::Info,
            default => $severity === Severity::Error,
        };
    }

    public static function isAddress(string $address): bool
    {
        return strlen($address) <= 254
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/[\s,;<>"|\\\\]/', $address) !== 1;
    }

    private static function isHost(string $host): bool
    {
        $label = '[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?';

        return preg_match('/^(?=.{1,253}$)(' . $label . '\.)*' . $label . '$/', $host) === 1
            || filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Gespeicherte Einstellungen; ungültige Werte führen zu „aus“, damit eine
     * kaputte Einstellung nie die Anlage lahmlegt.
     */
    public static function load(SettingsRepository $settings, ?SecretBox $box): self
    {
        try {
            return self::fromSettings($settings->all(), $box);
        } catch (Throwable) {
            return new self();
        }
    }

    /**
     * @param array<string, string> $s
     */
    public static function fromSettings(array $s, ?SecretBox $box = null): self
    {
        $password = '';
        $stored = (string) ($s['mail_password'] ?? '');
        if ($stored !== '' && $box !== null) {
            $raw = base64_decode($stored, true);
            $password = $raw === false ? '' : $box->decrypt($raw);
        }

        return new self(
            enabled: ($s['mail_enabled'] ?? '0') === '1',
            host: trim((string) ($s['mail_host'] ?? '')),
            port: (int) ($s['mail_port'] ?? '587'),
            encryption: (string) ($s['mail_encryption'] ?? 'starttls'),
            verifyTls: ($s['mail_verify_tls'] ?? '1') === '1',
            username: (string) ($s['mail_username'] ?? ''),
            password: $password,
            fromAddress: trim((string) ($s['mail_from'] ?? '')),
            fromName: (string) ($s['mail_from_name'] ?? 'CENX'),
            voicemail: ($s['mail_voicemail'] ?? '1') === '1',
            missedCalls: ($s['mail_missed_calls'] ?? '1') === '1',
            adminRecipients: self::parseRecipients((string) ($s['mail_admin_recipients'] ?? '')),
            eventLevel: (string) ($s['mail_event_level'] ?? 'warning'),
        );
    }

    /**
     * Formularwerte; ein leeres Passwortfeld lässt das gespeicherte Passwort stehen.
     *
     * @param array<string, string> $in
     */
    public static function fromInput(array $in, self $current): self
    {
        $password = (string) ($in['password'] ?? '');
        if (($in['clear_password'] ?? '') === '1') {
            $password = '';
        } elseif ($password === '') {
            $password = $current->password;
        }
        $port = trim((string) ($in['port'] ?? ''));
        if (!preg_match('/^[0-9]{1,5}$/', $port)) {
            throw new InvalidArgumentException(t('Der Port muss zwischen 1 und 65535 liegen.'));
        }

        return new self(
            enabled: ($in['enabled'] ?? '') === '1',
            host: trim((string) ($in['host'] ?? '')),
            port: (int) $port,
            encryption: (string) ($in['encryption'] ?? 'starttls'),
            verifyTls: ($in['verify_tls'] ?? '') === '1',
            username: trim((string) ($in['username'] ?? '')),
            password: $password,
            fromAddress: trim((string) ($in['from_address'] ?? '')),
            fromName: trim((string) ($in['from_name'] ?? '')),
            voicemail: ($in['voicemail'] ?? '') === '1',
            missedCalls: ($in['missed_calls'] ?? '') === '1',
            adminRecipients: self::parseRecipients((string) ($in['admin_recipients'] ?? '')),
            eventLevel: (string) ($in['event_level'] ?? ''),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toSettings(?SecretBox $box): array
    {
        if ($this->password !== '' && $box === null) {
            throw new InvalidArgumentException(t('Der Anwendungsschlüssel (app_key) fehlt in config.php.'));
        }

        return [
            'mail_enabled' => $this->enabled ? '1' : '0',
            'mail_host' => $this->host,
            'mail_port' => (string) $this->port,
            'mail_encryption' => $this->encryption,
            'mail_verify_tls' => $this->verifyTls ? '1' : '0',
            'mail_username' => $this->username,
            'mail_password' => $this->password === '' || $box === null
                ? ''
                : base64_encode($box->encrypt($this->password)),
            'mail_from' => $this->fromAddress,
            'mail_from_name' => $this->fromName,
            'mail_voicemail' => $this->voicemail ? '1' : '0',
            'mail_missed_calls' => $this->missedCalls ? '1' : '0',
            'mail_admin_recipients' => implode("\n", $this->adminRecipients),
            'mail_event_level' => $this->eventLevel,
        ];
    }

    /**
     * Adressen getrennt durch Zeilenumbruch, Komma, Semikolon oder Leerzeichen.
     *
     * @return list<string>
     */
    public static function parseRecipients(string $value): array
    {
        $parts = preg_split('/[\s,;]+/', trim($value)) ?: [];

        return array_values(array_unique(array_filter($parts, static fn (string $p): bool => $p !== '')));
    }
}
