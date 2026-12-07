<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\User;
use Tx9\Http\Request;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\Destination;
use Tx9\Telephony\ExtensionNumber;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\Codecs;
use Tx9\Telephony\FollowMe;
use Tx9\Telephony\InternalNumbers;
use Tx9\Telephony\SecretGenerator;
use Tx9\Telephony\SpyMode;
use InvalidArgumentException;
use PDO;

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
        $followMe = t('Follow Me');
        $spy = t('Mithören, Flüstern, Aufschalten');
        $codecSection = t('Codecs');
        $codecHint = fn (string $type): string => t(
            'Leer = Vorgabe aus Einstellungen > Codecs ({codecs}). Kürzel in Reihenfolge, z. B. g729,alaw. '
                . 'Möglich: opus, g722, alaw, ulaw, g729, gsm, ilbc.',
            ['codecs' => Codecs::labels($this->codecDefaults()->forType($type))],
        );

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
            new Field(
                'followme_enabled',
                t('Follow Me aktiv'),
                'checkbox',
                section: $followMe,
                hint: t(
                    'Mit {code} lässt es sich am Telefon vorübergehend aus- und wieder einschalten. '
                        . '„Sofort umleiten“ und „Nicht stören“ haben Vorrang.',
                    ['code' => $this->featureCode(FeatureCodes::FOLLOWME_TOGGLE)],
                )
            ),
            new Field(
                'followme_strategy',
                t('Ziele klingeln'),
                'select',
                options: FollowMe::strategies(),
                default: FollowMe::SEQUENTIAL,
                section: $followMe,
                hint: t('Nacheinander: erst die eigenen Geräte (Klingeldauer oben), dann jedes Ziel der Reihe nach.')
            ),
            new Field(
                'followme_confirm',
                t('Externe Ziele nehmen mit Taste 1 an'),
                'checkbox',
                default: '1',
                section: $followMe,
                hint: t('Verhindert, dass die Mailbox eines Handys den Anruf annimmt.')
            ),
            new Field('followme', t('Follow-Me-Ziele'), 'custom', section: $followMe, partial: 'followme'),
            new Field(
                'codecs',
                t('Tischtelefon'),
                max: 100,
                section: $codecSection,
                nullable: true,
                placeholder: implode(',', $this->codecDefaults()->forType(Codecs::DESK)),
                hint: $codecHint(Codecs::DESK),
            ),
            new Field(
                'mobile_codecs',
                t('Smartphone-App'),
                max: 100,
                section: $codecSection,
                nullable: true,
                placeholder: implode(',', $this->codecDefaults()->forType(Codecs::MOBILE)),
                hint: $codecHint(Codecs::MOBILE),
            ),
            new Field(
                'spy_mode',
                t('Darf bei anderen'),
                'select',
                options: SpyMode::options(),
                default: SpyMode::None->value,
                section: $spy,
                hint: t(
                    'Am Telefon: {listen} (mithören), {whisper} (flüstern) oder {barge} (aufschalten) + Nebenstelle. '
                        . 'Im Webclient über die Team-Ansicht.',
                    [
                        'listen' => $this->featureCode(FeatureCodes::SPY_LISTEN),
                        'whisper' => $this->featureCode(FeatureCodes::SPY_WHISPER),
                        'barge' => $this->featureCode(FeatureCodes::SPY_BARGE),
                    ],
                )
            ),
            new Field('spy_all', t('bei allen Nebenstellen'), 'checkbox', section: $spy),
            new Field(
                'spy_targets',
                t('bei diesen Nebenstellen'),
                'members',
                options: ['table' => 'extension_spy_targets', 'key' => 'supervisor_id'],
                section: $spy,
            ),
            new Field(
                'spy_groups',
                t('bei allen Mitgliedern dieser Gruppen'),
                'custom',
                section: $spy,
                partial: 'group-checklist',
                hint: t('Gilt auch für Nebenstellen, die später in die Gruppe kommen.'),
            ),
            new Field(
                'spy_protected',
                t('Diese Nebenstelle darf niemand mithören'),
                'checkbox',
                section: $spy,
                hint: t('Z. B. Betriebsrat oder Geschäftsführung. Gilt auch für Teamleitungen mit „alle“.')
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
        FollowMe::parse(
            $request->inputArray('followme_number'),
            $request->inputArray('followme_seconds'),
            $number,
        );
        if ($values['user_id'] !== null) {
            $values['user_id'] = (int) $values['user_id'];
        }
        foreach (['codecs', 'mobile_codecs'] as $column) {
            if ($values[$column] !== null) {
                $values[$column] = implode(',', Codecs::parse((string) $values[$column], allowEmpty: true)) ?: null;
            }
        }
        if ($existing === null) {
            // Zufälliger Benutzername statt der Kurzwahl: SIP-Scanner probieren zuerst 100, 101 …
            $values['sip_username'] = $number . '-' . strtolower(substr(SecretGenerator::generate(16), 0, 6));
            $values['sip_secret'] = SecretGenerator::generate();
        }

        return $values;
    }

    private ?Codecs $codecDefaults = null;

    /** Codec-Vorgaben der Anlage, als Platzhalter und Hinweis im Formular */
    private function codecDefaults(): Codecs
    {
        return $this->codecDefaults ??= Codecs::fromSettings((new SettingsRepository($this->pdo))->all());
    }

    // ----------------------------------------------- Follow Me und Gruppen

    protected function loadCustom(Field $field, array $row): mixed
    {
        if ($field->name === 'followme') {
            return FollowMe::load($this->pdo, (int) $row['id']);
        }
        $stmt = $this->pdo->prepare('SELECT group_id FROM extension_spy_groups WHERE supervisor_id = ?');
        $stmt->execute([(int) $row['id']]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    protected function customInput(Field $field, Request $request): mixed
    {
        if ($field->name === 'followme') {
            $seconds = $request->inputArray('followme_seconds');
            $entries = [];
            foreach ($request->inputArray('followme_number') as $i => $number) {
                $entries[] = ['number' => (string) $number, 'ring_seconds' => (string) ($seconds[$i] ?? '')];
            }

            return $entries;
        }

        return array_values(array_unique(array_map('intval', $request->inputArray($field->name))));
    }

    protected function saveCustom(Field $field, int $id, Request $request): void
    {
        if ($field->name === 'followme') {
            FollowMe::save($this->pdo, $id, FollowMe::parse(
                $request->inputArray('followme_number'),
                $request->inputArray('followme_seconds'),
                (string) $this->find($id)['number'],
            ));

            return;
        }
        $this->pdo->prepare('DELETE FROM extension_spy_groups WHERE supervisor_id = ?')->execute([$id]);
        $groups = $this->groupChoices();
        $insert = $this->pdo->prepare('INSERT INTO extension_spy_groups (supervisor_id, group_id) VALUES (?, ?)');
        foreach ($this->customInput($field, $request) as $groupId) {
            if (isset($groups[$groupId])) {
                $insert->execute([$id, $groupId]);
            }
        }
    }

    /**
     * @return array<int, string> Gruppen-ID => Name
     */
    public function groupChoices(): array
    {
        $groups = [];
        foreach ($this->pdo->query('SELECT id, name FROM extension_groups ORDER BY name')->fetchAll() as $row) {
            $groups[(int) $row['id']] = (string) $row['name'];
        }

        return $groups;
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
