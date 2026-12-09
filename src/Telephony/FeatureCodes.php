<?php

declare(strict_types=1);

namespace Tx9\Telephony;

use InvalidArgumentException;

/**
 * Kennziffern (Funktionscodes) für Telefonfunktionen, systemweit einstellbar
 * unter Einstellungen > Funktionscodes. Gespeichert als settings.feature_code_<schlüssel>.
 *
 * Regeln: beginnt mit * oder #, danach Ziffern, * oder #, insgesamt 2 bis 6 Zeichen.
 * Kein Code darf mit einem anderen übereinstimmen oder dessen Anfang sein,
 * sonst wäre z. B. bei *2 und *28 + Nummer nicht eindeutig, was gemeint ist.
 */
final class FeatureCodes
{
    public const VOICEMAIL = 'voicemail';
    public const PICKUP = 'pickup';
    public const DIRECTED_PICKUP = 'directed_pickup';
    public const DND_ON = 'dnd_on';
    public const DND_OFF = 'dnd_off';
    public const FORWARD_ON = 'forward_on';
    public const FORWARD_OFF = 'forward_off';
    public const PROMPT_RECORD = 'prompt_record';
    public const QUEUE_LOGIN = 'queue_login';
    public const QUEUE_LOGOUT = 'queue_logout';
    public const DAY_NIGHT = 'day_night';
    public const FOLLOWME_TOGGLE = 'followme_toggle';
    public const SPY_LISTEN = 'spy_listen';
    public const SPY_WHISPER = 'spy_whisper';
    public const SPY_BARGE = 'spy_barge';
    public const PARK = 'park';
    public const INTERCOM = 'intercom';

    /** Schlüssel => Standardcode, in der Reihenfolge der Anzeige */
    public const DEFAULTS = [
        self::VOICEMAIL => '*97',
        self::PICKUP => '*8',
        self::DIRECTED_PICKUP => '**',
        self::DND_ON => '*78',
        self::DND_OFF => '*79',
        self::FORWARD_ON => '*72',
        self::FORWARD_OFF => '*73',
        self::PROMPT_RECORD => '*77',
        self::QUEUE_LOGIN => '*45',
        self::QUEUE_LOGOUT => '*46',
        self::DAY_NIGHT => '*28',
        self::FOLLOWME_TOGGLE => '*21',
        self::SPY_LISTEN => '*90',
        self::SPY_WHISPER => '*91',
        self::SPY_BARGE => '*92',
        self::PARK => '*0',
        self::INTERCOM => '*55',
    ];

    /** Codes, die es erst seit einem Update gibt (siehe fromSettings). */
    private const ADDED_LATER = [
        self::PARK,
        self::FOLLOWME_TOGGLE,
        self::SPY_LISTEN,
        self::SPY_WHISPER,
        self::SPY_BARGE,
        self::INTERCOM,
    ];

    public const SETTING_PREFIX = 'feature_code_';

    private const PATTERN = '/^[*#][0-9*#]{1,5}$/';

    /**
     * @param array<string, string> $codes
     */
    private function __construct(private readonly array $codes)
    {
    }

    public static function defaults(): self
    {
        return new self(self::DEFAULTS);
    }

