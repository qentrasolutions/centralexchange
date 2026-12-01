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
 * Klingelgruppen (F-ACD-02): alle gleichzeitig, nacheinander oder rotierend.
 */
final class RingGroupsModule extends Module
{
    public function path(): string
    {
        return '/ring-groups';
    }

    public function title(): string
    {
        return t('Klingelgruppen');
    }

    public function singular(): string
    {
        return t('Klingelgruppe');
    }

    public function table(): string
    {
        return 'ring_groups';
    }

    public function auditType(): string
    {
        return 'ring_group';
    }

    public function description(): string
    {
        return t(
            'Eine Nummer, die bei mehreren Nebenstellen klingelt. Meldet sich niemand, geht der Anruf an das Ziel bei '
                . 'Nichtmelden.',
        );
    }

    /**
     * @return array<string, string>
     */
    public static function strategies(): array
    {
        return [
            'ringall' => t('alle gleichzeitig'),
            'hunt' => t('nacheinander in fester Reihenfolge'),
            'rotate' => t('rotierend (der Nächste nach dem letzten Anruf zuerst)'),
        ];
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64),
            new Field('number', t('Interne Nummer'), required: true, max: 6),
            new Field('strategy', t('Klingeln'), 'select', options: self::strategies(), default: 'ringall'),
            new Field(
                'ring_seconds',
                t('Klingeldauer in Sekunden'),
                'number',
                default: '20',
                min: 5,
                max: 300,
                hint: t('Bei „nacheinander“ je Mitglied')
            ),
            new Field('cid_name_prefix', t('Namenszusatz für Anrufer'), max: 32, placeholder: t('z. B. Vertrieb: ')),
            new Field(
                'announce_prompt_id',
                t('Ansage vor dem Klingeln'),
                'select',
                options: PromptsModule::choices($this->pdo, 'prompt', t('– keine –')),
                nullable: true,
                hint: t('Anrufer hören die Ansage, danach klingelt die Gruppe.')
            ),
            new Field(
                'members',
                t('Mitglieder'),
                'members',
                options: ['table' => 'ring_group_members', 'key' => 'ring_group_id'],
                hint: t('Die Nummer bestimmt die Reihenfolge beim Klingeln nacheinander.')
            ),
            new Field('fallback', t('Ziel bei Nichtmelden'), 'destination'),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'strategy' => t('Klingeln'),
            'member_count' => t('Mitglieder'),
            'fallback' => t('Bei Nichtmelden'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ring_group_members WHERE ring_group_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = (new InternalNumbers($this->pdo))
            ->assertFree((string) $values['number'], 'ring_groups', $existing === null ? null : (int) $existing['id']);
        if ($this->memberInput($request, 'members') === []) {
            throw new InvalidArgumentException(t('Bitte mindestens ein Mitglied auswählen.'));
        }
        if (preg_match('/[;\[\]]/', (string) $values['cid_name_prefix'])) {
            throw new InvalidArgumentException(t('Der Namenszusatz enthält unzulässige Zeichen.'));
        }
        if (
            $existing !== null && $values['fallback_type'] === Destination::RING_GROUP
            && (int) $values['fallback_id'] === (int) $existing['id']
        ) {
            throw new InvalidArgumentException(t('Eine Klingelgruppe kann nicht auf sich selbst überlaufen.'));
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::RING_GROUP, $id));
    }
}
