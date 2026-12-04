<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Telephony\FeatureCodes;

/**
 * Gruppen bzw. Abteilungen: Heranholen innerhalb der Gruppe per Funktionscode (Standard *8, F-TEL-09).
 * Durchsagen haben eigene Gruppen (PagingModule).
 */
final class GroupsModule extends Module
{
    public function path(): string
    {
        return '/groups';
    }

    public function title(): string
    {
        return t('Gruppen');
    }

    public function singular(): string
    {
        return t('Gruppe');
    }

    public function table(): string
    {
        return 'extension_groups';
    }

    public function auditType(): string
    {
        return 'group';
    }

    public function description(): string
    {
        return t(
            'Abteilungen und Teams. Mitglieder können Anrufe füreinander mit {code} heranholen. '
                . 'Durchsagen an mehrere Telefone richten Sie unter „Durchsagen“ ein.',
            ['code' => $this->featureCode(FeatureCodes::PICKUP)],
        );
    }

    public function fields(): array
    {
        return [
            new Field('name', t('Name'), required: true, max: 64),
            new Field('description', t('Beschreibung'), max: 255),
            new Field(
                'pickup_enabled',
                t('Heranholen mit {code} erlauben', ['code' => $this->featureCode(FeatureCodes::PICKUP)]),
                'checkbox',
                default: '1',
            ),
            new Field(
                'members',
                t('Mitglieder'),
                'members',
                options: ['table' => 'extension_group_members', 'key' => 'group_id']
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'description' => t('Beschreibung'),
            'member_count' => t('Mitglieder'),
            'pickup_enabled' => t('Heranholen'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM extension_group_members WHERE group_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();

        return $row;
    }
}