    /**
     * Aus der Tabelle settings. Fehlt ein Wert, gilt der Standard. Ist das
     * Gespeicherte ungültig (von Hand geändert), gelten alle Standardwerte,
     * damit der Wählplan immer eindeutig bleibt.
     *
     * @param array<string, string> $settings
     */
    public static function fromSettings(array $settings): self
    {
        $input = [];
        $missing = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (isset($settings[self::SETTING_PREFIX . $key])) {
                $input[$key] = (string) $settings[self::SETTING_PREFIX . $key];
            } else {
                $missing[] = $key;
            }
        }
        // Neue Funktionen nach einem Update: Kollidiert ihr Standardcode mit einem
        // selbst eingestellten Code, bekommen sie einen freien statt alle Codes zurückzusetzen.
        foreach ($missing as $key) {
            $input[$key] = self::DEFAULTS[$key];
        }
        foreach (array_intersect($missing, self::ADDED_LATER) as $key) {
            $others = array_diff_key($input, [$key => true]);
            if (!self::isFree($input[$key], $others)) {
                $input[$key] = self::freeCode($others);
            }
        }
        try {
            return self::fromInput($input);
        } catch (InvalidArgumentException) {
            return self::defaults();
        }
    }

    /**
     * @param array<string, string|null> $input Schlüssel => Code aus dem Formular
     * @throws InvalidArgumentException mit übersetzter Meldung
     */
    public static function fromInput(array $input): self
    {
        $codes = [];
        foreach (self::DEFAULTS as $key => $default) {
            $code = str_replace(' ', '', trim((string) ($input[$key] ?? '')));
            if ($code === '') {
                $code = $default;
            }
            if (preg_match(self::PATTERN, $code) !== 1) {
                throw new InvalidArgumentException(t(
                    '„{code}“ ({label}) ist ungültig: '
                    . 'Ein Code beginnt mit * oder # und hat danach 1 bis 5 Ziffern, * oder #.',
                    ['code' => $code, 'label' => self::labels()[$key]],
                ));
            }
            $codes[$key] = $code;
        }
        foreach ($codes as $a => $codeA) {
            foreach ($codes as $b => $codeB) {
                if ($a === $b || !str_starts_with($codeB, $codeA)) {
                    continue;
                }
                $vars = ['a' => $codeA, 'b' => $codeB, 'labelA' => self::labels()[$a], 'labelB' => self::labels()[$b]];
                throw new InvalidArgumentException($codeA === $codeB
                    ? t('„{a}“ ist bei „{labelA}“ und „{labelB}“ eingetragen. '
                        . 'Jeder Code darf nur einmal vorkommen.', $vars)
                    : t('„{a}“ ({labelA}) ist der Anfang von „{b}“ ({labelB}). '
                        . 'So wären die Codes nicht eindeutig.', $vars));
            }
        }

        return new self($codes);
    }

    /**
     * @param array<string, string> $taken
     */
    private static function isFree(string $code, array $taken): bool
    {
        foreach ($taken as $other) {
            if (str_starts_with($other, $code) || str_starts_with($code, $other)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, string> $taken
     */
    private static function freeCode(array $taken): string
    {
        foreach (['*', '#'] as $start) {
            for ($i = 10; $i <= 99; $i++) {
                if (self::isFree($start . $i, $taken)) {
                    return $start . $i;
                }
            }
        }

        return '#*#*#'; // praktisch unerreichbar; fromInput meldet dann den Konflikt
    }

    public function get(string $key): string
    {
        return $this->codes[$key] ?? throw new InvalidArgumentException("Unbekannter Funktionscode: {$key}");
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->codes;
    }

    /**
     * @return array<string, string> settings-Name => Wert
     */
    public function toSettings(): array
    {
        $out = [];
        foreach ($this->codes as $key => $code) {
            $out[self::SETTING_PREFIX . $key] = $code;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::VOICEMAIL => t('Eigene Mailbox abhören'),
            self::PICKUP => t('Heranholen (Gruppe)'),
            self::DIRECTED_PICKUP => t('Heranholen von Nebenstelle'),
            self::DND_ON => t('Nicht stören ein'),
            self::DND_OFF => t('Nicht stören aus'),
            self::FORWARD_ON => t('Rufumleitung ein'),
            self::FORWARD_OFF => t('Rufumleitung aus'),
            self::PROMPT_RECORD => t('Ansage aufnehmen'),
            self::QUEUE_LOGIN => t('Warteschlange anmelden'),
            self::QUEUE_LOGOUT => t('Warteschlange abmelden'),
            self::DAY_NIGHT => t('Tag/Nacht umschalten'),
            self::FOLLOWME_TOGGLE => t('Follow Me ein/aus'),
            self::SPY_LISTEN => t('Mithören'),
            self::SPY_WHISPER => t('Flüstern'),
            self::SPY_BARGE => t('Aufschalten'),
            self::PARK => t('Anruf parken'),
            self::INTERCOM => t('Gegensprechen'),
        ];
    }

    /**
     * Wie man den Code wählt; {code} steht für den eingestellten Code.
     *
     * @return array<string, string>
     */
    public static function usage(): array
    {
        return [
            self::VOICEMAIL => t('{code} wählen, dann Mailbox-PIN eingeben.'),
            self::PICKUP => t('{code} nimmt einen Anruf an, der in der eigenen Abholgruppe klingelt.'),
            self::DIRECTED_PICKUP => t(
                '{code} + Nebenstelle (z. B. {code}201) nimmt den Anruf an, der dort gerade klingelt.',
            ),
            self::DND_ON => t(
                '{code}: eigene Nebenstelle ist besetzt, Anrufer hören besetzt oder landen auf der Mailbox.',
            ),
            self::DND_OFF => t('{code} hebt „Nicht stören“ wieder auf.'),
            self::FORWARD_ON => t('{code} + Zielnummer (z. B. {code}06641234567) leitet alle Anrufe sofort um.'),
            self::FORWARD_OFF => t('{code} hebt die Rufumleitung wieder auf.'),
            self::PROMPT_RECORD => t('{code} nimmt eine neue Ansage auf, {code} + Nr. ersetzt Ansage Nr.'),
            self::QUEUE_LOGIN => t('{code} + Nummer der Warteschlange meldet die eigene Nebenstelle als Agent an.'),
            self::QUEUE_LOGOUT => t('{code} + Nummer der Warteschlange meldet wieder ab.'),
            self::DAY_NIGHT => t('{code} + Nummer der Geschäftszeiten schaltet Nachtbetrieb ein oder aus.'),
            self::FOLLOWME_TOGGLE => t(
                '{code} schaltet das eingerichtete Follow Me der eigenen Nebenstelle aus und wieder ein.',
            ),
            self::SPY_LISTEN => t('{code} + Nebenstelle (z. B. {code}201) hört ein laufendes Gespräch still mit.'),
            self::SPY_WHISPER => t('{code} + Nebenstelle: nur die Nebenstelle hört Sie, der Gesprächspartner nicht.'),
            self::SPY_BARGE => t('{code} + Nebenstelle schaltet sich ins Gespräch auf, beide Seiten hören Sie.'),
            self::PARK => t(
                'Gespräch an {code} weiterverbinden: Der Anrufer wartet auf der ersten freien Parkposition, '
                    . 'abholen durch Wählen der Position (z. B. 701).',
            ),
            self::INTERCOM => t(
                '{code} + Nebenstelle (z. B. {code}201): Das Telefon dort nimmt sofort mit Lautsprecher ab, '
                    . 'beide können sprechen. {code} + Nummer einer Durchsage-Gruppe startet die Durchsage.',
            ),
        ];
    }
}
