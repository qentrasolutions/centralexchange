<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Auth\User;
use Cenx\Http\Request;
use InvalidArgumentException;

/**
 * Sperrliste einzelner Rufnummern (F-TEL-14), eingehend, ausgehend oder in
 * beide Richtungen, mit Import und Export. Ganze Nummernbereiche sperrt man
 * unter Ausgehende Regeln > Beschränkungen.
 */
final class BlockedNumbersModule extends Module
{
    public function path(): string
    {
        return '/blocked-numbers';
    }

    public function title(): string
    {
        return t('Eingehende Regeln');
    }

    public function singular(): string
    {
        return t('Gesperrte Nummer');
    }

    public function table(): string
    {
        return 'blocked_numbers';
    }

    public function auditType(): string
    {
        return 'blocked_number';
    }

    public function description(): string
    {
        return t(
            'Eingehend gesperrte Nummern werden abgewiesen, egal welche Rufnummer sie wählen; ausgehend gesperrte '
                . 'kann keine Nebenstelle anrufen. Mit „anonym“ werden Anrufe mit unterdrückter Nummer abgewiesen.',
        );
    }

    public function tabs(): array
    {
        return InboundRulesModule::sectionTabs();
    }

    public function headerLinks(User $user): array
    {
        $links = [t('Export') => '/blocked-numbers/export'];
        if ($this->canEdit($user)) {
            $links[t('Import')] = '/blocked-numbers/import';
        }

        return $links;
    }

    protected function searchColumns(): array
    {
        return ['number', 'description'];
    }

    protected function orderBy(): string
    {
        return 'number';
    }

    /**
     * @return array<string, string>
     */
    public static function directionLabels(): array
    {
        return [
            'both' => t('ein- und ausgehend'),
            'inbound' => t('nur eingehend'),
            'outbound' => t('nur ausgehend'),
        ];
    }

    public function fields(): array
    {
        return [
            new Field('number', t('Rufnummer'), required: true, max: 32, placeholder: '+43 664 1234567'),
            new Field('direction', t('Sperren'), 'select', options: self::directionLabels(), default: 'both'),
            new Field('description', t('Grund'), max: 128),
        ];
    }

    public function columns(): array
    {
        return [
            'number' => t('Rufnummer'),
            'direction' => t('Sperren'),
            'description' => t('Grund'),
            'created_at' => t('Seit'),
        ];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = self::normalizeNumber((string) $values['number']);
        if ($values['number'] === 'anonymous') {
            // Unterdrückte Nummern gibt es nur bei eingehenden Anrufen
            $values['direction'] = 'inbound';
        }

        return $values;
    }

    /**
     * Rufnummer wie gespeichert: ohne Leerzeichen und Trennzeichen, „anonym“ als anonymous.
     *
     * @throws InvalidArgumentException bei ungültigen Nummern
     */
    public static function normalizeNumber(string $number): string
    {
        $number = strtolower(trim($number));
        if (in_array($number, ['anonym', 'anonymous', 'unbekannt', 'unknown'], true)) {
            return 'anonymous';
        }
        $number = (string) preg_replace('/[\s\/().-]/', '', $number);
        if (!preg_match('/^\+?[0-9]{3,32}$/', $number)) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }

        return $number;
    }

    /**
     * Richtung aus Import oder Formular (auch deutsch), sonst null.
     */
    public static function direction(string $value): ?string
    {
        return match (strtolower(trim($value))) {
            'both', 'beide', 'ein- und ausgehend', 'in/out' => 'both',
            'inbound', 'in', 'eingehend', 'nur eingehend' => 'inbound',
            'outbound', 'out', 'ausgehend', 'nur ausgehend' => 'outbound',
            default => null,
        };
    }
}
