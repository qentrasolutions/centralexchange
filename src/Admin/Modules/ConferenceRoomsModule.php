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
 * Audio-Konferenzräume (ConfBridge): eine interne Nummer, optional mit
 * Teilnehmer- und Moderatoren-PIN. Moderatoren-Nebenstellen kommen ohne PIN
 * als Moderator hinein und können im Webclient stummschalten, entfernen,
 * sperren und einladen. Als Ziel auch von außen erreichbar (eingehende Regel,
 * Sprachmenü).
 */
final class ConferenceRoomsModule extends Module
{
    public function path(): string
    {
        return '/conferences';
    }

    public function title(): string
    {
        return t('Konferenzräume');
    }

    public function singular(): string
    {
        return t('Konferenzraum');
    }

    public function table(): string
    {
        return 'conference_rooms';
    }

    public function auditType(): string
    {
        return 'conference_room';
    }

    public function description(): string
    {
        return t(
            'Telefonkonferenzen: Alle wählen die Nummer des Raums und geben die PIN ein. Moderatoren steuern die '
                . 'Konferenz am Telefon (Taste * für das Menü) oder im Webclient. Von außen erreichbar als Ziel '
                . 'einer eingehenden Regel oder eines Sprachmenüs.',
        );
    }

    public function fields(): array
    {
        $general = t('Allgemein');
        $access = t('Zugang');

        return [
            new Field('name', t('Name'), required: true, max: 64, section: $general),
            new Field('number', t('Interne Nummer'), required: true, max: 6, placeholder: '800', section: $general),
            new Field(
                'max_members',
                t('Höchstens Teilnehmer'),
                'number',
                default: '20',
                min: 2,
                max: 200,
                section: $general
            ),
            new Field(
                'announce_count',
                t('Anzahl der Teilnehmer ansagen'),
                'checkbox',
                default: '1',
                section: $general
            ),
            new Field(
                'music_when_alone',
                t('Wartemusik, solange man allein ist'),
                'checkbox',
                default: '1',
                section: $general
            ),
            new Field(
                'pin',
                t('Teilnehmer-PIN'),
                max: 12,
                section: $access,
                hint: t('Nur Ziffern. Leer = ohne PIN.')
            ),
            new Field(
                'moderator_pin',
                t('Moderatoren-PIN'),
                max: 12,
                section: $access,
                hint: t('Nur Ziffern. Wer sie eingibt, ist Moderator.')
            ),
            new Field(
                'members',
                t('Moderatoren'),
                'members',
                options: ['table' => 'conference_moderators', 'key' => 'room_id'],
                section: $access,
                hint: t('Diese Nebenstellen kommen ohne PIN als Moderator hinein.')
            ),
            new Field(
                'wait_for_moderator',
                t('Teilnehmer warten auf einen Moderator'),
                'checkbox',
                section: $access
            ),
            new Field(
                'end_with_moderator',
                t('Konferenz endet, wenn der letzte Moderator geht'),
                'checkbox',
                section: $access
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'protection' => t('Zugang'),
            'moderator_count' => t('Moderatoren'),
            'max_members' => t('Höchstens'),
        ];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM conference_moderators WHERE room_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['moderator_count'] = (string) $stmt->fetchColumn();
        $row['protection'] = (string) $row['pin'] === '' ? t('ohne PIN') : t('mit PIN');

        return $row;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $values['number'] = (new InternalNumbers($this->pdo))->assertFree(
            (string) $values['number'],
            'conference_rooms',
            $existing === null ? null : (int) $existing['id'],
        );
        foreach (['pin' => t('Teilnehmer-PIN'), 'moderator_pin' => t('Moderatoren-PIN')] as $column => $label) {
            $values[$column] = (string) ($values[$column] ?? '');
            if ($values[$column] !== '' && !preg_match('/^[0-9]{1,12}$/', $values[$column])) {
                throw new InvalidArgumentException(t('„{field}“ darf nur Ziffern enthalten.', ['field' => $label]));
            }
        }
        if ($values['pin'] !== '' && $values['pin'] === $values['moderator_pin']) {
            throw new InvalidArgumentException(t('Teilnehmer-PIN und Moderatoren-PIN müssen verschieden sein.'));
        }
        $hasModerator = $values['moderator_pin'] !== '' || $this->memberInput($request, 'members') !== [];
        if ((int) $values['wait_for_moderator'] === 1 && !$hasModerator) {
            throw new InvalidArgumentException(t(
                'Teilnehmer können nur auf einen Moderator warten, wenn es eine Moderatoren-PIN oder '
                    . 'Moderatoren-Nebenstellen gibt.',
            ));
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::CONFERENCE, $id));
    }

    /**
     * PINs stehen nicht im Revisionsprotokoll.
     */
    public function auditValues(array $row): array
    {
        $row = parent::auditValues($row);
        foreach (['pin', 'moderator_pin'] as $column) {
            if (isset($row[$column]) && $row[$column] !== '') {
                $row[$column] = '***';
            }
        }

        return $row;
    }
}
