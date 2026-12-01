<?php

declare(strict_types=1);

namespace Cenx\Meet;

use Cenx\Certificate\Domain;
use Cenx\Security\SecretBox;
use Cenx\Settings\SettingsRepository;
use InvalidArgumentException;
use Throwable;

/**
 * Einstellungen für Videokonferenzen mit Jitsi Meet.
 *
 * Startwerte (Domain, Token-Zugang, Port) schreibt install.sh nach
 * config/config.php, weil die Datenbank zu dem Zeitpunkt noch leer ist.
 * Was ein Administrator unter Einstellungen > Videokonferenzen einträgt,
 * hat Vorrang. Wie NetworkSettings wird jeder Wert beim Lesen neu geprüft,
 * denn auch der privilegierte Helfer bin/cenx-system liest ihn.
 */
final class JitsiSettings
{
    public const MIN_PARTICIPANTS = 2;
    public const MAX_PARTICIPANTS = 100;
    public const DEFAULT_PARTICIPANTS = 12;
    public const DEFAULT_JVB_PORT = 20500;
    public const DEFAULT_APP_ID = 'cenx';
    /** Kürzeste Länge des gemeinsamen Geheimnisses für HS256 */
    public const MIN_SECRET = 32;
    /** Ports, die CENX selbst belegt. */
    private const RESERVED_PORTS = [22, 80, 443, 5038, 5060, 5061, 5222, 5280, 5347, 8088, 8089];

