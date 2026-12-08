<?php

declare(strict_types=1);

namespace Tx9\Admin\Modules;

use Tx9\Admin\Field;
use Tx9\Admin\Module;
use Tx9\Asterisk\ConfigGenerator;
use Tx9\Auth\User;
use Tx9\Controller\PhoneProvisioningController;
use Tx9\Http\Request;
use Tx9\Pbx\PbxEngine;
use Tx9\Provisioning\Provisioning;
use Tx9\Provisioning\Redirect\Redirector;
use Tx9\Telephony\MobileDevices;
use Closure;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Telefone (F-END-01 bis F-END-03): Tischtelefone per MAC-Adresse einer
 * Nebenstelle zuordnen und automatisch provisionieren; Übersicht aller
 * angemeldeten Geräte mit Adresse und Firmware, unbekannte Telefone, die eine
 * Konfiguration abrufen wollten, und Eintrag beim Hersteller-Dienst.
 *
 * Telefone anderer Marken werden als „generisch“ angelegt: ohne Provisionierung,
 * mit den Zugangsdaten zum Eintragen von Hand. Die Verbindung (UDP, TCP, TLS)
 * steht für jedes Telefon in phones.transport; daraus folgen SRTP-Pflicht der
 * Nebenstelle und die Zahl der verschlüsselten Telefone im Dashboard.
 */
final class PhonesModule extends Module
{
    /** Hersteller ohne Provisionierung: SIP-Telefone anderer Marken */
    public const GENERIC = 'generic';

    /** @var array<string, string> Sammelaktion => Verbindung */
    private const TRANSPORT_ACTIONS = [
        'transport_tls' => 'tls',
        'transport_tcp' => 'tcp',
        'transport_udp' => 'udp',
    ];

    /** @var list<array<string, string>>|null */
    private ?array $contacts = null;

    public function __construct(
        PDO $pdo,
        private readonly ?PbxEngine $engine = null,
        private readonly ?Provisioning $provisioning = null,
        private readonly ?Redirector $redirector = null,
        /** @var (Closure(): bool)|null Zertifikat für SIP über TLS vorhanden? */
        private readonly ?Closure $tlsAvailable = null,
    ) {
        parent::__construct($pdo);
    }

    /** Ist ein Zertifikat eingesetzt, sodass Asterisk SIP über TLS anbietet? */
    public function tlsAvailable(): bool
    {
        return $this->tlsAvailable === null || ($this->tlsAvailable)();
    }

    /** Holt sich dieser Hersteller seine Konfiguration von TX9? */
    public static function provisioned(string $vendor): bool
    {
        return $vendor !== self::GENERIC && array_key_exists($vendor, self::vendors());
    }

    public function path(): string
    {
        return '/phones';
    }

    public function title(): string
    {
        return t('Telefone');
    }

    public function singular(): string
    {
        return t('Telefon');
    }

    public function table(): string
    {
        return 'phones';
    }

    public function auditType(): string
    {
        return 'phone';
    }

    /** Die Verbindung der Telefone bestimmt die SRTP-Pflicht der Nebenstelle in Asterisk. */
    public function affectsAsterisk(): bool
    {
        return true;
    }

    public function description(): string
    {
        return t(
            'Tischtelefone von Yealink, Snom und Grandstream holen ihre Einstellungen beim Start per HTTPS von dieser '
                . 'Anlage, jedes mit eigenem Zugang. Neue Telefone kommen über den Dienst des Herstellers oder den '
                . 'Erstzugang (DHCP-Option 66) zu ihrer Konfiguration. Telefone anderer Marken als „Generisch“ '
                . 'anlegen und von Hand einrichten.',
        );
    }

    protected function searchColumns(): array
    {
        return ['mac', 'label', 'model', 'serial_number'];
    }

    protected function orderBy(): string
    {
        return 'label, mac';
    }

