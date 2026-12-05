<?php

declare(strict_types=1);

namespace Cenx\Fax;

use InvalidArgumentException;

/**
 * Einstellungen der Faxfunktion (Fax > Einstellungen), gespeichert in der
 * Tabelle settings. Übertragungsoptionen fließen in den Wählplan ein,
 * Wiederholungen und Aufbewahrung nutzt „bin/cenx fax:run“.
 */
final class FaxSettings
{
    /** Übertragungsraten nach V.17/V.29/V.27ter */
    public const RATES = [14400, 9600, 4800];

    public function __construct(
        public readonly int $maxAttempts = 3,
        public readonly int $retryMinutes = 10,
        public readonly int $parallel = 2,
        public readonly bool $ecm = true,
        public readonly int $maxRate = 14400,
        public readonly int $keepDays = 365,
        public readonly bool $mailToFax = false,
        public readonly string $mailToFaxSecret = '',
    ) {
    }

    /**
     * @param array<string, string> $s
     */
    public static function fromSettings(array $s): self
    {
        $int = static fn (string $key, int $default, int $min, int $max): int
            => isset($s[$key]) && is_numeric($s[$key]) ? max($min, min($max, (int) $s[$key])) : $default;
        $rate = $int('fax_max_rate', 14400, 2400, 14400);

        return new self(
            maxAttempts: $int('fax_max_attempts', 3, 1, 10),
            retryMinutes: $int('fax_retry_minutes', 10, 1, 240),
            parallel: $int('fax_parallel', 2, 1, 20),
            ecm: ($s['fax_ecm'] ?? '1') === '1',
            maxRate: in_array($rate, self::RATES, true) ? $rate : 14400,
            keepDays: $int('fax_keep_days', 365, 0, 3650),
            mailToFax: ($s['fax_mail_enabled'] ?? '0') === '1',
            mailToFaxSecret: (string) ($s['fax_mail_secret'] ?? ''),
        );
    }

    /**
     * Aus dem Formular; wirft bei ungültigen Werten.
     *
     * @param array<string, string> $in
     */
    public static function fromInput(array $in): self
    {
        $number = static function (string $key, string $label, int $min, int $max) use ($in): int {
            $value = trim($in[$key] ?? '');
            if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                throw new InvalidArgumentException(t(
                    '{label}: bitte eine Zahl von {min} bis {max} angeben.',
                    ['label' => $label, 'min' => $min, 'max' => $max],
                ));
            }

            return (int) $value;
        };
        $rate = (int) ($in['max_rate'] ?? 14400);
        if (!in_array($rate, self::RATES, true)) {
            throw new InvalidArgumentException(t('Ungültige Übertragungsrate.'));
        }
        $secret = trim($in['mail_secret'] ?? '');
        if ($secret !== '' && !preg_match('/^[A-Za-z0-9_-]{6,40}$/', $secret)) {
            throw new InvalidArgumentException(t(
                'Das Kennwort für Mail-to-Fax hat 6 bis 40 Zeichen (Buchstaben, Ziffern, - und _).',
            ));
        }

        return new self(
            maxAttempts: $number('max_attempts', t('Versuche je Fax'), 1, 10),
            retryMinutes: $number('retry_minutes', t('Minuten bis zum nächsten Versuch'), 1, 240),
            parallel: $number('parallel', t('Gleichzeitige Sendungen'), 1, 20),
            ecm: ($in['ecm'] ?? '0') === '1',
            maxRate: $rate,
            keepDays: $number('keep_days', t('Aufbewahrung in Tagen'), 0, 3650),
            mailToFax: ($in['mail_enabled'] ?? '0') === '1',
            mailToFaxSecret: $secret,
        );
    }

    /**
     * @return array<string, string>
     */
    public function toSettings(): array
    {
        return [
            'fax_max_attempts' => (string) $this->maxAttempts,
            'fax_retry_minutes' => (string) $this->retryMinutes,
            'fax_parallel' => (string) $this->parallel,
            'fax_ecm' => $this->ecm ? '1' : '0',
            'fax_max_rate' => (string) $this->maxRate,
            'fax_keep_days' => (string) $this->keepDays,
            'fax_mail_enabled' => $this->mailToFax ? '1' : '0',
            'fax_mail_secret' => $this->mailToFaxSecret,
        ];
    }

    /**
     * Absenderkennung (CSID/TSI): höchstens 20 Zeichen, Ziffern, +, Leerzeichen.
     */
    public static function stationId(string $value): string
    {
        return substr(trim((string) preg_replace('/[^0-9+ ]/', '', $value)), 0, 20);
    }

    /**
     * Kopfzeile auf gesendeten Seiten: nur Zeichen, die der Wählplan sicher durchreicht.
     */
    public static function headerText(string $value): string
    {
        $value = (string) preg_replace('/[^A-Za-z0-9 .:\/+&@_-]/', '', strtr($value, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss',
        ]));

        return trim(substr($value, 0, 50));
    }

    /**
     * Zielnummer aus der Eingabe für die Wahl über die ausgehenden Regeln:
     * +49… wird 0049…, Leerzeichen, Schrägstriche und Bindestriche fallen weg.
     * Interne Nummern (ohne führende 0) sind kein Ziel für den Faxversand.
     */
    public static function dialNumber(string $value): string
    {
        $number = (string) preg_replace('/[\s\/().-]/', '', $value);
        if (str_starts_with($number, '+')) {
            $number = '00' . substr($number, 1);
        }
        if (!preg_match('/^0[0-9]{4,24}$/', $number)) {
            throw new InvalidArgumentException(t(
                'Bitte eine externe Faxnummer mit Vorwahl angeben, z. B. 01 234 56 78 oder +49 30 1234567.',
            ));
        }

        return $number;
    }
}
