<?php

declare(strict_types=1);

namespace Tx9\Reception;

use InvalidArgumentException;

/**
 * Einstellungen > Weckrufe: wie oft und wie lange angerufen wird, wie lange
 * Schlummern dauert und welche Ansage läuft. Gespeichert in settings.wakeup_*.
 */
final class WakeupSettings
{
    public const DEFAULTS = [
        'attempts' => 3,
        'retry_minutes' => 5,
        'snooze_minutes' => 10,
        'ring_seconds' => 45,
        'prompt_id' => 0,
    ];

    /** Grenzen je Wert: [min, max] */
    public const LIMITS = [
        'attempts' => [1, 10],
        'retry_minutes' => [1, 60],
        'snooze_minutes' => [1, 60],
        'ring_seconds' => [10, 120],
    ];

    public const PREFIX = 'wakeup_';

    /** Letzter Lauf von bin/tx9 wakeup:run (UTC), gesetzt vom Cron-Job. */
    public const LAST_RUN = 'wakeup_last_run';

    /** Länger ohne Lauf: der Cron-Job fehlt oder hängt. */
    public const STALE_SECONDS = 180;

    /** Zeile für /etc/cron.d/tx9-telephony, auch für den Hinweis im Webinterface. */
    public const CRON_LINE = '* * * * * www-data /usr/bin/php /opt/tx9/bin/tx9 wakeup:run'
        . ' >>/var/log/tx9-telephony.log 2>&1';

    /**
     * Zustand des Cron-Jobs: never (noch nie gelaufen), stale (zu lange her), ok.
     *
     * @param array<string, string> $settings
     * @return array{state: string, last_run: ?string}
     */
    public static function runner(array $settings, ?int $now = null): array
    {
        $last = $settings[self::LAST_RUN] ?? '';
        $time = $last === '' ? false : strtotime($last . ' UTC');
        if ($time === false) {
            return ['state' => 'never', 'last_run' => null];
        }
        $age = ($now ?? time()) - $time;

        return [
            'state' => $age > self::STALE_SECONDS ? 'stale' : 'ok',
            'last_run' => gmdate(DATE_ATOM, $time),
        ];
    }

    private function __construct(
        public readonly int $attempts,
        public readonly int $retryMinutes,
        public readonly int $snoozeMinutes,
        public readonly int $ringSeconds,
        public readonly ?int $promptId,
    ) {
    }

    /**
     * @param array<string, string> $settings ganze Tabelle settings
     */
    public static function fromSettings(array $settings): self
    {
        $value = static function (string $key) use ($settings): int {
            $raw = $settings[self::PREFIX . $key] ?? '';
            $int = ctype_digit($raw) ? (int) $raw : self::DEFAULTS[$key];
            if (isset(self::LIMITS[$key])) {
                [$min, $max] = self::LIMITS[$key];
                $int = max($min, min($max, $int));
            }

            return $int;
        };
        $prompt = $value('prompt_id');

        return new self(
            $value('attempts'),
            $value('retry_minutes'),
            $value('snooze_minutes'),
            $value('ring_seconds'),
            $prompt > 0 ? $prompt : null,
        );
    }

    /**
     * Prüft Formularwerte und gibt sie als Einträge für settings zurück.
     *
     * @param array<string, string> $input
     * @return array<string, string>
     */
    public static function validate(array $input): array
    {
        $out = [];
        foreach (self::LIMITS as $key => [$min, $max]) {
            $raw = trim($input[$key] ?? '');
            if (!ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
                throw new InvalidArgumentException(t('{field}: bitte eine Zahl von {min} bis {max}.', [
                    'field' => self::labels()[$key],
                    'min' => $min,
                    'max' => $max,
                ]));
            }
            $out[self::PREFIX . $key] = (string) (int) $raw;
        }
        $prompt = trim($input['prompt_id'] ?? '');
        $out[self::PREFIX . 'prompt_id'] = ctype_digit($prompt) ? (string) (int) $prompt : '0';

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'attempts' => t('Anrufversuche'),
            'retry_minutes' => t('Abstand zwischen den Versuchen (Minuten)'),
            'snooze_minutes' => t('Schlummern (Minuten)'),
            'ring_seconds' => t('Klingeldauer (Sekunden)'),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'attempts' => $this->attempts,
            'retry_minutes' => $this->retryMinutes,
            'snooze_minutes' => $this->snoozeMinutes,
            'ring_seconds' => $this->ringSeconds,
            'prompt_id' => $this->promptId ?? 0,
        ];
    }
}