    /**
     * @return array<string, string>
     */
    public static function vendors(): array
    {
        return [
            'yealink' => 'Yealink',
            'snom' => 'Snom',
            'grandstream' => 'Grandstream',
            self::GENERIC => t('Generisch / andere Marke'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function transports(): array
    {
        return ['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => t('TLS (verschlüsselt)')];
    }

    public function fields(): array
    {
        $extensions = ['' => t('– keine –')];
        foreach (
            $this->pdo->query(
                'SELECT id, number, display_name FROM extensions ORDER BY number',
            )->fetchAll() as $e
        ) {
            $extensions[(string) $e['id']] = $e['number'] . ' ' . $e['display_name'];
        }

        return [
            new Field('mac', t('MAC-Adresse'), required: true, max: 17, placeholder: '80:5E:C0:12:34:56'),
            new Field('vendor', t('Hersteller'), 'select', options: self::vendors(), default: 'yealink', hint: t(
                'Generisch: jedes andere SIP-Telefon. TX9 erzeugt dafür keine Konfiguration; Server, Port und '
                    . 'Zugangsdaten stehen nach dem Speichern unter „Einrichtung“ zum Eintragen von Hand.'
            )),
            new Field('model', t('Modell'), max: 64, placeholder: 'T54W'),
            new Field('label', t('Bezeichnung'), max: 64, placeholder: t('z. B. Empfang')),
            new Field('extension_id', t('Nebenstelle'), 'select', options: $extensions, nullable: true),
            new Field('transport', t('Verbindung'), 'select', options: self::transports(), default: 'udp', hint: t(
                'Mit TLS sind auch die Gespräche verschlüsselt (SRTP, Pflicht). Dafür braucht TX9 ein gültiges '
                    . 'Zertifikat. Danach das Telefon neu laden; generische Telefone von Hand umstellen.'
            )),
            new Field(
                'blf_keys',
                t('Funktionstasten'),
                max: 512,
                placeholder: '101, 102, 600',
                hint: t('Nummern für Besetztlampenfeld und Kurzwahl, durch Komma getrennt')
            ),
            new Field(
                'serial_number',
                t('Seriennummer'),
                max: 64,
                hint: t('Nur für Grandstream GDMS nötig, steht auf dem Etikett des Telefons')
            ),
        ];
    }

    public function columns(): array
    {
        return [
            'label' => t('Bezeichnung'),
            'mac' => t('MAC-Adresse'),
            'device' => t('Gerät'),
            'extension' => t('Nebenstelle'),
            'transport' => t('Verbindung'),
            'ip' => t('IP-Adresse'),
            'state' => t('Status'),
            'access' => t('Provisionierung'),
            'last_provisioned_at' => t('Zuletzt provisioniert'),
        ];
    }

    protected function decorate(array $row): array
    {
        $row['extension'] = '';
        $row['endpoint'] = '';
        if ($row['extension_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT number, display_name, sip_username FROM extensions WHERE id = ?');
            $stmt->execute([(int) $row['extension_id']]);
            $ext = $stmt->fetch();
            if ($ext !== false) {
                $row['extension'] = $ext['number'] . ' ' . $ext['display_name'];
                $row['endpoint'] = (string) $ext['sip_username'];
            }
        }

        return $row;
    }

    public function cell(string $column, array $row): string
    {
        return match ($column) {
            'label' => $row['label'] !== '' ? (string) $row['label'] : self::formatMac((string) $row['mac']),
            'mac' => self::formatMac((string) $row['mac']),
            'device' => self::deviceLabel($row),
            'state' => $this->state($row),
            'transport' => self::transports()[$row['transport']] ?? strtoupper((string) $row['transport']),
            'ip' => $this->phoneIp($row) !== '' ? $this->phoneIp($row) : '–',
            'access' => self::accessLabel($row),
            'last_provisioned_at' => (string) ($row['last_provisioned_at'] ?? '') === ''
                ? t('noch nie')
                : $row['last_provisioned_at'] . ' UTC',
            default => parent::cell($column, $row),
        };
    }

    /** Die IP-Adresse öffnet die Weboberfläche des Telefons in einem neuen Tab. */
    public function cellLink(string $column, array $row): ?string
    {
        if ($column !== 'ip') {
            return null;
        }
        $ip = $this->phoneIp($row);

        return $ip === '' ? null : self::webUrl($ip);
    }

    /**
     * IP-Adresse eines Telefons: aus der SIP-Anmeldung (Kennung mit seiner
     * MAC-Adresse, sonst das einzige Tischtelefon an seiner Nebenstelle),
     * sonst die Adresse des letzten Konfigurationsabrufs.
     *
     * @param array<string, mixed> $row mit mac, vendor und endpoint (decorate)
     */
    public function phoneIp(array $row): string
    {
        $mac = strtolower((string) $row['mac']);
        $vendor = (string) $row['vendor'];
        $endpoint = (string) ($row['endpoint'] ?? '');
        $byVendor = [];
        foreach ($this->contacts() as $contact) {
            if (($contact['status'] ?? '') === 'Unavailable') {
                continue;
            }
            $ip = self::hostOf((string) $contact['address']);
            if ($ip === '') {
                continue;
            }
            $agent = strtolower((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $contact['user_agent']));
            if ($mac !== '' && str_contains($agent, $mac)) {
                return $ip;
            }
            if (
                $endpoint !== '' && $contact['endpoint'] === $endpoint
                && $vendor !== self::GENERIC && str_contains($agent, $vendor)
            ) {
                $byVendor[$ip] = true;
            }
        }
        if (count($byVendor) === 1) {
            return (string) array_key_first($byVendor);
        }

        return self::hostOf((string) ($row['last_provisioned_ip'] ?? ''));
    }

    /** Adresse ohne Port; nur gültige IP-Adressen. */
    public static function hostOf(string $address): string
    {
        $address = trim($address);
        if (preg_match('/^\[([0-9a-f:.]+)\](?::\d+)?$/i', $address, $m)) {
            $address = $m[1];
        } elseif (substr_count($address, ':') === 1) {
            $address = explode(':', $address)[0];
        }

        return filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : '';
    }

    /** Weboberfläche des Telefons (die Telefone leiten bei Bedarf selbst auf HTTPS um). */
    public static function webUrl(string $ip): string
    {
        return 'http://' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip) . '/';
    }

    /**
     * Hersteller und Modell; bei generischen Telefonen nur das Modell (steht meist schon die Marke drin).
     *
     * @param array<string, mixed> $row
     */
    private static function deviceLabel(array $row): string
    {
        $model = trim((string) $row['model']);
        if ($row['vendor'] === self::GENERIC) {
            return $model !== '' ? $model : self::vendors()[self::GENERIC];
        }

        return trim((self::vendors()[$row['vendor']] ?? '') . ' ' . $model);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function accessLabel(array $row): string
    {
        return match (true) {
            $row['vendor'] === self::GENERIC => t('von Hand'),
            $row['enrolled_at'] !== null => t('eigener Zugang'),
            default => t('wartet auf ersten Abruf'),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private function state(array $row): string
    {
        if (($row['blocked_at'] ?? null) !== null) {
            return t('gesperrt');
        }
        if ($row['endpoint'] === '') {
            return '–';
        }
        foreach ($this->contacts() as $contact) {
            if ($contact['endpoint'] === $row['endpoint'] && $contact['status'] !== 'Unavailable') {
                return t('angemeldet');
            }
        }

        return t('nicht angemeldet');
    }

    /**
     * @return list<array<string, string>>
     */
    public function contacts(): array
    {
        return $this->contacts ??= $this->engine?->contacts() ?? [];
    }

    public function bulkActions(User $user): array
    {
        if (!$this->canEdit($user)) {
            return [];
        }

        return [
            'resync' => t('Konfiguration neu laden'),
            'reboot' => t('Neu starten'),
            'transport_tls' => t('Auf TLS umstellen (verschlüsselt)'),
            'transport_tcp' => t('Auf TCP umstellen (unverschlüsselt)'),
            'transport_udp' => t('Auf UDP umstellen (unverschlüsselt)'),
            'block' => t('Sperren'),
            'unblock' => t('Entsperren'),
            'new_secret' => t('Neuen Provisionierungs-Zugang erzeugen'),
            'delete' => t('Löschen'),
        ];
    }

    public function bulkConfirm(string $action): string
    {
        return match ($action) {
            'delete' => t('Die markierten Telefone endgültig löschen?'),
            'reboot' => t('Die markierten Telefone jetzt neu starten? Laufende Gespräche brechen ab.'),
            'block' => t('Die markierten Telefone sperren? Sie bekommen dann keine Konfiguration mehr.'),
            'new_secret' => t('Neuen Zugang erzeugen? Die Telefone müssen sich danach über den Erstzugang neu melden.'),
            'transport_tls' => t(
                'Die markierten Telefone auf TLS umstellen? Gespräche sind dann Pflicht-verschlüsselt (SRTP). '
                    . 'TX9 braucht dafür ein gültiges Zertifikat, und die Telefone müssen ihm vertrauen. '
                    . 'Angemeldete Telefone laden ihre Konfiguration gleich neu und melden sich kurz ab; '
                    . 'generische Telefone bitte von Hand umstellen.'
            ),
            'transport_tcp', 'transport_udp' => t(
                'Die markierten Telefone auf eine unverschlüsselte Verbindung umstellen? Gespräche sind dann '
                    . 'nicht mehr verschlüsselt. Angemeldete Telefone laden ihre Konfiguration gleich neu; '
                    . 'generische Telefone bitte von Hand umstellen.'
            ),
            default => '',
        };
    }

    public function bulkCategories(array $row): array
    {
        $categories = [
            t('Status') => $row['endpoint'] === '' && ($row['blocked_at'] ?? null) === null
                ? t('ohne Nebenstelle')
                : $this->state($row),
            t('Hersteller') => self::vendors()[$row['vendor']] ?? (string) $row['vendor'],
        ];
        if ((string) $row['model'] !== '') {
            $categories[t('Modell')] = self::deviceLabel($row);
        }
        $categories[t('Nebenstelle')] = $row['extension'] !== '' ? (string) $row['extension'] : t('ohne');
        $categories[t('Verbindung')] = strtoupper((string) $row['transport']);
        $categories[t('Provisionierung')] = self::accessLabel($row);

        return $categories;
    }

    public function bulk(string $action, array $ids): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $count = count($ids);

        switch ($action) {
            case 'block':
            case 'unblock':
                $this->pdo->prepare(
                    'UPDATE phones SET blocked_at = ' . ($action === 'block' ? 'UTC_TIMESTAMP()' : 'NULL')
                        . " WHERE id IN ({$in})",
                )->execute($ids);

                return [$action === 'block'
                    ? t('{count} Telefon(e) gesperrt.', ['count' => $count])
                    : t('{count} Telefon(e) entsperrt.', ['count' => $count]), false];
            case 'new_secret':
                foreach ($ids as $id) {
                    $this->provisioning?->regenerateSecret($id);
                    $vendor = (string) ($this->find($id)['vendor'] ?? '');
                    if ($this->redirector?->configured($vendor) === true) {
                        $this->redirector->register($id);
                    }
                }

                return [t(
                    'Neuer Zugang für {count} Telefon(e). Sie melden sich einmal über den Erstzugang '
                        . 'oder den Hersteller-Dienst neu.',
                    ['count' => $count],
                ), false];
            case 'delete':
                foreach ($ids as $id) {
                    $this->delete($id);
                }

                return [t('{count} Telefon(e) gelöscht.', ['count' => $count]), true];
            case 'resync':
            case 'reboot':
                return [$this->notify($ids, $action === 'reboot'), false];
            case 'transport_tls':
            case 'transport_tcp':
            case 'transport_udp':
                return [$this->setTransport($ids, self::TRANSPORT_ACTIONS[$action]), true];
        }

        throw new InvalidArgumentException(t('Unbekannte Aktion.'));
    }

    /**
     * Verbindung der Telefone umstellen (TLS mit SRTP oder unverschlüsselt) und
     * angemeldete, provisionierte Telefone die neue Konfiguration holen lassen.
     * Asterisk übernimmt die SRTP-Pflicht danach über apply() (affectsAsterisk).
     *
     * @param list<int> $ids
     */
    public function setTransport(array $ids, string $transport): string
    {
        if (!array_key_exists($transport, self::transports())) {
            throw new InvalidArgumentException(t('Unbekannte Aktion.'));
        }
        if ($ids === []) {
            throw new InvalidArgumentException(t('Keine Einträge markiert.'));
        }
        if ($transport === 'tls' && !$this->tlsAvailable()) {
            throw new InvalidArgumentException(t(
                'Ohne Zertifikat bietet TX9 kein SIP über TLS an. Zuerst unter Einstellungen > Zertifikat '
                    . 'ein Zertifikat einrichten.',
            ));
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT id, vendor, transport FROM phones WHERE id IN ({$in})");
        $stmt->execute($ids);
        $changed = [];
        $generic = 0;
        foreach ($stmt->fetchAll() as $row) {
            if ($row['transport'] === $transport) {
                continue;
            }
            $changed[] = (int) $row['id'];
            if ($row['vendor'] === self::GENERIC) {
                $generic++;
            }
        }
        $name = self::transports()[$transport];
        if ($changed === []) {
            return t('Alle markierten Telefone sind schon auf {transport}.', ['transport' => $name]);
        }
        $in = implode(',', array_fill(0, count($changed), '?'));
        $this->pdo->prepare("UPDATE phones SET transport = ? WHERE id IN ({$in})")
            ->execute([$transport, ...$changed]);

        $notice = t('{count} Telefon(e) auf {transport} umgestellt.', [
            'count' => count($changed),
            'transport' => $name,
        ]);
        $sent = $this->resyncProvisioned($changed);
        if ($sent > 0) {
            $notice .= ' ' . t('{count} angemeldete(s) Telefon(e) laden ihre Konfiguration neu.', ['count' => $sent]);
        }
        if (count($changed) - $generic > $sent) {
            $notice .= ' ' . t('Nicht angemeldete Telefone übernehmen die Verbindung beim nächsten Start.');
        }
        if ($generic > 0) {
            $notice .= ' ' . t(
                '{count} generische(s) Telefon(e) bitte von Hand umstellen (Einrichtung zeigt Port und Verbindung).',
                ['count' => $generic],
            );
        }

        return $notice;
    }

    /**
     * Neu laden per SIP NOTIFY für provisionierte Telefone; Fehler (nicht angemeldet) zählen nicht.
     *
     * @param list<int> $ids
     */
    private function resyncProvisioned(array $ids): int
    {
        if ($this->engine === null || $ids === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT e.sip_username FROM phones p JOIN extensions e ON e.id = p.extension_id'
                . " WHERE p.id IN ({$in}) AND p.blocked_at IS NULL AND p.vendor <> ?",
        );
        $stmt->execute([...$ids, self::GENERIC]);
        $registered = [];
        foreach ($this->contacts() as $contact) {
            if (($contact['status'] ?? '') !== 'Unavailable') {
                $registered[(string) $contact['endpoint']] = true;
            }
        }
        $sent = 0;
        foreach ($stmt->fetchAll() as $row) {
            $endpoint = ConfigGenerator::endpointName($row);
            if (!isset($registered[$endpoint])) {
                continue;
            }
            try {
                $this->engine->notifyEndpoint($endpoint, PhoneProvisioningController::EVENT_RESYNC);
                $sent++;
            } catch (Throwable) {
                // nicht erreicht: holt die Konfiguration beim nächsten Start
            }
        }

        return $sent;
    }

    /**
     * Wie viele Geräte melden sich verschlüsselt an? Für die Telefon-Übersicht.
     *
     * @return array{tls_available: bool, desk: int, desk_tls: int, generic: int, generic_tls: int, mobile: int}
     */
    public function encryptionSummary(): array
    {
        $row = $this->pdo->query(
            "SELECT COUNT(*) AS desk, COALESCE(SUM(transport = 'tls'), 0) AS desk_tls,"
                . " COALESCE(SUM(vendor = 'generic'), 0) AS generic,"
                . " COALESCE(SUM(vendor = 'generic' AND transport = 'tls'), 0) AS generic_tls"
                . ' FROM phones WHERE blocked_at IS NULL',
        )->fetch();
        $mobile = count(array_filter(
            (new MobileDevices($this->pdo))->all(),
            static fn (array $d): bool => $d['status'] !== 'revoked',
        ));

        return [
            'tls_available' => $this->tlsAvailable(),
            'desk' => (int) $row['desk'],
            'desk_tls' => (int) $row['desk_tls'],
            'generic' => (int) $row['generic'],
            'generic_tls' => (int) $row['generic_tls'],
            'mobile' => $mobile,
        ];
    }

    /**
     * Neu laden oder neu starten per SIP NOTIFY, je Nebenstelle einmal.
     *
     * @param list<int> $ids
     */
    private function notify(array $ids, bool $reboot): string
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT e.sip_username FROM phones p JOIN extensions e ON e.id = p.extension_id'
                . " WHERE p.id IN ({$in}) AND p.blocked_at IS NULL AND p.vendor <> ?",
        );
        $stmt->execute([...$ids, self::GENERIC]);
        $sent = 0;
        $failed = '';
        foreach ($stmt->fetchAll() as $row) {
            try {
                if ($this->engine === null) {
                    throw new \RuntimeException(t('Asterisk ist nicht verbunden.'));
                }
                $this->engine->notifyEndpoint(
                    ConfigGenerator::endpointName($row),
                    $reboot ? PhoneProvisioningController::EVENT_REBOOT : PhoneProvisioningController::EVENT_RESYNC,
                );
                $sent++;
            } catch (\Throwable $e) {
                $failed = $e->getMessage();
            }
        }
        if ($sent === 0) {
            throw new InvalidArgumentException($failed !== ''
                ? t('Telefon nicht erreicht: {error}', ['error' => $failed])
                : t('Kein Telefon mit Nebenstelle: Ohne Anmeldung erreicht TX9 das Telefon nicht.'));
        }

        return $reboot
            ? t('Neustart an {count} Telefon(e) geschickt.', ['count' => $sent])
            : t('Aufforderung zum Neuladen an {count} Telefon(e) geschickt. '
                . 'Angemeldete Telefone holen ihre Konfiguration jetzt neu.', ['count' => $sent]);
    }

    public function headerLinks(User $user): array
    {
        return $this->canEdit($user) ? [t('Provisionierung') => '/phones/provisioning'] : [];
    }

    public function rowLinks(array $row, User $user): array
    {
        if (!$this->canEdit($user)) {
            return [];
        }

        return [
            ($row['vendor'] === self::GENERIC ? t('Einrichtung') : t('Konfiguration'))
                => '/phones/config?id=' . (int) $row['id'],
        ];
    }

    public function indexExtra(User $user): ?array
    {
        $extensions = [];
        foreach ($this->pdo->query('SELECT number, display_name, sip_username FROM extensions')->fetchAll() as $e) {
            $extensions[ConfigGenerator::endpointName($e)] = $e['number'] . ' ' . $e['display_name'];
        }
        $canEdit = $this->canEdit($user);

        return ['phones/extra', [
            'provisioning' => $canEdit ? $this->provisioning?->access() : null,
            'contacts' => $this->contacts(),
            'extensionNames' => $extensions,
            'connected' => $this->engine !== null && $this->engine->status()->connected,
            'mobileDevices' => $canEdit ? $this->mobileDevices() : [],
            'encryption' => $canEdit ? $this->encryptionSummary() : null,
        ]];
    }

    /**
     * Neue Telefone ganz oben: Telefone, die ihre Konfiguration abrufen wollten,
     * aber noch nicht angelegt sind. Nebenstelle direkt zuweisen (wie bei 3CX)
     * oder mit „Bearbeiten“ das volle Formular öffnen. Neu anlegen von Hand bleibt.
     */
    public function indexTop(User $user): ?array
    {
        if (!$this->canEdit($user) || $this->provisioning === null) {
            return null;
        }
        $discoveries = $this->provisioning->discoveries();
        if ($discoveries === []) {
            return null;
        }
        $extensions = [];
        foreach (
            $this->pdo->query(
                'SELECT e.id, e.number, e.display_name, COUNT(p.id) AS phones FROM extensions e'
                    . ' LEFT JOIN phones p ON p.extension_id = e.id GROUP BY e.id, e.number, e.display_name'
                    . ' ORDER BY e.number',
            )->fetchAll() as $e
        ) {
            $extensions[(string) $e['id']] = $e['number'] . ' ' . $e['display_name']
                . ((int) $e['phones'] > 0 ? ' (' . t('hat Telefon') . ')' : '');
        }

        return ['phones/discoveries', [
            'discoveries' => $discoveries,
            'extensions' => $extensions,
            'enrollmentOpen' => $this->provisioning->enrollmentOpen(),
            'enrollmentHours' => Provisioning::ENROLLMENT_HOURS,
            'option66' => $this->provisioning->dhcpOption66(),
        ]];
    }

    /**
     * Beim Anlegen (und solange ein Telefon noch nie abgerufen hat): Wert für
     * DHCP-Option 66, damit das Telefon von selbst zu seiner Konfiguration findet.
     */
    public function formExtra(?array $row, User $user): ?array
    {
        if (!$this->canEdit($user) || $this->provisioning === null) {
            return null;
        }
        if ($row !== null && ($row['vendor'] === self::GENERIC || $row['enrolled_at'] !== null)) {
            return null;
        }

        return ['phones/dhcp-option66-card', [
            'option66' => $this->provisioning->dhcpOption66(),
            'enrollmentOpen' => $this->provisioning->enrollmentOpen(),
        ]];
    }

    /**
     * Smartphones mit Zustand (angemeldet, nicht angemeldet, gesperrt), so sortiert:
     * angemeldete zuerst, gesperrte zuletzt, innerhalb davon nach Nebenstelle und neuestem zuerst.
     *
     * @return list<array<string, mixed>>
     */
    private function mobileDevices(): array
    {
        $registered = [];
        foreach ($this->contacts() as $contact) {
            $registered[(string) ($contact['endpoint'] ?? '')] = true;
        }
        $rank = ['registered' => 0, 'unregistered' => 1, 'revoked' => 2];
        $devices = [];
        foreach ((new MobileDevices($this->pdo))->all() as $device) {
            $device['state'] = match (true) {
                $device['status'] === 'revoked' => 'revoked',
                isset($registered[$device['endpoint']]) => 'registered',
                default => 'unregistered',
            };
            $device['state_rank'] = $rank[$device['state']];
            $devices[] = $device;
        }
        usort($devices, static fn (array $a, array $b): int => [
            $a['state_rank'],
            $a['extension_number'],
            $b['enrolled_at'],
        ] <=> [
            $b['state_rank'],
            $b['extension_number'],
            $a['enrolled_at'],
        ]);

        return $devices;
    }

    public function prefill(Request $request): array
    {
        $values = [];
        // „Tischtelefon hinzufügen“ beim Benutzer
        $extension = $request->query('extension_id');
        if (ctype_digit($extension)) {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM extensions WHERE id = ?');
            $stmt->execute([(int) $extension]);
            if ((int) $stmt->fetchColumn() === 1) {
                $values['extension_id'] = $extension;
            }
        }
        $mac = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', $request->query('mac')));
        if (strlen($mac) !== 12) {
            return $values;
        }
        $values['mac'] = self::formatMac($mac);
        if (array_key_exists($request->query('vendor'), self::vendors())) {
            $values['vendor'] = $request->query('vendor');
        }
        $model = $request->query('model');
        if (preg_match('/^[A-Za-z0-9 ._-]{1,64}$/', $model)) {
            $values['model'] = $model;
        }

        return $values;
    }

    protected function check(array $values, Request $request, ?array $existing): array
    {
        $mac = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', (string) $values['mac']));
        if (strlen($mac) !== 12) {
            throw new InvalidArgumentException(t('Die MAC-Adresse hat 12 Hexadezimalstellen.'));
        }
        $values['mac'] = $mac;
        if ($values['extension_id'] !== null) {
            $values['extension_id'] = (int) $values['extension_id'];
        }
        $keys = [];
        foreach (preg_split('/[\s,;]+/', (string) $values['blf_keys']) ?: [] as $key) {
            if ($key === '') {
                continue;
            }
            if (!preg_match('/^[0-9*#]{1,20}$/', $key)) {
                throw new InvalidArgumentException(t('Ungültige Funktionstaste: {key}', ['key' => $key]));
            }
            $keys[] = $key;
        }
        if (count($keys) > 40) {
            throw new InvalidArgumentException(t('Höchstens 40 Funktionstasten.'));
        }
        $values['blf_keys'] = implode(',', $keys);
        if (
            $values['transport'] === 'tls'
            && ($existing === null || $existing['transport'] !== 'tls')
            && !$this->tlsAvailable()
        ) {
            throw new InvalidArgumentException(t(
                'Ohne Zertifikat bietet TX9 kein SIP über TLS an. Zuerst unter Einstellungen > Zertifikat '
                    . 'ein Zertifikat einrichten.',
            ));
        }
        $values['serial_number'] = trim((string) $values['serial_number']);
        if ($values['serial_number'] !== '' && !preg_match('/^[A-Za-z0-9-]{1,64}$/', $values['serial_number'])) {
            throw new InvalidArgumentException(t('Die Seriennummer besteht aus Buchstaben und Ziffern.'));
        }

        return $values;
    }

    public function save(Request $request, ?int $id): int
    {
        $existing = $id === null ? null : $this->find($id);
        $savedId = parent::save($request, $id);
        // Nach dem Speichern (außerhalb der Transaktion): beim Hersteller-Dienst eintragen
        $phone = $this->find($savedId);
        if ($phone === null || !($this->redirector?->configured((string) $phone['vendor']) ?? false)) {
            return $savedId;
        }
        $changed = $existing === null
            || $existing['mac'] !== $phone['mac']
            || $existing['vendor'] !== $phone['vendor']
            || $existing['serial_number'] !== $phone['serial_number']
            || $existing['redirect_status'] !== 'ok';
        if ($changed) {
            $this->redirector?->register($savedId);
        }

        return $savedId;
    }

    protected function afterSave(int $id, Request $request, ?array $existing): void
    {
        $stmt = $this->pdo->prepare('SELECT mac FROM phones WHERE id = ?');
        $stmt->execute([$id]);
        $mac = (string) $stmt->fetchColumn();
        if ($existing === null) {
            // Neues Telefon aus der Liste „Neue Telefone“: darf sich ohne geöffneten Erstzugang einrichten
            $this->provisioning?->grantDiscoveredEnrollment($id, $mac);
        }
        $this->provisioning?->dismissDiscovery($mac);
        if ($existing !== null && $existing['mac'] !== $mac) {
            // Neue MAC-Adresse: anderes Gerät, also auch ein neuer Zugang
            $this->provisioning?->regenerateSecret($id);
        }
    }

    public function auditValues(array $row): array
    {
        // Das Provisionierungs-Passwort gehört nicht ins Protokoll
        unset($row['prov_secret']);

        return parent::auditValues($row);
    }

    public static function formatMac(string $mac): string
    {
        return strtoupper(implode(':', str_split($mac, 2)));
    }
}
