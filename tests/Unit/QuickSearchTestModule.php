<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit;

use Cenx\Admin\Field;
use Cenx\Admin\Module;

/**
 * Bereich mit festen Daten statt Datenbank.
 */
class QuickSearchTestModule extends Module
{
    /** @var array{path: string, rows: list<array<string, mixed>>, tabs: array<string, string>} */
    public array $fixture = ['path' => '/test', 'rows' => [], 'tabs' => []];

    public function path(): string
    {
        return $this->fixture['path'];
    }

    public function title(): string
    {
        return 'Testbereich';
    }

    public function singular(): string
    {
        return 'Test';
    }

    public function table(): string
    {
        return 'tests';
    }

    public function fields(): array
    {
        return [new Field('number', 'Nummer'), new Field('display_name', 'Name')];
    }

    public function columns(): array
    {
        return ['number' => 'Nummer', 'display_name' => 'Name'];
    }

    public function tabs(): array
    {
        return $this->fixture['tabs'];
    }

    public function rows(string $search = ''): array
    {
        return array_values(array_filter(
            $this->fixture['rows'],
            static fn (array $row): bool => $search === ''
                || stripos(implode(' ', array_map('strval', $row)), $search) !== false,
        ));
    }
}
