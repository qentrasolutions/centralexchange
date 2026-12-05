<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Fax\FaxSettings;
use Cenx\Http\Request;
use Cenx\Mail\MailSettings;
use Cenx\Telephony\Destination;
use Cenx\Telephony\InternalNumbers;
use InvalidArgumentException;

/**
 * Faxboxen: Faxeingang mit Absenderkennung, Zustellung als PDF per E-Mail und
 * im Webclient der Mitglieder, Versand aus dem Webclient und per Mail-to-Fax.
 * Rufnummern erreichen eine Box als Ziel einer eingehenden Regel.
 */
final class FaxBoxesModule extends Module
{
    public function path(): string
    {
        return '/fax';
    }

    public function title(): string
    {
        return t('Fax');
    }

    public function singular(): string
    {
        return t('Faxbox');
    }

    public function table(): string
    {
        return 'fax_boxes';
    }

    public function auditType(): string
    {
        return 'fax_box';
    }

    public function description(): string
    {
        return t(
            'Eine Faxbox empfängt Faxe, wenn eine eingehende Regel sie als Ziel hat, und schickt sie als PDF '
                . 'per E-Mail. Mitglieder sehen die Faxe im Webclient und senden von dort PDF-Dateien als Fax.',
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
        return [
            '/fax' => t('Faxboxen'),
            '/fax/journal' => t('Faxjournal'),
            '/fax/settings' => t('Einstellungen'),
        ];
    }

    public function fields(): array
    {
        $general = t('Allgemein');
        $sending = t('Senden');
        $people = t('Mitglieder');

        return [
            new Field(
                'name',
                t('Name'),
                required: true,
                max: 64,
                placeholder: t('z. B. Buchhaltung'),
                section: $general,
            ),
            new Field(
                'number',
                t('Interne Nummer'),
                max: 6,
                nullable: true,
                placeholder: '790',
                section: $general,
                hint: t('Optional, z. B. für ein Faxgerät am Analogadapter. Von außen über eine eingehende Regel.'),
            ),
            new Field(
                'station_id',
                t('Absenderkennung'),
                max: 20,
                placeholder: '+43 1 2345678',
                section: $general,
                hint: t(
                    'Erscheint bei der Gegenstelle (CSID/TSI), meist die eigene Faxnummer. Ziffern, + und Leerzeichen.',
                ),
            ),
            new Field(
                'email',
                t('PDF an diese E-Mail-Adressen'),
                'textarea',
                max: 500,
                placeholder: 'buchhaltung@example.at',
                section: $general,
                hint: t('Mehrere Adressen durch Komma trennen. Versand über Einstellungen > E-Mail.'),
            ),
            new Field(
                'notify_members',
                t('PDF auch an die E-Mail-Adressen der Mitglieder'),
                'checkbox',
                default: '0',
                section: $general,
            ),
            new Field(
                'may_send',
                t('Mitglieder dürfen aus dieser Box senden'),
                'checkbox',
                default: '1',
                section: $sending,
            ),
            new Field(
                'header',
                t('Kopfzeile'),
                max: 50,
                placeholder: t('z. B. Muster GmbH'),
                section: $sending,
                hint: t('Steht oben auf jeder gesendeten Seite. Umlaute werden umschrieben.'),
            ),
            new Field(
                'caller_id',
                t('Rufnummer beim Senden'),
                max: 32,
                nullable: true,
                placeholder: '+4312345678',
                section: $sending,
                hint: t('Leer = Standard-Rufnummer des Trunks.'),
            ),
            new Field(
                'permission',
                t('Berechtigung nach außen'),
                'select',
                options: ExtensionsModule::permissionLabels(),
                default: 'national',
                section: $sending,
            ),
            new Field(
                'members',
                t('Mitglieder (sehen die Faxe im Webclient)'),
                'members',
                options: ['table' => 'fax_box_members', 'key' => 'fax_box_id'],
                section: $people,
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'name' => t('Name'),
            'number' => t('Nummer'),
            'station_id' => t('Absenderkennung'),
            'email' => t('E-Mail'),
            'member_count' => t('Mitglieder'),
            'unseen' => t('Neue Faxe'),
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'number', 'station_id', 'email'];
    }

    protected function decorate(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM fax_box_members WHERE fax_box_id = ?');
        $stmt->execute([(int) $row['id']]);
        $row['member_count'] = (string) $stmt->fetchColumn();
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM fax_jobs WHERE box_id = ? AND direction = 'in' AND status = 'received' AND seen = 0",
        );
        $stmt->execute([(int) $row['id']]);
        $row['unseen'] = (string) $stmt->fetchColumn();

        return $row;
    }

    public function rowLinks(array $row, \Cenx\Auth\User $user): array
    {
        return [t('Faxjournal') => '/fax/journal?box=' . (int) $row['id']];
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $own = $existing === null ? null : (int) $existing['id'];
        if ($values['number'] !== null && $values['number'] !== '') {
            $values['number'] = (new InternalNumbers($this->pdo))
                ->assertFree((string) $values['number'], 'fax_boxes', $own);
        } else {
            $values['number'] = null;
        }
        $values['station_id'] = FaxSettings::stationId((string) ($values['station_id'] ?? ''));
        $values['header'] = FaxSettings::headerText((string) ($values['header'] ?? ''));
        $addresses = MailSettings::parseRecipients((string) ($values['email'] ?? ''));
        foreach ($addresses as $address) {
            if (!MailSettings::isAddress($address)) {
                throw new InvalidArgumentException(t('Ungültige E-Mail-Adresse: {value}', ['value' => $address]));
            }
        }
        $values['email'] = implode(', ', $addresses);
        if ($values['caller_id'] !== null && $values['caller_id'] !== '') {
            $cid = (string) preg_replace('/[\s\/-]/', '', (string) $values['caller_id']);
            if (!preg_match('/^\+?[0-9]{3,20}$/', $cid)) {
                throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $cid]));
            }
            $values['caller_id'] = $cid;
        } else {
            $values['caller_id'] = null;
        }
        if ($this->memberInput($request, 'members') === [] && $addresses === []) {
            throw new InvalidArgumentException(t(
                'Bitte Mitglieder oder eine E-Mail-Adresse angeben, sonst kommt kein Fax an.',
            ));
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::FAX, $id));
    }
}
