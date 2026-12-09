<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Auth\Role;
use Tx9\Auth\User;
use Tx9\Auth\UserProfile;
use Tx9\Http\Request;
use Tx9\Settings\SettingsRepository;
use Tx9\Telephony\Destination;
use Tx9\Telephony\ExtensionNumber;
use Tx9\Telephony\FeatureCodes;
use Tx9\Telephony\Codecs;
use Tx9\Telephony\FollowMe;
use Tx9\Telephony\InternalNumbers;
use Tx9\Telephony\MobileDevices;
use Tx9\Telephony\SecretGenerator;
use Tx9\Telephony\SpyMode;
use InvalidArgumentException;
use PDO;

/**
 * Benutzer und Nebenstellen (F-TEL-01, F-TEL-05, F-TEL-06, F-TEL-08, F-VM-01,
 * F-ADM-01, F-ADM-03) in einer Ansicht: Die Nebenstelle ist der Benutzer, das
 * zugeordnete Benutzerkonto ist sein Web-Zugang (Webclient, App, je nach Rolle
 * Admin-Webinterface). Konten ohne Nebenstelle (reine Admins) und Nebenstellen
 * ohne Konto (Flur, Lager) bleiben möglich. Kontodaten ändern nur
 * Systemadministratoren, wie unter Benutzerkonten.
 * SIP-Zugangsdaten werden immer erzeugt, nie eingegeben (NF-SEC-02).
 */
final class ExtensionsModule extends Module
{
    /** Auswahl „neues Konto anlegen“ im Feld account */
    public const NEW_ACCOUNT = 'new';

    /** Spalten des Kontos, die das Formular bearbeitet (außer Name, E-Mail, Passwort) */
    private const PROFILE_COLUMNS = [
        'first_name' => 64,
        'last_name' => 64,
        'phone_mobile' => 32,
        'phone_business' => 32,
        'company' => 128,
        'department' => 64,
        'position' => 64,
        'location' => 64,
    ];

    /** @var list<Field>|null */
    private ?array $fields = null;

    /** Geprüfte Kontodaten zwischen check() und afterSave() */
    private ?array $pendingAccount = null;

    public function path(): string
    {
        return '/extensions';
    }

    public function title(): string
    {
        return t('Benutzer und Nebenstellen');
    }

