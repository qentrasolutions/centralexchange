<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use InvalidArgumentException;

/**
 * Audio-Codecs je Gerätetyp (Einstellungen > Codecs).
 *
 * Eine Standardliste gilt für alle Gerätetypen, die keine eigene Auswahl haben.
 * Tischtelefone, Smartphone-Apps und der Webclient können eine eigene Liste
 * bekommen, Tischtelefone und Smartphones zusätzlich je Nebenstelle (Spalten
 * extensions.codecs und extensions.mobile_codecs). Die Reihenfolge ist die
 * Priorität: Sie steht so in pjsip.conf (allow) und in der Provisionierung.
 *
 * Trunks behalten ihre eigene Liste je Trunk (Anbieter-Vorgabe).
 *
 * Der Webclient (WebRTC) kann nur, was Browser können: Opus, G.722 und G.711.
 * Andere Codecs fallen dort weg, und G.711 bleibt immer als Rückfall.
 */
final class Codecs
{
    public const DESK = 'desk';
    public const MOBILE = 'mobile';
    public const WEBRTC = 'webrtc';

    /** Gerätetypen mit eigener Liste (Schlüssel der Einstellung codecs_<typ>) */
    public const TYPES = [self::DESK, self::MOBILE, self::WEBRTC];

    /** Vorgabe ab Werk; leer = Standardliste übernehmen */
    public const DEFAULTS = [
        'default' => 'g722,alaw,ulaw',
        self::DESK => '',
        self::MOBILE => 'opus,g722,alaw,ulaw',
        self::WEBRTC => 'opus,g722,alaw,ulaw',
    ];

    /**
     * Andere Module, die denselben Codec umkodieren. Ubuntu und Debian liefern
     * Opus als codec_opus_open_source statt des Digium-Moduls codec_opus.
     */
    public const MODULE_ALTERNATIVES = [
        'codec_opus' => ['codec_opus_open_source'],
    ];

    /** Codecs, die WebRTC-Browser sicher beherrschen */
    public const WEBRTC_CODECS = ['opus', 'g722', 'alaw', 'ulaw'];

    /**
     * Bekannte Codecs in sinnvoller Reihenfolge.
     *
     * module      Asterisk-Modul zum Umkodieren (ohne Modul nur Durchleitung)
     * kbit        Bitrate ohne IP-Overhead
     * yealink     Name in account.1.codec.<name>.*
     * snom        Name in codec_priority_list
     * grandstream Payload-Typ in P57 ff.
     * linphone    MIME-Typ, Taktrate, Kanäle (Abschnitte audio_codec_N)
     *
     * @var array<string, array{label: string, module: string, kbit: string, yealink: ?string,
     *      snom: ?string, grandstream: ?string, linphone: array{0: string, 1: int, 2: int}}>
     */
    public const CATALOG = [
        'opus' => [
            'label' => 'Opus',
            'module' => 'codec_opus',
            'kbit' => '6–510',
            'yealink' => 'opus',
            'snom' => null,
            'grandstream' => '123',
            'linphone' => ['opus', 48000, 2],
        ],
        'g722' => [
            'label' => 'G.722',
            'module' => 'codec_g722',
            'kbit' => '64',
            'yealink' => 'g722',
            'snom' => 'g722',
            'grandstream' => '9',
            'linphone' => ['G722', 8000, 1],
        ],
        'alaw' => [
            'label' => 'G.711 A-law',
            'module' => 'codec_alaw',
            'kbit' => '64',
            'yealink' => 'pcma',
            'snom' => 'pcma',
            'grandstream' => '8',
            'linphone' => ['PCMA', 8000, 1],
        ],
        'ulaw' => [
            'label' => 'G.711 µ-law',
            'module' => 'codec_ulaw',
            'kbit' => '64',
            'yealink' => 'pcmu',
            'snom' => 'pcmu',
            'grandstream' => '0',
            'linphone' => ['PCMU', 8000, 1],
        ],
        'g729' => [
            'label' => 'G.729',
            'module' => 'codec_g729',
            'kbit' => '8',
            'yealink' => 'g729',
            'snom' => 'g729',
            'grandstream' => '18',
            'linphone' => ['G729', 8000, 1],
        ],
        'gsm' => [
            'label' => 'GSM',
            'module' => 'codec_gsm',
            'kbit' => '13',
            'yealink' => null,
            'snom' => 'gsm',
            'grandstream' => '3',
            'linphone' => ['GSM', 8000, 1],
        ],
        'ilbc' => [
            'label' => 'iLBC',
            'module' => 'codec_ilbc',
            'kbit' => '15',
            'yealink' => 'ilbc',
            'snom' => null,
            'grandstream' => '98',
            'linphone' => ['iLBC', 8000, 1],
        ],
    ];

    /**
     * @param array<string, string> $lists 'default' und je Gerätetyp, bereits geprüft
     */
    private function __construct(private readonly array $lists)
    {
    }

