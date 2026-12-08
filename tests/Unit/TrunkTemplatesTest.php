<?php

declare(strict_types=1);

namespace Tx9\Tests\Unit;

use Tx9\Admin\Modules\TrunksModule;
use Tx9\Asterisk\ConfigValue;
use Tx9\Telephony\TrunkTemplates;
use PDO;
use PHPUnit\Framework\TestCase;

final class TrunkTemplatesTest extends TestCase
{
    public function testTemplatesOnlySetValidFormFields(): void
    {
        $pdo = new PDO('sqlite::memory:');
        // Auswahllisten von „Weiterleiten an“
        $pdo->exec('CREATE TABLE schedules (id INTEGER, name TEXT)');
        $pdo->exec('CREATE TABLE prompts (id INTEGER, name TEXT, kind TEXT)');
        $module = new TrunksModule($pdo);
        $fields = [];
        foreach ($module->fields() as $field) {
            $fields[$field->name] = $field;
        }

        foreach (TrunkTemplates::all() as $key => $template) {
            foreach ($template['values'] as $name => $value) {
                self::assertArrayHasKey($name, $fields, "{$key}: {$name}");
                $field = $fields[$name];
                if ($field->type === 'select') {
                    self::assertArrayHasKey($value, $module->flatOptions($field), "{$key}: {$name}");
                }
                if ($field->type === 'checkbox') {
                    self::assertContains($value, ['0', '1'], "{$key}: {$name}");
                }
            }
            ConfigValue::host($template['values']['host']);
            ConfigValue::codecs($template['values']['codecs']);
            if ($template['values']['srtp'] === '1') {
                self::assertNotSame('udp', $template['values']['transport'], $key);
            }
        }
    }

    public function testChoicesAreGroupedByCountry(): void
    {
        $choices = TrunkTemplates::choices();

        self::assertSame(['Österreich', 'Deutschland', 'Schweiz'], array_keys($choices));
        self::assertArrayHasKey('a1', $choices['Österreich']);
        self::assertArrayHasKey('magenta', $choices['Österreich']);
        self::assertArrayHasKey('telekom-dlan', $choices['Deutschland']);
    }
}
