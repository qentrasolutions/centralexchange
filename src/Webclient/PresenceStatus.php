<?php

declare(strict_types=1);

namespace Cenx\Webclient;

/**
 * Präsenzstatus, den jede Person im Webclient selbst setzt (F-WC-12).
 * „Im Gespräch“ und „klingelt“ kommen zusätzlich live aus der Engine.
 */
enum PresenceStatus: string
{
    case Available = 'available';
    case Away = 'away';
    case DoNotDisturb = 'dnd';
    case Lunch = 'lunch';
    case BusinessTrip = 'trip';

    public function label(): string
    {
        return match ($this) {
            self::Available => t('Verfügbar'),
            self::Away => t('Abwesend'),
            self::DoNotDisturb => t('Nicht stören'),
            self::Lunch => t('Mittagspause'),
            self::BusinessTrip => t('Dienstreise'),
        };
    }

    /** Anrufe klingeln nicht, sondern gehen zur Mailbox bzw. zur Umleitung bei besetzt. */
    public function blocksCalls(): bool
    {
        return $this === self::DoNotDisturb;
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $s): array => ['id' => $s->value, 'label' => $s->label()],
            self::cases(),
        );
    }
}
