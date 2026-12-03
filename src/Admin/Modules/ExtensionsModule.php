<?php

declare(strict_types=1);

namespace Cenx\Admin\Modules;

use Cenx\Admin\Field;
use Cenx\Admin\Module;
use Cenx\Auth\User;
use Cenx\Http\Request;
use Cenx\Settings\SettingsRepository;
use Cenx\Telephony\Destination;
use Cenx\Telephony\ExtensionNumber;
use Cenx\Telephony\FeatureCodes;
use Cenx\Telephony\InternalNumbers;
use Cenx\Telephony\SecretGenerator;
use InvalidArgumentException;

/**
 * Nebenstellen (F-TEL-01, F-TEL-05, F-TEL-06, F-TEL-08, F-VM-01, F-ADM-01).
 * SIP-Zugangsdaten werden immer erzeugt, nie eingegeben (NF-SEC-02).
 */
final class ExtensionsModule extends Module
{
    /** @var list<Field>|null */
    private ?array $fields = null;

    public function path(): string
    {
        return '/extensions';
    }

    public function title(): string
    {
        return t('Nebenstellen');
    }

    public function singular(): string
    {
        return t('Nebenstelle');
    }

    public function table(): string
    {
        return 'extensions';
    }

    public function auditType(): string
    {
        return 'extension';
    }

    public function description(): string
    {
        return t(
            'Jede Nebenstelle hat eine interne Nummer, eigene SIP-Zugangsdaten und bis zu drei Geräte gleichzeitig. '
                . 'Neue Nebenstellen dürfen höchstens ins Mobilnetz wählen.',
        );
    }

    protected function searchColumns(): array
    {
        return ['number', 'display_name', 'email'];
    }

    protected function orderBy(): string
    {
        return 'number';
    }

    /**
     * @return array<string, string>
     */
    public static function permissionLabels(): array
    {
        return [
            'internal' => t('nur intern'),
            'national' => t('Inland (Festnetz)'),
            'mobile' => t('Inland inkl. Mobilnetz'),
            'international' => t('Ausland'),
            'premium' => t('Mehrwertnummern'),
        ];
    }

    public function fields(): array
    {
        if ($this->fields !== null) {
            return $this->fields;
        }
        $users = ['' => t('– keinem Konto zugeordnet –')];
        foreach (
            $this->pdo->query(
                'SELECT id, username, display_name FROM users ORDER BY username',
            )->fetchAll() as $u
        ) {
            $users[(string) $u['id']] = trim(
                $u['username'] . ' ' . ($u['display_name'] !== '' ? '(' . $u['display_name'] . ')' : ''),
            );
        }
        $general = t('Allgemein');
        $phone = t('Telefonie');
        $voicemail = t('Voicemail');
        $forward = t('Umleitungen');

        return $this->fields = [
            new Field('number', t('Nummer'), required: true, max: 6, section: $general, hint: t('Interne Kurzwahl')),
            new Field('display_name', t('Name'), required: true, max: 128, section: $general),
            new Field(
                'email',
                t('E-Mail'),
                'email',
                max: 255,
                section: $general,
                nullable: true,
                hint: t('Für Sprachnachrichten und verpasste Anrufe per E-Mail (Einstellungen > E-Mail)')
            ),
            new Field(
                'missed_call_email',
                t('Verpasste Anrufe per E-Mail melden'),
                'checkbox',
                section: $general,
            ),
            new Field('user_id', t('Benutzerkonto'), 'select', options: $users, section: $general, nullable: true),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $general),
            new Field(
                'outbound_permission',
                t('Berechtigung nach außen'),
                'select',
                options: self::permissionLabels(),
                default: 'mobile',
                section: $phone,
                hint: t('Notrufe sind immer möglich.')
            ),
            new Field(
                'outbound_caller_id',
                t('Anrufer-ID ausgehend'),
                max: 32,
                section: $phone,
                nullable: true,
                placeholder: '+4312345678',
                hint: t('Leer = Standard des Trunks')
            ),
            new Field('caller_id_restricted', t('Rufnummer unterdrücken'), 'checkbox', section: $phone),
            new Field(
                'max_contacts',
                t('Geräte gleichzeitig'),
                'number',
                default: '3',
                min: 1,
                max: 10,
                section: $phone,
            ),
            new Field(
                'ring_timeout_seconds',
                t('Klingeldauer in Sekunden'),
                'number',
                default: '20',
                min: 5,
                max: 120,
                section: $phone
            ),
            new Field(
                'recording_enabled',
                t('Gespräche aufzeichnen'),
                'checkbox',
                section: $phone,
                hint: t('Nur mit Ansage bzw. Einwilligung (NF-DS-04)')
            ),
            new Field(
                'may_record_prompts',
                t('Ansagen per Telefon aufnehmen'),
                'checkbox',
                section: $phone,
                hint: t(
                    'Erlaubt die Kennziffer {code} (neue Ansage) bzw. {code} + Nr. (Ansage ersetzen).',
                    ['code' => $this->featureCode(FeatureCodes::PROMPT_RECORD)],
                )
            ),
            new Field('voicemail_enabled', t('Mailbox aktiv'), 'checkbox', default: '1', section: $voicemail),
            new Field(
                'voicemail_pin',
                t('Mailbox-PIN'),
                max: 12,
                section: $voicemail,
                nullable: true,
                hint: t('4 bis 12 Ziffern, leer = zufällig erzeugen')
            ),
            new Field('do_not_disturb', t('Nicht stören'), 'checkbox', section: $forward),
            new Field('forward_always', t('Sofort umleiten an'), max: 32, section: $forward, nullable: true),
            new Field('forward_busy', t('Bei besetzt an'), max: 32, section: $forward, nullable: true),
            new Field('forward_no_answer', t('Bei Nichtmelden an'), max: 32, section: $forward, nullable: true),
            new Field(
                'forward_unavailable',
                t('Bei Nichterreichbarkeit an'),
                max: 32,
                section: $forward,
                nullable: true,
                hint: t('Interne Nummer oder externe Nummer mit Amtsholung, z. B. 00664…')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'number' => t('Nummer'),
            'display_name' => t('Name'),
            'outbound_permission' => t('Berechtigung'),
            'forwarding' => t('Umleitung'),
            'voicemail_enabled' => t('Mailbox'),
            'enabled' => t('Aktiv'),
        ];
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'forwarding') {
            if ((int) $row['do_not_disturb'] === 1) {
                return t('Nicht stören');
            }

            return (string) ($row['forward_always'] ?? '') !== '' ? '→ ' . $row['forward_always'] : '';
        }