    /**
     * @param array<string, string> $settings
     */
    public static function fromSettings(array $settings): self
    {
        $lists = [];
        foreach (self::DEFAULTS as $key => $default) {
            $raw = $settings['codecs_' . $key] ?? null;
            try {
                $lists[$key] = $raw === null
                    ? $default
                    : implode(',', self::parse($raw, allowEmpty: $key !== 'default'));
            } catch (InvalidArgumentException) {
                $lists[$key] = $default;
            }
        }
        if ($lists['default'] === '') {
            $lists['default'] = self::DEFAULTS['default'];
        }

        return new self($lists);
    }

    /**
     * Formularwerte prüfen. Leere Liste bei einem Gerätetyp = Standard übernehmen.
     *
     * @param array<string, string> $input 'default' und je Gerätetyp
     */
    public static function fromInput(array $input): self
    {
        $lists = ['default' => implode(',', self::parse($input['default'] ?? '', allowEmpty: false))];
        foreach (self::TYPES as $type) {
            $lists[$type] = implode(',', self::parse($input[$type] ?? '', allowEmpty: true));
        }
        $webrtc = self::split($lists[self::WEBRTC]);
        $foreign = array_diff($webrtc, self::WEBRTC_CODECS);
        if ($foreign !== []) {
            throw new InvalidArgumentException(t(
                'Der Webclient (WebRTC) kann nur Opus, G.722 und G.711. Nicht möglich: {codecs}',
                ['codecs' => self::labels($foreign)],
            ));
        }

        return new self($lists);
    }

    /**
     * @return array<string, string> Einstellungsname => Wert
     */
    public function toSettings(): array
    {
        $out = [];
        foreach ($this->lists as $key => $value) {
            $out['codecs_' . $key] = $value;
        }

        return $out;
    }

    /**
     * Gespeicherte Listen, leer = Standard.
     *
     * @return array<string, string>
     */
    public function raw(): array
    {
        return $this->lists;
    }

    /** @return list<string> */
    public function standard(): array
    {
        return self::split($this->lists['default']);
    }

    /** Gerätetyp übernimmt die Standardliste. */
    public function inherits(string $type): bool
    {
        return ($this->lists[$type] ?? '') === '';
    }

    /**
     * Wirksame Liste eines Gerätetyps, optional mit eigener Liste der Nebenstelle.
     *
     * @return list<string>
     */
    public function forType(string $type, ?string $override = null): array
    {
        $list = [];
        if ($override !== null && trim($override) !== '') {
            try {
                $list = self::parse($override, allowEmpty: true);
            } catch (InvalidArgumentException) {
                $list = [];
            }
        }
        if ($list === []) {
            $list = self::split($this->lists[$type] ?? '') ?: $this->standard();
        }

        return $type === self::WEBRTC ? self::webrtcSafe($list) : $list;
    }

    /**
     * Tischtelefon der Nebenstelle.
     *
     * @param array<string, mixed> $extension
     * @return list<string>
     */
    public function desk(array $extension): array
    {
        return $this->forType(self::DESK, self::nullableString($extension['codecs'] ?? null));
    }

    /**
     * Smartphone-App der Nebenstelle.
     *
     * @param array<string, mixed> $extension
     * @return list<string>
     */
    public function mobile(array $extension): array
    {
        return $this->forType(self::MOBILE, self::nullableString($extension['mobile_codecs'] ?? null));
    }

    /** @return list<string> */
    public function webrtc(): array
    {
        return $this->forType(self::WEBRTC);
    }

    /**
     * Nur browsertaugliche Codecs; G.711 bleibt immer als Rückfall, wenn Opus fehlt.
     *
     * @param list<string> $codecs
     * @return list<string>
     */
    public static function webrtcSafe(array $codecs): array
    {
        $list = array_values(array_intersect($codecs, self::WEBRTC_CODECS));
        if (!in_array('opus', $list, true) && !in_array('alaw', $list, true) && !in_array('ulaw', $list, true)) {
            $list = [...$list, 'alaw', 'ulaw'];
        }

        return $list;
    }

    /**
     * Kommaliste prüfen: nur bekannte Codecs, ohne Doppelte, Reihenfolge bleibt.
     *
     * @return list<string>
     */
    public static function parse(string $value, bool $allowEmpty = false): array
    {
        $out = [];
        foreach (explode(',', strtolower($value)) as $codec) {
            $codec = self::alias(trim($codec));
            if ($codec === '') {
                continue;
            }
            if (!isset(self::CATALOG[$codec])) {
                throw new InvalidArgumentException(t('Unbekannter Codec: {codec}', ['codec' => $codec]));
            }
            if (!in_array($codec, $out, true)) {
                $out[] = $codec;
            }
        }
        if ($out === [] && !$allowEmpty) {
            throw new InvalidArgumentException(t('Bitte mindestens einen Codec auswählen.'));
        }

        return $out;
    }

