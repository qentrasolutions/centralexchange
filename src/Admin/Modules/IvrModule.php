<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Http\Request;
use Cenx\Telephony\Destination;
use Cenx\Telephony\InternalNumbers;
use InvalidArgumentException;

/**
 * Sprachmenüs mit Tastenwahl (F-ACD-01). Mehrstufig, weil eine Taste wieder
 * auf ein Sprachmenü zeigen kann.
 */
final class IvrModule extends Module
{
    public const DIGITS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '*', '#'];

    public function path(): string
    {
        return '/ivr';
    }

    public function title(): string
    {
        return t('Sprachmenü (IVR)');
    }

    public function singular(): string
    {
        return t('Sprachmenü');
    }

    public function table(): string
    {
        return 'ivrs';
    }

    public function auditType(): string
    {
        return 'ivr';
    }

    public function description(): string
    {
        return t(
            'Der Anrufer hört eine Ansage und wählt mit einer Taste das Ziel. Ansagen werden im Reiter „Ansagen“ '
                . 'hochgeladen.',
        );
    }

    public function tabs(): array
    {
        return self::sectionTabs();
    }

    /**
     * @return array<string, string>
     */
    public static function sectionTabs(): array
    {
        return ['/ivr' => t('Sprachmenüs'), '/prompts' => t('Ansagen und Wartemusik')];
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64),
            new Field(
                'number',
                t('Interne Nummer'),
                max: 6,
                nullable: true,
                hint: t('Optional, zum Testen und Weiterverbinden')
            ),
            new Field(
                'prompt_id',
                t('Ansage'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true
            ),
            new Field('timeout_seconds', t('Warten auf Eingabe (Sekunden)'), 'number', default: '5', min: 1, max: 30),
            new Field('repeat_count', t('Wiederholungen der Ansage'), 'number', default: '2', min: 0, max: 5),
            new Field(
                'direct_dial',
                t('Nebenstellen direkt wählbar'),
                'checkbox',
                default: '1',
                hint: t('Anrufer kann während der Ansage eine Nebenstelle wählen.')
            ),
            new Field('options', t('Tasten'), 'custom', partial: 'ivr-options'),
            new Field('timeout', t('Ziel ohne Eingabe'), 'destination'),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'option_count' => t('Tasten'),
            'timeout' => t('Ohne Eingabe'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ivr_options WHERE ivr_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['option_count'] = (string) $stmt->fetchColumn();

        return $row;
    }

    protected function loadCustom(Field $field, array $row): mixed
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ivr_options WHERE ivr_id = ?');
        $stmt->execute([(int) $row['id']]);
        $options = [];
        foreach ($stmt->fetchAll() as $option) {
            $destination = Destination::fromRow($option, 'target');
            $options[$option['digit']] = [
                'choice' => $destination->choice(),
                'number' => (string) $destination->number,
            ];
        }

        return $options;
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        $choices = $request->inputArray('option');
        $numbers = $request->inputArray('option_number');
        $options = [];
        foreach (self::DIGITS as $digit) {
            $options[$digit] = ['choice' => $choices[$digit] ?? '', 'number' => $numbers[$digit] ?? ''];
        }

        return $options;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        if ($values['number'] !== null) {
            $values['number'] = (new InternalNumbers($this->pdo))
                ->assertFree((string) $values['number'], 'ivrs', $existing === null ? null : (int) $existing['id']);
        }
        if ($values['prompt_id'] !== null) {
            $values['prompt_id'] = (int) $values['prompt_id'];
        }
        // Tasten schon hier prüfen, damit Fehler vor dem Speichern auffallen
        $this->optionDestinations($request);

        return $values;
    }

    /**
     * @return array<string, Destination>
     */
    private function optionDestinations(Request $request): array
    {
        $choices = $request->inputArray('option');
        $numbers = $request->inputArray('option_number');
        $result = [];
        foreach (self::DIGITS as $digit) {
            $choice = (string) ($choices[$digit] ?? '');
            if ($choice === '' || $choice === 'none:') {
                continue;
            }
            try {
                $result[$digit] = Destination::fromInput($choice, (string) ($numbers[$digit] ?? ''), $this->pdo);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException(
                    t('Taste {digit}: {reason}', ['digit' => $digit, 'reason' => $e->getMessage()]),
                );
            }
        }

        return $result;
    }

    protected function saveCustom(Field $field, int $id, Request $request): void
    {
        $this->pdo->prepare('DELETE FROM ivr_options WHERE ivr_id = ?')->execute([$id]);
        $insert = $this->pdo->prepare(
            'INSERT INTO ivr_options (ivr_id, digit, target_type, target_id, target_number) VALUES (?, ?, ?, ?, ?)',
        );
        foreach ($this->optionDestinations($request) as $digit => $destination) {
            if ($destination->type === Destination::IVR && $destination->id === $id) {
                throw new InvalidArgumentException(
                    t('Taste {digit}: Ein Sprachmenü kann nicht auf sich selbst zeigen.', ['digit' => $digit]),
                );
            }
            $insert->execute([$id, $digit, $destination->type, $destination->id, $destination->number]);
        }
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::IVR, $id));
    }
}
