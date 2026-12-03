<?php

declare(strict_types=1);

namespace Cenx\Telephony;

/**
 * Stufen beim Mithören (ChanSpy). Jede Stufe schließt die kleineren ein:
 * Wer aufschalten darf, darf auch flüstern und still mithören.
 */
enum SpyMode: string
{
    case None = 'none';
    case Listen = 'listen';
    case Whisper = 'whisper';
    case Barge = 'barge';

    public function level(): int
    {
        return match ($this) {
            self::None => 0,
            self::Listen => 1,
            self::Whisper => 2,
            self::Barge => 3,
        };
    }

    public function allows(self $wanted): bool
    {
        return $wanted !== self::None && $this->level() >= $wanted->level();
    }

    /** Funktionscode, mit dem man diese Stufe wählt. */
    public function featureCode(): ?string
    {
        return match ($this) {
            self::None => null,
            self::Listen => FeatureCodes::SPY_LISTEN,
            self::Whisper => FeatureCodes::SPY_WHISPER,
            self::Barge => FeatureCodes::SPY_BARGE,
        };
    }

    /** ChanSpy-Optionen: q = ohne Ansage, E = Ende, wenn das Gespräch endet. */
    public function chanSpyOptions(): string
    {
        return match ($this) {
            self::None, self::Listen => 'qE',
            self::Whisper => 'qEw',
            self::Barge => 'qEB',
        };
    }

    public static function fromRow(array $extension): self
    {
        return self::tryFrom((string) ($extension['spy_mode'] ?? '')) ?? self::None;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::None->value => t('keine'),
            self::Listen->value => t('nur mithören'),
            self::Whisper->value => t('mithören und flüstern'),
            self::Barge->value => t('mithören, flüstern und aufschalten'),
        ];
    }
}