    public function singular(): string
    {
        return t('Benutzer');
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
            'Jeder Benutzer ist eine Nebenstelle mit interner Nummer, eigenen SIP-Zugangsdaten und bis zu drei '
                . 'Geräten gleichzeitig, auf Wunsch mit Konto für Webclient und App. Neue Nebenstellen dürfen '
                . 'höchstens ins Mobilnetz wählen.',
        );
    }

    public function tabs(): array
    {
        return self::listTabs();
    }

    /**
     * Reiter über den Listen „Benutzer“ und „Anmeldekonten“.
     *
     * @return array<string, string>
     */
    public static function listTabs(): array
    {
        return ['/extensions' => t('Benutzer und Nebenstellen'), '/users' => t('Anmeldekonten')];
    }

    /**
     * Überschrift eines Abschnitts; der Schlüssel ordnet ihn einem Reiter zu.
     */
    private static function section(string $key): string
    {
        return match ($key) {
            'info' => t('Benutzerinformationen'),
            'web' => t('Web-Zugang'),
            'profile' => t('Profil'),
            'dids' => t('Durchwahlen'),
            'qr' => t('Smartphone verbinden'),
            'voicemail' => t('Mailbox'),
            'forward' => t('Umleitungen'),
            'followme' => t('Follow Me'),
            'devices' => t('Telefone und Smartphones'),
            'codecs' => t('Codecs'),
            'options' => t('Telefonie'),
            'account_rights' => t('Konto'),
            'rights' => t('Berechtigungen'),
            'spy' => t('Mithören, Flüstern, Aufschalten'),
            default => $key,
        };
    }

    public function formTabs(): array
    {
        return [
            'allgemein' => t('Allgemein'),
            'mailbox' => t('Mailbox'),
            'weiterleitung' => t('Weiterleitung'),
            'telefone' => t('Telefone'),
            'optionen' => t('Optionen'),
            'rechte' => t('Rechte'),
        ];
    }

    public function sectionTab(string $section): string
    {
        $tabs = [
            'mailbox' => ['voicemail'],
            'weiterleitung' => ['forward', 'followme'],
            'telefone' => ['devices', 'codecs'],
            'optionen' => ['options'],
            'rechte' => ['account_rights', 'rights', 'spy'],
        ];
        foreach ($tabs as $tab => $keys) {
            foreach ($keys as $key) {
                if (self::section($key) === $section) {
                    return $tab;
                }
            }
        }
        return 'allgemein';
    }

    public function sectionLocked(string $section, User $user): string
    {
        $accountSections = [self::section('web'), self::section('profile'), self::section('account_rights')];
        if ($user->role !== Role::SystemAdmin && in_array($section, $accountSections, true)) {
            return t('Konten ändern nur Systemadministratoren.');
        }

        return '';
    }

    public function sectionShownWith(string $section): string
    {
        return in_array($section, [self::section('profile'), self::section('account_rights')], true) ? 'account' : '';
    }

    public function formHeading(?array $row): string
    {
        return $row === null ? '' : trim($row['number'] . ' ' . $row['display_name']);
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
        $accounts = ['' => t('– kein Web-Zugang –'), self::NEW_ACCOUNT => t('– neues Konto anlegen –')];
        foreach (
            $this->pdo->query(
                'SELECT id, username, display_name FROM users ORDER BY username',
            )->fetchAll() as $u
        ) {
            $accounts[(string) $u['id']] = trim(
                $u['username'] . ' ' . ($u['display_name'] !== '' ? '(' . $u['display_name'] . ')' : ''),
            );
        }
        $general = self::section('info');
        $web = self::section('web');
        $profile = self::section('profile');
        $dids = self::section('dids');
        $qr = self::section('qr');
        $devices = self::section('devices');
        $phone = self::section('options');
        $voicemail = self::section('voicemail');
        $forward = self::section('forward');
        $followMe = self::section('followme');
        $accountRights = self::section('account_rights');
        $rights = self::section('rights');
        $spy = self::section('spy');
        $codecSection = self::section('codecs');
        $codecHint = fn (string $type): string => t(
            'Leer = Vorgabe aus Einstellungen > Codecs ({codecs}). Kürzel in Reihenfolge, z. B. g729,alaw. '
                . 'Möglich: opus, g722, alaw, ulaw, g729, gsm, ilbc.',
            ['codecs' => Codecs::labels($this->codecDefaults()->forType($type))],
        );

        $profileField = static fn (string $name, string $label, int $max, string $placeholder = ''): Field => new Field(
            $name,
            $label,
            max: $max,
            section: $profile,
            column: false,
            placeholder: $placeholder,
        );

        return $this->fields = [
            // ----------------------------------------------------- Allgemein
            new Field('number', t('Nummer'), required: true, max: 6, section: $general, hint: t('Interne Kurzwahl')),
            new Field('display_name', t('Name'), required: true, max: 128, section: $general),
            new Field(
                'email',
                t('E-Mail'),
                'email',
                max: 255,
                section: $general,
                nullable: true,
                hint: t('Für Sprachnachrichten, verpasste Anrufe und die Anmeldung am Webclient')
            ),
            new Field(
                'outbound_caller_id',
                t('Anrufer-ID ausgehend'),
                max: 32,
                section: $general,
                nullable: true,
                placeholder: '+4312345678',
                hint: t('Leer = Standard des Trunks')
            ),
            new Field('enabled', t('Aktiv'), 'checkbox', default: '1', section: $general),
            new Field(
                'account',
                t('Konto für Webclient und App'),
                'select',
                options: $accounts,
                section: $web,
                column: false,
                hint: t('Mit diesem Konto meldet sich die Person am Webclient an und verbindet Smartphones.')
            ),
            new Field(
                'username',
                t('Benutzername'),
                max: 64,
                section: $web,
                column: false,
                hint: t('Leer = Nummer der Nebenstelle. Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich, @')
            ),
            new Field(
                'password',
                t('Passwort'),
                'secret',
                section: $web,
                column: false,
                hint: t('Mindestens {min} Zeichen.', ['min' => UsersModule::MIN_PASSWORD])
            ),
            new Field('account_active', t('Anmeldung erlaubt'), 'checkbox', default: '1', section: $web, column: false),
            new Field('webclient', t('Webclient'), 'custom', section: $web, partial: 'extension-webclient'),
            new Field('avatar', t('Profilbild'), 'custom', partial: 'avatar', section: $profile),
            $profileField('first_name', t('Vorname'), 64),
            $profileField('last_name', t('Nachname'), 64),
            $profileField('phone_mobile', t('Mobiltelefon'), 32),
            $profileField('phone_business', t('Telefon geschäftlich'), 32),
            $profileField('company', t('Firma'), 128),
            $profileField('department', t('Abteilung'), 64),
            $profileField('position', t('Position'), 64, t('z. B. Teamleitung Vertrieb')),
            $profileField('location', t('Standort'), 64, t('z. B. Wien, 2. Stock')),
            new Field('dids', t('Durchwahlen'), 'custom', section: $dids, partial: 'extension-dids'),
            new Field('mobile_qr', t('Smartphone verbinden'), 'custom', section: $qr, partial: 'extension-qr'),
            // ------------------------------------------------------- Mailbox
            new Field('voicemail_enabled', t('Mailbox aktiv'), 'checkbox', default: '1', section: $voicemail),
            new Field(
                'voicemail_pin',
                t('Mailbox-PIN'),
                max: 12,
                section: $voicemail,
                nullable: true,
                hint: t('4 bis 12 Ziffern, leer = zufällig erzeugen')
            ),
            new Field(
                'voicemail_email',
                t('Sprachnachrichten per E-Mail zusenden'),
                'checkbox',
                default: '1',
                section: $voicemail,
                hint: t('Als WAV-Anhang an die E-Mail-Adresse unter Allgemein (Einstellungen > E-Mail)'),
            ),
            new Field(
                'voicemail_email_delete',
                t('Nach dem Versand aus der Mailbox löschen'),
                'checkbox',
                section: $voicemail,
                hint: t('Die Nachricht ist dann nur noch in der E-Mail, nicht mehr am Telefon oder im Webclient.'),
            ),
            new Field(
                'missed_call_email',
                t('Verpasste Anrufe per E-Mail melden'),
                'checkbox',
                section: $voicemail,
                hint: t('An die E-Mail-Adresse unter Allgemein (Einstellungen > E-Mail)'),
            ),
            // ------------------------------------------------- Weiterleitung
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
            // ------------------------------------------------------- Telefone
            new Field(
                'devices',
                t('Telefone und Smartphones'),
                'custom',
                section: $devices,
                partial: 'extension-devices',
            ),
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
            // ------------------------------------------------------- Optionen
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
            new Field('caller_id_restricted', t('Rufnummer unterdrücken'), 'checkbox', section: $phone),
            new Field(
                'recording_enabled',
                t('Gespräche aufzeichnen'),
                'checkbox',
                section: $phone,
                hint: t('Nur mit Ansage bzw. Einwilligung (NF-DS-04)')
            ),
            // --------------------------------------------------------- Rechte
            new Field(
                'role',
                t('Rolle'),
                'select',
                options: UsersModule::roleLabels(),
                default: Role::User->value,
                section: $accountRights,
                column: false,
                hint: t('Die Rolle bestimmt, wer das Admin-Webinterface öffnen darf.')
            ),
            new Field(
                'can_edit_phonebook',
                t('Firmentelefonbuch bearbeiten'),
                'checkbox',
                section: $accountRights,
                column: false,
                hint: t(
                    'Darf im Webclient Einträge im Firmentelefonbuch anlegen, ändern und löschen. Admin-Rollen '
                        . 'dürfen das immer.',
                ),
            ),
            new Field(
                'outbound_permission',
                t('Berechtigung nach außen'),
                'select',
                options: self::permissionLabels(),
                default: 'mobile',
                section: $rights,
                hint: t('Notrufe sind immer möglich.')
            ),
            new Field(
                'may_record_prompts',
                t('Ansagen per Telefon aufnehmen'),
                'checkbox',
                section: $rights,
                hint: t(
                    'Erlaubt die Kennziffer {code} (neue Ansage) bzw. {code} + Nr. (Ansage ersetzen).',
                    ['code' => $this->featureCode(FeatureCodes::PROMPT_RECORD)],
                )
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
            'account' => t('Web-Zugang'),
            'devices' => t('Telefone'),
            'outbound_permission' => t('Berechtigung'),
            'forwarding' => t('Umleitung'),
            'enabled' => t('Aktiv'),
        ];
    }

    public function rows(string $search = ''): array
    {
        $sql = 'SELECT e.*, u.username AS account_username, u.is_active AS account_active,'
            . ' (SELECT COUNT(*) FROM phones p WHERE p.extension_id = e.id) AS desk_count,'
            . ' (SELECT COUNT(*) FROM mobile_devices m WHERE m.extension_id = e.id AND m.enrolled_at IS NOT NULL'
            . ' AND m.revoked_at IS NULL) AS mobile_count'
            . ' FROM extensions e LEFT JOIN users u ON u.id = e.user_id';
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $where = [];
            foreach (['e.number', 'e.display_name', 'e.email', 'u.username', 'u.department'] as $column) {
                $where[] = "{$column} LIKE ?";
                $params[] = '%' . addcslashes($search, '%_\\') . '%';
            }
            $sql .= ' WHERE ' . implode(' OR ', $where);
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY e.number LIMIT 1000');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function cell(string $column, array $row): string
    {
        if ($column === 'forwarding') {
            if ((int) $row['do_not_disturb'] === 1) {
                return t('Nicht stören');
            }

            return (string) ($row['forward_always'] ?? '') !== '' ? '→ ' . $row['forward_always'] : '';
        }
        if ($column === 'account') {
            if (($row['account_username'] ?? null) === null) {
                return '–';
            }

            return (int) $row['account_active'] === 1
                ? (string) $row['account_username']
                : t('{name} (gesperrt)', ['name' => $row['account_username']]);
        }
        if ($column === 'devices') {
            $parts = [];
            if ((int) ($row['desk_count'] ?? 0) > 0) {
                $parts[] = t('{count} Tischtelefon(e)', ['count' => (int) $row['desk_count']]);
            }
            if ((int) ($row['mobile_count'] ?? 0) > 0) {
                $parts[] = t('{count} Smartphone(s)', ['count' => (int) $row['mobile_count']]);
            }

            return $parts === [] ? '–' : implode(', ', $parts);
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
        $values = $this->checkAccount($values, $request, $existing);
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

    // ------------------------------------------------------ Web-Zugang

    /**
     * Nebenstelle mit den Daten des zugeordneten Kontos (für Formular und Revisionsprotokoll).
     */
    public function find(int $id): ?array
    {
        $row = parent::find($id);
        if ($row === null) {
            return null;
        }
        $row['account'] = $row['user_id'] === null ? '' : (string) $row['user_id'];
        $row['account_active'] = '1';
        $row['role'] = Role::User->value;
        $user = null;
        if ($row['user_id'] !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT id, username, role, is_active, can_edit_phonebook, avatar_hash, '
                    . implode(', ', array_keys(self::PROFILE_COLUMNS)) . ' FROM users WHERE id = ?',
            );
            $stmt->execute([(int) $row['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
        if ($user !== null) {
            $row['username'] = (string) $user['username'];
            $row['role'] = (string) $user['role'];
            $row['account_active'] = (string) (int) $user['is_active'];
            $row['can_edit_phonebook'] = (string) (int) $user['can_edit_phonebook'];
            $row['avatar_hash'] = $user['avatar_hash'];
            $row['avatar_user_id'] = (int) $user['id'];
            foreach (array_keys(self::PROFILE_COLUMNS) as $column) {
                $row[$column] = (string) ($user[$column] ?? '');
            }
        }

        return $row;
    }

    /**
     * Konto anlegen, wählen oder lösen und seine Daten prüfen. Ohne Feld „account“
     * (CSV-Import, ältere Formulare) gilt wie bisher user_id. Kontodaten ändern nur
     * Systemadministratoren; bei allen anderen bleibt die Zuordnung, wie sie ist.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function checkAccount(array $values, Request $request, ?array $existing): array
    {
        $this->pendingAccount = null;
        $choice = $request->input('account', "\0");
        if ($choice === "\0") {
            $legacy = $request->input('user_id');
            if ($legacy !== '' && (!ctype_digit($legacy) || $this->userRow((int) $legacy) === null)) {
                throw new InvalidArgumentException(
                    t('Ungültige Auswahl bei „{field}“.', ['field' => t('Benutzerkonto')]),
                );
            }
            $values['user_id'] = $legacy === '' ? null : (int) $legacy;

            return $values;
        }
        if ($this->actor !== null && $this->actor->role !== Role::SystemAdmin) {
            if ($existing === null && $choice === self::NEW_ACCOUNT) {
                throw new InvalidArgumentException(t('Konten ändern nur Systemadministratoren.'));
            }
            $kept = $existing['user_id'] ?? null;
            $values['user_id'] = $kept === null ? null : (int) $kept;

            return $values;
        }
        if ($choice === '') {
            $values['user_id'] = null;

            return $values;
        }

        $userId = null;
        $current = null;
        if ($choice !== self::NEW_ACCOUNT) {
            $current = ctype_digit($choice) ? $this->userRow((int) $choice) : null;
            if ($current === null) {
                throw new InvalidArgumentException(t('Das gewählte Konto gibt es nicht mehr.'));
            }
            $userId = (int) $current['id'];
        }

        $data = [];
        $username = trim($request->input('username'));
        if ($username === '') {
            $username = $current !== null ? (string) $current['username'] : (string) $values['number'];
        }
        if (!preg_match('/^[A-Za-z0-9._@-]{2,64}$/', $username)) {
            throw new InvalidArgumentException(t('Der Benutzername enthält unzulässige Zeichen.'));
        }
        $taken = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
        $taken->execute([$username, $userId ?? 0]);
        if ((int) $taken->fetchColumn() > 0) {
            throw new InvalidArgumentException(t('Den Benutzernamen „{name}“ gibt es schon.', ['name' => $username]));
        }
        $data['username'] = $username;

        $email = (string) ($values['email'] ?? '');
        if ($email === '') {
            throw new InvalidArgumentException(t('Für den Web-Zugang ist eine E-Mail-Adresse nötig.'));
        }
        $taken = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $taken->execute([$email, $userId ?? 0]);
        if ((int) $taken->fetchColumn() > 0) {
            throw new InvalidArgumentException(
                t('Die E-Mail-Adresse {email} gehört schon zu einem anderen Konto.', ['email' => $email]),
            );
        }
        $data['email'] = $email;

        $password = $request->input('password');
        if ($password !== '' || $userId === null) {
            if (mb_strlen($password) < UsersModule::MIN_PASSWORD) {
                throw new InvalidArgumentException(
                    t('Das Passwort muss mindestens {min} Zeichen haben.', ['min' => UsersModule::MIN_PASSWORD]),
                );
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $password)) {
                throw new InvalidArgumentException(t('„{field}“ enthält Steuerzeichen.', ['field' => t('Passwort')]));
            }
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $role = $request->input('role', Role::User->value);
        if (!array_key_exists($role, UsersModule::roleLabels())) {
            throw new InvalidArgumentException(t('Ungültige Auswahl bei „{field}“.', ['field' => t('Rolle')]));
        }
        $data['role'] = $role;
        $data['is_active'] = $request->input('account_active') === '1' ? 1 : 0;
        $data['can_edit_phonebook'] = $request->input('can_edit_phonebook') === '1' ? 1 : 0;
        if ($userId !== null) {
            $own = $this->actor !== null && $this->actor->id === $userId;
            if ($own && ($data['is_active'] !== 1 || $role !== Role::SystemAdmin->value)) {
                throw new InvalidArgumentException(
                    t('Das eigene Konto kann nicht deaktiviert oder herabgestuft werden.'),
                );
            }
            if ($role !== Role::SystemAdmin->value || $data['is_active'] !== 1) {
                UsersModule::assertOtherSystemAdmin($this->pdo, $userId);
            }
        }

        foreach (self::PROFILE_COLUMNS as $column => $max) {
            $value = trim($request->input($column));
            if (mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
                throw new InvalidArgumentException(
                    t('Ungültige Eingabe: {value}', ['value' => mb_substr($value, 0, 40)]),
                );
            }
            $phone = str_starts_with($column, 'phone_') && $value !== '';
            if ($phone && !preg_match('/^\+?[0-9 \/()-]{3,32}$/', $value)) {
                throw new InvalidArgumentException(t('Ungültige Rufnummer: {number}', ['number' => $value]));
            }
            $data[$column] = $value;
        }
        if ($data['first_name'] === '' && $data['last_name'] === '' && $userId === null) {
            // Neues Konto: Vor- und Nachname aus dem Namen der Nebenstelle
            $parts = preg_split('/\s+/u', trim((string) $values['display_name']), 2) ?: [];
            $data['first_name'] = mb_substr($parts[0] ?? '', 0, 64);
            $data['last_name'] = mb_substr($parts[1] ?? '', 0, 64);
        }
        $data['display_name'] = mb_substr((string) $values['display_name'], 0, 128);

        $file = $request->file('avatar');
        if ($file !== null && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(t('Das Hochladen ist fehlgeschlagen.'));
            }
            $avatar = UserProfile::processAvatar($file['tmp_name']);
            $data['avatar'] = $avatar['data'];
            $data['avatar_mime'] = $avatar['mime'];
            $data['avatar_hash'] = $avatar['hash'];
        } elseif ($request->input('avatar_remove') === '1') {
            $data['avatar'] = null;
            $data['avatar_mime'] = null;
            $data['avatar_hash'] = null;
        }

        $this->pendingAccount = ['id' => $userId, 'data' => $data];
        $values['user_id'] = $userId;

        return $values;
    }

    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
        $pending = $this->pendingAccount;
        $this->pendingAccount = null;
        if ($pending === null) {
            return;
        }
        $data = $pending['data'];
        $columns = array_keys($data);
        if ($pending['id'] === null) {
            $this->pdo->prepare(sprintf(
                'INSERT INTO users (%s) VALUES (%s)',
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
            ))->execute(array_values($data));
            $userId = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('UPDATE extensions SET user_id = ? WHERE id = ?')->execute([$userId, $id]);

            return;
        }
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", $columns));
        $this->pdo->prepare("UPDATE users SET {$set} WHERE id = ?")->execute([...array_values($data), $pending['id']]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userRow(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    // ------------------------------------- Durchwahlen, Geräte, Follow Me

    /**
     * Rufnummern von außen, die bei dieser Nebenstelle klingeln: eigene Regeln
     * und Durchwahlblöcke (Stammnummer + Durchwahl = Nummer der Nebenstelle).
     *
     * @return list<array{number: string, description: string, rule_id: int, block: bool}>
     */
    public function directNumbers(int $id, string $number): array
    {
        $result = [];
        $rows = $this->pdo->query(
            'SELECT id, number, description, block_digits, block_prefix, destination_type, destination_id'
                . ' FROM dids ORDER BY number',
        )->fetchAll();
        foreach ($rows as $did) {
            $digits = (int) $did['block_digits'];
            if ($digits === 0) {
                if ($did['destination_type'] === Destination::EXTENSION && (int) $did['destination_id'] === $id) {
                    $result[] = [
                        'number' => (string) $did['number'],
                        'description' => (string) $did['description'],
                        'rule_id' => (int) $did['id'],
                        'block' => false,
                    ];
                }
                continue;
            }
            $prefix = (string) $did['block_prefix'];
            if ($number === '' || !str_starts_with($number, $prefix)) {
                continue;
            }
            $suffix = substr($number, strlen($prefix));
            if ($suffix === '' || ($digits !== 99 && strlen($suffix) !== $digits)) {
                continue;
            }
            $result[] = [
                'number' => $did['number'] . $suffix,
                'description' => (string) $did['description'],
                'rule_id' => (int) $did['id'],
                'block' => true,
            ];
        }

        return $result;
    }

    /**
     * Tischtelefone und Smartphones dieser Nebenstelle.
     *
     * @return array{phones: list<array<string, mixed>>, mobiles: list<array<string, mixed>>}
     */
    public function devices(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, mac, vendor, model, label, transport, last_provisioned_at, last_provisioned_ip'
                . ' FROM phones WHERE extension_id = ? ORDER BY label, mac',
        );
        $stmt->execute([$id]);
        $phones = $stmt->fetchAll();

        return ['phones' => $phones, 'mobiles' => (new MobileDevices($this->pdo))->forExtension($id)];
    }

    protected function loadCustom(Field $field, array $row): mixed
    {
        return match ($field->name) {
            'followme' => FollowMe::load($this->pdo, (int) $row['id']),
            'spy_groups' => $this->spyGroups((int) $row['id']),
            'dids' => $this->directNumbers((int) $row['id'], (string) $row['number']),
            'devices' => $this->devices((int) $row['id']),
            default => null,
        };
    }

    /**
     * @return list<int>
     */
    private function spyGroups(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT group_id FROM extension_spy_groups WHERE supervisor_id = ?');
        $stmt->execute([$id]);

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
        if ($field->name === 'spy_groups') {
            return array_values(array_unique(array_map('intval', $request->inputArray($field->name))));
        }
        // Nur zur Anzeige: nach einem Fehler wieder aus der Datenbank
        $id = $request->input('id');
        $row = ctype_digit($id) && in_array($field->name, ['dids', 'devices'], true) ? parent::find((int) $id) : null;

        return $row === null ? null : $this->loadCustom($field, $row);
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
        if ($field->name !== 'spy_groups') {
            return; // Profilbild speichert afterSave mit dem Konto, der Rest ist nur Anzeige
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
        unset($row['sip_secret'], $row['voicemail_pin'], $row['avatar_user_id']);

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
