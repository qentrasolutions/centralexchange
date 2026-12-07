<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Http\Request;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\InternalNumbers;
use Tx9\Telephony\Paging;
use InvalidArgumentException;

/**
 * Durchsage-Gruppen (Paging, F-TEL-12, Lastenheft M-PTT-01): Wer die Nummer
 * der Gruppe wählt, spricht über die Lautsprecher aller Mitglieder. Unicast
 * ruft jedes Gerät mit Auto-Answer an, Multicast sendet einmal ins LAN, die
 * Tischtelefone hören per Provisionierung auf der Adresse mit.
 */
final class PagingModule extends Module
{
    public function path(): string
    {
        return '/paging';
    }

    public function title(): string
    {
        return t('Durchsagen');
    }

    public function singular(): string
    {
        return t('Durchsage-Gruppe');
    }

    public function table(): string
    {
        return 'paging_groups';
    }

    public function auditType(): string
    {
        return 'paging_group';
    }

    protected function orderBy(): string
    {
        return 'priority, name';
    }

    public function description(): string
    {
        return t(
            'Nummer der Gruppe wählen und sprechen: Die Telefone der Mitglieder nehmen automatisch mit '
                . 'Lautsprecher ab. Gegensprechen mit einer einzelnen Nebenstelle über {code} + Nebenstelle.',
            ['code' => $this->featureCode(FeatureCodes::INTERCOM)],
        );
    }

    public function fields(): array
    {
        $general = t('Allgemein');
        $multicast = t('Multicast');
        $people = t('Mitglieder');

        return [
            new Field(
                'name',
                t('Name'),
                required: true,
                max: 64,
                placeholder: t('z. B. Alle Telefone'),
                section: $general
            ),
            new Field(
                'number',
                t('Nummer der Gruppe'),
                required: true,
                max: 6,
                placeholder: '800',
                section: $general,
                hint: t('Diese Nummer wählen, um die Durchsage zu starten.')
            ),
            new Field(
                'mode',
                t('Strategie'),
                'select',
                options: Paging::modes(),
                default: Paging::UNICAST,
                section: $general,
                hint: t('Multicast nur, wenn Anlage und Telefone im selben Netz sind.')
            ),
            new Field(
                'duplex',
                t('Gegensprechen: Mitglieder dürfen antworten'),
                'checkbox',
                default: '0',
                section: $general,
                hint: t('Nur bei Unicast. Sonst hören die Mitglieder nur zu.')
            ),
            new Field('tone', t('Hinweiston vor der Durchsage'), 'checkbox', default: '1', section: $general),
            new Field(
                'skip_busy',
                t('Geräte im Gespräch auslassen'),
                'checkbox',
                default: '1',
                section: $general
            ),
            new Field(
                'max_seconds',
                t('Höchstdauer in Sekunden'),
                'number',
                default: '120',
                min: 10,
                max: 3600,
                section: $general
            ),
            new Field(
                'priority',
                t('Priorität'),
                'number',
                default: '5',
                min: 1,
                max: 10,
                section: $general,
                hint: t('1 = höchste. Bestimmt die Reihenfolge der Multicast-Kanäle am Telefon.')
            ),
            new Field(
                'members',
                t('Mitglieder (hören die Durchsage)'),
                'members',
                options: ['table' => 'paging_group_members', 'key' => 'paging_group_id', 'ordered' => false],
                section: $people,
            ),
            new Field(
                'senders',
                t('Wer darf durchsagen'),
                'members',
                options: ['table' => 'paging_group_senders', 'key' => 'paging_group_id', 'ordered' => false],
                section: $people,
                hint: t('Keine Auswahl = alle Nebenstellen.')
            ),
            new Field(
                'multicast_address',
                t('Multicast-Adresse'),
                max: 15,
                nullable: true,
                placeholder: '239.255.10.1',
                section: $multicast,
                hint: t(
                    'Bereich 224.0.1.0 bis 239.255.255.255, empfohlen 239.x.x.x. Telefone übernehmen sie beim '
                        . 'nächsten Abruf ihrer Konfiguration.',
                )
            ),
            new Field(
                'multicast_port',
                t('Multicast-Port'),
                'number',
                min: 1024,
                max: 65534,
                nullable: true,
                placeholder: '10000',
                section: $multicast,
                hint: t('Gerade Zahl, je Gruppe eine eigene Adresse oder ein eigener Port.')
            ),
            new Field('codec', t('Codec'), 'select', options: Paging::codecs(), default: 'g722', section: $multicast),
            new Field(
                'include_soft',
                t('Webclient und Smartphones zusätzlich anrufen'),
                'checkbox',
                default: '1',
                section: $multicast,
                hint: t('Browser und Apps empfangen kein Multicast und bekommen die Durchsage als Anruf.')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'mode' => t('Strategie'),
            'member_count' => t('Mitglieder'),
            'priority' => t('Priorität'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM paging_group_members WHERE paging_group_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();
        $row['mode'] = Paging::modes()[(string) $row['mode']] ?? (string) $row['mode'];
        if ((string) ($row['multicast_address'] ?? '') !== '') {
            $row['mode'] .= ' (' . $row['multicast_address'] . ':' . (int) $row['multicast_port'] . ')';
        }

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $own = $existing === null ? null : (int) $existing['id'];
        $values['number'] = (new InternalNumbers($this->pdo))
            ->assertFree((string) $values['number'], 'paging_groups', $own);
        if ($this->memberInput($request, 'members') === []) {
            throw new InvalidArgumentException(t('Bitte mindestens ein Mitglied auswählen.'));
        }
        if ($values['mode'] !== Paging::MULTICAST) {
            $values['multicast_address'] = null;
            $values['multicast_port'] = null;

            return $values;
        }
        $values['duplex'] = 0; // Multicast geht nur in eine Richtung
        if ($values['multicast_address'] === null || $values['multicast_port'] === null) {
            throw new InvalidArgumentException(t('Für Multicast bitte Adresse und Port angeben.'));
        }
        $values['multicast_address'] = Paging::assertMulticastAddress((string) $values['multicast_address']);
        if ((int) $values['multicast_port'] % 2 !== 0) {
            throw new InvalidArgumentException(t('Der Multicast-Port muss eine gerade Zahl sein (RTP).'));
        }
        $stmt = $this->pdo->prepare(
            'SELECT name FROM paging_groups WHERE multicast_address = ? AND multicast_port = ? AND id <> ?',
        );
        $stmt->execute([$values['multicast_address'], (int) $values['multicast_port'], $own ?? 0]);
        $taken = $stmt->fetchColumn();
        if ($taken !== false) {
            throw new InvalidArgumentException(t(
                'Adresse und Port verwendet schon „{name}“.',
                ['name' => (string) $taken],
            ));
        }

        return $values;
    }
}
