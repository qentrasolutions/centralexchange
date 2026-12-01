<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Http\Request;
use InvalidArgumentException;

/**
 * Sperrliste für eingehende Anrufe (F-TEL-14).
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
            'Anrufe von diesen Nummern werden abgewiesen, egal welche Rufnummer sie wählen. Mit „anonym“ werden '
                . 'Anrufe mit unterdrückter Nummer abgewiesen.',
        );
    }

    public function tabs(): array
    {
        return InboundRulesModule::sectionTabs();
    }

    protected function searchColumns(): array
    {
        return ['number', 'description'];
    }

    protected function orderBy(): string
    {
        return 'number';
    }

    public function fields(): array
    {
        return [
            new Field('number', t('Rufnummer'), required: true, max: 32, placeholder: '+43 664 1234567'),
            new Field('description', t('Grund'), max: 128),
        ];
    }

    public function columns(): array
    {
        return ['number' => t('Rufnummer'), 'description' => t('Grund'), 'created_at' => t('Seit')];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $number = strtolower(trim((string) $values['number']));
        if ($number === 'anonym' || $number === 'anonymous') {
            $values['number'] = 'anonymous';

            return $values;
        }
        $number = (string) preg_replace('/[\s\/()-]/', '', $number);
        if (!preg_match('/^\+?[0-9]{3,32}$/', $number)) {
            throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $number]));
        }
        $values['number'] = $number;

        return $values;
    }
}