        return parent::cell($column, $row);
    }

    public function rowLinks(array $row, User $user): array
    {
        return $this->canEdit($user)
            ? [t('Zugangsdaten') => '/extensions/credentials?id=' . (int) $row['id']]
            : [];
    }

    public function headerLinks(User $user): array
    {
        $links = [t('CSV-Export') => '/extensions/export'];
        if ($this->canEdit($user)) {
            $links[t('CSV-Import')] = '/extensions/import';
        }

        return $links;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $number = (string) $values['number'];
        if ($existing === null || $existing['number'] !== $number) {
            $length = (int) (new SettingsRepository($this->pdo))->get('extension_length', '3');
            ExtensionNumber::validate($number, $length);
        }
        (new InternalNumbers($this->pdo))->assertFree(
            $number,
            'extensions',
            $existing === null ? null : (int) $existing['id'],
        );

        foreach (
            [
            'outbound_caller_id',
            'forward_always',
            'forward_busy',
            'forward_no_answer',
            'forward_unavailable',
            ] as $column
        ) {
            if ($values[$column] !== null) {
                $values[$column] = (string) preg_replace('/[\s\/()-]/', '', (string) $values[$column]);
                if (!preg_match('/^\+?[0-9]{2,32}$/', $values[$column])) {
                    throw new InvalidArgumentException(
                        t('Ungültige Rufnummer: {number}', ['number' => $values[$column]]),
                    );
                }
                if ($values[$column] === $number && $column !== 'outbound_caller_id') {
                    throw new InvalidArgumentException(t('Eine Nebenstelle kann nicht auf sich selbst umleiten.'));
                }
            }
        }
        if ($values['voicemail_pin'] !== null && !preg_match('/^[0-9]{4,12}$/', (string) $values['voicemail_pin'])) {
            throw new InvalidArgumentException(t('Die Mailbox-PIN besteht aus 4 bis 12 Ziffern.'));
        }
        if ($values['voicemail_pin'] === null) {
            $values['voicemail_pin'] = $existing['voicemail_pin'] ?? null
                ?: str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        }
        if ($values['user_id'] !== null) {
            $values['user_id'] = (int) $values['user_id'];
        }
        if ($existing === null) {
            // Zufälliger Benutzername statt der Kurzwahl: SIP-Scanner probieren zuerst 100, 101 …
            $values['sip_username'] = $number . '-' . strtolower(substr(SecretGenerator::generate(16), 0, 6));
            $values['sip_secret'] = SecretGenerator::generate();
        }

        return $values;
    }

    protected function assertDeletable(int $id): void
    {
        self::failIfUsed(Destination::usages($this->pdo, Destination::EXTENSION, $id));
    }

    public function auditValues(array $row): array
    {
        unset($row['sip_secret'], $row['voicemail_pin']);

        return parent::auditValues($row);
    }

    /**
     * Neues SIP-Passwort (z. B. nach Verlust eines Geräts).
     */
    public function regenerateSecret(int $id): void
    {
        $this->pdo->prepare('UPDATE extensions SET sip_secret = ? WHERE id = ?')
            ->execute([SecretGenerator::generate(), $id]);
    }
}