    /** Übliche Schreibweisen (PCMA, G711a, G.729 …) auf Asterisk-Namen abbilden. */
    private static function alias(string $codec): string
    {
        $codec = str_replace(['.', ' ', '-', '_'], '', $codec);

        return match ($codec) {
            'pcma', 'g711a', 'g711alaw' => 'alaw',
            'pcmu', 'g711u', 'g711ulaw', 'g711mu' => 'ulaw',
            'g729a', 'g729ab' => 'g729',
            default => $codec,
        };
    }

    /**
     * Formularwerte aus Häkchen und Positionen (wie bei Mitgliedern): Name => Position.
     *
     * @param array<array-key, string> $enabled
     * @param array<array-key, string> $positions
     */
    public static function fromChecklist(array $enabled, array $positions): string
    {
        $order = [];
        $catalog = array_keys(self::CATALOG);
        foreach ($enabled as $codec) {
            if (!isset(self::CATALOG[$codec])) {
                continue;
            }
            $pos = (int) ($positions[$codec] ?? 0);
            // Ohne Nummer hinten anstellen, in Katalog-Reihenfolge
            $order[$codec] = ($pos > 0 ? $pos : 100) * 100 + (int) array_search($codec, $catalog, true);
        }
        asort($order);

        return implode(',', array_keys($order));
    }

    /** @param list<string>|array<int, string> $codecs */
    public static function labels(array $codecs): string
    {
        return implode(', ', array_map(static fn (string $c): string => self::CATALOG[$c]['label'] ?? $c, $codecs));
    }

    /** Asterisk-Modul zum Umkodieren, '' wenn der Codec unbekannt ist. */
    public static function module(string $codec): string
    {
        return self::CATALOG[$codec]['module'] ?? '';
    }

    /**
     * Was bei einer Verbindung zwischen zwei Geräten bzw. Gerät und Trunk
     * voraussichtlich passiert. Jede Seite spricht ihren ersten Codec; Asterisk
     * bietet der Gegenseite zuerst die gemeinsamen Codecs an.
     *
     *   direct     Beide Seiten sprechen denselben Codec, keine Umkodierung
     *   transcode  Asterisk kodiert um, die nötigen Module sind geladen
     *   missing    Umkodierung nötig, aber ein Modul fehlt: kein Ton bzw. Anruf scheitert
     *   unknown    Umkodierung nötig, Module unbekannt (Asterisk nicht erreichbar)
     *
     * @param list<string>              $a        Liste der anrufenden Seite
     * @param list<string>              $b        Liste der Gegenseite
     * @param array<string, bool>|null  $modules  geladene Module (Name => geladen), null = unbekannt
     * @return array{kind: string, from: string, to: string, missing: list<string>}
     */
    public static function path(array $a, array $b, ?array $modules): array
    {
        $from = $a[0] ?? '';
        if ($from === '' || ($b[0] ?? '') === '') {
            return ['kind' => 'missing', 'from' => $from, 'to' => $b[0] ?? '', 'missing' => []];
        }
        if (in_array($from, $b, true)) {
            return ['kind' => 'direct', 'from' => $from, 'to' => $from, 'missing' => []];
        }
        $common = array_values(array_intersect($a, $b));
        $to = $common[0] ?? $b[0];
        if ($modules === null) {
            return ['kind' => 'unknown', 'from' => $from, 'to' => $to, 'missing' => []];
        }
        $missing = [];
        foreach ([$from, $to] as $codec) {
            if (self::available($codec, $modules) === false) {
                $missing[] = self::module($codec);
            }
        }

        return [
            'kind' => $missing === [] ? 'transcode' : 'missing',
            'from' => $from,
            'to' => $to,
            'missing' => array_values(array_unique($missing)),
        ];
    }

    /**
     * Kann Asterisk diesen Codec umkodieren? null = unbekannt (Asterisk nicht erreichbar).
     *
     * @param array<string, bool>|null $modules geladene Module (Name => geladen)
     */
    public static function available(string $codec, ?array $modules): ?bool
    {
        if ($modules === null) {
            return null;
        }
        $module = self::module($codec);
        foreach ([$module, ...(self::MODULE_ALTERNATIVES[$module] ?? [])] as $name) {
            if ($modules[$name] ?? false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Asterisk-Module aller bekannten Codecs samt Alternativen (für die Verfügbarkeitsprüfung).
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        $out = [];
        foreach (self::CATALOG as $info) {
            array_push($out, $info['module'], ...(self::MODULE_ALTERNATIVES[$info['module']] ?? []));
        }

        return array_values(array_unique($out));
    }

    /** @return list<string> */
    private static function split(string $value): array
    {
        return array_values(array_filter(explode(',', $value), static fn (string $c): bool => $c !== ''));
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
