<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Http\Request;
use Tx9\Webclient\Chat;
use InvalidArgumentException;

/**
 * Feste Gruppenchats im Webclient (Gruppen > Gruppenchats): für alle Konten
 * oder eine Abteilung. Die Mitglieder ergeben sich laufend aus der Zielgruppe
 * (Chat::syncChannels); Benutzer können diese Chats nicht verlassen oder
 * umbenennen. Eigene Gruppenchats legen Benutzer weiterhin selbst an.
 */
final class ChatGroupsModule extends Module
{
    public function path(): string
    {
        return '/chat-groups';
    }

    public function title(): string
    {
        return t('Gruppenchats');
    }

    public function singular(): string
    {
        return t('Gruppenchat');
    }

    public function table(): string
    {
        return 'chat_channels';
    }

    public function auditType(): string
    {
        return 'chat_group';
    }

    public function affectsAsterisk(): bool
    {
        return false;
    }

    public function tabs(): array
    {
        return GroupsModule::sectionTabs();
    }

    public function description(): string
    {
        return t(
            'Feste Gruppenchats im Webclient, z. B. „Alle“ oder je Abteilung. Wer dazugehört, ergibt sich von '
                . 'selbst: alle aktiven Benutzer oder die Mitglieder einer Gruppe (Nebenstelle in der Gruppe oder '
                . 'Feld „Abteilung“ im Benutzerkonto gleich dem Gruppennamen). Benutzer können feste Gruppenchats '
                . 'stumm schalten, aber nicht verlassen. Eigene Gruppenchats legen Benutzer im Webclient selbst an.',
        );
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 100, placeholder: t('z. B. Alle oder Vertrieb')),
            new Field('description', t('Beschreibung'), max: 255, hint: t('Steht im Webclient unter dem Namen.')),
            new Field(
                'audience',
                t('Mitglieder'),
                'select',
                options: ['all' => t('Alle Benutzer'), 'group' => t('Mitglieder einer Gruppe (Abteilung)')],
                default: 'all',
            ),
            new Field(
                'group_id',
                t('Gruppe'),
                'select',
                options: ['' => t('– bitte wählen –')] + $this->groupChoices(),
                nullable: true,
                hint: t('Nur bei „Mitglieder einer Gruppe“.'),
            ),
            new Field(
                'announce',
                t('Nur Administratoren und Teamleitungen schreiben (Ankündigungen)'),
                'checkbox',
                default: '0',
                hint: t('Alle anderen können nur lesen.'),
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'audience_label' => t('Mitglieder'),
            'member_count' => t('Personen'),
            'announce' => t('Nur Ankündigungen'),
        ];
    }

    protected function decorate(array $row): array
    {
        if ($row['audience'] === 'all') {
            $row['audience_label'] = t('Alle Benutzer');
        } else {
            $groups = $this->groupChoices();
            $row['audience_label'] = $row['group_id'] === null
                ? t('Gruppe gelöscht')
                : t('Gruppe {name}', ['name' => $groups[(string) $row['group_id']] ?? '']);
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(m.user_id) FROM chat_conversations c'
            . ' LEFT JOIN chat_members m ON m.conversation_id = c.id WHERE c.channel_id = ?',
        );
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) (int) $stmt->fetchColumn();

        return $row;
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'audience_label' || $column === 'member_count') {
            return (string) ($row[$column] ?? '');
        }

        return parent::cell($column, $row);
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        if (($values['audience'] ?? 'all') === 'group') {
            if (($values['group_id'] ?? null) === null) {
                throw new InvalidArgumentException(t('Bitte eine Gruppe auswählen.'));
            }
        } else {
            $values['group_id'] = null;
        }

        return $values;
    }

    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
        (new Chat($this->pdo))->syncChannels($id, $this->actor?->id);
    }

    /**
     * @return array<string, string> ID => Name
     */
    private function groupChoices(): array
    {
        $choices = [];
        foreach ($this->pdo->query('SELECT id, name FROM extension_groups ORDER BY name')->fetchAll() as $g) {
            $choices[(string) $g['id']] = (string) $g['name'];
        }

        return $choices;
    }
}