    public function __construct(
        public readonly bool $enabled = false,
        public readonly string $domain = '',
        public readonly string $appId = self::DEFAULT_APP_ID,
        public readonly string $appSecret = '',
        public readonly int $maxParticipants = self::DEFAULT_PARTICIPANTS,
        public readonly bool $guests = true,
        public readonly bool $branding = true,
        public readonly int $jvbPort = self::DEFAULT_JVB_PORT,
    ) {
        if ($domain !== '') {
            Domain::normalize($domain);
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $appId)) {
            throw new InvalidArgumentException(
                t('Die App-ID darf nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich enthalten.'),
            );
        }
        // Nur sichtbare ASCII-Zeichen ohne Anführungszeichen und Backslash (landet in Lua-Strings)
        $printable = preg_match('/^[\x21\x23-\x5b\x5d-\x7e]+$/', $appSecret) === 1;
        if ($appSecret !== '' && (strlen($appSecret) < self::MIN_SECRET || !$printable)) {
            throw new InvalidArgumentException(
                t('Das Token-Geheimnis muss mindestens 32 Zeichen lang sein, ohne Leerzeichen und Anführungszeichen.'),
            );
        }
        if ($maxParticipants < self::MIN_PARTICIPANTS || $maxParticipants > self::MAX_PARTICIPANTS) {
            throw new InvalidArgumentException(t('Teilnehmer je Meeting: {min} bis {max}.', [
                'min' => self::MIN_PARTICIPANTS,
                'max' => self::MAX_PARTICIPANTS,
            ]));
        }
        if ($jvbPort < 1024 || $jvbPort > 65535 || in_array($jvbPort, self::RESERVED_PORTS, true)) {
            throw new InvalidArgumentException(
                t('Der Medien-Port der Videobridge muss zwischen 1024 und 65535 liegen und frei sein.'),
            );
        }
        if ($enabled && ($domain === '' || $appSecret === '')) {
            throw new InvalidArgumentException(
                t('Zum Einschalten braucht es die Adresse des Jitsi-Servers und das Token-Geheimnis.'),
            );
        }
    }

    /**
     * Bereit, Meetings anzubieten?
     */
    public function isUsable(): bool
    {
        return $this->enabled && $this->domain !== '' && $this->appSecret !== '';
    }

    public function baseUrl(): string
    {
        return 'https://' . $this->domain;
    }

    /**
     * Gespeicherte Einstellungen, ergänzt um die Startwerte aus config.php.
     * Ungültige Werte führen zu „aus“, damit eine kaputte Einstellung nie
     * die Anlage lahmlegt.
     *
     * @param array<string, mixed> $config
     */
    public static function load(array $config, SettingsRepository $settings, ?SecretBox $box): self
    {
        try {
            $stored = $settings->all();
        } catch (Throwable) {
            $stored = []; // vor der Einrichtung gibt es die Tabelle noch nicht
        }
        try {
            return self::fromSettings($stored, $config, $box);
        } catch (InvalidArgumentException) {
            return new self();
        }
    }

    /**
     * @param array<string, string> $s
     * @param array<string, mixed> $config
     */
    public static function fromSettings(array $s, array $config = [], ?SecretBox $box = null): self
    {
        $defaults = is_array($config['jitsi'] ?? null) ? $config['jitsi'] : [];
        $secret = '';
        $stored = (string) ($s['jitsi_app_secret'] ?? '');
        if ($stored !== '' && $box !== null) {
            $raw = base64_decode($stored, true);
            if ($raw !== false) {
                try {
                    $secret = $box->decrypt($raw);
                } catch (Throwable) {
                    $secret = '';
                }
            }
        }
        if ($secret === '') {
            $secret = (string) ($defaults['app_secret'] ?? '');
        }
        $pick = static function (string $key, string $configKey, string $fallback) use ($s, $defaults): string {
            foreach ([$s[$key] ?? '', $defaults[$configKey] ?? ''] as $value) {
                if (trim((string) $value) !== '') {
                    return trim((string) $value);
                }
            }

            return $fallback;
        };

        return new self(
            enabled: match ($s['jitsi_enabled'] ?? '') {
                '1' => true,
                '0' => false,
                default => !empty($defaults['enabled']),
            },
            domain: strtolower($pick('jitsi_domain', 'domain', '')),
            appId: $pick('jitsi_app_id', 'app_id', self::DEFAULT_APP_ID),
            appSecret: $secret,
            maxParticipants: (int) ($s['jitsi_max_participants'] ?? self::DEFAULT_PARTICIPANTS),
            guests: ($s['jitsi_guests'] ?? '1') === '1',
            branding: ($s['jitsi_branding'] ?? '1') === '1',
            jvbPort: (int) $pick('jitsi_jvb_port', 'jvb_port', (string) self::DEFAULT_JVB_PORT),
        );
    }

    /**
     * Formularwerte prüfen. Ein leeres Geheimnis behält das bisherige.
     *
     * @param array<string, string> $in
     * @throws InvalidArgumentException
     */
    public static function fromInput(array $in, self $current): self
    {
        $int = static function (string $key, string $label) use ($in): int {
            $value = trim($in[$key] ?? '');
            if (!preg_match('/^[0-9]{1,6}$/', $value)) {
                throw new InvalidArgumentException(t('{label}: bitte eine Zahl eingeben.', ['label' => $label]));
            }

            return (int) $value;
        };
        $domain = strtolower(trim($in['domain'] ?? ''));
        $domain = (string) preg_replace('#^https?://#', '', rtrim($domain, '/'));
        if ($domain !== '') {
            $domain = Domain::normalize($domain);
        }
        $secret = trim($in['app_secret'] ?? '');

        return new self(
            enabled: ($in['enabled'] ?? '') === '1',
            domain: $domain,
            appId: trim($in['app_id'] ?? '') !== '' ? trim($in['app_id']) : self::DEFAULT_APP_ID,
            appSecret: $secret !== '' ? $secret : $current->appSecret,
            maxParticipants: $int('max_participants', t('Teilnehmer je Meeting')),
            guests: ($in['guests'] ?? '') === '1',
            branding: ($in['branding'] ?? '') === '1',
            jvbPort: $int('jvb_port', t('Medien-Port')),
        );
    }

    /**
     * Werte für die Tabelle settings. Das Geheimnis wird verschlüsselt.
     *
     * @return array<string, string>
     */
    public function toSettings(SecretBox $box): array
    {
        return [
            'jitsi_enabled' => $this->enabled ? '1' : '0',
            'jitsi_domain' => $this->domain,
            'jitsi_app_id' => $this->appId,
            'jitsi_app_secret' => $this->appSecret === '' ? '' : base64_encode($box->encrypt($this->appSecret)),
            'jitsi_max_participants' => (string) $this->maxParticipants,
            'jitsi_guests' => $this->guests ? '1' : '0',
            'jitsi_branding' => $this->branding ? '1' : '0',
            'jitsi_jvb_port' => (string) $this->jvbPort,
        ];
    }
}
