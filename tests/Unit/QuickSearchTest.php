<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Admin\Module;
use Tx9\I18n\Translator;
use Tx9\Navigation\QuickSearch;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Schnellsuche oben im Admin-Menü: Seiten, Reiter und Einträge der Bereiche.
 */
final class QuickSearchTest extends TestCase
{
    protected function tearDown(): void
    {
        Translator::setCurrent(null);
    }

    public function testEmptyQueryFindsNothing(): void
    {
        self::assertSame([], (new QuickSearch([]))->search('   '));
    }

    public function testFindsMenuPagesAndSettingsTabs(): void
    {
        $search = new QuickSearch([]);

        $results = $search->search('neben');
        self::assertSame('Benutzer und Nebenstellen', $results[0]['label']);
        self::assertSame('/extensions', $results[0]['url']);
        self::assertSame('Seiten', $results[0]['group']);

        $codes = $search->search('funktions');
        self::assertSame('/settings/feature-codes', $codes[0]['url']);
        self::assertSame('Einstellungen', $codes[0]['detail']);

        // Treffer am Anfang vor Treffern in der Mitte
        $urls = array_column($search->search('gruppen'), 'url');
        self::assertSame(['/groups', '/ring-groups'], $urls);
    }

    public function testFindsModuleTabsWithTheirSection(): void
    {
        $search = new QuickSearch([$this->module('/inbound-rules', [], ['/schedules' => 'Zeitpläne'])]);

        $results = $search->search('zeitpl');
        self::assertSame('/schedules', $results[0]['url']);
        self::assertSame('Eingehende Regeln', $results[0]['detail']);
    }

    public function testFindsEntriesOfModulesWithEditLink(): void
    {
        $rows = [];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = ['id' => $i, 'number' => (string) (100 + $i), 'display_name' => "Anna {$i}"];
        }
        $search = new QuickSearch([$this->module('/extensions', $rows)]);

        $results = array_values(array_filter(
            $search->search('anna'),
            static fn (array $r): bool => $r['group'] !== 'Seiten',
        ));
        self::assertCount(QuickSearch::PER_MODULE, $results);
        self::assertSame('101', $results[0]['label']);
        self::assertSame('Anna 1', $results[0]['detail']);
        self::assertSame('/extensions/edit?id=1', $results[0]['url']);
        self::assertSame('user', $results[0]['icon']);
        self::assertSame('Testbereich', $results[0]['group']);
    }

    public function testSingleCharacterSearchesOnlyPagesAndBrokenModulesAreSkipped(): void
    {
        $broken = new class (new PDO('sqlite::memory:')) extends QuickSearchTestModule {
            public function rows(string $search = ''): array
            {
                throw new RuntimeException('kaputt');
            }
        };
        $search = new QuickSearch([$broken, $this->module('/extensions', [['id' => 1, 'number' => 'qx1']])]);

        self::assertSame([], $search->search('q'));
        $results = $search->search('qx');
        self::assertCount(1, $results);
        self::assertSame('qx1', $results[0]['label']);
    }

    public function testUsesTranslatedLabelsAndStillMatchesGerman(): void
    {
        $translator = new Translator(dirname(__DIR__, 2) . '/lang');
        $translator->setLocale('en');
        Translator::setCurrent($translator);

        $search = new QuickSearch([]);
        self::assertSame('Users and extensions', $search->search('exten')[0]['label']);
        self::assertSame('Users and extensions', $search->search('nebenst')[0]['label']);
        self::assertSame('Pages', $search->search('exten')[0]['group']);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $tabs
     */
    private function module(string $path, array $rows, array $tabs = []): Module
    {
        $module = new QuickSearchTestModule(new PDO('sqlite::memory:'));
        $module->fixture = ['path' => $path, 'rows' => $rows, 'tabs' => $tabs];

        return $module;
    }
}
